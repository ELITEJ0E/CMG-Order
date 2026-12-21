<?php

namespace App\Http\Requests;

use App\Data\Cards\CardDefinitionData;
use App\Data\Cards\CardId;
use App\Models\DashboardLayout;
use App\Services\Cards\CardRegistry;
use App\Support\CdpAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Customise's Done: the board's card ids in order. Refused with a 422 naming
 * the card when one is unknown, twice on the board, outside the plan, or past
 * the 48 cells (card-registry.md, A saved layout).
 */
class SaveDashboardLayoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'cards' => ['present', 'array', 'list'],
            'cards.*' => ['string'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $problem = DashboardLayout::problem($this->input('cards'), $this->registry(), $this->offered());

                if ($problem !== null) {
                    $validator->errors()->add('cards', $problem);
                }
            },
        ];
    }

    /**
     * The board, as cards, once validated.
     *
     * @return list<CardId>
     */
    public function cards(): array
    {
        /** @var list<string> $ids */
        $ids = $this->validated('cards');

        return array_map(fn (string $id) => $this->registry()->find($id) ?? CardId::from($id), $ids);
    }

    private function registry(): CardRegistry
    {
        return app(CardRegistry::class);
    }

    /**
     * @return array<string, CardDefinitionData>
     */
    private function offered(): array
    {
        return $this->registry()->forPlan(CdpAccess::granted($this));
    }
}
