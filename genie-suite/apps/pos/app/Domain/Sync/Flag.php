<?php

declare(strict_types=1);

namespace App\Domain\Sync;

/**
 * One flag on a record (an order, a business day, a drawer session, a clock entry): its code, what it is about
 * (`detail`, by code: resources/contracts/sync/README.md) and the command it came from.
 */
final readonly class Flag
{
    /** @param  array<string, mixed>  $detail */
    public function __construct(public FlagCode $code, public array $detail, public string $commandId) {}

    /**
     * @param  list<self>  $flags
     * @return list<array{code: string, detail: array<string, mixed>, command_id: string}>
     */
    public static function listToArray(array $flags): array
    {
        return array_map(fn (self $flag) => ['code' => $flag->code->value, 'detail' => $flag->detail, 'command_id' => $flag->commandId], $flags);
    }

    /**
     * @param  list<array{code: string, detail: array<string, mixed>, command_id: string}>  $flags
     * @return list<self>
     */
    public static function listFromArray(array $flags): array
    {
        return array_map(fn (array $flag) => new self(FlagCode::from($flag['code']), $flag['detail'], $flag['command_id']), $flags);
    }
}
