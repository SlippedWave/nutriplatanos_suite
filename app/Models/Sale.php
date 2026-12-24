<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Sale extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<string>
     */
    protected $fillable = [
        'customer_id',
        'user_id',
        'route_id',
        'payment_status',
        'paid_amount',
        'total_amount',
        'refunded_amount',
        'total_amount_excluding_refunds',
        'boxes_delivered',
        'boxes_returned',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'customer_id' => 'integer',
        'user_id' => 'integer',
        'route_id' => 'integer',
        'payment_status' => 'string',
        'paid_amount' => 'decimal:2',
        'refunded_amount' => 'decimal:2',
        'total_amount_excluding_refunds' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'boxes_delivered' => 'integer',
        'boxes_returned' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * The possible payment statuses.
     */
    const PAYMENT_STATUSES = [
        'pending' => 'pending',
        'paid' => 'paid',
        'partial' => 'partial',
    ];

    /**
     * Get the customer for this sale.
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Get the route for this sale.
     */
    public function route(): BelongsTo
    {
        return $this->belongsTo(Route::class);
    }

    public function refund(): HasOne
    {
        return $this->hasOne(Refund::class);
    }

    public function hasRefund(): bool
    {
        return $this->refund()->exists();
    }

    /**
     * Get the user who made this sale.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the product list for this sale.
     */
    public function productList(): MorphMany
    {
        return $this->morphMany(ProductList::class, 'listable');
    }

    /**
     * Get the adjustments for this sale.
     */
    public function adjustments(): HasMany
    {
        return $this->hasMany(Adjustment::class);
    }

    /**
     * Get all notes for this sale.
     */
    public function notes()
    {
        return $this->morphMany(Note::class, 'notable');
    }

    /**
     * Get all payments for this sale.
     */
    public function payments(): HasMany
    {
        return $this->hasMany(SalePayment::class);
    }

    /**
     * Scope to get paid sales.
     */
    public function scopePaid($query)
    {
        return $query->where('payment_status', 'paid');
    }

    /**
     * Scope to get pending sales.
     */
    public function scopePending($query)
    {
        return $query->where('payment_status', 'pending');
    }

    /**
     * Scope to get sales for a specific customer.
     */
    public function scopeForCustomer($query, $customerId)
    {
        return $query->where('customer_id', $customerId);
    }

    /**
     * Scope to get sales for a specific route.
     */
    public function scopeForRoute($query, $routeId)
    {
        return $query->where('route_id', $routeId);
    }

    /**
     * Scope to get sales within a date range.
     */
    public function scopeBetweenDates($query, $startDate, $endDate)
    {
        return $query->whereBetween('created_at', [$startDate, $endDate]);
    }

    /**
     * Recalculate refund-derived totals from the current (non-deleted) refund.
     *
     * `total_amount` remains the gross product value. `refunded_amount` and
     * `total_amount_excluding_refunds` (the net amount owed) are derived from
     * the sale's refund so a discount/product refund is reflected on the sale
     * it belongs to. Idempotent: safe to call on refund create, update, and
     * delete, and re-derives from scratch rather than subtracting incrementally.
     */
    public function recalculateRefundTotals(): void
    {
        $gross = (float) $this->productList()->sum('total_price');
        $refund = $this->refund()->first();
        $refunded = $refund ? min((float) $refund->refunded_amount, $gross) : 0.0;

        $this->refunded_amount = $refunded;
        $this->total_amount_excluding_refunds = max(0.0, $gross - $refunded);
        $this->save();

        $this->updatePaymentStatus();
    }

    /**
     * Sum of all recorded payments against this sale.
     */
    public function getTotalPaidAttribute(): float
    {
        $this->load('payments');
        return (float) $this->payments->sum('amount');
    }

    /**
     * Payments minus whatever was handed back to the customer (in cash or as
     * credit) when a refund exceeded what they still owed.
     */
    public function getNetPaidAttribute(): float
    {
        return round($this->total_paid - (float) $this->refund()->sum('settled_amount'), 2);
    }

    /**
     * Amount still owed on this sale (never negative).
     */
    public function getRemainingBalanceAttribute(): float
    {
        $netOwed = (float) ($this->total_amount_excluding_refunds ?? $this->total_amount);
        return max(0.0, round($netOwed - $this->net_paid, 2));
    }

    /**
     * Check if the sale is fully paid.
     */
    public function isFullyPaid(): bool
    {
        return $this->remaining_balance <= 0.01; // Using small threshold for float comparison
    }

    /**
     * Check if the sale has been overpaid.
     */
    public function isOverpaid(): bool
    {
        $totalAmount = $this->productList()->sum('total_price');
        return $this->total_paid > $totalAmount + 0.01; // Using small threshold for float comparison
    }

    /**
     * Get the overpaid amount.
     */
    public function getOverpaidAmountAttribute(): float
    {
        if (!$this->isOverpaid()) {
            return 0.0;
        }

        $totalAmount = $this->productList()->sum('total_price');
        return $this->total_paid - $totalAmount;
    }

    /**
     * Update payment status based on payments received.
     */
    public function updatePaymentStatus(): void
    {
        $this->load(['payments', 'productList']);

        $netPaid = $this->net_paid;

        if ($this->isFullyPaid()) {
            $this->payment_status = 'paid';
        } elseif ($netPaid <= 0.01) {
            $this->payment_status = 'pending';
        } else {
            $this->payment_status = 'partial';
        }

        $this->paid_amount = max(0.0, $netPaid);

        $this->save();
    }

    /**
     * Scope to get sales with outstanding balances.
     */
    public function scopeWithOutstandingBalance($query)
    {
        return $query->whereHas('productList')
            ->where(function ($q) {
                $q->where('payment_status', 'pending')
                    ->orWhere('payment_status', 'partial');
            });
    }

    /**
     * Scope to get sales that can receive payments.
     */
    public function scopeCanReceivePayments($query)
    {
        return $query->where('payment_status', '!=', 'cancelled');
    }
}
