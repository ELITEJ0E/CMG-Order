<?php

namespace App\Customer\Members\Imports\Http;

use App\Customer\Members\Imports\ImportKind;
use App\Customer\Members\Imports\MemberImport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * New Import's Step 2 (HITL 60): each field's column, one column per field, and for balances the old system's total.
 */
final class StartImportRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $kind = ImportKind::tryFrom((string) $this->input('kind'));
        /** @var MemberImport $import */
        $import = $this->route('import');
        $columns = count($import->header);

        return [
            'kind' => ['required', Rule::enum(ImportKind::class)],
            'mapping' => ['required', 'array:'.implode(',', $kind?->fields() ?? [])],
            'mapping.*' => ['integer', 'distinct', 'between:0,'.($columns - 1)],
            'expected_points' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
        ];
    }

    public function attributes(): array
    {
        return ['mapping' => __('columns'), 'mapping.*' => __('column'), 'expected_points' => __('total points')];
    }

    public function messages(): array
    {
        return ['mapping.*.distinct' => __('A column can go to one Beely field only.')];
    }

    public function kind(): ImportKind
    {
        return ImportKind::from($this->string('kind')->value());
    }

    /**
     * @return array<string, int>
     */
    public function mapping(): array
    {
        return array_map(intval(...), $this->validated('mapping'));
    }
}
