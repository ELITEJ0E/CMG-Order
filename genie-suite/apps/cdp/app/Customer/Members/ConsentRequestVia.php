<?php

namespace App\Customer\Members;

/**
 * How a Member's request to stop marketing reached staff, for Do Not Direct Market (HITL 10a).
 */
enum ConsentRequestVia: string
{
    case OutletCall = 'outlet_call';
    case HqCrm = 'hq_crm';
}
