<?php

namespace App\Customer\Members;

use LogicException;

/**
 * Where a customer signed up: at a Genie POS outlet, asked by a staff member, or in the mini program or the mobile app
 * at an outlet (slice 13a, P5; slice 13c, R2), or added by a CDP staff user at no outlet (HITL 61). The outlet and
 * staff IDs are opaque POS IDs. An order captured offline may not say which staff member it was.
 */
final readonly class SignUpOrigin
{
    /**
     * @param  int|null  $userId  the CDP staff user who added them
     */
    private function __construct(public JoinSource $source, public ?string $outletId, public ?string $staffId, public ?int $userId = null) {}

    public static function pos(string $outletId, ?string $staffId): self
    {
        return new self(JoinSource::Pos, $outletId, $staffId);
    }

    public static function miniProgram(string $outletId): self
    {
        return new self(JoinSource::MiniProgram, $outletId, null);
    }

    public static function app(string $outletId): self
    {
        return new self(JoinSource::App, $outletId, null);
    }

    /**
     * Added by staff in the CDP (HITL 61): no outlet, since staff use the CDP away from a till and guessing one would
     * credit it with a Member it never saw.
     */
    public static function staff(int $userId): self
    {
        return new self(JoinSource::Staff, null, null, $userId);
    }

    public function consentSource(): ConsentSource
    {
        return match ($this->source) {
            JoinSource::Pos => ConsentSource::Pos,
            JoinSource::MiniProgram => ConsentSource::MiniProgram,
            JoinSource::App => ConsentSource::App,
            JoinSource::Staff => ConsentSource::Staff,
            JoinSource::Import => throw new LogicException('An import is not a sign-up.'),
        };
    }
}
