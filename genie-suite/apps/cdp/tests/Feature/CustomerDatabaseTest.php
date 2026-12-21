<?php

use App\Customer\Api\IdempotencyKey;
use App\Customer\CustomerDatabase;
use App\Customer\Members\Member;
use App\Customer\Members\MemberAudit;
use App\Customer\Members\MemberConsent;
use App\Customer\Orders\PosOrder;
use App\Customer\Pos\PosEvent;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

test('the Customer API\'s tables are in its own database, and none of them in the CDP\'s', function () {
    $customer = Schema::connection(CustomerDatabase::CONNECTION)->getTableListing(schemaQualified: false);
    $cdp = Schema::getTableListing(schemaQualified: false);

    foreach ([Member::class, MemberConsent::class, MemberAudit::class, PosOrder::class, PosEvent::class, IdempotencyKey::class] as $model) {
        $table = (new $model)->getTable();

        expect((new $model)->getConnectionName())->toBe(CustomerDatabase::CONNECTION)
            ->and($customer)->toContain($table)
            ->and($cdp)->not->toContain($table);
    }

    foreach ([Tenant::class, User::class] as $model) {
        expect((new $model)->getConnectionName())->toBe(config('database.default'))
            ->and($customer)->not->toContain((new $model)->getTable());
    }
});
