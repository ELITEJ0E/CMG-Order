@extends('layouts.app')

@section('title', 'Rewards — Genie Portal')
@section('heading', 'Rewards')

@section('content')
    @php
        $symbols = ['MYR' => 'RM', 'USD' => '$', 'SGD' => 'S$', 'IDR' => 'Rp', 'THB' => '฿', 'PHP' => '₱', 'VND' => '₫'];
        $cur = $symbols[$currency] ?? $currency;
        $rules = \Genie\Shared\Rewards\PointsEarnRule::cases();
    @endphp

    <style>
        /* Self-contained (no CSS build needed). */
        .rw { width: 100%; color: #0F172A; }
        .rw-sec { display: grid; gap: .75rem 2rem; }
        .rw-sec + .rw-sec { margin-top: 1.5rem; padding-top: 1.5rem; border-top: 1px solid #E2E8F0; }
        @media (min-width: 1280px) { .rw-sec { grid-template-columns: 16rem minmax(0, 1fr); } }
        .rw-desc h2 { margin: 0; font-size: .9375rem; font-weight: 600; }
        .rw-desc p { margin: .25rem 0 0; font-size: .8125rem; line-height: 1.5; color: #64748B; }
        .rw-card { border: 1px solid #E2E8F0; border-radius: 1rem; background: #fff; box-shadow: 0 1px 2px rgba(15,23,42,.05); padding: 1.25rem; }
        .rw-rate { display: flex; flex-wrap: wrap; align-items: center; gap: .625rem; font-size: .9375rem; }
        .rw-rate input { width: 6.5rem; border: 1px solid #CBD5E1; border-radius: .625rem; padding: .5rem .75rem; font: inherit; text-align: right; }
        .rw-rate input:focus { outline: none; border-color: #6366F1; box-shadow: 0 0 0 3px rgba(99,102,241,.15); }
        .rw-hint { margin: .625rem 0 0; font-size: .75rem; color: #64748B; }
        .rw-opts { display: grid; gap: .625rem; }
        .rw-opt { display: flex; gap: .75rem; padding: .875rem 1rem; border: 1.5px solid #E2E8F0; border-radius: .875rem; cursor: pointer; }
        .rw-opt:has(input:checked) { border-color: #4F46E5; background: #EEF2FF; }
        .rw-opt input { margin-top: .1875rem; accent-color: #4F46E5; }
        .rw-opt strong { display: block; font-size: .875rem; }
        .rw-opt span { display: block; margin-top: .125rem; font-size: .75rem; color: #64748B; }
        .rw-example { margin-top: 1rem; padding: .875rem 1rem; border-radius: .75rem; background: #F8FAFC; font-size: .8125rem; color: #334155; }
        .rw-example b { color: #0F172A; }
        .rw-actions { display: flex; justify-content: flex-end; margin-top: 1.5rem; }
        .rw-btn { border: 0; border-radius: 999px; padding: .625rem 1.5rem; background: #4F46E5; color: #fff; font: inherit; font-size: .875rem; font-weight: 600; cursor: pointer; }
        .rw-btn:hover { background: #4338CA; }
        .rw-err { margin-bottom: 1.5rem; border: 1px solid #FECACA; border-radius: .75rem; background: #FEF2F2; padding: .75rem 1rem; font-size: .875rem; color: #991B1B; }
    </style>

    <form method="POST" action="{{ route('portal.settings.rewards.update') }}" class="rw" id="rw-form">
        @csrf
        @method('PUT')

        @if ($errors->any())
            <div class="rw-err" role="alert">{{ $errors->first() }}</div>
        @endif

        <section class="rw-sec">
            <div class="rw-desc">
                <h2>Earning points</h2>
                <p>How many points customers get for what they spend in the {{ $business->name }} mini program. Counted on the order subtotal, before taxes and charges.</p>
            </div>
            <div class="rw-card">
                <label class="rw-rate">
                    <span>Customers earn</span>
                    <input type="number" name="points_earn_rate" min="0" max="1000" step="0.01" value="{{ $rate }}" id="rw-rate" required>
                    <span>points for every {{ $cur }}1 spent</span>
                </label>
                <p class="rw-hint">Points are rounded down to whole points. Set 0 to stop earning.</p>
            </div>
        </section>

        <section class="rw-sec">
            <div class="rw-desc">
                <h2>When points are used</h2>
                <p>If a customer pays with points at checkout, do they still earn points on that order?</p>
            </div>
            <div class="rw-card">
                <div class="rw-opts" role="radiogroup" aria-label="Earning when points are used">
                    @foreach ($rules as $r)
                        <label class="rw-opt">
                            <input type="radio" name="points_earn_when_redeeming" value="{{ $r->value }}" @checked($rule === $r->value)>
                            <div>
                                <strong>{{ $r->label() }}</strong>
                                <span>{{ $r->description() }}</span>
                            </div>
                        </label>
                    @endforeach
                </div>
                <p class="rw-example" id="rw-example" aria-live="polite"></p>
            </div>
        </section>

        <div class="rw-actions">
            <button type="submit" class="rw-btn">Save rewards settings</button>
        </div>
    </form>

    <script>
        (function () {
            // Live example: RM30.00 subtotal, RM10.00 paid with points.
            const cur = @json($cur);
            const form = document.getElementById('rw-form');
            const out = document.getElementById('rw-example');
            const render = () => {
                const rate = Math.max(0, parseFloat(document.getElementById('rw-rate').value) || 0);
                const rule = form.querySelector('input[name="points_earn_when_redeeming"]:checked')?.value || 'full';
                const base = rule === 'full' ? 30 : (rule === 'paid' ? 20 : 0);
                const pts = Math.floor(Math.round(base * rate * 1e6) / 1e6);
                out.innerHTML = `Example: a <b>${cur}30.00</b> order where <b>${cur}10.00</b> is paid with points earns <b>${pts.toLocaleString('en-US')} points</b>`
                    + ` (without points it would earn ${Math.floor(Math.round(30 * rate * 1e6) / 1e6).toLocaleString('en-US')}).`;
            };
            form.addEventListener('input', render);
            form.addEventListener('change', render);
            render();
        })();
    </script>
@endsection
