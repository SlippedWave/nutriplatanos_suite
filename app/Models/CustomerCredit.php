<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One movement of a customer's credit balance. Rows are never edited: a
 * correction is a new row with the opposite sign.
 */
class CustomerCredit extends Model
{
    protected $fillable = [
        'customer_id',
        'user_id',
        'refund_id',
        'sale_payment_id',
        'amount',
        'reason',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
