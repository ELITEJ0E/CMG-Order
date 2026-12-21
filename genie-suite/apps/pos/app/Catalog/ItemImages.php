<?php

namespace App\Catalog;

use App\Models\Item;
use finfo;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Item photos, on the `catalog_images` disk. A photo's path is `items/{tenant}/{sha256 of its bytes}.{ext}`: the same
 * photo is stored once and attaching it again changes nothing (nor the catalogue's version), and a changed photo gets a
 * new path, so a device may keep a file for as long as its catalogue lists the path. Saving the item raises the
 * catalogue's revision (ChangesCatalog); a file no item names any more is deleted once that write commits.
 */
final class ItemImages
{
    public const DISK = 'catalog_images';

    /** The largest photo taken, in bytes. */
    public const MAX_BYTES = 2 * 1024 * 1024;

    /** The image types taken, by their content's MIME type, with the extension stored. */
    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public function __construct(private readonly FilesystemManager $storage) {}

    /**
     * Gives the item the photo in the file. Gives whether it changed.
     *
     * @throws InvalidArgumentException when the file is not a JPEG, PNG or WebP image, or is over MAX_BYTES
     */
    public function attach(Item $item, string $file): bool
    {
        $bytes = @file_get_contents($file);

        if ($bytes === false) {
            throw new InvalidArgumentException("Cannot read {$file}.");
        }

        if (strlen($bytes) > self::MAX_BYTES) {
            throw new InvalidArgumentException(basename($file).' is over '.(self::MAX_BYTES / 1024 / 1024).' MB.');
        }

        $type = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $extension = self::TYPES[$type] ?? throw new InvalidArgumentException(basename($file)." is {$type}, not a JPEG, PNG or WebP image.");
        $path = 'items/'.$item->tenant_id.'/'.hash('sha256', $bytes).'.'.$extension;

        if ($item->image === $path) {
            return false;
        }

        if (! $this->disk()->exists($path)) {
            $this->disk()->put($path, $bytes);
        }

        $this->replace($item, $path);

        return true;
    }

    /**
     * Attaches each photo in the folder named after one of the current Tenant's item codes (`BUR-001.jpg`).
     *
     * @return array{attached: list<string>, unchanged: list<string>, unknown: list<string>} item codes; `unknown`: the
     *                                                                                       files that name no item
     *
     * @throws InvalidArgumentException as attach(), naming the file
     */
    public function attachFolder(string $folder): array
    {
        if (! is_dir($folder)) {
            throw new InvalidArgumentException("{$folder} is not a folder.");
        }

        $outcome = ['attached' => [], 'unchanged' => [], 'unknown' => []];
        $files = glob(rtrim($folder, '/').'/*.{jpg,jpeg,png,webp,JPG,JPEG,PNG,WEBP}', GLOB_BRACE) ?: [];
        sort($files);

        foreach ($files as $file) {
            $code = pathinfo($file, PATHINFO_FILENAME);
            $item = Item::query()->where('code', $code)->first();

            if ($item === null) {
                $outcome['unknown'][] = basename($file);

                continue;
            }

            $outcome[$this->attach($item, $file) ? 'attached' : 'unchanged'][] = $code;
        }

        return $outcome;
    }

    /**
     * What the catalogue gives a device for the photo at the path: the URL's path alone while this server serves the
     * disk, which the device resolves against the address it reaches the API on (the emulator's 10.0.2.2, a tablet's
     * LAN address); the disk's full URL otherwise.
     */
    public function reference(?string $path): ?string
    {
        if ($path === null) {
            return null;
        }

        $url = $this->disk()->url($path);

        return config('filesystems.disks.'.self::DISK.'.serve') ? (parse_url($url, PHP_URL_PATH) ?: $url) : $url;
    }

    private function replace(Item $item, string $path): void
    {
        $previous = $item->image;
        $item->image = $path;
        $item->save();

        if ($previous === null) {
            return;
        }

        // After the commit, so a rolled-back write keeps its file. Paths name their Tenant: no other Tenant's item can.
        DB::afterCommit(function () use ($previous): void {
            if (! Item::query()->withoutGlobalScopes()->where('image', $previous)->exists()) {
                $this->disk()->delete($previous);
            }
        });
    }

    private function disk(): Filesystem
    {
        return $this->storage->disk(self::DISK);
    }
}
