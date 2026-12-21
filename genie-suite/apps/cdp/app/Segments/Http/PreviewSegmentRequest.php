<?php

namespace App\Segments\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The builder's rules as they stand, for the live panel (D10), and the Matching Members list's search, if any.
 */
final class PreviewSegmentRequest extends FormRequest
{
    use TakesRules;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['rules' => ['required', 'array'], 'q' => ['nullable', 'string', 'max:100']];
    }

    /**
     * The search, when it is long enough to look for: two letters, or three digits of a phone.
     */
    public function search(): ?string
    {
        $term = trim((string) $this->input('q'));
        $digits = strlen((string) preg_replace('/\D/', '', $term));

        return mb_strlen($term) >= 2 || $digits >= 3 ? $term : null;
    }
}
