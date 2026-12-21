<?php

declare(strict_types=1);

use Genie\TenantGenerator\Core\Format\FormatVersion;
use Genie\TenantGenerator\Core\Format\InvalidDemoTenant;
use Genie\TenantGenerator\Core\Format\Reader;

it('reads back what the generator wrote', function (): void {
    $directory = generateTenant();
    $reader = Reader::open($directory);

    expect($reader->manifest()->formatVersion())->toBe(FormatVersion::CURRENT)
        ->and(iterator_to_array($reader->outlets(), false))->toBe(jsonl("{$directory}/outlets.jsonl"))
        ->and(iterator_to_array($reader->menuItems(), false))->toBe(jsonl("{$directory}/menu_items.jsonl"))
        ->and(iterator_to_array($reader->customers(), false))->toBe(jsonl("{$directory}/customers.jsonl"))
        ->and($reader->manifest()->rows('customers'))->toBe(400)
        ->and(iterator_to_array($reader->orders(), false))->toBe(jsonl("{$directory}/orders.jsonl"))
        ->and($reader->orders())->toBeInstanceOf(Generator::class)
        ->and($reader->expected())->toBe(json_decode(file_get_contents("{$directory}/expected.json"), true))
        ->and($reader->manifest()->rows('orders'))->toBe(count(file("{$directory}/orders.jsonl")));

    $reader->verify();
});

it('rejects an edited orders.jsonl by its hash', function (): void {
    $directory = generateTenant();
    tamper($directory, 'orders.jsonl', static fn (string $orders): string => preg_replace('/"quantity":1,/', '"quantity":2,', $orders, 1));

    expect(fn () => Reader::open($directory)->verify())
        ->toThrow(InvalidDemoTenant::class, 'orders.jsonl: sha256');
});

it('rejects a broken invariant even when the hash was updated to match', function (): void {
    $directory = generateTenant();
    tamper($directory, 'orders.jsonl', static fn (string $orders): string => preg_replace('/"quantity":1,/', '"quantity":2,', $orders, 1), rehash: true);

    expect(fn () => Reader::open($directory)->verify())
        ->toThrow(InvalidDemoTenant::class, 'lines[0].net is not quantity × unit_price − discount');
});

it('rejects an expected.json that does not match the orders', function (): void {
    $directory = generateTenant();
    tamper($directory, 'expected.json', static fn (string $expected): string => preg_replace('/"collected": (\d+)/', '"collected": 1', $expected, 1), rehash: true);

    expect(fn () => Reader::open($directory)->verify())
        ->toThrow(InvalidDemoTenant::class, 'does not match orders.jsonl');
});

it('rejects a manifest of format_version 1.0', function (): void {
    $directory = generateTenant();
    tamper($directory, 'manifest.json', static fn (string $manifest): string => str_replace('"format_version": "0.1"', '"format_version": "1.0"', $manifest));

    expect(fn () => Reader::open($directory))
        ->toThrow(InvalidDemoTenant::class, 'format_version "1.0" cannot be read');
});

it('accepts a later minor version of its own major', function (): void {
    expect(FormatVersion::isReadable('0.2'))->toBeTrue()
        ->and(FormatVersion::isReadable('0.1'))->toBeTrue()
        ->and(FormatVersion::isReadable('1.0'))->toBeFalse()
        ->and(FormatVersion::isReadable('0'))->toBeFalse();
});

it('rejects a manifest of another format', function (): void {
    $directory = generateTenant();
    tamper($directory, 'manifest.json', static fn (string $manifest): string => str_replace('"genie.demo-tenant"', '"genie.something-else"', $manifest));

    expect(fn () => Reader::open($directory))
        ->toThrow(InvalidDemoTenant::class, 'format must be "genie.demo-tenant"');
});

it('rejects a directory with no manifest', function (): void {
    expect(fn () => Reader::open(tempDir()))->toThrow(InvalidDemoTenant::class, 'No manifest.json');
});

it('rejects a manifest whose file path leaves the directory', function (): void {
    $directory = generateTenant();
    tamper($directory, 'manifest.json', static fn (string $manifest): string => str_replace('"path": "orders.jsonl"', '"path": "../orders.jsonl"', $manifest));

    expect(fn () => Reader::open($directory))->toThrow(InvalidDemoTenant::class, 'files.orders.path');
});

it('lists every problem it finds, not just the first', function (): void {
    $directory = generateTenant();
    unlink("{$directory}/menu_items.jsonl");
    tamper($directory, 'outlets.jsonl', static fn (string $outlets): string => str_replace('"MYR"', '"SGD"', $outlets));

    try {
        Reader::open($directory)->verify();
        $this->fail('verify() passed');
    } catch (InvalidDemoTenant $e) {
        expect($e->reasons())->toContain('menu_items.jsonl is missing')
            ->and(implode("\n", $e->reasons()))->toContain('outlets.jsonl: sha256')
            ->and(implode("\n", $e->reasons()))->toContain("currency \"SGD\" is not the Tenant's MYR");
    }
});

it('records the restaurant type in the manifest, after the brand name', function (): void {
    $manifest = json_decode(file_get_contents(generateTenant().'/manifest.json'), true);

    expect($manifest['tenant'])->toBe([
        'tenant_ref' => 'kopitiam',
        'brand_name' => 'Kopi Lane',
        'restaurant_type' => 'kopitiam',
        'currency' => 'MYR',
        'timezone' => 'Asia/Kuala_Lumpur',
    ]);
});

it('rejects a manifest without a restaurant type', function (): void {
    $directory = generateTenant();
    tamper($directory, 'manifest.json', static fn (string $manifest): string => str_replace('"restaurant_type": "kopitiam",', '', $manifest));

    expect(fn () => Reader::open($directory))->toThrow(InvalidDemoTenant::class, 'tenant.restaurant_type is missing or malformed');
});

it('rejects trading hours that are not clock times, even when the hash was updated to match', function (): void {
    $directory = generateTenant();
    tamper($directory, 'outlets.jsonl', static fn (string $outlets): string => str_replace('"closes":"22:00"', '"closes":"25:00"', $outlets), rehash: true);

    expect(fn () => Reader::open($directory)->verify())
        ->toThrow(InvalidDemoTenant::class, 'trading_hours[0]: opens and closes must be clock times "HH:MM"');
});

it('rejects an order placed outside the outlet\'s trading hours', function (): void {
    $directory = generateTenant();
    tamper($directory, 'outlets.jsonl', static fn (string $outlets): string => str_replace('"opens":"08:00"', '"opens":"12:00"', $outlets), rehash: true);

    expect(fn () => Reader::open($directory)->verify())
        ->toThrow(InvalidDemoTenant::class, "is outside ot-001's trading window for business_date 2026-11-24 (2026-11-24T12:00:00+08:00 – 2026-11-24T22:00:00+08:00)");
});

it('lists customers in the manifest after the menu items', function (): void {
    $manifest = json_decode(file_get_contents(generateTenant().'/manifest.json'), true);

    expect(array_keys($manifest['files']))->toBe(['outlets', 'menu_items', 'customers', 'orders', 'expected'])
        ->and(array_keys($manifest['files']['customers']))->toBe(['path', 'rows', 'sha256'])
        ->and($manifest['files']['customers']['path'])->toBe('customers.jsonl');
});

/** The first order that carries a customer: [its customer_ref, its business_date]. */
function firstCustomerOrder(string $directory): array
{
    foreach (jsonl("{$directory}/orders.jsonl") as $order) {
        if ($order['customer_ref'] !== null) {
            return [$order['customer_ref'], $order['business_date']];
        }
    }

    throw new LogicException('No order carries a customer');
}

it('rejects an order naming an unknown customer, even when the hash was updated to match', function (): void {
    $directory = generateTenant();
    tamper($directory, 'orders.jsonl', static fn (string $orders): string => preg_replace('/"customer_ref":"cus-\d+"/', '"customer_ref":"cus-9999"', $orders, 1), rehash: true);

    expect(fn () => Reader::open($directory)->verify())
        ->toThrow(InvalidDemoTenant::class, 'customer_ref cus-9999 is not in customers.jsonl');
});

it('rejects a voided order that carries a customer, even when the hash was updated to match', function (): void {
    $directory = generateTenant();
    tamper($directory, 'orders.jsonl', static fn (string $orders): string => preg_replace('/"status":"voided","channel":"(\w+)","order_type":"(\w+)","customer_ref":null/', '"status":"voided","channel":"$1","order_type":"$2","customer_ref":"cus-0001"', $orders, 1), rehash: true);

    expect(fn () => Reader::open($directory)->verify())
        ->toThrow(InvalidDemoTenant::class, 'a voided order has no customer_ref (got cus-0001)');
});

it('rejects two customers with the same phone, even when the hash was updated to match', function (): void {
    $directory = generateTenant();
    $customers = jsonl("{$directory}/customers.jsonl");
    tamper($directory, 'customers.jsonl', static fn (string $file): string => str_replace(
        '"phone":"'.$customers[1]['phone'].'"',
        '"phone":"'.$customers[0]['phone'].'"',
        $file,
    ), rehash: true);

    expect(fn () => Reader::open($directory)->verify())
        ->toThrow(InvalidDemoTenant::class, "customers.jsonl line 2: phone {$customers[0]['phone']} is also cus-0001's");
});

it('rejects two customers with the same email, even when the hash was updated to match', function (): void {
    $directory = generateTenant();
    $customers = jsonl("{$directory}/customers.jsonl");
    tamper($directory, 'customers.jsonl', static fn (string $file): string => str_replace(
        '"email":"'.$customers[1]['email'].'"',
        '"email":"'.$customers[0]['email'].'"',
        $file,
    ), rehash: true);

    expect(fn () => Reader::open($directory)->verify())
        ->toThrow(InvalidDemoTenant::class, "customers.jsonl line 2: email {$customers[0]['email']} is also cus-0001's");
});

it('rejects a customer whose email is not an email address', function (): void {
    $directory = generateTenant();
    tamper($directory, 'customers.jsonl', static fn (string $file): string => preg_replace('/"email":"[^"]+"/', '"email":"nobody"', $file, 1), rehash: true);

    expect(fn () => Reader::open($directory)->verify())
        ->toThrow(InvalidDemoTenant::class, 'customers.jsonl line 1: email "nobody" is not an email address');
});

it('rejects a customer born on or after joining, or on no real date', function (string $dateOfBirth, string $reason): void {
    $directory = generateTenant();
    $joinedOn = jsonl("{$directory}/customers.jsonl")[0]['joined_on'];
    tamper($directory, 'customers.jsonl', static fn (string $file): string => preg_replace('/"date_of_birth":"[\d-]+"/', '"date_of_birth":"'.($dateOfBirth === 'joined_on' ? $joinedOn : $dateOfBirth).'"', $file, 1), rehash: true);

    expect(fn () => Reader::open($directory)->verify())
        ->toThrow(InvalidDemoTenant::class, str_replace('{joined_on}', $joinedOn, $reason));
})->with([
    'on joining' => ['joined_on', 'customers.jsonl line 1: date_of_birth {joined_on} is not before joined_on {joined_on}'],
    'not a date' => ['1990-13-01', 'customers.jsonl line 1: date_of_birth "1990-13-01" is not a date YYYY-MM-DD'],
]);

it('rejects a customer order dated before the customer joined, even when the hash was updated to match', function (): void {
    $directory = generateTenant();
    [$customerRef, $businessDate] = firstCustomerOrder($directory);
    tamper($directory, 'customers.jsonl', static fn (string $file): string => preg_replace(
        '/("customer_ref":"'.$customerRef.'",.*"joined_on":)"[\d-]+"/',
        '$1"2026-12-31"',
        $file,
    ), rehash: true);

    expect(fn () => Reader::open($directory)->verify())
        ->toThrow(InvalidDemoTenant::class, "business_date {$businessDate} is before {$customerRef} joined on 2026-12-31");
});

it('rejects a customer whose joined_on is not a date', function (): void {
    $directory = generateTenant();
    tamper($directory, 'customers.jsonl', static fn (string $file): string => preg_replace('/"joined_on":"[\d-]+"/', '"joined_on":"2024-02-30"', $file, 1), rehash: true);

    expect(fn () => Reader::open($directory)->verify())
        ->toThrow(InvalidDemoTenant::class, 'customers.jsonl line 1: joined_on "2024-02-30" is not a date YYYY-MM-DD');
});

it('rejects an expected.json whose customer_orders do not match the orders', function (): void {
    $directory = generateTenant();
    tamper($directory, 'expected.json', static fn (string $expected): string => preg_replace('/"customer_orders": (\d+)/', '"customer_orders": 0', $expected, 1), rehash: true);

    expect(fn () => Reader::open($directory)->verify())
        ->toThrow(InvalidDemoTenant::class, 'does not match orders.jsonl');
});
