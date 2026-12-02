<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An item removed from an order after it was sent to the kitchen.
 */
class KotVoid extends Model
{
    protected $fillable = [
        'order_id',
        'order_item_id',
        'product_id',
        'product_name',
        'quantity',
        'unit_price',
        'amount',
        'reason',
        'voided_by',
        'approved_by',
    ];

    protected $casts = [
        'unit_price' => 'decimal:2',
        'amount' => 'decimal:2',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function voidedBy()
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
