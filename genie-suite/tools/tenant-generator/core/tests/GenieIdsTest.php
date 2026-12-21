<?php

declare(strict_types=1);

use Genie\TenantGenerator\Core\Archetype\Archetype;
use Genie\TenantGenerator\Core\Archetype\Area;
use Genie\TenantGenerator\Core\Archetype\Areas;
use Genie\TenantGenerator\Core\Archetype\NamedOutlet;
use Genie\TenantGenerator\Core\Format\GenieIds;

/**
 * Every bundled brand and area, with the ID Laravel's Str::upper(Str::slug()) gives it, written out: an outlet is named
 * "{brand} {area}", so these cover every outlet name the bundled Archetypes can produce. The CDP's tests compare the
 * rule with Str::slug itself (apps/cdp/tests/Feature/DemoTenants/DemoTenantSeederTest.php).
 */
const BRAND_IDS = [
    'Kopi Lane' => 'KOPI-LANE',
    'Tiga Daun Coffee' => 'TIGA-DAUN-COFFEE',
    'Boba Lagoon' => 'BOBA-LAGOON',
    'Meja Panjang' => 'MEJA-PANJANG',
    'Restoran Sri Lampu' => 'RESTORAN-SRI-LAMPU',
    'Thong Kee Kopitiam' => 'THONG-KEE-KOPITIAM',
    'Hungry House' => 'HUNGRY-HOUSE',
];

const AREA_IDS = [
    'Bangsar' => 'BANGSAR',
    'Mont Kiara' => 'MONT-KIARA',
    'Bukit Bintang' => 'BUKIT-BINTANG',
    'Taman Tun Dr Ismail' => 'TAMAN-TUN-DR-ISMAIL',
    'Cheras' => 'CHERAS',
    'Kepong' => 'KEPONG',
    'Setapak' => 'SETAPAK',
    'Sri Petaling' => 'SRI-PETALING',
    'Desa ParkCity' => 'DESA-PARKCITY',
    'Wangsa Maju' => 'WANGSA-MAJU',
    'Old Klang Road' => 'OLD-KLANG-ROAD',
    'Damansara Utama' => 'DAMANSARA-UTAMA',
    'SS2' => 'SS2',
    'Bandar Utama' => 'BANDAR-UTAMA',
    'Kota Damansara' => 'KOTA-DAMANSARA',
    'Subang Jaya' => 'SUBANG-JAYA',
    'Bandar Sunway' => 'BANDAR-SUNWAY',
    'Puchong' => 'PUCHONG',
    'Shah Alam' => 'SHAH-ALAM',
    'Klang' => 'KLANG',
    'Seri Kembangan' => 'SERI-KEMBANGAN',
    'Kajang' => 'KAJANG',
    'Bangi' => 'BANGI',
    'Ampang' => 'AMPANG',
    'Cyberjaya' => 'CYBERJAYA',
    'Putrajaya' => 'PUTRAJAYA',
];

it('lists every bundled brand and area', function (): void {
    expect(array_map(fn (string $name): string => Archetype::named($name)->brandName(), Archetype::available()))
        ->toEqualCanonicalizing(array_keys(BRAND_IDS))
        ->and(array_map(fn (Area $area): string => $area->name, Areas::named('klang-valley')->all()))->toBe(array_keys(AREA_IDS));
});

it('gives every outlet the bundled Archetypes can name its upper kebab case ID', function (): void {
    foreach (BRAND_IDS as $brand => $brandId) {
        foreach (AREA_IDS as $area => $areaId) {
            expect(GenieIds::outletId("{$brand} {$area}"))->toBe("{$brandId}-{$areaId}");
        }
    }
});

it('gives every named outlet of a bundled Archetype an ID of its own', function (): void {
    $named = 0;
    foreach (Archetype::available() as $name) {
        $ids = array_map(static fn (NamedOutlet $outlet): string => GenieIds::outletId($outlet->name), Archetype::named($name)->namedOutlets());
        expect(array_unique($ids))->toHaveCount(count($ids));
        $named += count($ids);
    }

    // Hungry House's stores, the only named ones.
    expect($named)->toBe(78);
});

it('follows Str::slug on punctuation, underscores, at signs and runs of separators', function (string $name, string $id): void {
    expect(GenieIds::outletId($name))->toBe($id);
})->with([
    ['Kopi Lane Taman Tun Dr. Ismail', 'KOPI-LANE-TAMAN-TUN-DR-ISMAIL'],
    ["Ah Seng's Kopitiam & Bakery", 'AH-SENGS-KOPITIAM-BAKERY'],
    ['  Jalan  Alor -- Night_Market ', 'JALAN-ALOR-NIGHT-MARKET'],
    ['Kopi@Pavilion', 'KOPI-AT-PAVILION'],
    ['Lot 10 (Level 2)', 'LOT-10-LEVEL-2'],
]);

it('refuses an outlet name that is not ASCII, or has no letter or digit', function (string $name, string $message): void {
    expect(fn () => GenieIds::outletId($name))->toThrow(InvalidArgumentException::class, $message);
})->with([
    ['Café Bangsar', 'is not printable ASCII'],
    ['-- & --', 'has no letter or digit'],
]);

it('gives items and categories their ref upper case without its prefix, and orders their ref', function (): void {
    expect(GenieIds::itemId('itm-nasi-lemak-ayam'))->toBe('NASI-LEMAK-AYAM')
        ->and(GenieIds::categoryId('cat-mains'))->toBe('MAINS')
        ->and(GenieIds::posOrderId('ord-ot-001-20261124-0001'))->toBe('ord-ot-001-20261124-0001');
});
