<?php

use App\Warehouse\WarehouseDatabase;

/*
| The marts hold every Tenant (slice 8a), so the warehouse is queried only through MemberFacts, CampaignResults and
| LifecycleHistory, which scope to the current Tenant, and FactsAsOf, which reads the one row all Tenants share.
*/

arch('only App\Warehouse queries the warehouse')
    ->expect(WarehouseDatabase::class)
    ->toOnlyBeUsedIn(['App\Warehouse', 'App\Providers', 'Tests']);

arch('the customer analytics read the warehouse only through App\Warehouse and SegmentFacts, never a database of their own (slice 12)')
    ->expect('App\Analytics')
    ->not->toUse(['Illuminate\Support\Facades\DB', 'Illuminate\Database\Eloquent\Model']);
