<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Format;

/**
 * The key order of every object in format v0.1 (plan.md, "Demo Tenant format v0.1").
 *
 * @internal
 */
final class Schema
{
    public const FILES = [
        'outlets' => 'outlets.jsonl',
        'menu_items' => 'menu_items.jsonl',
        'customers' => 'customers.jsonl',
        'orders' => 'orders.jsonl',
        'expected' => 'expected.json',
    ];

    public const MANIFEST = 'manifest.json';

    /** manifest.json's tenant object. */
    public const TENANT = ['tenant_ref', 'brand_name', 'restaurant_type', 'currency', 'timezone'];

    public const OUTLET = ['outlet_ref', 'code', 'name', 'timezone', 'currency', 'opened_on', 'address', 'phone', 'trading_hours'];

    public const ADDRESS = ['line1', 'city', 'state', 'postcode', 'country'];

    public const TRADING_HOURS = ['days', 'opens', 'closes'];

    /** trading_hours[].days: an outlet's hours are given per weekday. */
    public const WEEKDAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    /** trading_hours[].opens and .closes, a clock time. A closes earlier than or equal to opens is on the next day. */
    public const CLOCK_TIME = '/^([01]\d|2[0-3]):[0-5]\d$/';

    public const MENU_ITEM = ['item_ref', 'name', 'category', 'price', 'available_at'];

    public const CATEGORY = ['category_ref', 'name'];

    public const PRICE = ['amount', 'currency'];

    public const CUSTOMER = ['customer_ref', 'name', 'phone', 'email', 'date_of_birth', 'joined_on'];

    /** customers.jsonl's phone: E.164, a "+" and up to 15 digits. */
    public const PHONE = '/^\+[1-9]\d{6,14}$/';

    public const ORDER = [
        'order_ref', 'outlet_ref', 'business_date', 'placed_at', 'completed_at', 'status', 'channel', 'order_type',
        'customer_ref', 'lines', 'totals', 'payments',
    ];

    public const LINE = ['line_ref', 'item_ref', 'quantity', 'unit_price', 'discount', 'net'];

    public const TOTALS = ['currency', 'gross', 'discount', 'net', 'service_charge', 'tax', 'rounding', 'collected'];

    public const PAYMENT = ['method', 'amount'];

    public const EXPECTED = ['format_version', 'days'];

    public const EXPECTED_DAY = [
        'outlet_ref', 'business_date', 'orders', 'voided', 'customer_orders', 'gross', 'discount', 'net', 'service_charge', 'tax',
        'rounding', 'collected', 'currency',
    ];

    /** Outlet-local timestamps, second precision. */
    public const DATETIME = 'Y-m-d\TH:i:sP';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_VOIDED = 'voided';
}
