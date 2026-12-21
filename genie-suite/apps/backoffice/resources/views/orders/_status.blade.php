{{-- An order's state badge. $order: App\Models\Order. --}}
@php
    $state = $order->state();
    $tone = match ($state) {
        'placed' => 'warn',
        'paid' => 'ok',
        'part_refunded' => 'info',
        'voided' => 'bad',
        default => 'muted', // refunded, cancelled
    };
@endphp
<span class="od-badge {{ $tone }}">{{ \App\Models\Order::states()[$state] ?? ucfirst($state) }}</span>
