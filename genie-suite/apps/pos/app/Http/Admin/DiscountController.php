<?php

namespace App\Http\Admin;

use App\Domain\Order\DiscountLevel;
use App\Domain\Order\DiscountSchedule;
use App\Domain\Staff\Permission;
use App\Models\Discount;
use App\Tenancy\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;

final class DiscountController
{
    /**
     * The discounts.
     *
     * Every discount the POS owns, deactivated ones too, in the order the discount sheet lists them.
     */
    public function index(): AnonymousResourceCollection
    {
        return DiscountResource::collection(Discount::query()->orderBy('sort')->orderBy('code')->get());
    }

    /**
     * Create a discount.
     *
     * A percentage (`percent_bp`, with an optional `cap`) or a flat `amount`, never both; off the bill, or off one
     * item of `category_id`.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            /**
             * Unique in the Tenant: capital letters, digits and hyphens.
             *
             * @example SENIOR-10
             */
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9-]*$/D', $this->uniqueCode()],
            /** @example Senior Citizen 10% */
            'name' => ['required', 'string', 'max:100'],
            /**
             * What the cashier checks.
             *
             * @example For guests aged 60+, check ID at counter
             */
            'description' => ['sometimes', 'nullable', 'string', 'max:200'],
            'level' => ['required', Rule::enum(DiscountLevel::class)],
            /**
             * A percentage in basis points (1000 = 10 %).
             *
             * @example 1000
             */
            'percent_bp' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000'],
            /** A flat amount in sen. */
            'amount' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000000'],
            /**
             * The most a percentage takes, in sen.
             *
             * @example 2000
             */
            'cap' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000000'],
            /** An item discount's category, one of the Tenant's. */
            'category_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('categories', 'id')->where('tenant_id', app(CurrentTenant::class)->id())],
            /** What a cashier needs a manager's PIN for to apply it; null for anyone. */
            'requires_permission' => ['sometimes', 'nullable', Rule::enum(Permission::class)],
            /**
             * ISO days of the week it is offered on (1 = Monday); null or every day for every day.
             *
             * @var list<int>|null
             */
            'days' => ['sometimes', 'nullable', 'array', 'min:1', 'max:7'],
            'days.*' => ['integer', 'between:1,7', 'distinct'],
            /** Lower first; 0 when left out. */
            'sort' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
        ]);

        $discount = new Discount($data);
        $this->checkShape($discount);
        $discount->save();

        return (new DiscountResource($discount->refresh()))->response()->setStatusCode(201);
    }

    /**
     * A discount.
     */
    public function show(Discount $discount): DiscountResource
    {
        return new DiscountResource($discount);
    }

    /**
     * Change a discount.
     *
     * Only the fields sent change, and the result must still be one discount: a percentage or an amount, and a
     * category only on an item discount (send the field to clear as null). An order keeps the discount it was given.
     * `active: false` deactivates it as DELETE does.
     */
    public function update(Request $request, Discount $discount): DiscountResource
    {
        $data = $request->validate([
            'code' => ['sometimes', 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9-]*$/D', $this->uniqueCode()->ignore($discount)],
            'name' => ['sometimes', 'string', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:200'],
            'level' => ['sometimes', Rule::enum(DiscountLevel::class)],
            'percent_bp' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000'],
            'amount' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000000'],
            'cap' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000000'],
            'category_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('categories', 'id')->where('tenant_id', app(CurrentTenant::class)->id())],
            'requires_permission' => ['sometimes', 'nullable', Rule::enum(Permission::class)],
            /** @var list<int>|null */
            'days' => ['sometimes', 'nullable', 'array', 'min:1', 'max:7'],
            'days.*' => ['integer', 'between:1,7', 'distinct'],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'active' => ['sometimes', 'boolean'],
        ]);

        $discount->fill($data);
        $this->checkShape($discount);
        $discount->save();

        return new DiscountResource($discount);
    }

    /**
     * Deactivate a discount.
     *
     * It stays on record, but is offered no more from the devices' next sync.
     */
    public function destroy(Discount $discount): DiscountResource
    {
        $discount->fill(['active' => false])->save();

        return new DiscountResource($discount);
    }

    /**
     * Refuse a discount that is not one: a percentage or an amount, a cap on a percentage only, and a category on an
     * item discount only. Days are stored in order, and every day as null.
     *
     * @throws ValidationException
     */
    private function checkShape(Discount $discount): void
    {
        $errors = [];

        if (($discount->percent_bp === null) === ($discount->amount === null)) {
            $errors['percent_bp'] = 'Give a percentage or an amount, not both.';
        }

        if ($discount->cap !== null && $discount->percent_bp === null) {
            $errors['cap'] = 'Only a percentage takes a cap.';
        }

        if ($discount->level === DiscountLevel::Item && $discount->category_id === null) {
            $errors['category_id'] = 'An item discount needs its category.';
        }

        if ($discount->level === DiscountLevel::Bill && $discount->category_id !== null) {
            $errors['category_id'] = 'A bill discount takes no category.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        if ($discount->days !== null) {
            $schedule = new DiscountSchedule(array_map(intval(...), $discount->days));
            $discount->days = $schedule->isEveryDay() ? null : $schedule->days;
        }
    }

    private function uniqueCode(): Unique
    {
        return Rule::unique('discounts', 'code')->where('tenant_id', app(CurrentTenant::class)->id());
    }
}
