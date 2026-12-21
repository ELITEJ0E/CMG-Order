<?php

declare(strict_types=1);

namespace Tests\Unit;

use Carbon\CarbonImmutable;
use Genie\Shared\Cdp\PosEvents;
use PHPUnit\Framework\TestCase;

/**
 * The event IDs and follow-up payloads both apps write (Genie\Shared\Cdp\PosEvents),
 * against the CDP's schemas: genie-suite apps/cdp/resources/contracts/genie-pos-cdp/events/
 * envelope.schema.json, OrderVoided.v1 and OrderRefunded.v1.schema.json. No schema validator here:
 * the required keys and their types are asserted.
 */
class PosEventsTest extends TestCase
{
    private const ORDER = '5f0e6a7b-8c9d-4e1f-a2b3-c4d5e6f7a8b9';

    private const REFUND = '0b7c8d9e-1f2a-4b3c-8d4e-5f6a7b8c9d0e';

    public function test_an_order_completed_keeps_the_id_it_had_before_the_shared_builder(): void
    {
        // Uuid::uuid5('7d1c2f0a-…', ORDER.'|completed'), as App\Cdp\OrderEvents derived it before slice E2.
        $this->assertSame('c790979f-795f-564a-b96f-7c41b1c7ed77', PosEvents::completedId(self::ORDER));
    }

    public function test_a_void_has_its_own_id_derived_from_the_order(): void
    {
        $this->assertSame('59029ba6-5b3e-51e5-ba56-d5ad4e053b5a', PosEvents::voidedId(self::ORDER));
        $this->assertSame(PosEvents::voidedId(self::ORDER), PosEvents::voidedId(self::ORDER));
        $this->assertNotSame(PosEvents::voidedId(self::ORDER), PosEvents::voidedId('6a1f7b8c-9d0e-4f2a-b3c4-d5e6f7a8b9c0'));
    }

    public function test_an_order_voided_is_the_whole_v1_event(): void
    {
        $at = CarbonImmutable::parse('2026-12-02 14:05:00', 'Asia/Kuala_Lumpur');

        $event = PosEvents::voided('3', self::ORDER, 2, $at);

        $this->assertSame([
            'event_id' => '59029ba6-5b3e-51e5-ba56-d5ad4e053b5a',
            'event_type' => 'OrderVoided',
            'event_version' => 1,
            'tenant_id' => '3',
            'occurred_at' => '2026-12-02T06:05:00+00:00',
            'producer' => 'genie-mini-program',
            'data' => ['pos_order_id' => self::ORDER, 'order_version' => 2],
        ], $event);
    }

    public function test_an_order_voided_has_what_the_cdp_schemas_require(): void
    {
        $event = PosEvents::voided('3', self::ORDER, PosEvents::VOID_VERSION, CarbonImmutable::now());

        // The envelope.
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-5[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $event['event_id']);
        $this->assertIsString($event['event_type']);
        $this->assertSame(1, $event['event_version']);
        $this->assertMatchesRegularExpression('/^[1-9][0-9]{0,17}$/', $event['tenant_id']);
        $this->assertNotFalse(\DateTimeImmutable::createFromFormat(DATE_ATOM, $event['occurred_at']));
        $this->assertContains($event['producer'], ['genie-pos', 'genie-mini-program']);
        $this->assertIsArray($event['data']);

        // OrderVoided v1's data.
        $this->assertIsString($event['data']['pos_order_id']);
        $this->assertIsInt($event['data']['order_version']);
        $this->assertGreaterThanOrEqual(1, $event['data']['order_version']);
        $this->assertSame(2, $event['data']['order_version']);
    }

    public function test_each_refund_has_its_own_id_derived_from_the_order_and_the_refund(): void
    {
        // Uuid::uuid5('7d1c2f0a-…', ORDER.'|refunded|'.REFUND).
        $this->assertSame('7365dcf2-fbf3-5de0-9dca-c8abf33689b4', PosEvents::refundedId(self::ORDER, self::REFUND));
        $this->assertSame(PosEvents::refundedId(self::ORDER, self::REFUND), PosEvents::refundedId(self::ORDER, self::REFUND));
        $this->assertNotSame(PosEvents::refundedId(self::ORDER, self::REFUND), PosEvents::refundedId(self::ORDER, '1c8d9e0f-2a3b-4c4d-9e5f-6a7b8c9d0e1f'));
        $this->assertNotSame(PosEvents::refundedId(self::ORDER, self::REFUND), PosEvents::refundedId('6a1f7b8c-9d0e-4f2a-b3c4-d5e6f7a8b9c0', self::REFUND));
        $this->assertNotContains(PosEvents::refundedId(self::ORDER, self::REFUND), [PosEvents::completedId(self::ORDER), PosEvents::voidedId(self::ORDER)]);
    }

    public function test_an_order_refunded_is_the_whole_v1_event(): void
    {
        $at = CarbonImmutable::parse('2026-12-02 14:10:00', 'Asia/Kuala_Lumpur');
        $lines = [['line_id' => '1', 'qty' => 1, 'amount' => 1450]];

        $event = PosEvents::refunded('3', self::ORDER, self::REFUND, 2, $lines, 1450, $at);

        $this->assertSame([
            'event_id' => '7365dcf2-fbf3-5de0-9dca-c8abf33689b4',
            'event_type' => 'OrderRefunded',
            'event_version' => 1,
            'tenant_id' => '3',
            'occurred_at' => '2026-12-02T06:10:00+00:00',
            'producer' => 'genie-mini-program',
            'data' => ['pos_order_id' => self::ORDER, 'order_version' => 2, 'lines' => $lines, 'refund_total' => 1450],
        ], $event);
        // By amount: no lines.
        $this->assertSame([], PosEvents::refunded('3', self::ORDER, self::REFUND, 3, [], 500, $at)['data']['lines']);
    }

    public function test_an_order_refunded_has_what_the_cdp_schemas_require(): void
    {
        $lines = [['line_id' => '1', 'qty' => 1, 'amount' => 1450], ['line_id' => '2', 'qty' => 1, 'amount' => 487]];
        $event = PosEvents::refunded('3', self::ORDER, self::REFUND, 3, $lines, 1937, CarbonImmutable::now());

        // The envelope.
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-5[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $event['event_id']);
        $this->assertSame(['OrderRefunded', 1, 'genie-mini-program'], [$event['event_type'], $event['event_version'], $event['producer']]);
        $this->assertMatchesRegularExpression('/^[1-9][0-9]{0,17}$/', $event['tenant_id']);
        $this->assertNotFalse(\DateTimeImmutable::createFromFormat(DATE_ATOM, $event['occurred_at']));

        // OrderRefunded v1's data.
        $data = $event['data'];
        $this->assertSame(['pos_order_id', 'order_version', 'lines', 'refund_total'], array_keys($data));
        $this->assertIsString($data['pos_order_id']);
        $this->assertIsInt($data['order_version']);
        $this->assertGreaterThanOrEqual(1, $data['order_version']);
        $this->assertTrue(array_is_list($data['lines']));
        foreach ($data['lines'] as $line) {
            $this->assertIsString($line['line_id']);
            $this->assertGreaterThanOrEqual(1, strlen($line['line_id']));
            $this->assertIsInt($line['qty']);
            $this->assertGreaterThanOrEqual(1, $line['qty']);
            $this->assertIsInt($line['amount']);
            $this->assertGreaterThanOrEqual(0, $line['amount']);
        }
        $this->assertIsInt($data['refund_total']);
        $this->assertGreaterThanOrEqual(0, $data['refund_total']);
    }
}
