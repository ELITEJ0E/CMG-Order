@extends('layouts.app')

@section('title', 'Orders — Genie Portal')
@section('heading', 'Orders')

@section('content')
    @include('orders._styles')
    @use('App\Models\Order')
    @use('App\Support\Sen')
    @use('Genie\Shared\Enums\PaymentChannel')
    @use('Genie\Shared\Enums\ServiceType')
    @php($currency = $business->currency)

    <div class="od">
        <p class="od-intro">Mini program orders for <strong style="color:#334155">{{ $business->name }}</strong>. Dates and times are Malaysia time.</p>

        <form method="GET" action="{{ route('portal.orders.index') }}" class="od-filters" role="search">
            <div class="od-field">
                <label for="od-from">From</label>
                <input id="od-from" type="date" name="from" value="{{ $filters['from'] }}">
            </div>
            <div class="od-field">
                <label for="od-to">To</label>
                <input id="od-to" type="date" name="to" value="{{ $filters['to'] }}">
            </div>
            <div class="od-field">
                <label for="od-status">Status</label>
                <select id="od-status" name="status">
                    <option value="">All</option>
                    @foreach ($states as $value => $label)
                        <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="od-field">
                <label for="od-store">Store</label>
                <select id="od-store" name="store">
                    <option value="">All stores</option>
                    @foreach ($stores as $s)
                        <option value="{{ $s->id }}" @selected($filters['store'] === $s->id)>{{ $s->name }}{{ $s->trashed() ? ' (removed)' : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="od-field num">
                <label for="od-number">Order #</label>
                <input id="od-number" type="text" inputmode="numeric" name="number" value="{{ $filters['number'] }}" placeholder="Any" autocomplete="off">
            </div>
            <button type="submit" class="od-btn">Filter</button>
            @if (array_diff_key(request()->query(), ['page' => true]) !== [])
                <a href="{{ route('portal.orders.index') }}" class="od-btn ghost">Reset</a>
            @endif
        </form>

        <section class="od-card flush">
            @if ($orders->isEmpty())
                <p class="od-empty">{{ $filters['number'] !== null ? 'No order #'.$filters['number'].' here.' : 'No orders in these dates.' }}</p>
            @else
                <div class="od-scroll">
                    <table class="od-table">
                        <thead>
                            <tr>
                                <th>Order</th>
                                <th>Placed</th>
                                <th class="od-hide-sm">Store</th>
                                <th class="od-hide-md">Service</th>
                                <th class="od-hide-md">Customer</th>
                                <th class="od-hide-sm">Payment</th>
                                <th class="num">Total</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($orders as $order)
                                @php($url = route('portal.orders.show', ['number' => $order->number] + $query))
                                <tr class="od-row" onclick="if (!event.target.closest('a')) window.location = this.dataset.href" data-href="{{ $url }}">
                                    <td><a class="od-link" href="{{ $url }}">#{{ $order->number }}</a></td>
                                    <td style="white-space:nowrap">{{ $order->placed_at->setTimezone(Order::TIMEZONE)->format('j M, H:i') }}</td>
                                    <td class="od-hide-sm">{{ $order->store?->name ?? '—' }}</td>
                                    <td class="od-hide-md">
                                        {{ ServiceType::tryFrom((string) $order->service_type)?->label() ?? '—' }}
                                        @if ($order->service_type === ServiceType::DineIn->value && $order->table_number)
                                            <small>Table {{ $order->table_number }}</small>
                                        @endif
                                    </td>
                                    <td class="od-hide-md">{{ $order->member_id === null ? 'Guest' : 'Member' }}</td>
                                    <td class="od-hide-sm">{{ $order->total === 0 ? 'Nothing to pay' : (PaymentChannel::tryFrom((string) $order->payment_channel)?->label() ?? '—') }}</td>
                                    <td class="num">{{ Sen::format($order->total, $currency) }}</td>
                                    <td>@include('orders._status', ['order' => $order])</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        @if ($orders->hasPages())
            <nav class="od-pager" aria-label="Pages">
                @if ($orders->onFirstPage())
                    <span class="od-btn ghost sm">← Previous</span>
                @else
                    <a class="od-btn ghost sm" href="{{ $orders->previousPageUrl() }}" rel="prev">← Previous</a>
                @endif
                @if ($orders->hasMorePages())
                    <a class="od-btn ghost sm" href="{{ $orders->nextPageUrl() }}" rel="next">Next →</a>
                @else
                    <span class="od-btn ghost sm">Next →</span>
                @endif
            </nav>
        @endif
    </div>
@endsection
