import type { Component } from 'vue';

/** A record's identity tile colour (`id-tile--<kind>`): the coloured kinds, and the grey one that takes any icon. */
export type IdTileKind = 'seg' | 'camp' | 'auto' | 'vch' | 'tier' | 'grey';

/**
 * Where a record or a builder belongs, for the top bar (CDP prototype v1.1 `shell.js` `trailOf`): "All Segments /
 * [tile] Segment", the list linked. A record page names the record too, shown once its header has scrolled away; a
 * builder has no name there, and its trail is the page's heading. Labels are already translated.
 */
export type PageTrail = {
    /** The list it belongs to, as the side menu names it. */
    list: string;
    href: string;
    /** What it is: Segment, Voucher, Order. */
    kind: string;
    tile: IdTileKind;
    icon: Component;
    /** A record page's record, as its header names it. */
    name?: string;
};
