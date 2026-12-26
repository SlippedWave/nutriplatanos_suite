<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Customer extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<string>
     */
    protected $fillable = [
        'name',
        'address',
        'phone',
        'email',
        'rfc',
        'payment_term_days',
        'active', // Indicates if the customer is active
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<string>
     */
    protected $hidden = [];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'payment_term_days' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime', // Add this for soft deletes
        'active' => 'boolean', // Cast active to a boolean
    ];

    /**
     * Get the sales for this customer.
     */
    public function sales()
    {
        return $this->hasMany(Sale::class);
    }

    /**
     * Get the notes for this customer.
     */
    public function notes()
    {
        return $this->morphMany(Note::class, 'notable');
    }

    public function getBoxBalance(): int
    {
        $fromSales = (int) $this->sales()
            ->selectRaw('COALESCE(SUM(boxes_delivered) - SUM(boxes_returned), 0) as balance')
            ->value('balance');

        $fromAdjustments = (int) $this->boxBalanceAdjustments()->sum('quantity');

        return $fromSales + $fromAdjustments;
    }

    public function boxBalanceAdjustments()
    {
        return $this->hasMany(BoxBalanceAdjustment::class);
    }

    /**
     * Get customer initials for avatar
     */
    public function initials(): string
    {
        $words = explode(' ', $this->name);
        if (count($words) >= 2) {
            return strtoupper(substr($words[0], 0, 1) . substr($words[1], 0, 1));
        }
        return strtoupper(substr($this->name, 0, 2));
    }

    /**
     * Check if customer is active
     */
    public function isActive(): bool
    {
        return $this->active;
    }

    /**
     * Get the pending and partial sales for this customer.
     */
    public function pendingAndPartialSales()
    {
        return $this->sales()->whereIn('payment_status', ['pending', 'partial']);
    }

    /**
     * What the customer still owes across all their sales.
     */
    public function pendingAmount(): float
    {
        return (float) $this->pendingAndPartialSales()
            ->selectRaw('COALESCE(SUM(total_amount_excluding_refunds - paid_amount), 0) as debt')
            ->value('debt');
    }

    public function credits()
    {
        return $this->hasMany(CustomerCredit::class);
    }

    /**
     * Credit in the customer's favour, available to pay sales.
     */
    public function creditBalance(): float
    {
        return round((float) $this->credits()->sum('amount'), 2);
    }

    public function boxMovements()
    {
        return $this->hasManyThrough(
            BoxMovement::class,
            Sale::class,
            'customer_id', // Foreign key on Sales table
            'sale_id',     // Foreign key on BoxMovements table
            'id',          // Local key on Customers table
            'id'           // Local key on Sales table
        );
    }
}
