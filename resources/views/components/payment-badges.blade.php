@props(['order'])

{{-- One badge per payment method; a split payment shows each method with its amount. --}}
@php
    $colors = [
        'cash'          => 'bg-green-100 text-green-700',
        'card'          => 'bg-blue-100 text-blue-700',
        'bank_transfer' => 'bg-purple-100 text-purple-700',
        'mixed'         => 'bg-orange-100 text-orange-700',
    ];
    $parts = $order->paymentParts();
@endphp

@if(empty($parts))
    <span class="text-gray-400">—</span>
@else
    <span class="inline-flex flex-wrap justify-center gap-1">
        @foreach($parts as $part)
            <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium whitespace-nowrap {{ $colors[$part['method']] ?? 'bg-gray-100 text-gray-600' }}">
                {{ \App\Models\Order::paymentMethodLabel($part['method']) }}@if(count($parts) > 1)<span class="opacity-75"> {{ number_format($part['amount'], 2) }}</span>@endif
            </span>
        @endforeach
    </span>
@endif
