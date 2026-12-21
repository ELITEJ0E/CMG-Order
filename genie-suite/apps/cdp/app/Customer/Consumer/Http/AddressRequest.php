<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Members\AddressLabel;
use App\Customer\Members\MalaysianState;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A delivery address the Member gives in the app (HITL 11): in Malaysia, every field but `line2` required, as a whole
 * address both when added and when changed.
 */
final class AddressRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'label' => ['required', Rule::enum(AddressLabel::class)],
            /** @example 12, Jalan Melati 3/4 */
            'line1' => ['required', 'string', 'max:120'],
            /** @example Taman Sri Indah */
            'line2' => ['nullable', 'string', 'max:120'],
            /**
             * Malaysia's five-digit postcode.
             *
             * @example 47301
             */
            'postcode' => ['required', 'string', 'regex:/^\d{5}$/'],
            /** @example Petaling Jaya */
            'city' => ['required', 'string', 'max:60'],
            'state' => ['required', Rule::enum(MalaysianState::class)],
            /** Make it their primary address: the one their City and State come from. Their first address is their primary whatever is sent. */
            'primary' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Trimmed, so an address of spaces is refused as empty.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(collect(['line1', 'line2', 'postcode', 'city'])
            ->filter(fn (string $field): bool => is_string($this->input($field)))
            ->mapWithKeys(fn (string $field): array => [$field => trim((string) $this->input($field))])
            ->all());
    }
}
