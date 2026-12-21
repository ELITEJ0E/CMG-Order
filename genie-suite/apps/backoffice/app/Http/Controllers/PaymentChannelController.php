<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Business;
use Genie\Shared\Enums\PaymentChannel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Settings → Payment Channels for the CURRENT business: which payment methods
 * customers can pick on the mini program's "Choose payment method" page.
 *
 * Every channel gets a row when saved; channels never saved use
 * PaymentChannel::defaultEnabled() (online channels on, pay at counter off).
 * At least one channel must stay on, otherwise customers couldn't pay.
 *
 * Stores can narrow the list: a store offers only channels that are on for the
 * business and not switched off for that store (PaymentChannel::enabledForStore).
 */
class PaymentChannelController extends Controller
{
    private function current(Request $request): Business
    {
        /** @var Business|null $business */
        $business = $request->attributes->get('current_business');
        abort_if($business === null, 404, 'No business selected. Create one first.');

        return $business;
    }

    public function edit(Request $request): View
    {
        $business = $this->current($request);
        $saved = $business->paymentChannels()->pluck('enabled', 'channel')->map(fn ($v) => (bool) $v)->all();

        $groups = [];
        foreach (PaymentChannel::cases() as $channel) {
            $groups[$channel->group()]['label'] ??= $channel->groupLabel();
            $groups[$channel->group()]['channels'][] = [
                'channel' => $channel,
                'enabled' => (bool) old("channels.{$channel->value}", $saved[$channel->value] ?? $channel->defaultEnabled()),
            ];
        }

        $businessOn = PaymentChannel::enabled($saved);
        $stores = $business->stores()->with('paymentChannels')->orderBy('name')->get(['id', 'name', 'code'])
            ->map(function ($store) use ($saved, $businessOn) {
                $storeSaved = $store->paymentChannels->pluck('enabled', 'channel')->map(fn ($v) => (bool) $v)->all();

                return [
                    'id' => $store->id,
                    'name' => $store->name,
                    'code' => $store->code,
                    'on' => count(PaymentChannel::enabledForStore($saved, $storeSaved)),
                    'of' => count($businessOn),
                ];
            });

        return view('settings.payment-channels', [
            'business' => $business,
            'groups' => $groups,
            'enabledCount' => count($businessOn),
            'stores' => $stores,
        ]);
    }

    /**
     * One store's channels: only those switched on for the business can be
     * offered; the store can switch any of them off.
     */
    public function editStore(Request $request, int $store): View
    {
        $business = $this->current($request);
        $model = $business->stores()->findOrFail($store);
        $saved = $business->paymentChannels()->pluck('enabled', 'channel')->map(fn ($v) => (bool) $v)->all();
        $storeSaved = $model->paymentChannels()->pluck('enabled', 'channel')->map(fn ($v) => (bool) $v)->all();

        $groups = [];
        $off = [];
        foreach (PaymentChannel::enabled($saved) as $channel) {
            $groups[$channel->group()]['label'] ??= $channel->groupLabel();
            $groups[$channel->group()]['channels'][] = [
                'channel' => $channel,
                'enabled' => (bool) old("channels.{$channel->value}", $storeSaved[$channel->value] ?? true),
            ];
        }
        foreach (PaymentChannel::cases() as $channel) {
            if (! in_array($channel, PaymentChannel::enabled($saved), true)) {
                $off[] = $channel;
            }
        }

        return view('settings.payment-channels-store', [
            'business' => $business,
            'store' => $model,
            'groups' => $groups,
            'businessOff' => $off,
            'enabledCount' => count(PaymentChannel::enabledForStore($saved, $storeSaved)),
        ]);
    }

    public function updateStore(Request $request, int $store): RedirectResponse
    {
        $business = $this->current($request);
        $model = $business->stores()->findOrFail($store);
        $saved = $business->paymentChannels()->pluck('enabled', 'channel')->map(fn ($v) => (bool) $v)->all();
        $allowed = PaymentChannel::enabled($saved);

        $rules = [];
        foreach ($allowed as $channel) {
            $rules["channels.{$channel->value}"] = ['required', 'boolean'];
        }
        $request->validate($rules);

        $chosen = [];
        foreach ($allowed as $channel) {
            $chosen[$channel->value] = $request->boolean("channels.{$channel->value}");
        }
        if ($allowed !== [] && ! in_array(true, $chosen, true)) {
            return back()->withInput()->withErrors([
                'channels' => 'Keep at least one payment channel on, otherwise customers can\'t pay at this store.',
            ]);
        }

        DB::transaction(function () use ($business, $model, $chosen, $request): void {
            foreach ($chosen as $value => $enabled) {
                $model->paymentChannels()->updateOrCreate(
                    ['channel' => $value],
                    ['business_id' => $business->id, 'enabled' => $enabled, 'updated_by' => $request->user()->id],
                );
            }
        });

        $count = count(array_filter($chosen));

        return redirect()
            ->route('portal.settings.payments')
            ->with('status', "{$model->name}: {$count} payment ".($count === 1 ? 'channel' : 'channels').' on.');
    }

    public function update(Request $request): RedirectResponse
    {
        $business = $this->current($request);

        $rules = [];
        foreach (PaymentChannel::values() as $value) {
            $rules["channels.{$value}"] = ['required', 'boolean'];
        }
        $request->validate($rules);

        $chosen = [];
        foreach (PaymentChannel::values() as $value) {
            $chosen[$value] = $request->boolean("channels.{$value}");
        }

        if (! in_array(true, $chosen, true)) {
            return back()->withInput()->withErrors([
                'channels' => 'Turn on at least one payment channel, otherwise customers can\'t pay for their orders.',
            ]);
        }

        DB::transaction(function () use ($business, $chosen, $request): void {
            foreach ($chosen as $value => $enabled) {
                $business->paymentChannels()->updateOrCreate(
                    ['channel' => $value],
                    ['enabled' => $enabled, 'updated_by' => $request->user()->id],
                );
            }
        });

        $count = count(array_filter($chosen));

        return redirect()
            ->route('portal.settings.payments')
            ->with('status', "Payment channels saved. {$count} ".($count === 1 ? 'channel is' : 'channels are').' shown at checkout.');
    }
}
