<?php

namespace App\Customer\Otp;

/**
 * What a one-time code authorises: one action each (ADR-030). Since ADR-031 a code signs in, proves the phone of a
 * customer staff add (HITL 61), or proves the new number staff put on a Member (CDP v1.1 gaps W6): spending points
 * needs none.
 */
enum OtpPurpose: string
{
    /** Signing in with the phone, which signs up a phone that is no Member's yet. */
    case SignIn = 'sign_in';

    /**
     * Staff adding the phone as a Member in the CDP (HITL 61): the customer reads the code out to them. Never signs in,
     * and a sign-in code never adds a Member.
     */
    case AddMember = 'add_member';

    /**
     * Staff replacing a Member's mobile number (CDP v1.1 `member.html`, Replace Mobile Number): the code goes to the new
     * number and the Member reads it out to them. It changes that Member's number only, and never signs in.
     */
    case ReplacePhone = 'replace_phone';
}
