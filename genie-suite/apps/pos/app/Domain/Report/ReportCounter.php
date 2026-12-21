<?php

declare(strict_types=1);

namespace App\Domain\Report;

/** A counter as a report names it. */
final readonly class ReportCounter
{
    public function __construct(public string $id, public int $number, public string $name) {}

    /** @return array{id: string, number: int, name: string} */
    public function toArray(): array
    {
        return ['id' => $this->id, 'number' => $this->number, 'name' => $this->name];
    }

    /** @param  array{id: string, number: int, name: string}  $counter */
    public static function fromArray(array $counter): self
    {
        return new self($counter['id'], $counter['number'], $counter['name']);
    }
}
