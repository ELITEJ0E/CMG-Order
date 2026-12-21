@extends('layouts.app')

@section('title', 'Order #'.$order->number.' — Genie Portal')
@section('heading', 'Orders')

@section('content')
    @include('orders._styles')
    @use('App\Models\Order')
    @use('App\Support\Sen')
    @use('Genie\Shared\Enums\CdpEventStatus')
    @use('Genie\Shared\Enums\PaymentChannel')
    @use('Genie\Shared\Enums\ServiceType')
    @php($currency = $business->currency)
    @php($at = fn ($time) => $time?->setTimezone(Order::TIMEZONE)->format('j M Y, H:i'))
    @php($refunds = $order->refunds->isNotEmpty())
    {{-- Old input belongs to the Refund form when it posted a refund_id, else to Cancel or Void. --}}
    @php($refundPosted = old('refund_id') !== null)

    <div class="od">
        <a href="{{ $back }}" class="od-back">← Orders</a>

        <div class="od-head">
            <h2>Order #{{ $order->number }}</h2>
            @include('orders._status', ['order' => $order])
        </div>
        <p class="od-times">
            Placed {{ $at($order->placed_at) }}
            @if ($order->paid_at) · Paid {{ $at($order->paid_at) }} @endif
            · Malaysia time
        </p>

        @if ($order->cancelled_at || $order->voided_at)
            @php($closedAt = ($order->voided_at ?? $order->cancelled_at)->setTimezone(Order::TIMEZONE)->format('j M H:i'))
            <p class="od-closed">
                <strong>{{ $order->voided_at ? 'Voided' : 'Cancelled' }} by {{ $order->closedBy?->name ?? 'a removed user' }}, {{ $closedAt }}:</strong>
                {{ $order->close_reason }}
            </p>
        @endif

        @error('order')
            <div class="od-alert err" role="alert">{{ $message }}</div>
        @enderror

        <div class="pw-cols">
            <div class="pw-col">
                {{-- Details --}}
                <section class="od-card">
                    <div class="od-card-h"><h2>Details</h2></div>
                    <dl class="od-dl">
                        <dt>Store</dt>
                        <dd>
                            {{ $order->store?->name ?? '—' }}{{ $order->store?->trashed() ? ' (removed)' : '' }}
                            @if ($order->store?->code)<small>{{ $order->store->code }}</small>@endif
                        </dd>

                        <dt>Service</dt>
                        <dd>
                            {{ ServiceType::tryFrom((string) $order->service_type)?->label() ?? '—' }}
                            @if ($order->table_number) · Table {{ $order->table_number }} @endif
                        </dd>

                        <dt>Payment</dt>
                        <dd>{{ $order->total === 0 ? 'Nothing to pay' : (PaymentChannel::tryFrom((string) $order->payment_channel)?->label() ?? '—') }}</dd>

                        <dt>Customer</dt>
                        <dd>
                            @if ($order->member_id === null)
                                Guest
                            @else
                                <span class="od-copy">
                                    Member <span class="od-mono" title="{{ $order->member_id }}">{{ \Illuminate\Support\Str::limit($order->member_id, 13) }}</span>
                                    <button type="button" class="od-btn ghost sm" data-copy="{{ $order->member_id }}">Copy</button>
                                </span>
                            @endif
                        </dd>

                        <dt>Order ID</dt>
                        <dd class="od-mono">{{ $order->uuid }}</dd>
                    </dl>
                </section>

                {{-- Where the order's events to the CDP stand --}}
                <section class="od-card">
                    <div class="od-card-h">
                        <div>
                            <h2>CDP</h2>
                            <p>What Genie's customer data platform has been told about this order, for Member points.</p>
                        </div>
                    </div>
                    @if ($cdp['none'] !== null)
                        <p class="od-none">{{ $cdp['none'] }}</p>
                    @else
                        <ul class="od-events">
                            @foreach ($cdp['rows'] as $row)
                                <li>
                                    <div>
                                        <strong>{{ $row['label'] }}</strong>
                                        <span class="od-note">{{ $row['text'] }}</span>
                                    </div>
                                    @if ($row['status'] === CdpEventStatus::Sent)
                                        <span class="od-badge ok">Sent</span>
                                    @elseif ($row['status'] === CdpEventStatus::Rejected)
                                        <span class="od-badge bad">Refused</span>
                                    @else
                                        <span class="od-badge warn">Waiting</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            </div>

            <div class="pw-col">
                {{-- Items and totals --}}
                <section class="od-card flush">
                    <div class="od-card-h" style="padding:1.5rem 1.5rem 0;margin-bottom:1rem"><h2>Items</h2></div>
                    <div class="od-scroll">
                        <table class="od-table">
                            <thead>
                                <tr>
                                    <th>Item</th><th class="num">Qty</th>
                                    @if ($refunds)<th class="num">Refunded</th>@endif
                                    <th class="num">Unit price</th><th class="num">Net</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($order->lines as $line)
                                    <tr>
                                        <td>
                                            {{ $line->title }}
                                            @if (! empty($line->options))<small>{{ implode(', ', $line->options) }}</small>@endif
                                        </td>
                                        <td class="num">{{ $line->qty }}</td>
                                        @if ($refunds)<td class="num">{{ $line->refundedQty() ?: '—' }}</td>@endif
                                        <td class="num">{{ Sen::format($line->unit_price, $currency) }}</td>
                                        <td class="num">{{ Sen::format($line->net, $currency) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <dl class="od-totals">
                        <dt>Subtotal</dt>
                        <dd>{{ Sen::format($order->subtotal, $currency) }}</dd>
                        @if ($order->points_used > 0)
                            <dt>Points discount<small>{{ number_format($order->points_used) }} points</small></dt>
                            <dd class="od-off">{{ Sen::format(-$order->points_discount, $currency) }}</dd>
                        @endif
                        <dt>Service charge</dt>
                        <dd>{{ Sen::format($order->service_charge, $currency) }}</dd>
                        <dt>SST</dt>
                        <dd>{{ Sen::format($order->tax, $currency) }}</dd>
                        <dt class="od-total">Total</dt>
                        <dd class="od-total">{{ Sen::format($order->total, $currency) }}</dd>
                        @if ($order->refunded > 0)
                            <dt>Refunded</dt>
                            <dd>{{ Sen::format(-$order->refunded, $currency) }}</dd>
                            <dt class="od-kept">Kept</dt>
                            <dd class="od-kept">{{ Sen::format($order->left(), $currency) }}</dd>
                        @endif
                    </dl>
                </section>

                @if ($refunds)
                    @php($titles = $order->lines->pluck('title', 'id'))
                    <section class="od-card">
                        <div class="od-card-h">
                            <div>
                                <h2>Refunds</h2>
                                <p>Money given back to the customer by hand: Genie moves none.</p>
                            </div>
                        </div>
                        <ul class="od-refunds">
                            @foreach ($order->refunds as $refund)
                                <li>
                                    <div class="od-refunds-h">
                                        <strong>{{ Sen::format($refund->amount, $currency) }}</strong>
                                        <span class="od-note">{{ $at($refund->refunded_at) }}</span>
                                    </div>
                                    <span>
                                        @if ($refund->lines->isEmpty())
                                            Amount only
                                        @else
                                            {{ $refund->lines->map(fn ($l) => $l->qty.' × '.($titles[$l->order_line_id] ?? 'a removed line'))->implode(', ') }}
                                        @endif
                                    </span>
                                    <span class="od-note">{{ $refund->reason }} · by {{ $refund->refundedBy?->name ?? 'a removed user' }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                {{-- Staff's actions on the order, by its state: Cancel (placed); Refund and Void (paid, Void only before any refund). --}}
                @if ($order->canCancel())
                    <section class="od-card">
                        <div class="od-card-h">
                            <div>
                                <h2>Cancel order</h2>
                                <p>
                                    The customer didn't pay, and the order won't be made. Nothing was reported to the CDP.
                                    @if ($order->points_used > 0) Points held on it go back to the Member. @endif
                                </p>
                            </div>
                        </div>
                        <form method="POST" action="{{ route('portal.orders.cancel', ['number' => $order->number] + request()->query()) }}" class="od-form">
                            @csrf
                            <div class="od-field wide @error('reason', 'cancel') has-error @enderror">
                                <label for="cancel-reason">Reason</label>
                                <input id="cancel-reason" type="text" name="reason" value="{{ old('reason') }}" minlength="3" maxlength="255" required
                                       placeholder="e.g. Customer left without paying">
                                @error('reason', 'cancel')<p class="od-ferr">{{ $message }}</p>@enderror
                            </div>
                            <div class="od-form-actions">
                                <button type="submit" class="od-btn">Cancel order</button>
                            </div>
                        </form>
                    </section>
                @endif

                @if ($order->canRefund())
                    @php($mode = $refundPosted && old('mode') === 'amount' ? 'amount' : 'items')
                    @php($confirmed = $refundPosted && is_numeric(old('items_amount')) && $mode === 'items' ? Sen::format((int) old('items_amount'), $currency) : null)
                    <section class="od-card">
                        <div class="od-card-h">
                            <div>
                                <h2>Refund</h2>
                                <p>
                                    Record money you gave back to the customer, for some items or as an amount.
                                    @if ($order->member_id !== null)
                                        Your customer's Member keeps points only on what they kept{{ $order->points_used > 0 ? ', and gets back that share of the points they used' : '' }}.
                                    @endif
                                </p>
                                <p class="od-left">Left to refund: <strong>{{ Sen::format($order->left(), $currency) }}</strong></p>
                            </div>
                        </div>
                        <form method="POST" action="{{ route('portal.orders.refunds.store', ['number' => $order->number] + request()->query()) }}" class="od-form od-refund"
                              data-total="{{ $order->total }}" data-subtotal="{{ $order->subtotal }}" data-left="{{ $order->left() }}"
                              data-symbol="{{ Sen::SYMBOLS[$currency ?: 'MYR'] ?? $currency }}">
                            @csrf
                            <input type="hidden" name="refund_id" value="{{ $refundId }}">
                            {{-- The two panels switch with these (CSS only); the script works out the shares. --}}
                            <input type="radio" class="od-mode-radio" id="refund-mode-items" name="mode" value="items" @checked($mode === 'items')>
                            <input type="radio" class="od-mode-radio" id="refund-mode-amount" name="mode" value="amount" @checked($mode === 'amount')>
                            <div class="od-modes">
                                <label for="refund-mode-items">Refund items</label>
                                <label for="refund-mode-amount">Refund an amount</label>
                            </div>

                            <div class="od-panel od-panel-items">
                                <div class="od-scroll od-boxed">
                                    <table class="od-table od-refund-lines">
                                        <thead>
                                            <tr><th>Item</th><th class="num">Ordered</th><th class="num">Refunded</th><th class="num">Refund</th><th class="num">Share</th></tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($order->lines as $line)
                                                @php($lineLeft = $left[$line->id] ?? 0)
                                                <tr @error('lines.'.$line->id, 'refund') class="has-error" @enderror>
                                                    <td>
                                                        {{ $line->title }}
                                                        @if (! empty($line->options))<small>{{ implode(', ', $line->options) }}</small>@endif
                                                        @error('lines.'.$line->id, 'refund')<small class="od-ferr">{{ $message }}</small>@enderror
                                                    </td>
                                                    <td class="num">{{ $line->qty }}</td>
                                                    <td class="num">{{ $line->refundedQty() ?: '—' }}</td>
                                                    <td class="num">
                                                        <input type="number" name="lines[{{ $line->id }}]" value="{{ $refundPosted ? old('lines.'.$line->id, 0) : 0 }}"
                                                               min="0" max="{{ $lineLeft }}" step="1" inputmode="numeric" aria-label="{{ $line->title }}: units to refund"
                                                               data-unit="{{ $line->unit_price }}" data-left="{{ $lineLeft }}" @disabled($lineLeft === 0)>
                                                    </td>
                                                    <td class="num" data-share>—</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                                @error('lines', 'refund')<p class="od-ferr">{{ $message }}</p>@enderror
                                <div class="od-refund-foot">
                                    <button type="button" class="od-btn ghost sm" data-refund-all hidden>Refund everything left</button>
                                    <span>Refund: <strong data-refund-sum>{{ $confirmed ?? '—' }}</strong></span>
                                </div>
                                <input type="hidden" name="items_amount" value="{{ $refundPosted ? old('items_amount') : '' }}">
                            </div>

                            <div class="od-panel od-panel-amount">
                                <div class="od-field @error('amount', 'refund') has-error @enderror">
                                    <label for="refund-amount">Amount ({{ Sen::SYMBOLS[$currency ?: 'MYR'] ?? $currency }})</label>
                                    <input id="refund-amount" type="text" name="amount" value="{{ $refundPosted ? old('amount') : '' }}" inputmode="decimal"
                                           placeholder="12.50" autocomplete="off" class="od-rm">
                                    @error('amount', 'refund')
                                        <p class="od-ferr">{{ $message }}</p>
                                    @else
                                        <p class="od-help">At most {{ Sen::format($order->left(), $currency) }}.</p>
                                    @enderror
                                </div>
                            </div>

                            <div class="od-field wide @error('reason', 'refund') has-error @enderror">
                                <label for="refund-reason">Reason</label>
                                <input id="refund-reason" type="text" name="reason" value="{{ $refundPosted ? old('reason') : '' }}" minlength="3" maxlength="255" required
                                       placeholder="e.g. One Nasi Lemak was sold out">
                                @error('reason', 'refund')<p class="od-ferr">{{ $message }}</p>@enderror
                            </div>
                            @error('items_amount', 'refund')
                                <div class="od-alert err" role="alert">{{ $message }}</div>
                            @enderror
                            <div class="od-confirm">
                                <label class="od-check @error('confirm', 'refund') has-error @enderror">
                                    <input type="checkbox" name="confirm" value="1" required @checked($refundPosted && old('confirm'))>
                                    <span>I have given <strong data-refund-say>{{ $confirmed ?? 'this refund' }}</strong> back to the customer myself. Genie doesn't move the money.</span>
                                </label>
                                @error('confirm', 'refund')<p class="od-ferr">{{ $message }}</p>@enderror
                            </div>
                            <div class="od-form-actions">
                                <button type="submit" class="od-btn">Record refund</button>
                            </div>
                        </form>
                    </section>
                @endif

                @if ($order->canVoid())
                    <section class="od-card">
                        <div class="od-card-h">
                            <div>
                                <h2>Void order</h2>
                                <p>
                                    @if ($order->member_id !== null)
                                        The order shouldn't count. Your customer's Member loses the points it earned and gets back the points it used.
                                    @else
                                        The order shouldn't count. It was a guest's, so no Member's points change.
                                    @endif
                                    @if ($order->total > 0) Give the customer their {{ Sen::format($order->total, $currency) }} back yourself: Genie doesn't move the money. @endif
                                </p>
                            </div>
                        </div>
                        <form method="POST" action="{{ route('portal.orders.void', ['number' => $order->number] + request()->query()) }}" class="od-form">
                            @csrf
                            <div class="od-field wide @error('reason', 'void') has-error @enderror">
                                <label for="void-reason">Reason</label>
                                <input id="void-reason" type="text" name="reason" value="{{ $refundPosted ? '' : old('reason') }}" minlength="3" maxlength="255" required
                                       placeholder="e.g. Entered twice by mistake">
                                @error('reason', 'void')<p class="od-ferr">{{ $message }}</p>@enderror
                            </div>
                            <div class="od-confirm">
                            <label class="od-check @error('confirm', 'void') has-error @enderror">
                                <input type="checkbox" name="confirm" value="1" required @checked(! $refundPosted && old('confirm'))>
                                <span>
                                    @if ($order->total > 0)
                                        I have given {{ Sen::format($order->total, $currency) }} back to the customer
                                    @elseif ($order->points_used > 0)
                                        I understand the Member gets back the {{ number_format($order->points_used) }} points it used and the order no longer counts
                                    @else
                                        I understand the order no longer counts
                                    @endif
                                </span>
                            </label>
                            @error('confirm', 'void')<p class="od-ferr">{{ $message }}</p>@enderror
                            </div>
                            <div class="od-form-actions">
                                <button type="submit" class="od-btn danger">Void order</button>
                            </div>
                        </form>
                    </section>
                @endif
            </div>
        </div>
    </div>

    <script>
        // The Refund card: each line's share and the refund's sum, with the server's formula (App\Orders\RefundShares).
        (function () {
            var form = document.querySelector('form.od-refund');
            if (!form) { return; }
            var total = Number(form.dataset.total), subtotal = Number(form.dataset.subtotal), left = Number(form.dataset.left);
            var symbol = form.dataset.symbol;
            var inputs = form.querySelectorAll('input[name^="lines["]');
            var hidden = form.querySelector('input[name="items_amount"]');
            var rm = form.querySelector('input[name="amount"]');
            var byItems = form.querySelector('#refund-mode-items');
            var sum = form.querySelector('[data-refund-sum]');
            var say = form.querySelector('[data-refund-say]');
            var all = form.querySelector('[data-refund-all]');
            var money = function (sen) {
                return symbol + ' ' + (sen / 100).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
            };
            var units = function (input) {
                var n = parseInt(input.value, 10);
                return isNaN(n) || n < 0 ? 0 : n;
            };
            // The amount typed in, in sen, or null when it isn't one.
            var typed = function () {
                var m = /^(\d{1,7})(?:\.(\d{1,2}))?$/.exec(rm.value.trim());
                return m ? Number(m[1]) * 100 + Number((m[2] || '').padEnd(2, '0')) : null;
            };
            var update = function () {
                var amount = 0, any = false, everything = true;
                inputs.forEach(function (input) {
                    var qty = units(input);
                    var share = qty > 0 && subtotal > 0 ? Math.round(Number(input.dataset.unit) * qty * total / subtotal) : 0;
                    input.closest('tr').querySelector('[data-share]').textContent = qty > 0 ? money(share) : '—';
                    amount += share;
                    any = any || qty > 0;
                    everything = everything && qty >= Number(input.dataset.left);
                });
                amount = everything ? left : Math.min(amount, left);
                hidden.value = any ? amount : '';
                sum.textContent = any ? money(amount) : '—';
                var shown = byItems.checked ? (any ? amount : null) : typed();
                say.textContent = shown === null ? 'this refund' : money(shown);
            };
            all.hidden = false;
            all.addEventListener('click', function () {
                inputs.forEach(function (input) { if (!input.disabled) { input.value = input.dataset.left; } });
                update();
            });
            form.addEventListener('input', update);
            form.addEventListener('change', update);
            update();
        })();

        document.querySelectorAll('[data-copy]').forEach(function (button) {
            button.addEventListener('click', function () {
                navigator.clipboard.writeText(button.dataset.copy).then(function () {
                    button.textContent = 'Copied';
                    setTimeout(function () { button.textContent = 'Copy'; }, 1500);
                });
            });
        });
    </script>
@endsection
