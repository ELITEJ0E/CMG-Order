@extends('layouts.app')

@section('title', 'Payment Channels — Genie Portal')
@section('heading', 'Payment Channels')

@section('content')
    @php
        // Generic line icons (no brand logos), keyed by PaymentChannel::icon().
        $icons = [
            'card' => 'M3 6.5A1.5 1.5 0 0 1 4.5 5h15A1.5 1.5 0 0 1 21 6.5v11a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 17.5zM3 10h18M7 15h4',
            'phone' => 'M8 3h8a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1H8a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1zM11 18h2',
            'bank' => 'M3 10l9-6 9 6M5 10v8M9.5 10v8M14.5 10v8M19 10v8M3 20h18',
            'qr' => 'M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h2v2h-2zM18 14h2M14 18h2M18 18h2v2',
            'wallet' => 'M4 7.5A2.5 2.5 0 0 1 6.5 5H18v3M4 7.5V17a2 2 0 0 0 2 2h14V8H6.5A2.5 2.5 0 0 1 4 7.5zM16 13.5h1',
            'cash' => 'M3 7h18v10H3zM12 14.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5zM6 10v4M18 10v4',
        ];
    @endphp

    @include('settings._payment-channels-styles')

    <div class="pc">
        @if ($errors->any())
            <div role="alert" class="pc-err">{{ $errors->first() }}</div>
        @endif

        <div class="pc-intro">
            <p>
                Choose which payment methods customers can use in the
                <strong style="color:#334155">{{ $business->name }}</strong> mini program.
                They appear on the “Choose payment method” page after checkout, in this order.
            </p>
            <span class="pc-count" data-pc-count>{{ $enabledCount }} on</span>
        </div>

        <form method="POST" action="{{ route('portal.settings.payments.update') }}" id="pc-form">
            @csrf
            @method('PUT')

            <div class="pc-card">
                @foreach ($groups as $group)
                    <section class="pc-group">
                        <h3>{{ $group['label'] }}</h3>
                        @foreach ($group['channels'] as ['channel' => $channel, 'enabled' => $on])
                            <div class="pc-row {{ $on ? '' : 'is-off' }}" data-pc-row>
                                <span class="pc-icon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $icons[$channel->icon()] }}"/></svg>
                                </span>
                                <div class="pc-text">
                                    <strong>{{ $channel->label() }}</strong>
                                    <span>{{ $channel->hint() }}</span>
                                </div>
                                <label class="pc-switch">
                                    <input type="hidden" name="channels[{{ $channel->value }}]" value="0">
                                    <input type="checkbox" name="channels[{{ $channel->value }}]" value="1" @checked($on)
                                           aria-label="Allow {{ $channel->label() }}">
                                    <span class="pc-switch-track" aria-hidden="true"><span class="pc-switch-thumb"></span></span>
                                    <small data-pc-text>{{ $on ? 'On' : 'Off' }}</small>
                                </label>
                            </div>
                        @endforeach
                    </section>
                @endforeach
            </div>

            <p class="pc-note">
                Online payments are simulated in the mini program for now — no money is charged until a payment gateway is connected.
                “Pay at counter” lets customers order now and pay when they collect.
            </p>

            <div class="pc-actions">
                <p class="pc-live-err" data-pc-none hidden>Turn on at least one channel.</p>
                <button type="submit" class="pc-save">Save changes</button>
            </div>
        </form>

        {{-- Stores: each offers the business channels, minus any it switches off --}}
        <section class="pc-card pc-stores">
            <div class="pc-stores-h">
                <h3>Stores</h3>
                <p>Each store offers the channels switched on above. Edit a store to turn some off just for that store.</p>
            </div>
            @if ($stores->isEmpty())
                <p class="pc-stores-empty">No stores yet.</p>
            @else
                <table class="pc-table">
                    <thead><tr><th>Store</th><th>Payment channels</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($stores as $s)
                            <tr>
                                <td>{{ $s['name'] }}@if ($s['code'])<small>{{ $s['code'] }}</small>@endif</td>
                                <td>
                                    @if ($s['of'] === 0)
                                        <span class="pc-tag warn">None — none on for the business</span>
                                    @elseif ($s['on'] === $s['of'])
                                        <span class="pc-tag">All {{ $s['of'] }} business channels</span>
                                    @elseif ($s['on'] === 0)
                                        <span class="pc-tag warn">None on</span>
                                    @else
                                        <span class="pc-tag part">{{ $s['on'] }} of {{ $s['of'] }}</span>
                                    @endif
                                </td>
                                <td style="text-align:right"><a class="pc-link" href="{{ route('portal.settings.payments.store', $s['id']) }}">Edit</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    </div>

    <script>
        (function () {
            const form = document.getElementById('pc-form'); if (!form) return;
            const boxes = form.querySelectorAll('input[type="checkbox"]');
            const count = document.querySelector('[data-pc-count]');
            const none = form.querySelector('[data-pc-none]');
            const sync = () => {
                let on = 0;
                boxes.forEach((b) => {
                    const row = b.closest('[data-pc-row]');
                    row.classList.toggle('is-off', !b.checked);
                    row.querySelector('[data-pc-text]').textContent = b.checked ? 'On' : 'Off';
                    if (b.checked) on++;
                });
                count.textContent = `${on} on`;
                none.hidden = on > 0;
            };
            boxes.forEach((b) => b.addEventListener('change', sync));
            form.addEventListener('submit', (e) => { if (!form.querySelector('input[type="checkbox"]:checked')) { e.preventDefault(); sync(); } });
        })();
    </script>
@endsection
