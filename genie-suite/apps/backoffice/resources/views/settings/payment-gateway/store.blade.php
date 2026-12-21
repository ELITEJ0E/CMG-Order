@extends('layouts.app')

@section('title', 'Payment Gateway · '.$store->name.' — Genie Portal')
@section('heading', 'Payment Gateway · '.$store->name)

@section('content')
    @include('settings.payment-gateway._styles')

    <div class="pg">
        <a href="{{ route('portal.settings.gateway') }}" class="pg-back">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 5l-7 7 7 7"/></svg>
            Payment Gateway
        </a>

        @unless ($vaultReady)
            <div class="pg-alert err">
                Payment details can't be saved yet: <code>GENIE_PAYMENTS_KEY</code> is missing. Add the same key to
                <code>apps/portal/.env</code> and <code>apps/api/.env</code>, then reload.
            </div>
        @endunless

        @if ($errors->any())
            <div class="pg-alert err" role="alert"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
        @endif

        <form method="POST" action="{{ route('portal.settings.gateway.store.update', $store->id) }}" class="pg-card" data-pg-form autocomplete="off">
            @csrf
            @method('PUT')
            <div class="pg-card-h">
                <div>
                    <h2>{{ $store->name }}</h2>
                    <p>Choose where this store's online payments go.</p>
                </div>
            </div>

            <div class="pg-modes" role="radiogroup" aria-label="Gateway for this store">
                <label class="pg-mode">
                    <input type="radio" name="mode" value="inherit" data-pg-mode @checked($mode === 'inherit')>
                    <div>
                        <strong>Use the business payment gateway</strong>
                        <span>
                            @if ($default['provider'])
                                {{ $default['provider'] }} · {{ $default['environment'] === 'production' ? 'Live' : 'Sandbox' }}{{ $default['complete'] ? '' : ' — details missing' }}
                            @else
                                The business gateway isn't set up yet.
                            @endif
                        </span>
                    </div>
                </label>
                <label class="pg-mode">
                    <input type="radio" name="mode" value="own" data-pg-mode @checked($mode === 'own')>
                    <div>
                        <strong>Use a different gateway for this store</strong>
                        <span>E.g. a franchise store with its own merchant account.</span>
                    </div>
                </label>
            </div>

            @if ($mode === 'inherit' && ! $default['complete'])
                <div class="pg-alert warn" style="margin:1rem 0 0">This store can't take online payments until the business gateway is set up.</div>
            @endif

            <div data-pg-own>
                <div class="pg-row">
                    @include('settings.payment-gateway._form', ['form' => $form])
                </div>
            </div>

            <div class="pg-actions">
                <a href="{{ route('portal.settings.gateway') }}" class="pg-btn ghost">Cancel</a>
                <button type="submit" class="pg-btn" @disabled(! $vaultReady)>Save</button>
            </div>
        </form>
    </div>

    @include('settings.payment-gateway._script')
@endsection
