<?php

namespace App\Customer\Members;

/**
 * What SignUpMember did: created the Member, or found one with that phone already.
 */
final readonly class SignUp
{
    public function __construct(public Member $member, public bool $created) {}
}
