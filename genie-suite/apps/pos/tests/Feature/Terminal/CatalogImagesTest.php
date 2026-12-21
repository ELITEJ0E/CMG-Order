<?php

use App\Catalog\ItemImages;
use App\Console\PosDemo;
use App\Models\Item;
use App\Tenancy\CurrentTenant;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/*
 * Item photos: attached from a folder by item code (pos:item-images, pos:demo), stored once each under a name taken
 * from their content, listed in the catalogue as a path this server serves.
 */

beforeEach(function () {
    fakeBackOffice([
        FakeOrganizations::organization(3, 'Hungry House', ['pos']),
        FakeOrganizations::organization(4, 'Kopi Lane', ['pos']),
    ]);
    $this->outlet = outlet();
    [, $this->token] = pairedDevice(counter($this->outlet));
    importCatalog(hungryHouse());
    $this->photos = database_path('seeders/catalogs/'.PosDemo::IMAGES);
});

/** The prototype's items with no photo. */
const ITEMS_WITHOUT_PHOTOS = ['DES-003', 'ADD-001', 'ADD-002', 'ADD-003', 'ADD-004', 'ADD-006', 'ADD-007'];

/** The catalogue's item with the code. */
function catalogItem(TestResponse $catalog, string $code): array
{
    return collect($catalog->json('items'))->firstWhere('code', $code);
}

/** A folder of its own for the test, with the files given (name => bytes). */
function photoFolder(array $files): string
{
    $folder = sys_get_temp_dir().'/pos-photo-folder-'.bin2hex(random_bytes(8));
    File::makeDirectory($folder);

    foreach ($files as $name => $bytes) {
        File::put("{$folder}/{$name}", $bytes);
    }

    test()->beforeApplicationDestroyed(fn () => File::deleteDirectory($folder));

    return $folder;
}

function attachPhoto(string $code, string $file): bool
{
    return CurrentTenant::run(3, fn (): bool => app(ItemImages::class)->attach(Item::query()->where('code', $code)->firstOrFail(), $file));
}

test('pos:item-images gives each item the photo named by its code, which the catalogue lists as a path this server serves', function () {
    $this->artisan('pos:item-images', ['folder' => $this->photos, '--tenant' => 3])
        ->expectsOutputToContain('58 attached, 0 unchanged')
        ->assertSuccessful();

    $catalog = terminal('GET', 'catalog', $this->token)->assertOk();
    $url = catalogItem($catalog, 'STK-001')['image_url'];
    $photo = file_get_contents($this->photos.'/STK-001.jpg');

    expect($url)->toBe('/catalog-images/items/3/'.hash('sha256', $photo).'.jpg')
        ->and(collect($catalog->json('items'))->whereNull('image_url')->pluck('code')->all())->toBe(ITEMS_WITHOUT_PHOTOS);

    // Served to anyone, as the till fetches it with no token and keeps it.
    $response = $this->get($url)->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('image/jpeg')
        ->and($response->streamedContent())->toBe($photo);
});

test('attaching the same photos again changes nothing, the catalogue\'s version included', function () {
    $this->artisan('pos:item-images', ['folder' => $this->photos, '--tenant' => 3])->assertSuccessful();
    $version = terminal('GET', 'catalog', $this->token)->json('version');

    $this->artisan('pos:item-images', ['folder' => $this->photos, '--tenant' => 3])
        ->expectsOutputToContain('0 attached, 58 unchanged')
        ->assertSuccessful();

    expect(terminal('GET', 'catalog', $this->token)->json('version'))->toBe($version);
});

test('a new photo gets a new path and a new catalogue version; the old file goes once no item shows it', function () {
    $disk = Storage::disk(ItemImages::DISK);
    attachPhoto('BUR-001', $this->photos.'/BUR-001.jpg');
    attachPhoto('BUR-002', $this->photos.'/BUR-001.jpg');
    $catalog = terminal('GET', 'catalog', $this->token);
    $shared = Item::query()->withoutGlobalScopes()->where('code', 'BUR-001')->value('image');

    expect(catalogItem($catalog, 'BUR-002')['image_url'])->toBe(catalogItem($catalog, 'BUR-001')['image_url'])
        ->and($disk->allFiles())->toBe([$shared]);

    // BUR-002 still shows the shared photo: it stays.
    expect(attachPhoto('BUR-001', $this->photos.'/STK-001.jpg'))->toBeTrue();
    $changed = terminal('GET', 'catalog', $this->token);
    expect($changed->json('version'))->not->toBe($catalog->json('version'))
        ->and(catalogItem($changed, 'BUR-001')['image_url'])->not->toBe(catalogItem($catalog, 'BUR-001')['image_url'])
        ->and($disk->exists($shared))->toBeTrue();

    attachPhoto('BUR-002', $this->photos.'/STK-001.jpg');
    expect($disk->exists($shared))->toBeFalse()
        ->and($disk->allFiles())->toHaveCount(1);
});

test('a file that is not a JPEG, PNG or WebP image attaches none of the folder', function () {
    $folder = photoFolder([
        'BUR-001.jpg' => file_get_contents($this->photos.'/BUR-001.jpg'),
        'SID-001.png' => '<?php echo "not a photo";',
    ]);

    $this->artisan('pos:item-images', ['folder' => $folder, '--tenant' => 3])
        ->expectsOutputToContain('SID-001.png is text/x-php, not a JPEG, PNG or WebP image. No photo was attached.')
        ->assertFailed();

    expect(Item::query()->withoutGlobalScopes()->whereNotNull('image')->count())->toBe(0);
});

test('a photo over 2 MB is refused', function () {
    $file = photoFolder(['BUR-001.jpg' => str_repeat('x', ItemImages::MAX_BYTES + 1)]).'/BUR-001.jpg';

    expect(fn () => attachPhoto('BUR-001', $file))->toThrow(InvalidArgumentException::class, 'BUR-001.jpg is over 2 MB.');
});

test('files naming no item are listed and left out, and only the Tenant given gets photos', function () {
    outlet(4);
    importCatalog(hungryHouse(), 4);
    $folder = photoFolder([
        'BUR-001.jpg' => file_get_contents($this->photos.'/BUR-001.jpg'),
        'XYZ-999.jpg' => file_get_contents($this->photos.'/STK-001.jpg'),
        'notes.txt' => 'not a photo, and not looked at',
    ]);

    $this->artisan('pos:item-images', ['folder' => $folder, '--tenant' => 3])
        ->expectsOutputToContain('1 attached, 0 unchanged')
        ->expectsOutputToContain('No item has the code of: XYZ-999.jpg')
        ->assertSuccessful();

    expect(Item::query()->withoutGlobalScopes()->whereNotNull('image')->pluck('tenant_id')->all())->toBe([3]);
});

test('pos:item-images needs a Tenant and a folder', function () {
    $this->artisan('pos:item-images', ['folder' => $this->photos])
        ->expectsOutputToContain('Give the Tenant: --tenant=<ID>.')
        ->assertFailed();

    $this->artisan('pos:item-images', ['folder' => '/no/such/folder', '--tenant' => 3])
        ->expectsOutputToContain('/no/such/folder is not a folder.')
        ->assertFailed();
});

test('pos:demo gives Hungry House\'s items the prototype\'s photos, by code', function () {
    $this->artisan('pos:demo')
        ->expectsOutputToContain('58 attached, 0 unchanged')
        ->assertSuccessful();

    expect(Item::query()->withoutGlobalScopes()->where('tenant_id', PosDemo::TENANT_ID)->whereNull('image')->orderBy('code')->pluck('code')->all())
        ->toBe(collect(ITEMS_WITHOUT_PHOTOS)->sort()->values()->all());

    $this->artisan('pos:demo')->expectsOutputToContain('0 attached, 58 unchanged')->assertSuccessful();
});
