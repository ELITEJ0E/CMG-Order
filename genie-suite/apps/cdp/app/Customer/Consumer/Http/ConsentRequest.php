<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Members\Channel;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The Member's consent on some or all channels (K3, M5): `true` to receive marketing on it, `false` not to.
 */
final class ConsentRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'sms' => ['sometimes', 'boolean'],
            'email' => ['sometimes', 'boolean'],
            'whatsapp' => ['sometimes', 'boolean'],
            /** Push notifications on the phones where the Member uses the app (slice 9c). */
            'push' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, bool> by Channel value, the channels sent only
     */
    public function consent(): array
    {
        return collect(Channel::cases())
            ->filter(fn (Channel $channel): bool => $this->has($channel->value))
            ->mapWithKeys(fn (Channel $channel): array => [$channel->value => $this->boolean($channel->value)])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function after(): array
    {
        return [function ($validator): void {
            if ($this->consent() === []) {
                $validator->errors()->add('sms', 'Send at least one of sms, email, whatsapp or push.');
            }
        }];
    }
}
