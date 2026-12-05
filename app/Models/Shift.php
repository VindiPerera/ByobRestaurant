<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Shift extends Model
{
    protected $fillable = [
        'user_id',
        'opened_by',
        'closed_by',
        'started_at',
        'ended_at',
        'opening_balance',
        'closing_balance',
        'expected_total',
        'actual_total',
        'cash_total',
        'card_total',
        'bank_total',
        'variance',
        'status',
        'notes',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'opening_balance' => 'decimal:2',
        'closing_balance' => 'decimal:2',
        'expected_total' => 'decimal:2',
        'actual_total' => 'decimal:2',
        'cash_total' => 'decimal:2',
        'card_total' => 'decimal:2',
        'bank_total' => 'decimal:2',
        'variance' => 'decimal:2',
    ];

    /**
     * Sales of this shift by payment method, without the card service charge.
     * Anything that is not card or bank transfer is expected in the cash till.
     */
    public function salesSummary(): array
    {
        $orders = Order::where('user_id', $this->user_id)
            ->where('created_at', '>=', $this->started_at ?? $this->created_at)
            ->where('status', 'completed');

        $byMethod = Order::paymentBreakdown(clone $orders)->pluck('total_revenue', 'payment_method');
        $total = round((float) (clone $orders)->sum('total'), 2);
        $card = (float) ($byMethod['card'] ?? 0);
        $bank = (float) ($byMethod['bank_transfer'] ?? 0);

        return [
            'total' => $total,
            'cash' => round($total - $card - $bank, 2),
            'card' => $card,
            'bank' => $bank,
            'discounts' => round((float) (clone $orders)->sum('discount_amount'), 2),
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function openedBy()
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function closedBy()
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function details()
    {
        return $this->hasOne(ShiftDetail::class);
    }

    public function transactions()
    {
        return $this->hasMany(ShiftTransaction::class);
    }

    public function isActive()
    {
        return $this->status === 'active';
    }
}
