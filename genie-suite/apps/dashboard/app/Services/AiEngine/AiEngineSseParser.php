<?php

namespace App\Services\AiEngine;

/**
 * Incremental SSE frame parser for AI Engine Chat streams.
 *
 * @phpstan-type ParsedEvent array{event: string, data: string}
 */
class AiEngineSseParser
{
    private string $buffer = '';

    private ?string $currentEvent = null;

    private string $currentData = '';

    /**
     * @return list<ParsedEvent>
     */
    public function feed(string $chunk): array
    {
        $this->buffer .= $chunk;

        $events = [];

        while (($position = strpos($this->buffer, "\n")) !== false) {
            $line = rtrim(substr($this->buffer, 0, $position), "\r");
            $this->buffer = substr($this->buffer, $position + 1);

            if ($line === '') {
                if ($this->currentEvent !== null || $this->currentData !== '') {
                    $events[] = [
                        'event' => $this->currentEvent ?? 'message',
                        'data' => $this->currentData,
                    ];
                }

                $this->currentEvent = null;
                $this->currentData = '';

                continue;
            }

            if (str_starts_with($line, ':')) {
                continue;
            }

            if (str_starts_with($line, 'event:')) {
                $this->currentEvent = trim(substr($line, 6));

                continue;
            }

            if (str_starts_with($line, 'data:')) {
                $dataLine = substr($line, 5);

                if (str_starts_with($dataLine, ' ')) {
                    $dataLine = substr($dataLine, 1);
                }

                $this->currentData = $this->currentData === ''
                    ? $dataLine
                    : $this->currentData."\n".$dataLine;
            }
        }

        return $events;
    }

    /**
     * @return list<ParsedEvent>
     */
    public function finish(): array
    {
        if ($this->buffer !== '') {
            return $this->feed("\n\n");
        }

        if ($this->currentEvent !== null || $this->currentData !== '') {
            $event = [
                'event' => $this->currentEvent ?? 'message',
                'data' => $this->currentData,
            ];

            $this->currentEvent = null;
            $this->currentData = '';

            return [$event];
        }

        return [];
    }
}
