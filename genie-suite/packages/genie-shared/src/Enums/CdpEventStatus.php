<?php

declare(strict_types=1);

namespace Genie\Shared\Enums;

/**
 * Where an event owed to the CDP stands (`cdp_events.status`). The API sends the
 * events (App\Cdp\EventDelivery); the portal shows them on an order's page.
 */
enum CdpEventStatus: string
{
    /** Not yet answered for by the CDP: tried again when due. */
    case Pending = 'pending';

    /** The CDP took it: `accepted`, or `duplicate` of one it took before. */
    case Sent = 'sent';

    /** The CDP refused it (a bug on one side): sent again only by `cdp:deliver --all`. */
    case Rejected = 'rejected';
}
