<?php

namespace App\Customer\Pos\Http;

use App\Customer\Api\JsonSchemaType;
use App\Customer\Pos\PosEventSchemas;
use App\Customer\Pos\Producer;
use Dedoc\Scramble\Support\Generator\Example;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\RequestBodyObject;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\ArrayType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;

/**
 * Shows each event `POST /events` takes in the API's docs: its envelope, with the `data` of its type and version, from
 * the JSON Schemas intake checks against (slice 5, D5), so the docs and the contract cannot drift. One schema per
 * event, named by its type, with `producer` fixed to the API's own.
 *
 * The request body also has complete example batches, valid for the API's producer, so Try it starts from a body
 * that is accepted and processed. The docs page blanks the IDs and times that must be new on each send
 * and fills them as the request goes out (`resources/views/api-docs.blade.php`); the exported spec keeps them.
 */
final class DocumentPosEvents
{
    public function __construct(private readonly Producer $producer) {}

    public function __invoke(OpenApi $openApi): void
    {
        $schemas = new PosEventSchemas;
        $envelope = $schemas->document('envelope.schema.json');
        $events = [];

        foreach (PosEventSchemas::SUPPORTED as $type => $versions) {
            foreach ($versions as $version) {
                $data = self::inline($schemas->document("{$type}.v{$version}.schema.json"));
                $name = count($versions) > 1 ? "{$type}V{$version}" : $type;

                $events[$type] = $openApi->components->addSchema($name, Schema::fromType(new JsonSchemaType([
                    'description' => "A `{$type}` event, version {$version}: the envelope (contract §4.1), with its `data`.",
                    'type' => 'object',
                    'required' => $envelope['required'],
                    'properties' => [
                        ...$envelope['properties'],
                        'event_type' => ['const' => $type],
                        'event_version' => ['const' => $version],
                        'producer' => ['const' => $this->producer->value],
                        'data' => $data,
                    ],
                ])));
            }
        }

        $request = $openApi->components->getSchema(AcceptPosEventsRequest::class)->type;
        assert($request instanceof ObjectType);
        $batch = $request->getProperty('events');
        assert($batch instanceof ArrayType);
        $batch->setItems(new JsonSchemaType([
            'oneOf' => array_map(fn ($reference): array => $reference->toArray(), array_values($events)),
            'discriminator' => [
                'propertyName' => 'event_type',
                'mapping' => array_map(fn ($reference): string => $reference->toArray()['$ref'], $events),
            ],
        ]));

        $this->addExamples($openApi);
    }

    /**
     * Try it's example batches, as the API's producer reports them: orders completed (paid by e-wallet and cash, and
     * with a discount voucher), then one voided and one refunded in part. Every order is a Guest's (`member: null`), so
     * it is processed without an existing Member, and lists no reservations, as an unknown one fails the event; the
     * first is the POS contract's §4.2 example otherwise. So there is no cash voucher example: its payment names the
     * reservation that held it, which only a signed-in Member's hold makes (ADR-041).
     *
     * The bills follow one menu and one rule: a 10% service charge, then 6% SST on the subtotal after discounts plus
     * the service charge, each rounded to the sen. So `collected` is `gross` less the discounts plus both, and the
     * payments add up to it.
     *
     * @return array<string, array{summary: string, description: string|null, events: list<array<string, mixed>>}>
     */
    public function examples(): array
    {
        $miniProgram = $this->producer === Producer::MiniProgram;
        $orderId = fn (string $pos, string $uuid): string => $miniProgram ? $uuid : $pos;
        $order = $orderId('ORD-20261020-0042', '7f3a9c2e-5b1d-4e8f-9a6c-2d4b8e1f3c70');

        $event = fn (string $type, string $eventId, string $occurredAt, array $data): array => [
            'event_id' => $eventId,
            'event_type' => $type,
            'event_version' => 1,
            'tenant_id' => '3',
            'occurred_at' => $occurredAt,
            'producer' => $this->producer->value,
            'data' => $data,
        ];
        $completed = fn (string $eventId, string $posOrderId, array $lines, array $totals, array $payments): array => $event('OrderCompleted', $eventId, '2026-10-20T04:16:02Z', [
            'pos_order_id' => $posOrderId,
            'order_version' => 3,
            'outlet_id' => 'OUT-12',
            'business_date' => '2026-10-20',
            'completed_at' => '2026-10-20T04:16:00Z',
            'captured_offline' => false,
            'channel' => $miniProgram ? 'mini_program' : 'pos',
            'order_type' => $miniProgram ? 'takeaway' : 'dine_in',
            'member' => null,
            'lines' => $lines,
            'totals' => [...$totals, 'currency' => 'MYR'],
            'payments' => $payments,
        ]);
        // The menu: Nasi Lemak (RM15.90) and Teh Tarik (RM4.50).
        $line = fn (string $lineId, string $item, int $qty, int $voucherDiscount = 0): array => [
            'line_id' => $lineId,
            'item_id' => $item,
            'category_id' => $item === 'ITM-88' ? 'CAT-3' : 'CAT-7',
            'combo_id' => null,
            'qty' => $qty,
            'unit_price' => $item === 'ITM-88' ? 1590 : 450,
            'promotion_discount' => 0,
            'voucher_discount' => $voucherDiscount,
            'net' => $qty * ($item === 'ITM-88' ? 1590 : 450) - $voucherDiscount,
        ];
        $totals = fn (int $gross, int $voucherDiscount, int $serviceCharge, int $tax, int $collected): array => [
            'gross' => $gross, 'promotion_discount' => 0, 'voucher_discount' => $voucherDiscount,
            'service_charge' => $serviceCharge, 'tax' => $tax, 'collected' => $collected,
        ];

        return [
            'OrderCompleted' => [
                'summary' => 'An order completed, paid by e-wallet and cash',
                'description' => 'The POS contract\'s §4.2 example, as a Guest order: give `"member": {"member_id": …}` for one of the Tenant\'s Members.',
                'events' => [$completed('0b5c8e2a-4f7d-4c1e-9a3b-6d2f1e8c7a90', $order,
                    [$line('1', 'ITM-88', 2, voucherDiscount: 500)],
                    $totals(gross: 3180, voucherDiscount: 500, serviceCharge: 268, tax: 0, collected: 2948),
                    [['method' => 'ewallet', 'provider' => 'TNG eWallet', 'amount' => 2000], ['method' => 'cash', 'provider' => null, 'amount' => 948]],
                )],
            ],
            'DiscountVoucher' => [
                'summary' => 'An order with a discount voucher (before tax)',
                'description' => 'RM5 off a line, before tax: the service charge and SST are on the discounted RM31.30, so the bill is RM36.50. The discount is in the line\'s and the totals\' `voucher_discount`, and `collected` is after it. A CDP Voucher held in the mobile app would also list its `reservation_id` in `reservations`.',
                'events' => [$completed('4b7d2e9f-8a1c-4f3e-b6d5-2c9a7e1f4b08', $order,
                    [$line('1', 'ITM-88', 2, voucherDiscount: 500), $line('2', 'ITM-21', 1)],
                    $totals(gross: 3630, voucherDiscount: 500, serviceCharge: 313, tax: 207, collected: 3650),
                    [['method' => 'ewallet', 'provider' => 'TNG eWallet', 'amount' => 3650]],
                )],
            ],
            'OrderVoided' => [
                'summary' => 'An order voided',
                'description' => null,
                'events' => [$event('OrderVoided', '3d8f1b6e-2a4c-4e9d-b7f0-5c1a9e3d2b84', '2026-10-20T05:02:11Z', [
                    'pos_order_id' => $order,
                    'order_version' => 4,
                ])],
            ],
            'OrderRefunded' => [
                'summary' => 'An order refunded in part',
                'description' => 'One of the first example\'s two items, with its share of the service charge.',
                'events' => [$event('OrderRefunded', '6a2e4c8f-1d3b-4f7a-9e5c-8b0d2f4a6c13', '2026-10-20T05:02:11Z', [
                    'pos_order_id' => $order,
                    'order_version' => 4,
                    'lines' => [['line_id' => '1', 'qty' => 1, 'amount' => 1474]],
                    'refund_total' => 1474,
                ])],
            ],
        ];
    }

    private function addExamples(OpenApi $openApi): void
    {
        $operation = collect($openApi->paths)->firstWhere('path', 'events')?->operations['post'] ?? null;
        $body = $operation?->requestBodyObject;
        assert($body instanceof RequestBodyObject);

        $examples = array_map(
            fn (array $example): Example => new Example(value: ['events' => $example['events']], summary: $example['summary'], description: $example['description']),
            $this->examples(),
        );

        $body->addContent('application/json', $body->getContent('application/json')->setExamples($examples));
    }

    /**
     * The schema with its `$defs` written in where they are used, as a component cannot keep its own.
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private static function inline(array $schema): array
    {
        $defs = $schema['$defs'] ?? [];
        unset($schema['$schema'], $schema['$defs']);

        $resolve = function (mixed $node) use (&$resolve, $defs): mixed {
            if (! is_array($node)) {
                return $node;
            }

            if (isset($node['$ref']) && str_starts_with($node['$ref'], '#/$defs/')) {
                $ref = $node['$ref'];
                unset($node['$ref']);

                // What the reference adds, a description say, is kept over the definition's own.
                return [...$resolve($defs[substr($ref, strlen('#/$defs/'))]), ...$resolve($node)];
            }

            return array_map($resolve, $node);
        };

        return $resolve($schema);
    }
}
