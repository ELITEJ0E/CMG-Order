<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Push\ApnsEnvironment;
use App\Customer\Push\DevicePlatform;
use App\Customer\Push\DeviceProvider;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The push token of the phone the Member is signed in on (slice 9c, D7, D21): an Android phone's is always FCM's; an
 * iPhone's is FCM's or APNs's, and an APNs token names the environment it is for.
 */
final class RegisterDeviceRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'platform' => ['required', Rule::enum(DevicePlatform::class)],
            /** Which provider issued the token. Android is always `fcm`. */
            'provider' => ['required', Rule::enum(DeviceProvider::class)],
            /** The token, as the provider gave it to the app. */
            'token' => ['required', 'string', 'max:4096'],
            /** APNs only, and then required: `sandbox` for a development build's token, which only Apple's sandbox accepts. */
            'environment' => ['nullable', Rule::enum(ApnsEnvironment::class)],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->platform() === DevicePlatform::Android && $this->provider() !== DeviceProvider::Fcm) {
                $validator->errors()->add('provider', 'An Android phone\'s token is always fcm.');
            } elseif ($this->provider() === DeviceProvider::Apns && $this->environment() === null) {
                $validator->errors()->add('environment', 'An APNs token needs its environment: production or sandbox.');
            } elseif ($this->provider() !== DeviceProvider::Apns && $this->environment() !== null) {
                $validator->errors()->add('environment', 'Only an APNs token has an environment.');
            }
        }];
    }

    public function platform(): DevicePlatform
    {
        /** @var DevicePlatform */
        return $this->enum('platform', DevicePlatform::class);
    }

    public function provider(): DeviceProvider
    {
        /** @var DeviceProvider */
        return $this->enum('provider', DeviceProvider::class);
    }

    public function environment(): ?ApnsEnvironment
    {
        return $this->enum('environment', ApnsEnvironment::class);
    }
}
