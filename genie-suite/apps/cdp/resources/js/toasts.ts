import { toast } from '@genie/ui/components/sonner';
import { router } from '@inertiajs/vue3';
import { __ } from '@/i18n';
import { embedded, forwardToast } from '@/records';
import type { Toast } from '@/types/cdp';

// Each toast once across pages: going back to a page that carried one does not show it again.
let shown: string | null = null;

/**
 * A saved change's toast (slice 9, D14), with its Undo, a page it links to, or, while the fake phone is on, a way to it. A record in a
 * slide-in's frame hands its toast to the window, which shows it over the page and the slide-in (v1.1 `slidein.js`):
 * its Undo is then posted from the window, and the slide-in reloads the record.
 */
export function showToast(next: Toast | null): void {
    if (!next || next.id === shown) {
        return;
    }

    shown = next.id;

    if (embedded) {
        forwardToast(next);

        return;
    }

    const undo = next.undo;
    const view = next.view;
    toast.success(next.message, {
        description: next.description ?? undefined,
        action: undo
            ? // Undo leaves the page as it was (its tab, a slide-in open over it): only its figures change.
              { label: __('Undo'), onClick: () => router.post(undo, {}, { preserveScroll: true, preserveState: true }) }
            : view
              ? { label: view.label, onClick: () => router.visit(view.href) }
              : next.fakePhone
              ? { label: __('Open Fake phone'), onClick: () => router.visit('/dev/fake-phone') }
              : undefined,
        duration: 8000,
    });
}

/**
 * A saved change's toast that its page shows, with Undo putting back what was there (CDP prototype v1.1 `BK.dialog`'s
 * undo, `test-phones.html` drop): the page knows what was there before, which the save it made does not return.
 */
export function undoToast(message: string, undo: () => void): void {
    toast.success(message, { action: { label: __('Undo'), onClick: undo }, duration: 8000 });
}

/**
 * An instant switch's toast (CDP prototype v1.1 `shell.js` `BK.sw`, Settings Rules S4): what was turned on or off, by
 * the switch's name, with Undo turning it back. The switch saves at once and its page shows the toast, since the save
 * itself returns none.
 */
export function switchToast(name: string, on: boolean, undo: () => void): void {
    toast.success(on ? __(':name turned on', { name }) : __(':name turned off', { name }), {
        action: { label: __('Undo'), onClick: undo },
        duration: 8000,
    });
}
