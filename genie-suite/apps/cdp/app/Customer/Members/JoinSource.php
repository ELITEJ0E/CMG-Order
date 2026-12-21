<?php

namespace App\Customer\Members;

/**
 * How a Member came to be in the CDP.
 */
enum JoinSource: string
{
    /** At a Genie POS terminal, online or captured offline on an order. */
    case Pos = 'pos';

    /** In the mini program (slice 13a). */
    case MiniProgram = 'mini_program';

    /** In the mobile app (slice 13c, R2). */
    case App = 'app';

    /** Brought in from the system the Tenant used before, by Import Members (HITL 60): they joined there, not here. */
    case Import = 'import';

    /** Added by staff in the CDP, All Members ▸ Add Member, after an SMS code (HITL 61): at no outlet. */
    case Staff = 'staff';
}
