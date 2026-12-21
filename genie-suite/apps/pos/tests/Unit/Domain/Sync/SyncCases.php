<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Sync;

use App\Domain\BusinessDay\BusinessDayDocument;
use App\Domain\BusinessDay\BusinessDayReducer;
use App\Domain\BusinessDay\Commands\BusinessDayOpened;
use App\Domain\Clock\ClockDocument;
use App\Domain\Clock\ClockReducer;
use App\Domain\Clock\Commands\ClockCommand;
use App\Domain\Drawer\Commands\DrawerCommand;
use App\Domain\Drawer\DrawerDocument;
use App\Domain\Drawer\DrawerReducer;
use App\Domain\Order\Commands\OrderCommand;
use App\Domain\Order\Commands\OrderRefunded;
use App\Domain\Order\Commands\OrdersMerged;
use App\Domain\Order\Commands\PaymentRefunded;
use App\Domain\Order\Commands\PaymentTaken;
use App\Domain\Order\Order;
use App\Domain\Order\OrderDocument;
use App\Domain\Order\OrderReducer;
use App\Domain\Sync\CommandEnvelope;
use App\Domain\Sync\CommandTypes;
use App\Domain\Training\Commands\TrainingCommand;
use App\Domain\Training\TrainingDocument;
use App\Domain\Training\TrainingReducer;
use LogicException;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;

/**
 * Reads the shared sync cases in resources/contracts/sync/cases (the same files the Android app runs its copy of the
 * reducers against) and runs them: each command of a case in turn, through the envelope, its command type and the
 * reducer of the file's `record` (an order when it names none), as the server and a device apply them.
 */
final class SyncCases
{
    public const string DIRECTORY = __DIR__.'/../../../../resources/contracts/sync';

    /** Every file of resources/contracts/sync/cases, which the README lists. */
    public const array FILES = ['open', 'lines', 'status', 'flags', 'envelope', 'discounts', 'payments', 'complete', 'refunds', 'tables', 'rounds', 'merge', 'split', 'kitchen', 'day', 'drawer', 'clock', 'members', 'training', 'training-mode', 'tax-invoices', 'tender-options'];

    /** Each record a case file may hold, with its document's schema: an order_merge's is a pair of orders. */
    public const array SCHEMAS = [
        'order' => 'order.schema.json',
        'order_merge' => 'order.schema.json',
        'business_day' => 'business-day.schema.json',
        'drawer_session' => 'drawer-session.schema.json',
        'clock_entry' => 'clock-entry.schema.json',
        'training_session' => 'training-session.schema.json',
        'tax_invoice' => 'tax-invoice.schema.json',
    ];

    private const string SCHEMA_ID = 'https://pos.genie.test/contracts/sync/';

    /** @return array<string, array{0: array<string, mixed>}> a Pest dataset, one case per name */
    public static function of(string $file): array
    {
        $fixture = self::read($file);

        return array_combine(
            array_column($fixture['cases'], 'name'),
            array_map(fn (array $case) => [[
                ...$case,
                'record' => $fixture['record'] ?? 'order',
                'context' => [...$fixture['context'], ...($case['context'] ?? [])],
            ]], $fixture['cases']),
        );
    }

    /** @return array{description: string, record?: string, context: array<string, mixed>, cases: list<array<string, mixed>>} */
    public static function read(string $file): array
    {
        return json_decode(file_get_contents(self::DIRECTORY."/cases/{$file}.json"), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Applies every command of the case (as `of()` gives it) to its starting state; the record's document after the
     * last. In a drawer file, a PaymentTaken is the cash the order filed to the drawer (DrawerReducer::cashTaken), and
     * an OrderRefunded or PaymentRefunded the cash a refund took out of it (DrawerReducer::cashRefunded). An order_merge
     * case's state and document are `{into, from}`, the target and the source of its OrdersMerged (OrderReducer::merge).
     *
     * @param  array<string, mixed>  $case
     * @return array<string, mixed>|null
     */
    public static function run(array $case): ?array
    {
        $context = new CaseContext($case['context']);
        [$fromArray, $toArray] = self::documents($case['record']);
        $record = $case['state'] === null ? null : $fromArray($case['state']);

        foreach ($case['commands'] as $command) {
            $envelope = CommandEnvelope::fromArray($command);
            $parsed = CommandTypes::parse($envelope);
            $record = match (true) {
                $parsed instanceof OrdersMerged && $case['record'] === 'order_merge' => array_combine(['into', 'from'], (new OrderReducer)->merge($record['into'], $record['from'], $envelope, $parsed, $context)),
                $parsed instanceof OrderCommand && $case['record'] === 'order' => (new OrderReducer)->apply($record, $envelope, $parsed, $context),
                $parsed instanceof PaymentTaken && $case['record'] === 'drawer_session' && $record !== null => (new DrawerReducer)->cashTaken($record, $envelope, $parsed),
                ($parsed instanceof OrderRefunded || $parsed instanceof PaymentRefunded) && $case['record'] === 'drawer_session' && $record !== null => (new DrawerReducer)->cashRefunded($record, $envelope, $parsed),
                $parsed instanceof BusinessDayOpened => (new BusinessDayReducer)->open($record, $envelope, $parsed, $context),
                $parsed instanceof DrawerCommand => (new DrawerReducer)->apply($record, $envelope, $parsed, $context),
                $parsed instanceof ClockCommand => (new ClockReducer)->apply($record, $envelope, $parsed, $context),
                $parsed instanceof TrainingCommand => (new TrainingReducer)->apply($record, $envelope, $parsed, $context),
                default => throw new LogicException("A {$parsed::type()} has no place in a {$case['record']} case."),
            };
        }

        return $record === null ? null : $toArray($record);
    }

    /**
     * A record's document as the code reads it back and writes it: the round trip a case's expected document makes.
     *
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>
     */
    public static function roundTrip(string $record, array $document): array
    {
        [$fromArray, $toArray] = self::documents($record);

        return $toArray($fromArray($document));
    }

    /** @return array{0: callable(array<string, mixed>): mixed, 1: callable(mixed): array<string, mixed>} */
    private static function documents(string $record): array
    {
        return match ($record) {
            'order_merge' => [
                fn (array $pair) => array_map(fn (?array $order) => $order === null ? null : OrderDocument::fromArray($order), $pair),
                fn (array $pair) => array_map(fn (?Order $order) => $order === null ? null : OrderDocument::toArray($order), $pair),
            ],
            'order' => [OrderDocument::fromArray(...), OrderDocument::toArray(...)],
            'business_day' => [BusinessDayDocument::fromArray(...), BusinessDayDocument::toArray(...)],
            'drawer_session' => [DrawerDocument::fromArray(...), DrawerDocument::toArray(...)],
            'clock_entry' => [ClockDocument::fromArray(...), ClockDocument::toArray(...)],
            'training_session' => [TrainingDocument::fromArray(...), TrainingDocument::toArray(...)],
        };
    }

    /** The document with every object's keys sorted, to compare two documents whatever the order of their keys. */
    public static function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $value = array_map(self::canonical(...), $value);
        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }

    /**
     * What is wrong with `$value` as the schema at `$path` (under resources/contracts/sync) says; empty when it matches.
     *
     * @return list<string>
     */
    public static function schemaErrors(mixed $value, string $path): array
    {
        $validator = new Validator(max_errors: 10, stop_at_first_error: false);
        $validator->resolver()->registerPrefix(self::SCHEMA_ID, self::DIRECTORY.'/');

        $result = $validator->validate(json_decode(json_encode($value, JSON_THROW_ON_ERROR)), self::SCHEMA_ID.$path);
        if ($result->isValid()) {
            return [];
        }

        $errors = [];
        foreach ((new ErrorFormatter)->format($result->error()) as $pointer => $messages) {
            foreach ($messages as $message) {
                $errors[] = ($pointer === '' ? '/' : $pointer).": {$message}";
            }
        }

        return $errors;
    }
}
