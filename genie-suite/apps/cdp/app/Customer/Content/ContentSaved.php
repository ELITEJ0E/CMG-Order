<?php

namespace App\Customer\Content;

/**
 * What a save did (D6): the banner or pop-up, and the pop-ups it hid, as one shows on each platform at a time.
 */
final readonly class ContentSaved
{
    /**
     * @param  list<ContentItem>  $hidden
     */
    public function __construct(public ContentItem $item, public array $hidden = []) {}
}
