<?php

namespace App\Segments\Http;

use App\Segments\SaveSegment;
use App\Segments\Segment;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A Tenant's own Segment as staff save it: its name (unique among their Segments that are not archived, whatever
 * the case), description and rules, with at least one condition, as the prototype's builder (HITL 24). A new
 * Segment saved from Duplicate names the Segment it copied (`copy_of`), for the Change Log.
 */
final class SaveSegmentRequest extends FormRequest
{
    use TakesRules;

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => is_string($this->input('name')) ? trim($this->input('name')) : $this->input('name'),
            'description' => is_string($this->input('description')) && trim($this->input('description')) !== '' ? trim($this->input('description')) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Segment|null $segment */
        $segment = $this->route('segment');

        return [
            'name' => [
                'required',
                'string',
                'max:100',
                function (string $attribute, mixed $value, Closure $fail) use ($segment): void {
                    if (is_string($value) && SaveSegment::nameTaken($value, $segment?->id)) {
                        $fail(__('You already have a Segment with this name.'));
                    }
                },
            ],
            'description' => ['nullable', 'string', 'max:500'],
            'rules' => ['required', 'array'],
            'copy_of' => ['nullable', 'integer'],
        ];
    }

    protected function allowsNoConditions(): bool
    {
        return false;
    }

    public function segmentName(): string
    {
        return $this->string('name')->value();
    }

    public function segmentDescription(): ?string
    {
        return $this->input('description');
    }

    /**
     * The Segment a new one copies, when Duplicate opened the builder; none when it is gone (another Tenant's, or
     * never was): the copy then saves as a plain new Segment.
     */
    public function copyOf(): ?Segment
    {
        $id = $this->integer('copy_of');

        return $id > 0 ? Segment::query()->find($id) : null;
    }
}
