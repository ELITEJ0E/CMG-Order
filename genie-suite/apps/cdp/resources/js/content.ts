import { __ } from '@/i18n';
import type { ContentButton, ContentKind, ContentPlatform } from '@/types/cdp';

// Banners and Pop-ups (D6) in words, as CDP hi-fi v1.0 `banner-model.js` has them. Call these during render, like __().

export const CONTENT_PLATFORMS: ContentPlatform[] = ['app', 'mini'];

/** The buttons a page opens (`banner-model.js` `CTAS`); a Voucher is the fourth. */
export const CONTENT_PAGES: ContentButton[] = ['menu', 'membership', 'app_download'];

export function contentPlatformLabel(platform: ContentPlatform): string {
    return platform === 'app' ? __('Mobile App') : __('Mini Program');
}

export function contentKindLabel(kind: ContentKind): string {
    return kind === 'banner' ? __('Banner') : __('Pop-up');
}

/** What the button opens, as the list's "Button: …" reads it. */
export function contentButtonLabel(button: ContentButton): string {
    return {
        menu: __('Menu'),
        membership: __('Membership'),
        app_download: __('App download'),
        voucher: __('A voucher'),
    }[button];
}

/** The button's own words on the phone: a Voucher's is "View voucher". */
export function contentButtonText(button: ContentButton | ''): string {
    return button === '' ? __('Choose a button') : button === 'voucher' ? __('View voucher') : contentButtonLabel(button);
}
