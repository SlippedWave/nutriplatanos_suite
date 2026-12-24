<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Refund extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'sale_id',
        'refunded_amount',
        'refund_method',
        'settlement_method',
        'settled_amount',
        'reason',
    ];

    protected $casts = [
        'refunded_amount' => 'decimal:2',
        'refund_method' => 'string',
        'settled_amount' => 'decimal:2',
        'reason' => 'string',
    ];

    const REFUND_METHODS = [
        'discount' => 'Descuento',
        'product' => 'Producto',
    ];

    /** How money the customer had already paid is given back. */
    const SETTLEMENT_METHODS = [
        'cash' => 'Devolver efectivo',
        'credit' => 'Saldo a favor del cliente',
    ];

    public function productList()
    {
        return $this->morphMany(ProductList::class, 'listable');
    }

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
