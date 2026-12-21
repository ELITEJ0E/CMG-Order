<?php

namespace App\Campaigns\Http;

use App\Broadcasting\BroadcastText;
use App\Messaging\FillSource;
use App\Messaging\MessageChannel;
use Illuminate\Validation\Rule;

/**
 * A builder plan's offer and message fields as both builders post them (K5, K8b): each field's kind, and the texts
 * trimmed and normalised as they are kept, an empty one as none.
 */
final class PlanMessageRules
{
    /** The texts staff type. */
    public const array TEXTS = ['name', 'sms_body', 'no_app_body', 'push_title', 'push_body'];

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed> the texts, to merge back
     */
    public static function trimmed(array $input): array
    {
        $trimmed = [];

        foreach (self::TEXTS as $field) {
            $value = $input[$field] ?? null;
            $trimmed[$field] = is_string($value) ? (trim($value) === '' ? null : trim(BroadcastText::normalise($value))) : $value;
        }

        return [...$trimmed, 'name' => $trimmed['name'] ?? ''];
    }

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'name' => ['present', 'nullable', 'string', 'max:120'],
            'outlets' => ['nullable', 'array', 'max:200'],
            'outlets.*' => ['string', 'max:60', 'distinct'],
            'voucher_id' => ['nullable', 'integer'],
            'channels' => ['nullable', 'array'],
            'channels.*' => [Rule::enum(MessageChannel::class)],
            'whatsapp_template_id' => ['nullable', 'integer'],
            'fills' => ['nullable', 'array'],
            'fills.*.source' => ['required', Rule::enum(FillSource::class)],
            'fills.*.fallback' => ['nullable', 'string', 'max:60'],
            'fills.*.text' => ['nullable', 'string', 'max:60'],
            'sms_body' => ['nullable', 'string', 'max:500'],
            'sms_own' => ['nullable', 'boolean'],
            'no_app_body' => ['nullable', 'string', 'max:500'],
            'push_title' => ['nullable', 'string', 'max:100'],
            'push_body' => ['nullable', 'string', 'max:300'],
            'push_own' => ['nullable', 'boolean'],
            'step' => ['nullable', 'integer', 'min:0', 'max:9'],
        ];
    }
}
