<?php

namespace App\Warehouse;

/**
 * What the Campaign marts key one outreach's figures by: a Campaign's, or an Automation's over all its runs.
 */
enum OutreachKey
{
    case Campaign;
    case Automation;

    public function column(): string
    {
        return match ($this) {
            self::Campaign => 'campaign_id',
            self::Automation => 'automation_id',
        };
    }

    /**
     * The column that keys one of its sends: a Campaign's Broadcast, an Automation's run.
     */
    public function send(): string
    {
        return match ($this) {
            self::Campaign => 'broadcast_id',
            self::Automation => 'automation_run_id',
        };
    }
}
