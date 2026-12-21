<script setup lang="ts">
import { Avatar, AvatarFallback } from '@genie/ui/components/avatar';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@genie/ui/components/dropdown-menu';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem, SidebarRail, useSidebar } from '@genie/ui/components/sidebar';
import { Link, usePage } from '@inertiajs/vue3';
import { IconChevronUp, IconExternalLink, IconLogout } from '@tabler/icons-vue';
import { computed, ref, watch } from 'vue';
import beelyMarkWhite from '@/../images/beely-mark-white.svg';
import { __ } from '@/i18n';
import CdpRailGroup from './CdpRailGroup.vue';
import type { RailGroup, RailUser } from './rail';

/**
 * The CDP's sidebar, as the design system draws it (the Dashboard's sidebar; CDP hi-fi v1.0 `shell.js`): the Tenant, the
 * pages in their groups, Settings above the person's menu, and "powered by beely". 248px wide, 72px as icons; the
 * toggle is in the top bar.
 */
const props = defineProps<{
    groups: RailGroup[];
    footerGroups: RailGroup[];
    user: RailUser;
    logoutHref: string;
    accountUrl?: string | null;
}>();

defineSlots<{
    /** More of the person's menu, above Sign out. */
    'user-menu-items'?: () => unknown;
}>();

const { setOpen, isMobile, state } = useSidebar();

/**
 * One group open at a time (CDP prototype v1.1 `shell.js` `oneGroup`): the current page's group opens on each page, and
 * opening another closes it. Closing the open group leaves none open until the next page.
 */
const page = usePage();

function currentGroup(): string | null {
    return [...props.groups, ...props.footerGroups].find((group) => group.pages?.some((row) => row.active))?.id ?? null;
}

const openGroup = ref<string | null>(currentGroup());

watch(
    () => page.url,
    () => (openGroup.value = currentGroup()),
);

function isOpen(group: RailGroup): boolean {
    return openGroup.value === group.id;
}

function toggle(group: RailGroup): void {
    // The collapsed sidebar has no room for the pages, so it widens to show them.
    if (state.value === 'collapsed') {
        setOpen(true);
        openGroup.value = group.id;

        return;
    }

    openGroup.value = isOpen(group) ? null : group.id;
}

const initials = computed(() =>
    props.user.name
        .split(/\s+/)
        .filter(Boolean)
        .map((part) => part.charAt(0))
        .join('')
        .slice(0, 2)
        .toUpperCase(),
);
</script>

<template>
    <!-- md:absolute, not the Sidebar's fixed: the sidebar moves with the page's overscroll bounce, as the pane does. -->
    <Sidebar variant="inset" collapsible="icon" class="z-auto px-1 py-3 md:absolute" data-test="rail">
        <SidebarHeader class="px-2 pt-2 pb-6 group-data-[collapsible=icon]:px-1">
            <div class="flex items-center gap-3 group-data-[collapsible=icon]:justify-center">
                <!-- The Tenant's initial on the white tile where its logo goes; the CDP has no Tenant logo yet. -->
                <span
                    class="grid size-9 shrink-0 place-items-center rounded-(--r-inner) bg-white p-[3px] text-[15px] font-extrabold text-(--ink) shadow-(--el-knob)"
                    aria-hidden="true"
                    >{{ user.tenantName.charAt(0) }}</span
                >
                <span class="flex min-w-0 flex-col group-data-[collapsible=icon]:hidden">
                    <b class="truncate text-[15px] leading-[19px] font-bold text-white" data-test="tenant-name">{{ user.tenantName }}</b>
                    <span class="truncate text-[12px] leading-4 font-[660] text-(--rail-ink3)">{{ __('Customer Data Platform') }}</span>
                </span>
            </div>
        </SidebarHeader>

        <SidebarContent class="hide-scrollbar flex-1 overflow-x-hidden px-2 group-data-[collapsible=icon]:px-1">
            <SidebarMenu class="flex flex-col gap-0.5">
                <CdpRailGroup v-for="group in groups" :key="group.id" :group="group" :open="isOpen(group)" @toggle="toggle(group)" />
            </SidebarMenu>
        </SidebarContent>

        <SidebarFooter class="mt-auto gap-0 px-2 pt-3 pb-1 group-data-[collapsible=icon]:px-1">
            <SidebarMenu v-if="footerGroups.length" class="mb-3 flex flex-col gap-0.5">
                <CdpRailGroup v-for="group in footerGroups" :key="group.id" :group="group" :open="isOpen(group)" @toggle="toggle(group)" />
            </SidebarMenu>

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
                                    <AvatarFallback class="rounded-full bg-(--beely-yellow) text-[13px] font-bold text-(--ink)">{{ initials }}</AvatarFallback>
                                </Avatar>
                                <span class="grid min-w-0 flex-1 text-left leading-[1.2] group-data-[collapsible=icon]:hidden">
                                    <b class="truncate text-[14px] font-bold">{{ user.name }}</b>
                                    <span v-if="user.email" class="truncate text-[12px] font-medium text-(--rail-ink3)">{{ user.email }}</span>
                                </span>
                                <IconChevronUp class="ml-auto size-4! text-(--rail-ink3) group-data-[collapsible=icon]:hidden" aria-hidden="true" />
                            </SidebarMenuButton>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent class="min-w-56 rounded-(--r-card)" :side="isMobile ? 'bottom' : 'top'" align="start" :side-offset="8">
                            <DropdownMenuGroup v-if="accountUrl || $slots['user-menu-items']">
                                <DropdownMenuItem v-if="accountUrl" as-child>
                                    <a :href="accountUrl" data-test="manage-account">
                                        <IconExternalLink />
                                        {{ __('Manage account') }}
                                    </a>
                                </DropdownMenuItem>
                                <slot name="user-menu-items" />
                            </DropdownMenuGroup>
                            <DropdownMenuSeparator v-if="accountUrl || $slots['user-menu-items']" />
                            <DropdownMenuItem as-child>
                                <Link :href="logoutHref" method="post" as="button" class="w-full cursor-pointer" data-test="log-out">
                                    <IconLogout />
                                    {{ __('Sign out') }}
                                </Link>
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </SidebarMenuItem>
            </SidebarMenu>

            <!-- The Beely mark in white, 17px wide, then "powered by beely" in lower case (the design system). -->
            <p
                class="mt-3 flex items-center gap-2 border-t border-sidebar-border px-2 pt-3 text-(length:--fs-xs) tracking-[0.01em] text-(--rail-ink3) group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:px-0"
            >
                <img :src="beelyMarkWhite" alt="" width="17" class="h-auto shrink-0" />
                <span class="group-data-[collapsible=icon]:hidden">
                    {{ __('powered by') }}
                    <b class="font-bold text-white">beely</b>
                </span>
            </p>
        </SidebarFooter>

        <SidebarRail :label="__('Toggle sidebar')" />
    </Sidebar>
</template>
