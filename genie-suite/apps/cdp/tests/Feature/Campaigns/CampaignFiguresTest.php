<?php

use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use App\Warehouse\CampaignFigures;
use App\Warehouse\OutreachKey;
use Tests\Support\WarehouseMarts;

/*
| A Campaign's figures from the warehouse (CDP prototype v1.1, K3; ADR-045): From Message to Order by Members, each
| once, split by channel or send; what became of its messages; its trend by day. Another Tenant's rows never show.
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    Tenant::factory()->create(['id' => 3]);
});

test('a Campaign\'s funnel counts each Member once, with its Response Rate, split by the channel and send of their first message', function () {
    WarehouseMarts::campaignMember(['tenant_id' => 3, 'campaign_id' => 1, 'member_id' => 'm-1', 'broadcast_id' => 10, 'channel' => 'whatsapp', 'first_ordered_on' => '2026-10-22', 'used_voucher' => true]);
    WarehouseMarts::campaignMember(['tenant_id' => 3, 'campaign_id' => 1, 'member_id' => 'm-2', 'broadcast_id' => 10, 'first_ordered_on' => '2026-10-23']);
    WarehouseMarts::campaignMember(['tenant_id' => 3, 'campaign_id' => 1, 'member_id' => 'm-3', 'broadcast_id' => 11, 'opted_out' => true]);
    WarehouseMarts::campaignMember(['tenant_id' => 3, 'campaign_id' => 1, 'member_id' => 'm-4', 'broadcast_id' => 11]);
    WarehouseMarts::campaignMember(['tenant_id' => 3, 'automation_id' => 4, 'member_id' => 'm-1', 'broadcast_id' => 40]);
    WarehouseMarts::campaignMember(['tenant_id' => 9, 'campaign_id' => 1, 'member_id' => 'm-9', 'broadcast_id' => 90]);

    $figures = app(CampaignFigures::class);
    [$funnel, $byChannel, $bySend, $automation] = CurrentTenant::run(3, fn () => [
        $figures->funnels([1, 2])->all(),
        $figures->funnelSplit(OutreachKey::Campaign, 1, 'channel')->map->toArray()->all(),
        $figures->funnelSplit(OutreachKey::Campaign, 1, 'broadcast_id')->map->messaged->all(),
        $figures->automationFunnels([4])[4]->messaged,
    ]);

    expect(array_keys($funnel))->toBe([1])
        ->and($funnel[1]->toArray())->toBe(['messaged' => 4, 'orderedAfter' => 2, 'usedVoucher' => 1, 'optedOut' => 1, 'responseRate' => 0.5])
        ->and($byChannel['sms'])->toBe(['messaged' => 3, 'orderedAfter' => 1, 'usedVoucher' => 0, 'optedOut' => 1, 'responseRate' => 1 / 3])
        ->and($byChannel['whatsapp']['messaged'])->toBe(1)
        ->and($bySend)->toBe([10 => 2, 11 => 2])
        ->and($automation)->toBe(1);
});

test('what became of a Campaign\'s messages sums its days, by channel, status and reason, with their cost', function () {
    WarehouseMarts::campaignDelivery(['tenant_id' => 3, 'campaign_id' => 1, 'broadcast_id' => 10, 'channel' => 'whatsapp', 'status' => 'delivered', 'deliveries' => 5, 'cost' => 190]);
    WarehouseMarts::campaignDelivery(['tenant_id' => 3, 'campaign_id' => 1, 'broadcast_id' => 10, 'channel' => 'whatsapp', 'status' => 'delivered', 'deliveries' => 2, 'cost' => 76, 'day' => '2026-10-21']);
    WarehouseMarts::campaignDelivery(['tenant_id' => 3, 'campaign_id' => 1, 'broadcast_id' => 10, 'channel' => 'whatsapp', 'status' => 'failed', 'reason' => 'not_on_whatsapp', 'deliveries' => 1]);
    WarehouseMarts::campaignDelivery(['tenant_id' => 3, 'campaign_id' => 1, 'broadcast_id' => 10, 'status' => 'sent', 'deliveries' => 1, 'cost' => 8.5]);

    $deliveries = CurrentTenant::run(3, fn () => app(CampaignFigures::class)->deliveries(OutreachKey::Campaign, 1));

    expect($deliveries)->toBe([
        ['channel' => 'sms', 'status' => 'sent', 'reason' => null, 'deliveries' => 1, 'cost' => 8.5],
        ['channel' => 'whatsapp', 'status' => 'delivered', 'reason' => null, 'deliveries' => 7, 'cost' => 266.0],
        ['channel' => 'whatsapp', 'status' => 'failed', 'reason' => 'not_on_whatsapp', 'deliveries' => 1, 'cost' => 0.0],
    ]);
});

test('a Campaign\'s trend gives each day its Members first messaged, those first ordering after, its credited orders with their sales and costs, and its messaging cost', function () {
    WarehouseMarts::campaignMember(['tenant_id' => 3, 'campaign_id' => 1, 'member_id' => 'm-1', 'broadcast_id' => 10, 'ordered_after' => true, 'first_ordered_on' => '2026-10-21']);
    WarehouseMarts::campaignMember(['tenant_id' => 3, 'campaign_id' => 1, 'member_id' => 'm-2', 'broadcast_id' => 10]);
    WarehouseMarts::campaignDelivery(['tenant_id' => 3, 'campaign_id' => 1, 'broadcast_id' => 10, 'deliveries' => 2, 'cost' => 16]);
    WarehouseMarts::campaignOrder(['tenant_id' => 3, 'campaign_id' => 1, 'broadcast_id' => 10, 'pos_order_id' => 'ORD-1', 'sales' => 2500, 'voucher_discount' => 300, 'food_cost' => 800]);
    WarehouseMarts::campaignOrder(['tenant_id' => 3, 'campaign_id' => 1, 'broadcast_id' => 10, 'pos_order_id' => 'ORD-2', 'sales' => 1500, 'cash_voucher_paid' => 100, 'food_cost' => 500]);
    WarehouseMarts::campaignOrder(['tenant_id' => 3, 'campaign_id' => 1, 'broadcast_id' => 10, 'pos_order_id' => 'ORD-3', 'sales' => 700, 'business_date' => '2026-10-22']);

    $trend = CurrentTenant::run(3, fn () => app(CampaignFigures::class)->trend(OutreachKey::Campaign, 1));

    expect(array_map(fn (array $day): array => [$day['date']->toDateString(), $day['messaged'], $day['ordered'], $day['orders'], $day['sales'], $day['discount'], $day['cashPaid'], $day['cost']], $trend))->toBe([
        ['2026-10-20', 2, 0, 0, 0, 0, 0, 16.0],
        ['2026-10-21', 0, 1, 2, 4000, 300, 100, 0.0],
        ['2026-10-22', 0, 0, 1, 700, 0, 0, 0.0],
    ]);
});

test('a Campaign\'s sales and messaging cost split by channel and by send, an order credited by its Voucher alone having no channel', function () {
    WarehouseMarts::campaignOrder(['tenant_id' => 3, 'campaign_id' => 1, 'broadcast_id' => 10, 'pos_order_id' => 'ORD-1', 'channel' => 'whatsapp', 'sales' => 2500]);
    WarehouseMarts::campaignOrder(['tenant_id' => 3, 'campaign_id' => 1, 'broadcast_id' => 11, 'pos_order_id' => 'ORD-2', 'channel' => 'sms', 'sales' => 1500]);
    WarehouseMarts::campaignOrder(['tenant_id' => 3, 'campaign_id' => 1, 'broadcast_id' => 11, 'pos_order_id' => 'ORD-3', 'channel' => null, 'credited_by' => 'voucher', 'sales' => 900]);
    WarehouseMarts::campaignOrder(['tenant_id' => 9, 'campaign_id' => 1, 'broadcast_id' => 90, 'pos_order_id' => 'ORD-9', 'channel' => 'sms', 'sales' => 99]);
    WarehouseMarts::campaignDelivery(['tenant_id' => 3, 'campaign_id' => 1, 'broadcast_id' => 10, 'channel' => 'whatsapp', 'status' => 'delivered', 'deliveries' => 5, 'cost' => 190]);
    WarehouseMarts::campaignDelivery(['tenant_id' => 3, 'campaign_id' => 1, 'broadcast_id' => 11, 'status' => 'sent', 'deliveries' => 1, 'cost' => 8.5]);

    $figures = app(CampaignFigures::class);
    [$salesByChannel, $salesBySend, $costByChannel, $costBySend] = CurrentTenant::run(3, fn () => [
        $figures->salesSplit(OutreachKey::Campaign, 1, 'channel')->all(),
        $figures->salesSplit(OutreachKey::Campaign, 1, 'broadcast_id')->all(),
        $figures->costSplit(OutreachKey::Campaign, 1, 'channel')->all(),
        $figures->costSplit(OutreachKey::Campaign, 1, 'broadcast_id')->all(),
    ]);

    expect($salesByChannel)->toEqualCanonicalizing(['whatsapp' => 2500, 'sms' => 1500])
        ->and($salesBySend)->toEqualCanonicalizing([10 => 2500, 11 => 2400])
        ->and($costByChannel)->toEqualCanonicalizing(['whatsapp' => 190.0, 'sms' => 8.5])
        ->and($costBySend)->toEqualCanonicalizing([10 => 190.0, 11 => 8.5]);
});
