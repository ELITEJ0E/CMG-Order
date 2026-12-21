<?php

declare(strict_types=1);

// Run from the root of a local Genie Back Office API app.
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (! $app->environment('local', 'testing')) {
    throw new RuntimeException('The CMG sample menu is for local development only.');
}

Illuminate\Support\Facades\DB::transaction(function (): void {
    $slug = 'cmg-nasi-kandar-demo';
    if (App\Models\Business::withTrashed()->where('slug', $slug)->exists()) {
        echo "The CMG sample business already exists.\n";

        return;
    }

    $owner = App\Models\User::query()->forceCreate([
        'name' => 'CMG Sample Owner',
        'email' => 'cmg-sample@example.invalid',
        'password' => Illuminate\Support\Facades\Hash::make(bin2hex(random_bytes(24))),
    ]);
    $business = App\Models\Business::query()->forceCreate([
        'owner_id' => $owner->id,
        'name' => 'Nasi Kandar Express',
        'slug' => $slug,
        'currency' => 'MYR',
    ]);
    $store = App\Models\Store::query()->forceCreate([
        'business_id' => $business->id,
        'store_id' => 'CMG-BUKIT-BINTANG',
        'code' => 'CMG-BUKIT-BINTANG',
        'name' => 'Bukit Bintang',
        'address' => 'Bukit Bintang, Kuala Lumpur',
        'tier' => 1,
    ]);
    foreach (['dine_in', 'takeaway'] as $serviceType) {
        App\Models\StoreServiceType::query()->forceCreate([
            'store_id' => $store->id, 'service_type' => $serviceType, 'enabled' => true,
        ]);
    }
    App\Models\BusinessPaymentChannel::query()->forceCreate([
        'business_id' => $business->id, 'channel' => 'pay_at_counter', 'enabled' => true,
    ]);
    $menu = App\Models\Menu::query()->forceCreate([
        'business_id' => $business->id, 'name' => 'Main',
    ]);
    App\Models\MenuTier::query()->forceCreate(['menu_id' => $menu->id, 'tier' => 1]);
    foreach ([
        'Mains' => ['Nasi Kandar Set' => 12.90, 'Ayam Goreng Berempah' => 8.20],
        'Drinks' => ['Teh Tarik' => 4.20],
    ] as $category => $items) {
        $group = App\Models\MenuCategory::query()->forceCreate([
            'menu_id' => $menu->id, 'name' => $category,
        ]);
        foreach ($items as $name => $price) {
            $item = App\Models\MenuItem::query()->forceCreate([
                'menu_category_id' => $group->id, 'name' => $name,
            ]);
            App\Models\MenuItemTierPrice::query()->forceCreate([
                'menu_item_id' => $item->id, 'tier' => 1, 'price' => $price,
            ]);
        }
    }
    echo "Created the local CMG sample business and store.\n";
});
