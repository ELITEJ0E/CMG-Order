<?php

namespace App\Customer\Members;

/**
 * Where a consent change came from.
 */
enum ConsentSource: string
{
    /** Asked by POS staff at the counter when the customer signed up, and recorded at the terminal. */
    case Pos = 'pos';

    /** Ticked by the customer in the mini program, at sign-up (slice 13a) or later in their account (slice 13c). */
    case MiniProgram = 'mini_program';

    /** Ticked by the customer in the mobile app, at sign-up or later in their account (slice 13c, R2). */
    case App = 'app';

    /** The Member replied STOP to a Broadcast SMS (slice 9, D5). No longer recorded (slice 9b): kept for rows made before. */
    case StopReply = 'stop_reply';

    /** The Member opened the opt-out page, which withdraws marketing on every channel (slice 9b, ADR-033). */
    case OptOutPage = 'opt_out_page';

    /** The Member pressed *Opt in again* on the opt-out page, which undoes its withdrawal (slice 9d, D7). */
    case OptInPage = 'opt_in_page';

    /** Staff anonymised the Member (HITL 10b; PDPA deletion before, slice 14), which withdraws every consent given. */
    case Deletion = 'deletion';

    /**
     * Staff marked the Member Do Not Direct Market at their request (HITL 10a), which withdraws every consent given;
     * recorded with the staff user and how the request came in. The Member can opt in again themselves, or ask staff to
     * Allow Marketing Again, which grants back the channels withdrawn: recorded with the staff user, without a `request_via`.
     */
    case StaffRequest = 'staff_request';

    /**
     * From the consent columns of a file staff imported (HITL 60), dated as the file says it was given, with the import
     * and the file's consent_source as its note. Each channel only from its own column.
     */
    case Import = 'import';

    /**
     * Ticked by staff in Add Member, as the customer said, one box per channel, none ticked by default (HITL 61):
     * recorded with the staff user.
     */
    case Staff = 'staff';
}
