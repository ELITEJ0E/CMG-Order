<script setup lang="ts">
import type { AppNavItem, AppShellUser } from '@genie/ui/components/app-shell';
import {
    Avatar,
    AvatarFallback,
    AvatarImage,
} from '@genie/ui/components/avatar';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@genie/ui/components/dropdown-menu';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarRail,
    useSidebar,
} from '@genie/ui/components/sidebar';
import { cn } from '@genie/ui/lib/utils';
import { Link } from '@inertiajs/vue3';
import {
    IconChevronDown,
    IconChevronUp,
    IconExternalLink,
    IconLogout,
} from '@tabler/icons-vue';
import { computed, reactive } from 'vue';
import BeelyMark from '@/components/ask/BeelyMark.vue';
import { __ } from '@/i18n';

/** The person in the rail's footer, and the Tenant at its top. */
export type RailUser = AppShellUser & {
    tenantName?: string | null;
    /** The Tenant's outlets trading today; no line when unknown. */
    outletCount?: number | null;
};

/**
 * The Dashboard's rail (hi-fi v0.1 `.u1-ks-rail`): the Tenant, the pages with
 * their groups, the person's menu and "powered by". 248px wide, 72px as icons;
 * the toggle is in the top bar.
 */
const props = defineProps<{
    navItems: AppNavItem[];
    user: RailUser;
    /** Where signing out posts to. */
    logoutHref: string;
    /** The identity provider's account page; no "Manage account" item when omitted. */
    accountUrl?: string | null;
}>();

defineSlots<{
    /** The Tenant's logo, dark, on a 36px white tile (hi-fi v1.2). */
    logo?: () => unknown;
    'user-menu-items'?: () => unknown;
}>();

const { setOpen, isMobile, state } = useSidebar();

/**
 * A group's heading opens and closes its pages. Every group starts open, as
 * drawn, so the pages under it show; one closed by hand stays closed.
 */
const groupClosed = reactive<Record<string, boolean>>({});

function isGroupOpen(item: AppNavItem): boolean {
    return !groupClosed[item.id];
}

function toggleGroup(item: AppNavItem): void {
    // The icon rail has no room for the pages, so it widens to show them.
    if (state.value === 'collapsed') {
        setOpen(true);
        groupClosed[item.id] = false;

        return;
    }

    groupClosed[item.id] = isGroupOpen(item);
}

const outletLine = computed(() => {
    const count = props.user.outletCount;

    if (count === null || count === undefined) {
        return null;
    }

    return count === 1
        ? __('1 outlet')
        : __(':count outlets', { count: String(count) });
});

const initials = computed(
    () =>
        props.user.initials ||
        props.user.name
            .split(/\s+/)
            .filter(Boolean)
            .map((part) => part.charAt(0))
            .join('')
            .slice(0, 2)
            .toUpperCase(),
);

const rowClass = cn(
    'relative h-[38px] gap-[11px] overflow-visible rounded-(--r-inner) px-3 text-[14px] font-semibold text-sidebar-foreground',
    'transition-[background,color] duration-[120ms]',
    'hover:bg-sidebar-hover hover:text-white',
    'data-[active=true]:bg-white/10 data-[active=true]:font-semibold data-[active=true]:text-white',
    // The active page's yellow mark, just outside the row.
    'data-[active=true]:before:absolute data-[active=true]:before:top-2 data-[active=true]:before:-left-1.5 data-[active=true]:before:h-[22px] data-[active=true]:before:w-[3px] data-[active=true]:before:rounded-[2px] data-[active=true]:before:bg-(--beely-yellow)',
    'group-data-[collapsible=icon]:h-11! group-data-[collapsible=icon]:w-14! group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:px-0!',
    '[&>svg]:size-5',
);

// A sub-item (hi-fi v1.2): 34px; the current one filled and marked as a
// top-level row, its mark 18px tall.
const childClass = cn(
    'relative flex h-[34px] items-center rounded-(--r-inner) pr-3 pl-[43px] text-[14px] font-medium text-(--rail-ink3)',
    'transition-[background,color] duration-[120ms] hover:bg-sidebar-hover hover:text-white',
    'aria-[current=page]:bg-white/10 aria-[current=page]:font-semibold aria-[current=page]:text-white',
    'aria-[current=page]:before:absolute aria-[current=page]:before:top-2 aria-[current=page]:before:-left-1.5 aria-[current=page]:before:h-[18px] aria-[current=page]:before:w-[3px] aria-[current=page]:before:rounded-[2px] aria-[current=page]:before:bg-(--beely-yellow)',
);
</script>

<template>
    <!-- md:absolute, not the Sidebar's fixed: the rail sits on the page as the pane does, so it moves with the
         page's overscroll bounce instead of staying still beside it (hi-fi v1.2, whose rail is in the flow). -->
    <Sidebar
        variant="inset"
        collapsible="icon"
        class="z-auto px-1 py-3 md:absolute"
    >
        <SidebarHeader
            class="px-2 pt-2 pb-6 group-data-[collapsible=icon]:px-1"
        >
            <div
                class="flex items-center gap-3 group-data-[collapsible=icon]:justify-center"
            >
                <span
                    class="grid size-9 shrink-0 place-items-center overflow-hidden rounded-(--r-inner) bg-white p-[3px] shadow-(--el-knob)"
                >
                    <slot name="logo" />
                </span>
                <span
                    class="flex min-w-0 flex-col group-data-[collapsible=icon]:hidden"
                >
                    <b
                        class="truncate text-[15px] leading-[19px] font-bold text-white"
                        >{{ user.tenantName }}</b
                    >
                    <span
                        v-if="outletLine"
                        class="truncate text-[13px] leading-4 font-medium text-(--rail-ink3)"
                        data-test="rail-outlet-count"
                        >{{ outletLine }}</span
                    >
                </span>
            </div>
        </SidebarHeader>

        <SidebarContent
            class="hide-scrollbar flex-1 overflow-x-hidden px-2 group-data-[collapsible=icon]:px-1"
        >
            <SidebarMenu class="flex flex-col gap-0.5">
                <SidebarMenuItem v-for="item in navItems" :key="item.id">
                    <SidebarMenuButton
                        :tooltip="item.tooltip ?? item.label"
                        :is-active="
                            item.active &&
                            !(
                                item.children?.length &&
                                isGroupOpen(item) &&
                                state === 'expanded'
                            )
                        "
                        :disabled="item.disabled"
                        :class="
                            cn(
                                rowClass,
                                item.disabled &&
                                    'cursor-default opacity-40 hover:bg-transparent',
                            )
                        "
                        as-child
                    >
                        <button
                            v-if="item.children?.length"
                            type="button"
                            :aria-expanded="isGroupOpen(item)"
                            :aria-controls="`dashboard-nav-group-${item.id}`"
                            @click="toggleGroup(item)"
                        >
                            <component
                                :is="item.icon"
                                class="shrink-0"
                                aria-hidden="true"
                            />
                            <span
                                class="truncate group-data-[collapsible=icon]:hidden"
                                >{{ item.label }}</span
                            >
                            <IconChevronDown
                                :class="
                                    cn(
                                        'ml-auto size-4! shrink-0 opacity-70 transition-transform duration-[120ms] group-data-[collapsible=icon]:hidden',
                                        !isGroupOpen(item) && '-rotate-90',
                                    )
                                "
                                aria-hidden="true"
                            />
                        </button>
                        <Link v-else :href="item.href">
                            <component
                                :is="item.icon"
                                class="shrink-0"
                                aria-hidden="true"
                            />
                            <span
                                class="truncate group-data-[collapsible=icon]:hidden"
                                >{{ item.label }}</span
                            >
                        </Link>
                    </SidebarMenuButton>
                    <ul
                        v-if="item.children?.length && isGroupOpen(item)"
                        :id="`dashboard-nav-group-${item.id}`"
                        class="mt-0.5 flex flex-col gap-0.5 group-data-[collapsible=icon]:hidden"
                    >
                        <li v-for="child in item.children" :key="child.id">
                            <Link
                                :href="child.href"
                                :class="childClass"
                                :aria-current="
                                    child.active ? 'page' : undefined
                                "
                            >
                                <span class="truncate">{{ child.label }}</span>
                            </Link>
                        </li>
                    </ul>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarContent>

        <SidebarFooter
            class="mt-auto gap-0 px-2 pt-3 pb-1 group-data-[collapsible=icon]:px-1"
        >
            <SidebarMenu>
                <SidebarMenuItem>
                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <SidebarMenuButton
                                class="h-auto gap-[9px] rounded-(--r-inner) px-2.5 py-[7px] text-(--rail-ink) group-data-[collapsible=icon]:w-14! group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:px-0! hover:bg-sidebar-hover hover:text-(--rail-ink) data-[state=open]:bg-sidebar-hover data-[state=open]:text-(--rail-ink)"
                                :tooltip="user.name"
                                data-test="user-menu"
                            >
                                <Avatar class="size-7 shrink-0 rounded-full">
                                    <AvatarImage
                                        v-if="user.avatar"
                                        :src="user.avatar"
                                        :alt="user.name"
                                    />
                                    <AvatarFallback
                                        class="rounded-full bg-(--beely-yellow) text-[13px] font-bold text-(--ink)"
                                    >
                                        {{ initials }}
                                    </AvatarFallback>
                                </Avatar>
                                <span
                                    class="grid min-w-0 flex-1 text-left leading-[1.2] group-data-[collapsible=icon]:hidden"
                                >
                                    <b class="truncate text-[14px] font-bold">{{
                                        user.name
                                    }}</b>
                                    <span
                                        v-if="user.role || user.email"
                                        class="truncate text-[12px] font-medium text-(--rail-ink3)"
                                        >{{ user.role || user.email }}</span
                                    >
                                </span>
                                <IconChevronUp
                                    class="ml-auto size-4! text-(--rail-ink3) group-data-[collapsible=icon]:hidden"
                                    aria-hidden="true"
                                />
                            </SidebarMenuButton>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent
                            class="min-w-56 rounded-(--r-card)"
                            :side="isMobile ? 'bottom' : 'top'"
                            align="start"
                            :side-offset="8"
                        >
                            <DropdownMenuGroup
                                v-if="accountUrl || $slots['user-menu-items']"
                            >
                                <DropdownMenuItem v-if="accountUrl" as-child>
                                    <a
                                        :href="accountUrl"
                                        data-test="manage-account"
                                    >
                                        <IconExternalLink />
                                        {{ __('Manage account') }}
                                    </a>
                                </DropdownMenuItem>
                                <slot name="user-menu-items" />
                            </DropdownMenuGroup>
                            <DropdownMenuSeparator
                                v-if="accountUrl || $slots['user-menu-items']"
                            />
                            <DropdownMenuItem as-child>
                                <Link
                                    :href="logoutHref"
                                    method="post"
                                    as="button"
                                    class="w-full cursor-pointer"
                                    data-test="log-out"
                                >
                                    <IconLogout />
                                    {{ __('Log out') }}
                                </Link>
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </SidebarMenuItem>
            </SidebarMenu>

            <!-- hi-fi v1.2 `.u1-pb`: the Beely mark in white, 17 × 15 (`h-auto`: the drawing's own shape, not a square), then
     "powered by beely" in lower case. -->
            <p
                class="mt-3 flex items-center gap-2 border-t border-sidebar-border px-2 pt-3 text-(length:--fs-xs) tracking-[0.01em] text-(--rail-ink3) group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:px-0"
            >
                <BeelyMark
                    pose="mark-white"
                    :size="17"
                    class="h-auto shrink-0"
                />
                <span class="group-data-[collapsible=icon]:hidden">
                    {{ __('powered by') }}
                    <b class="font-bold text-white">beely</b>
                </span>
            </p>
        </SidebarFooter>

        <SidebarRail :label="__('Toggle sidebar')" />
    </Sidebar>
</template>
