<?php

namespace App\Broadcasting\Whatsapp;

use App\Tenancy\CurrentTenant;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A template's header image (K4): kept on the disk the app's content uses (`cdp.content.disk`), whose files are open to anyone, as Meta fetches the image
 * to review it and WhatsApp to show it. A version keeps the path it was saved with, and a submitted version never
 * changes, so an image is never deleted: an older version, or a message already sent, still shows it.
 */
final readonly class TemplateImages
{
    public const int MAX_KB = 5 * 1024;

    public function __construct(private CurrentTenant $tenant) {}

    public function store(UploadedFile $image): string
    {
        $extension = $image->getMimeType() === 'image/png' ? 'png' : 'jpg';
        $path = "whatsapp/{$this->tenant->id()}/".Str::uuid().".{$extension}";

        self::disk()->put($path, (string) $image->getContent());

        return $path;
    }

    /**
     * A new image no version was saved with: the save was refused.
     */
    public function forget(string $path): void
    {
        self::disk()->delete($path);
    }

    public static function url(?string $path): ?string
    {
        return $path === null ? null : self::disk()->url($path);
    }

    public static function disk(): Filesystem
    {
        return Storage::disk(config('cdp.content.disk'));
    }
}
