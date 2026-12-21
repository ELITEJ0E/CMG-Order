@extends('layouts.app')

@section('title', 'Payment Gateway — Genie Portal')
@section('heading', 'Payment Gateway')

@section('content')
    @include('settings.payment-gateway._styles')

    <div class="pg">
        <p class="pg-intro">
            Connect the payment provider that collects online payments for
            <strong style="color:#334155">{{ $business->name }}</strong>. Set it once for the business; any store can use its own provider instead.
            Which payment methods customers see is set in <a href="{{ route('portal.settings.payments') }}" style="color:#4F46E5;font-weight:600;text-decoration:none">Payment Channels</a>.
        </p>

        @unless ($vaultReady)
            <div class="pg-alert err">
                Payment details can't be saved yet: <code>GENIE_PAYMENTS_KEY</code> is missing from <code>apps/portal/.env</code>.
                Add the same key to <code>apps/portal/.env</code> and <code>apps/api/.env</code>, then reload.
            </div>
        @endunless

        @if ($errors->any())
            <div class="pg-alert err" role="alert"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
        @endif

        {{-- Business default --}}
        <form method="POST" action="{{ route('portal.settings.gateway.update') }}" class="pg-card" data-pg-form autocomplete="off">
            @csrf
            @method('PUT')
            <div class="pg-card-h">
                <div>
                    <h2>Business payment gateway</h2>
                    <p>Used by every store that inherits from the business.</p>
                </div>
                @if ($form['provider'] && $defaultComplete)
                    <span class="pg-badge ok">{{ \Genie\Shared\Payments\PaymentProvider::tryFrom($form['provider'])?->label() }} · {{ $form['environment'] === 'production' ? 'Live' : 'Sandbox' }}</span>
                @elseif ($form['provider'])
                    <span class="pg-badge warn">Details missing</span>
                @else
                    <span class="pg-badge muted">Not set up</span>
                @endif
            </div>

            @include('settings.payment-gateway._form', ['form' => $form])

            <div class="pg-actions">
                <button type="submit" class="pg-btn" @disabled(! $vaultReady)>Save business gateway</button>
            </div>
        </form>

        {{-- Stores --}}
        <section class="pg-card">
            <div class="pg-card-h">
                <div>
                    <h2>Stores</h2>
                    <p>Each store uses the business gateway unless you give it its own.</p>
                </div>
            </div>
            @if ($stores->isEmpty())
                <p class="pg-empty">No stores yet.</p>
            @else
                <table class="pg-table">
                    <thead>
                        <tr><th>Store</th><th>Gateway</th><th class="pg-hide-sm">Status</th><th></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($stores as $s)
                            <tr>
                                <td>{{ $s['name'] }}@if ($s['code'])<small>{{ $s['code'] }}</small>@endif</td>
                                <td>
                                    @if ($s['mode'] === 'inherit')
                                        Uses business
                                        <small>{{ $s['provider'] ? $s['provider'].' · '.($s['environment'] === 'production' ? 'Live' : 'Sandbox') : 'Business gateway not set up' }}</small>
                                    @else
                                        Own · {{ $s['provider'] }}
                                        <small>{{ $s['environment'] === 'production' ? 'Live' : 'Sandbox' }}</small>
                                    @endif
                                </td>
                                <td class="pg-hide-sm">
                                    @if ($s['complete'])
                                        <span class="pg-badge ok">Ready</span>
                                    @else
                                        <span class="pg-badge warn">Not ready</span>
                                    @endif
                                </td>
                                <td style="text-align:right"><a class="pg-link" href="{{ route('portal.settings.gateway.store', $s['id']) }}">Edit</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    </div>

    @include('settings.payment-gateway._script')
@endsection
