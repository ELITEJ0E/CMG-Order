<?php

namespace App\Customer\Pos;

use Illuminate\Support\Str;

/**
 * Who reports orders to the CDP as POS Events, named in each envelope's `producer`. Each reports only its own orders
 * (ADR-029): Genie POS the till's, through the POS API, and the Mini Program Backend the mini program's, through the
 * consumer API.
 */
enum Producer: string
{
    case GeniePos = 'genie-pos';
    case MiniProgram = 'genie-mini-program';

    /**
     * Whether the order, by its channel, is one this producer reports.
     */
    public function owns(string $channel): bool
    {
        return ($channel === 'mini_program') === ($this === self::MiniProgram);
    }

    /**
     * What this producer may not report in an event its schema allows: Genie POS no mini program order, and the Mini
     * Program Backend only its own, by a UUID, for a Member given by `member_id`.
     *
     * @return array<string, list<string>> by JSON pointer, as the schemas give them
     */
    public function dataErrors(string $type, object $data): array
    {
        $errors = [];

        if ($type === 'OrderCompleted' && ! $this->owns($data->channel)) {
            $errors['/data/channel'] = [$this === self::MiniProgram ? 'Must be mini_program.' : 'Mini program orders are the Mini Program Backend\'s to report.'];
        }

        if ($this === self::MiniProgram) {
            if (! Str::isUuid($data->pos_order_id)) {
                $errors['/data/pos_order_id'] = ['Must be a UUID.'];
            }

            if ($type === 'OrderCompleted' && $data->member !== null && ! isset($data->member->member_id)) {
                $errors['/data/member'] = ['Must be null or give member_id.'];
            }
        }

        return $errors;
    }
}
