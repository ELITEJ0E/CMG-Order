<?php

namespace App\Http\Admin;

use App\Einvoice\TaxInvoices;
use App\Http\Api\ApiProblem;
use App\Http\Api\RespondsWithProblem;
use App\Models\Supplier;
use App\Tenancy\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * The legal entities the Tenant's outlets sell as (B14a): each tax invoice's supplier, with its LHDN data. An outlet
 * offers full tax invoices once it points at a supplier (`PATCH outlets/{outlet}` `supplier_id`) with `einvoicing` on.
 */
final class SupplierController
{
    /**
     * The Tenant's suppliers.
     *
     * By name.
     */
    public function index(): AnonymousResourceCollection
    {
        return SupplierResource::collection(Supplier::query()->orderBy('name')->orderBy('id')->get());
    }

    /**
     * Create a supplier.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            /**
             * Its registered name.
             *
             * @example Hungry House Sdn. Bhd.
             */
            'name' => ['required', 'string', 'max:300'],
            /**
             * Its LHDN TIN, unique in the Tenant.
             *
             * @example C21638015020
             */
            'tin' => [...EinvoiceRules::tin(), $this->uniqueTin()],
            'id_type' => EinvoiceRules::idType(),
            /**
             * The number of the `id_type`: for a company its registration number (BRN).
             *
             * @example 201901234567
             */
            'id_value' => ['required', 'string', 'max:30'],
            'sst_no' => ['sometimes', 'nullable', 'string', 'max:35'],
            'tourism_tax_no' => ['sometimes', 'nullable', 'string', 'max:35'],
            /**
             * Its MSIC code: five digits.
             *
             * @example 56101
             */
            'msic_code' => ['required', 'string', 'regex:/^[0-9]{5}$/D'],
            /** @example Restaurants */
            'business_activity' => ['required', 'string', 'max:300'],
            ...EinvoiceRules::address('address'),
            /** @example +60312345678 */
            'phone' => EinvoiceRules::phone(),
            'email' => EinvoiceRules::email(),
            /**
             * Whether its outlets offer full tax invoices. False when left out.
             */
            'einvoicing' => ['sometimes', 'boolean'],
            /**
             * The first business date (Malaysian) its outlets' sales are e-invoiced: no sale before it goes into a
             * consolidated e-invoice. Today's when `einvoicing` is on and it is left out.
             *
             * @example 2026-12-01
             */
            'einvoicing_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            /** Its own MyInvois client ID, when it does not go through Genie as intermediary. */
            'client_id' => ['sometimes', 'nullable', 'string', 'max:100', 'required_with:client_secret'],
            /** Its own MyInvois client secret: written, never answered. */
            'client_secret' => ['sometimes', 'nullable', 'string', 'max:500', 'required_with:client_id'],
        ]);

        $supplier = Supplier::query()->make($data);
        $this->startEinvoicing($supplier);
        $supplier->save();

        return (new SupplierResource($supplier->refresh()))->response()->setStatusCode(201);
    }

    /**
     * A supplier.
     */
    public function show(Supplier $supplier): SupplierResource
    {
        return new SupplierResource($supplier);
    }

    /**
     * Change a supplier.
     *
     * Only the fields sent change; an `address` is sent whole. Its tax invoices already issued keep the data they were
     * issued with.
     */
    public function update(Request $request, Supplier $supplier): SupplierResource
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:300'],
            'tin' => [...EinvoiceRules::tin(false), $this->uniqueTin()->ignore($supplier)],
            'id_type' => EinvoiceRules::idType(false),
            'id_value' => ['sometimes', 'string', 'max:30'],
            'sst_no' => ['sometimes', 'nullable', 'string', 'max:35'],
            'tourism_tax_no' => ['sometimes', 'nullable', 'string', 'max:35'],
            'msic_code' => ['sometimes', 'string', 'regex:/^[0-9]{5}$/D'],
            'business_activity' => ['sometimes', 'string', 'max:300'],
            ...EinvoiceRules::address('address', false),
            'phone' => EinvoiceRules::phone(false),
            'email' => EinvoiceRules::email(false),
            'einvoicing' => ['sometimes', 'boolean'],
            /** Today's (Malaysian) when `einvoicing` is turned on with none set. */
            'einvoicing_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'client_id' => ['sometimes', 'nullable', 'string', 'max:100'],
            /** Its own MyInvois client secret: written, never answered. Null clears it. */
            'client_secret' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $supplier->fill($data);
        $this->startEinvoicing($supplier);
        $supplier->save();

        return new SupplierResource($supplier);
    }

    /**
     * Delete a supplier.
     *
     * Only one no outlet sells as and with no tax invoice: one in use is kept (`supplier_in_use`); turn its
     * `einvoicing` off instead.
     */
    #[RespondsWithProblem(409, 'supplier_in_use', 'An outlet sells as the supplier, or it has tax invoices.')]
    public function destroy(Supplier $supplier): Response
    {
        if ($supplier->outlets()->exists() || $supplier->taxInvoices()->exists()) {
            throw new ApiProblem(409, 'supplier_in_use', 'An outlet sells as this supplier, or it has tax invoices: turn its e-invoicing off instead.');
        }

        $supplier->delete();

        return response()->noContent();
    }

    /** A supplier e-invoicing has a date it started from: today's in Malaysia unless the Back Office gave one. */
    private function startEinvoicing(Supplier $supplier): void
    {
        if ($supplier->einvoicing && $supplier->einvoicing_from === null) {
            $supplier->einvoicing_from = now(TaxInvoices::YEAR_ZONE)->toDateString();
        }
    }

    private function uniqueTin(): Unique
    {
        return Rule::unique('suppliers', 'tin')->where('tenant_id', app(CurrentTenant::class)->id());
    }
}
