<?php

namespace App\Customer\Content;

/**
 * What a banner's or pop-up's button opens (CDP hi-fi v1.0 `banner-model.js` `CTAS`, D6): a page of the app, or a
 * Voucher, which opens only in the Mobile App.
 */
enum ContentButton: string
{
    case Menu = 'menu';
    case Membership = 'membership';
    case AppDownload = 'app_download';
    case Voucher = 'voucher';
}
