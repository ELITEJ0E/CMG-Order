<?php

namespace App\Customer\Pos\Http;

use App\Customer\Pos\AcceptPosEvents;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Genie POS delivers a batch of events (contract §4.1). Only the batch is checked here: each event is checked
 * against its JSON Schema by AcceptPosEvents, so one bad event is rejected on its own and the rest are stored.
 */
final class AcceptPosEventsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * From 1 to 100 events, oldest first. Each is an envelope (`events/envelope.schema.json`) whose `data` matches
             * the schema of its type and version.
             *
             * @var list<array<string, mixed>>
             */
            'events' => ['required', 'array', 'list', 'min:1', 'max:'.AcceptPosEvents::MAX_BATCH],
        ];
    }

    /**
     * The events with JSON objects as objects, as the schemas need: decoded to arrays, `{}` and `[]` look alike.
     *
     * @return list<mixed>
     */
    public function events(): array
    {
        return json_decode($this->getContent(), false, 512, JSON_THROW_ON_ERROR)->events;
    }
}
