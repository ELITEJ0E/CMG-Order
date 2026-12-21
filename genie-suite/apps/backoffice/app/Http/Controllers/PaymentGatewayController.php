<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\PaymentGatewayConfig;
use App\Models\Store;
use Genie\Shared\Payments\PaymentProvider;
use Genie\Shared\Support\CredentialVault;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/**
 * Settings → Payment Gateway for the CURRENT business.
 *
 * - Business level: the default provider (Fiuu, Revenue Monster, …), environment
 *   and that provider's details.
 * - Store level: each store either INHERITS the business gateway or uses its own.
 *
 * Secrets are encrypted with GENIE_PAYMENTS_KEY (shared with the API) and never
 * sent back to the browser — the form shows "saved · •••• 1a2b"; leaving a secret
 * blank keeps the saved value.
 */
class PaymentGatewayController extends Controller
{
    private function current(Request $request): Business
    {
        /** @var Business|null $business */
        $business = $request->attributes->get('current_business');
        abort_if($business === null, 404, 'No business selected. Create one first.');

        return $business;
    }

    private function vaultReady(): bool
    {
        return CredentialVault::isUsableKey(config('services.genie_payments.key'));
    }

    public function index(Request $request): View
    {
        $business = $this->current($request);
        $rows = $business->paymentGateways()->get();
        $default = $rows->firstWhere('store_id', null);

        $stores = $business->stores()->orderBy('name')->get(['id', 'name', 'code', 'status'])
            ->map(function (Store $store) use ($rows, $default) {
                $own = $rows->firstWhere('store_id', $store->id);
                $usesOwn = $own && ! $own->inherits;
                $effective = $usesOwn ? $own : $default;

                return [
                    'id' => $store->id,
                    'name' => $store->name,
                    'code' => $store->code,
                    'active' => (bool) $store->status,
                    'mode' => $usesOwn ? 'own' : 'inherit',
                    'provider' => $effective?->paymentProvider()?->label(),
                    'environment' => $effective?->environment,
                    'complete' => $this->safeComplete($effective),
                ];
            });

        return view('settings.payment-gateway.index', [
            'business' => $business,
            'vaultReady' => $this->vaultReady(),
            'form' => $this->formData($default),
            'defaultComplete' => $this->safeComplete($default),
            'stores' => $stores,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $business = $this->current($request);
        abort_unless($this->vaultReady(), 500, 'GENIE_PAYMENTS_KEY is not set.');

        $config = $business->paymentGateways()->whereNull('store_id')->first()
            ?? new PaymentGatewayConfig(['business_id' => $business->id, 'store_id' => null]);

        $this->saveFromRequest($request, $config);

        return redirect()->route('portal.settings.gateway')
            ->with('status', 'Business payment gateway saved.');
    }

    public function editStore(Request $request, int $store): View
    {
        $business = $this->current($request);
        $model = $business->stores()->findOrFail($store);
        $rows = $business->paymentGateways()->where(fn ($q) => $q->whereNull('store_id')->orWhere('store_id', $model->id))->get();
        $default = $rows->firstWhere('store_id', null);
        $own = $rows->firstWhere('store_id', $model->id);

        return view('settings.payment-gateway.store', [
            'business' => $business,
            'store' => $model,
            'vaultReady' => $this->vaultReady(),
            'mode' => old('mode', $own && ! $own->inherits ? 'own' : 'inherit'),
            'form' => $this->formData($own),
            'default' => [
                'provider' => $default?->paymentProvider()?->label(),
                'environment' => $default?->environment,
                'complete' => $this->safeComplete($default),
            ],
        ]);
    }

    public function updateStore(Request $request, int $store): RedirectResponse
    {
        $business = $this->current($request);
        $model = $business->stores()->findOrFail($store);
        abort_unless($this->vaultReady(), 500, 'GENIE_PAYMENTS_KEY is not set.');

        $request->validate(['mode' => ['required', Rule::in(['inherit', 'own'])]]);

        $config = $business->paymentGateways()->where('store_id', $model->id)->first()
            ?? new PaymentGatewayConfig(['business_id' => $business->id, 'store_id' => $model->id]);

        if ($request->input('mode') === 'inherit') {
            // Keep any details entered before, so switching back doesn't lose them.
            $config->fill(['inherits' => true, 'updated_by' => $request->user()->id])->save();

            return redirect()->route('portal.settings.gateway')
                ->with('status', "{$model->name} now uses the business payment gateway.");
        }

        $config->inherits = false;
        $this->saveFromRequest($request, $config);

        return redirect()->route('portal.settings.gateway')
            ->with('status', "{$model->name} payment gateway saved.");
    }

    /**
     * Validate the selected provider's fields and save them (encrypted).
     * Blank secret = keep the saved one. Other providers' saved details are kept.
     */
    private function saveFromRequest(Request $request, PaymentGatewayConfig $config): void
    {
        $request->validate([
            'provider' => ['required', Rule::in(PaymentProvider::values())],
            'environment' => ['required', Rule::in([PaymentGatewayConfig::ENV_SANDBOX, PaymentGatewayConfig::ENV_PRODUCTION])],
        ], ['provider.required' => 'Choose a payment provider.']);

        $provider = PaymentProvider::from((string) $request->input('provider'));
        $all = $config->exists ? $this->safeAll($config) : [];
        $saved = (array) ($all[$provider->value] ?? []);

        $rules = [];
        $names = [];
        foreach ($provider->fields() as $field) {
            $name = "credentials.{$provider->value}.{$field['key']}";
            $hasSaved = trim((string) ($saved[$field['key']] ?? '')) !== '';
            $required = $field['required'] && ! (PaymentProvider::isSecret($field) && $hasSaved);
            $rules[$name] = [$required ? 'required' : 'nullable', 'string', $field['type'] === 'textarea' ? 'max:10000' : 'max:500'];
            $names[$name] = $field['label'];
        }
        $request->validate($rules, [], $names);

        $input = (array) $request->input("credentials.{$provider->value}", []);
        foreach ($provider->fields() as $field) {
            $value = trim((string) ($input[$field['key']] ?? ''));
            if (PaymentProvider::isSecret($field)) {
                if ($value !== '') {
                    $saved[$field['key']] = $value; // blank = keep current
                }
            } else {
                $saved[$field['key']] = $value;
            }
        }
        $all[$provider->value] = $saved;

        $config->fill([
            'provider' => $provider->value,
            'environment' => (string) $request->input('environment'),
            'credentials' => PaymentGatewayConfig::vault()->encrypt($all),
            'updated_by' => $request->user()->id,
        ])->save();
    }

    /**
     * What the form shows: chosen provider/environment and, per provider, the plain
     * values and secret hints (secrets themselves are never sent to the browser).
     *
     * @return array{provider: ?string, environment: string, values: array<string, array<string, string>>, hints: array<string, array<string, string>>, error: ?string}
     */
    private function formData(?PaymentGatewayConfig $config): array
    {
        $values = [];
        $hints = [];
        $error = null;
        try {
            $all = $config ? $config->allCredentials() : [];
        } catch (RuntimeException $e) {
            $all = [];
            $error = $e->getMessage();
        }
        foreach (PaymentProvider::cases() as $provider) {
            foreach ($provider->fields() as $field) {
                $v = (string) ($all[$provider->value][$field['key']] ?? '');
                if (PaymentProvider::isSecret($field)) {
                    $hints[$provider->value][$field['key']] = CredentialVault::hint($v);
                } else {
                    $values[$provider->value][$field['key']] = $v;
                }
            }
        }

        return [
            'provider' => old('provider', $config?->provider),
            'environment' => old('environment', $config?->environment ?? PaymentGatewayConfig::ENV_SANDBOX),
            'values' => $values,
            'hints' => $hints,
            'error' => $error,
        ];
    }

    /** @return array<string, mixed> */
    private function safeAll(PaymentGatewayConfig $config): array
    {
        try {
            return $config->allCredentials();
        } catch (RuntimeException) {
            return [];
        }
    }

    private function safeComplete(?PaymentGatewayConfig $config): bool
    {
        try {
            return $config?->isComplete() ?? false;
        } catch (RuntimeException) {
            return false;
        }
    }
}
