<?php

namespace App\Settings\Http;

use Genie\Auth\Access\Entitlement;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings ▸ Products (CDP hi-fi v1.0 `settings-products.html`, HITL 3 group D, D1): the Beely products the Tenant
 * has, which decide what the CDP shows. The POS and the mini program come with the CDP; the Mobile App is an
 * entitlement Genie sets on the Tenant's Keycloak Organization (ADR-047), so the page reads it and never changes it.
 * Read-only, for all staff.
 */
final class ProductsController
{
    public function show(): Response
    {
        return Inertia::render('Settings/Products', [
            'products' => [
                ['key' => 'pos', 'included' => true, 'on' => true],
                ['key' => 'mini_program', 'included' => true, 'on' => true],
                ['key' => 'mobile_app', 'included' => false, 'on' => Gate::allows(Entitlement::MobileApp->value)],
            ],
        ]);
    }
}
