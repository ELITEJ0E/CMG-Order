import type { Component } from 'vue';
import { withPeriod } from '@/periodScope';

/** A page reached from a menu page, not in the menu, that the top bar's search still finds (prototype v1.1 `shell.js` `SUBPAGES`). */
export type RailSubpage = { label: string; href: string };

/** A page in the sidebar, and the pages under it that search finds. Labels are already translated. */
export type RailPage = { id: string; label: string; href: string; active: boolean; subpages?: RailSubpage[] };

/** A row in the sidebar: one page, or a group heading that opens its pages. */
export type RailGroup = { id: string; label: string; icon: Component } & (
    | { href: string; active: boolean; pages?: never }
    | { pages: RailPage[]; href?: never; active?: never }
);

/** The person in the sidebar's footer, and the Tenant at its top. */
export type RailUser = { name: string; email?: string | null; tenantName: string };

/** A group with no page the person may open is left out. */
export function visibleGroups(groups: RailGroup[]): RailGroup[] {
    return groups.filter((group) => !group.pages || group.pages.length > 0);
}

/**
 * The menu's links to period pages, with the period the tab last showed (`withPeriod`): v1.1 keeps one period for the
 * visit, so moving between its pages keeps the dates and the comparison. Search's page results are these links too.
 */
export function periodLinks(groups: RailGroup[], query: Record<string, string> | null): RailGroup[] {
    return groups.map((group) =>
        group.pages
            ? {
                  ...group,
                  pages: group.pages.map((page) => ({
                      ...page,
                      href: withPeriod(page.href, query),
                      ...(page.subpages ? { subpages: page.subpages.map((sub) => ({ ...sub, href: withPeriod(sub.href, query) })) } : {}),
                  })),
              }
            : { ...group, href: withPeriod(group.href, query) },
    );
}
