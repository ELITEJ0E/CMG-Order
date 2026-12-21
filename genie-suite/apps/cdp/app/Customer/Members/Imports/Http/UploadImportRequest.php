<?php

namespace App\Customer\Members\Imports\Http;

use App\Customer\Members\Imports\ImportFile;
use App\Customer\Members\Imports\ImportKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * New Import's Step 1 (HITL 60): what the file holds, and the CSV, up to 20 MB. Replace sends the draft it replaces.
 */
final class UploadImportRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(ImportKind::class)],
            'file' => ['required', 'file', 'extensions:csv,txt', 'max:'.ImportFile::MAX_KILOBYTES],
            'replaces' => ['nullable', 'integer'],
        ];
    }

    public function attributes(): array
    {
        return ['kind' => __('what you are importing'), 'file' => __('file')];
    }
}
