<?php

namespace App\Customer\Push;

/**
 * One phone to push to: its token and what the provider needs to reach it.
 */
final readonly class PushTarget
{
    public function __construct(
        public DeviceProvider $provider,
        public DevicePlatform $platform,
        public string $token,
        public ?ApnsEnvironment $environment = null,
    ) {}

    public static function of(PushDevice $device): self
    {
        return new self($device->provider, $device->platform, $device->token, $device->environment);
    }
}
