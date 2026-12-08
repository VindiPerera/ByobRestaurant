<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class Order extends Model
{
    /**
     * How this order was paid, e.g. [['method' => 'cash', 'amount' => 1000.0], ['method' => 'card', 'amount' => 450.0]].
     * A split payment (stored as 'mixed') is listed as its separate parts.
     */
    public function paymentParts(): array
    {
        if ($this->payment_method === 'mixed' && $this->split_method1) {
            $parts = [];
            foreach ([[$this->split_method1, $this->split_amount1], [$this->split_method2, $this->split_amount2]] as [$method, $amount]) {
                if ($method && (float) $amount > 0) {
                    $parts[$method] = ($parts[$method] ?? 0) + (float) $amount;
                }
            }

            if ($parts) {
                return collect($parts)->map(fn ($amount, $method) => ['method' => $method, 'amount' => round($amount, 2)])->values()->all();
            }
        }

        return $this->payment_method ? [['method' => $this->payment_method, 'amount' => (float) $this->total]] : [];
    }

    /**
     * Card surcharge for the given amount paid by card, e.g. 3% of 1,450 = 43.50.
     */
    public static function cardFeeFor(float $cardAmount): float
    {
        return round(max(0, $cardAmount) * (float) config('pos.card_fee_percent', 3) / 100, 2);
    }

    /** The bill amount inside a card machine total, e.g. 1,493.50 charged = 1,450.00 sale. */
    public static function withoutCardFee(float $charged): float
    {
        return round($charged / (1 + (float) config('pos.card_fee_percent', 3) / 100), 2);
    }

    /** What the customer actually pays: the bill total plus any card charge. */
    public function amountPayable(): float
    {
        return round((float) $this->total + (float) $this->card_fee_amount, 2);
    }

    public function isSplitPayment(): bool
    {
        return count($this->paymentParts()) > 1;
    }

    /**
     * One line of text, e.g. "Cash" or "Cash 1,000.00 + Card 450.00" for a split payment.
     */
    public function paymentSummary(): string
    {
        $parts = $this->paymentParts();

        if (count($parts) < 2) {
            return self::paymentMethodLabel($parts[0]['method'] ?? null);
        }

        return collect($parts)
            ->map(fn ($part) => self::paymentMethodLabel($part['method']) . ' ' . number_format($part['amount'], 2))
            ->implode(' + ');
    }

    public static function paymentMethodLabel(?string $method): string
    {
        return match ($method) {
            null, '' => '—',
            'bank_transfer' => 'Bank transfer',
            default => ucfirst(str_replace('_', ' ', $method)),
        };
    }

    /**
     * Revenue per payment method for the given orders. Each part of a split
     * payment is counted under its own method, so there is no "mixed" row.
     * Rows: payment_method, order_count (orders that used it), total_revenue.
     */
    public static function paymentBreakdown(Builder $orders): Collection
    {
        $rows = [];

        $orders->whereNotNull('payment_method')
            ->get(['id', 'payment_method', 'total', 'split_method1', 'split_amount1', 'split_method2', 'split_amount2'])
            ->each(function (Order $order) use (&$rows) {
                foreach ($order->paymentParts() as $part) {
                    $rows[$part['method']] ??= ['order_count' => 0, 'total_revenue' => 0.0];
                    $rows[$part['method']]['order_count']++;
                    $rows[$part['method']]['total_revenue'] += $part['amount'];
                }
            });

        return collect($rows)
            ->map(fn ($row, $method) => (object) [
                'payment_method' => $method,
                'order_count' => $row['order_count'],
                'total_revenue' => round($row['total_revenue'], 2),
            ])
            ->sortByDesc('total_revenue')
            ->values();
    }

    protected $fillable = [
        'order_number',
        'table_id',
        'customer_id',
        'customer_name',
        'customer_phone',
        'user_id',
        'order_type',
        'source',
        'seen_at',
        'status',
        'subtotal',
        'discount_amount',
        'service_charge_amount',
        'tax_amount',
        'total',
        'card_fee_amount',
        'payment_method',
        'amount_paid',
        'change_amount',
        'split_method1',
        'split_amount1',
        'split_method2',
        'split_amount2',
        'notes',
        'waiter_name',
        'live_bill_enabled',
        'kot_printed_at',
        'bot_printed_at',
        'waiter_bill_printed_at',
        'printed_at',
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'service_charge_amount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'total' => 'decimal:2',
        'card_fee_amount'       => 'decimal:2',
        'amount_paid'           => 'decimal:2',
        'change_amount'         => 'decimal:2',
        'split_amount1'         => 'decimal:2',
        'split_amount2'         => 'decimal:2',
        'live_bill_enabled' => 'boolean',
        'kot_printed_at' => 'datetime',
        'bot_printed_at' => 'datetime',
        'waiter_bill_printed_at' => 'datetime',
        'printed_at' => 'datetime',
        'seen_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function table()
    {
        return $this->belongsTo(RestaurantTable::class, 'table_id');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }
}
