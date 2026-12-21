<?php

namespace App\Http\Admin;

use App\Domain\Payment\CatalogTenderOption;
use App\Domain\Payment\Tender;
use App\Models\TenderOption;
use App\Tenancy\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class TenderOptionController
{
    /**
     * The tender options.
     *
     * The card types and e-wallets the till offers as tiles when a card or e-wallet payment is recorded: every one,
     * deactivated ones too, by tender (card, then e-wallet) and then in order; only one tender's with `tender`.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            /** Only this tender's options. */
            'tender' => ['sometimes', Rule::in(self::tenders())],
        ]);

        return TenderOptionResource::collection(TenderOption::query()
            ->when($data['tender'] ?? null, fn ($query, string $tender) => $query->where('tender', $tender))
            ->inTillOrder()
            ->get());
    }

    /**
     * Add a tender option.
     *
     * At the end of its tender's list unless `sort` says where. Its code and tender are fixed once made, since
     * payments store the code: to replace one, deactivate it and add another.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            /**
             * What a payment stores as its `provider`: lowercase snake case, unique in the Tenant across both tenders.
             * Reuse the Back Office's payment channel code where the brand is the same (`tng_ewallet`, `grabpay`,
             * `boost`, `shopeepay`).
             *
             * @example tng_ewallet
             */
            'code' => [
                'required', 'string', 'max:'.CatalogTenderOption::MAX_CODE, 'regex:'.CatalogTenderOption::CODE,
                Rule::unique('tender_options', 'code')->where('tenant_id', app(CurrentTenant::class)->id()),
            ],
            /** `card` for a card type, `ewallet` for an e-wallet. DuitNow QR has no options. */
            'tender' => ['required', Rule::in(self::tenders())],
            /**
             * The tile's label, a brand name: not translated.
             *
             * @example Touch 'n Go eWallet
             */
            'name' => ['required', 'string', 'max:'.CatalogTenderOption::MAX_NAME],
            /** Lower first; after its tender's last when left out. */
            'sort' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
        ]);

        $data['sort'] ??= TenderOption::nextSort(Tender::from($data['tender']));
        $option = TenderOption::query()->create($data);

        return (new TenderOptionResource($option->refresh()))->response()->setStatusCode(201);
    }

    /**
     * Change a tender option.
     *
     * Only the fields sent change: its name, place and whether it is active. Its code and tender are fixed once made
     * (a 422 when sent). A payment keeps the name it was taken with, so a rename changes no receipt. `active: false`
     * deactivates it as DELETE does.
     */
    public function update(Request $request, TenderOption $option): TenderOptionResource
    {
        $fixed = array_values(array_filter(['code', 'tender'], fn (string $field) => $request->exists($field)));
        if ($fixed !== []) {
            throw ValidationException::withMessages(array_fill_keys($fixed, 'is fixed once created: deactivate the option and add another.'));
        }

        $data = $request->validate([
            /** @example Touch 'n Go eWallet */
            'name' => ['sometimes', 'string', 'max:'.CatalogTenderOption::MAX_NAME],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'active' => ['sometimes', 'boolean'],
        ]);

        $option->fill($data)->save();

        return new TenderOptionResource($option);
    }

    /**
     * Deactivate a tender option.
     *
     * The till offers it no more; payments taken with it keep it.
     */
    public function destroy(TenderOption $option): TenderOptionResource
    {
        $option->fill(['active' => false])->save();

        return new TenderOptionResource($option);
    }

    /** @return list<string> */
    private static function tenders(): array
    {
        return array_map(fn (Tender $tender) => $tender->value, Tender::withProviders());
    }
}
