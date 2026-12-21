<?php

namespace App\Http\Requests;

use App\Models\DailyBrief;
use App\Services\AiEngine\BriefAttachment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class AskBeelyMessageRequest extends FormRequest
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
            'message' => ['required', 'string', 'max:2000'],
            // Today's Brief, or one of its items, quoted above the question.
            'attachment' => ['nullable', 'array:brief_id,item_id'],
            'attachment.brief_id' => ['required_with:attachment', 'integer'],
            'attachment.item_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * The attached brief or item, found among the Tenant's own briefs, so the
     * engine is only ever sent what the brief says.
     *
     * @throws ValidationException
     */
    public function attachment(?int $tenantId): ?BriefAttachment
    {
        $attachment = $this->validated('attachment');

        if (! is_array($attachment)) {
            return null;
        }

        $brief = $tenantId === null ? null : DailyBrief::query()
            ->where('tenant_id', $tenantId)
            ->with(['items', 'apiCall'])
            ->find($attachment['brief_id']);

        if ($brief === null) {
            throw ValidationException::withMessages(['attachment' => __('That brief is no longer available.')]);
        }

        if (! isset($attachment['item_id'])) {
            return $brief->toAttachment();
        }

        $item = $brief->items->firstWhere('id', $attachment['item_id']);

        if ($item === null) {
            throw ValidationException::withMessages(['attachment' => __('That brief is no longer available.')]);
        }

        return $item->setRelation('dailyBrief', $brief)->toAttachment();
    }
}
