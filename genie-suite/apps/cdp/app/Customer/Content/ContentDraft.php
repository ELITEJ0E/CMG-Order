<?php

namespace App\Customer\Content;

use Illuminate\Http\UploadedFile;

/**
 * A banner or pop-up as staff save it (D6), checked already: SaveContentRequest makes it.
 *
 * `image` is a new image to show instead of the colour; with none, `keepImage` keeps the one saved, and otherwise the
 * colour shows.
 */
final readonly class ContentDraft
{
    /**
     * @param  list<ContentPlatform>  $platforms
     */
    public function __construct(
        public ContentKind $kind,
        public array $platforms,
        public string $message,
        public string $colour,
        public ?UploadedFile $image,
        public bool $keepImage,
        public ContentButton $button,
        public ?int $voucherId,
        public bool $shown,
    ) {}

    public function shows(ContentPlatform $platform): bool
    {
        return in_array($platform, $this->platforms, true);
    }
}
