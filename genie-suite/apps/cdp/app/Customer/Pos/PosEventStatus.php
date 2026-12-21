<?php

namespace App\Customer\Pos;

/**
 * Where a stored POS event is: waiting for its job, done, superseded, or failed with a reason.
 */
enum PosEventStatus: string
{
    case Pending = 'pending';
    case Processed = 'processed';
    /** Done, but changed nothing: its order already had this `order_version` or a newer one, kept on the event. */
    case Superseded = 'superseded';
    case Failed = 'failed';
}
