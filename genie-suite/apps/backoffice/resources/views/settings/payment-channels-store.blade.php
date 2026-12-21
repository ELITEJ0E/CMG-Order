@extends('layouts.app')

@section('title', 'Payment Channels · '.$store->name.' — Genie Portal')
@section('heading', 'Payment Channels · '.$store->name)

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
        <a href="{{ route('portal.settings.payments') }}" class="pc-back">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 5l-7 7 7 7"/></svg>
            Payment Channels
        </a>

        @if ($errors->any())
            <div role="alert" class="pc-err">{{ $errors->first() }}</div>
        @endif

        <div class="pc-intro">
            <p>
                Payment methods customers can use when ordering from <strong style="color:#334155">{{ $store->name }}</strong>.
                Only channels switched on for the business are listed — turn any off to hide them at this store.
            </p>
            <span class="pc-count" data-pc-count>{{ $enabledCount }} on</span>
        </div>

        @if ($groups === [])
            <div class="pc-err">No payment channels are switched on for the business yet. <a class="pc-link" href="{{ route('portal.settings.payments') }}">Turn some on first.</a></div>
        @else
            <form method="POST" action="{{ route('portal.settings.payments.store.update', $store->id) }}" id="pc-form">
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
                                               aria-label="Offer {{ $channel->label() }} at {{ $store->name }}">
                                        <span class="pc-switch-track" aria-hidden="true"><span class="pc-switch-thumb"></span></span>
                                        <small data-pc-text>{{ $on ? 'On' : 'Off' }}</small>
                                    </label>
                                </div>
                            @endforeach
                        </section>
                    @endforeach
                </div>

                @if ($businessOff !== [])
                    <p class="pc-offlist">
                        Off for the whole business (switch on in <a class="pc-link" href="{{ route('portal.settings.payments') }}">Payment Channels</a> to offer them here):
                        {{ implode(', ', array_map(fn ($c) => $c->label(), $businessOff)) }}.
                    </p>
                @endif

                <div class="pc-actions">
                    <p class="pc-live-err" data-pc-none hidden>Keep at least one channel on.</p>
                    <a href="{{ route('portal.settings.payments') }}" class="pc-save" style="background:#fff;color:#334155;border:1px solid #E2E8F0;text-decoration:none">Cancel</a>
                    <button type="submit" class="pc-save">Save store</button>
                </div>
            </form>
        @endif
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
