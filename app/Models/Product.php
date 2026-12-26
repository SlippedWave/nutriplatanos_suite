<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<string>
     */
    protected $fillable = [
        'name',
        'description',
        'cost',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'cost' => 'decimal:2',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get the sale details associated with this product.
     */
    public function productList()
    {
        return $this->hasMany(ProductList::class);
    }

    /**
     * Get the sales associated with this product through product lists.
     */
    public function sales()
    {
        return $this->hasManyThrough(Sale::class, ProductList::class);
    }
}
