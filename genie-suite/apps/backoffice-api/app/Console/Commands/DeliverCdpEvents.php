<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Cdp\EventDelivery;
use Illuminate\Console\Command;

/**
 * Sends Genie's CDP the events it has not answered for yet (`cdp_events`): those
 * pending and due again after their backoff. Scheduled every minute
 * (routes/console.php). `--all` also sends the rejected ones again, once
 * whatever made the CDP reject them is fixed. A void or refund waits for its
 * order's OrderCompleted to be sent (counted as waiting).
 */
class DeliverCdpEvents extends Command
{
    protected $signature = 'cdp:deliver {--all : Also send the events the CDP rejected again}';

    protected $description = 'Send Genie\'s CDP the events it has not taken yet';

    public function handle(EventDelivery $delivery): int
    {
        $counts = $delivery->due(rejected: (bool) $this->option('all'));

        if (array_sum($counts) > 0) {
            $this->info(sprintf('%d sent, %d rejected, %d still pending', $counts['sent'], $counts['rejected'], $counts['pending'])
                .($counts['waiting'] > 0 ? sprintf(', %d waiting for their order\'s completion.', $counts['waiting']) : '.'));
        }

        return self::SUCCESS;
    }
}
