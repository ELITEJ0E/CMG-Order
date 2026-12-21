<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { IconChevronDown, IconChevronLeft, IconChevronRight, IconSparkles } from '@tabler/icons-vue';
import { computed, reactive, watch } from 'vue';
import { cn } from '../../lib/utils';
import { Button } from '../button';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
    SidebarRail,
    useSidebar,
} from '../sidebar';
import NavUser from './NavUser.vue';
import type { AppNavItem, AppShellLabels, AppShellUser } from './index';

const props = defineProps<{
    navItems: AppNavItem[];
    /** A second group under a divider, such as the Dashboard's Ask Beely. */
    secondaryNavItems?: AppNavItem[];
    user: AppShellUser;
    labels: AppShellLabels;
    logoutHref: string;
    accountUrl?: string | null;
}>();

defineSlots<{
    /** The top of the expanded rail: a logo or the Tenant name. */
    brand?: () => unknown;
    /** The top of the collapsed rail: a small mark. */
    monogram?: () => unknown;
    'user-menu-items'?: () => unknown;
}>();

const { state, toggleSidebar, setOpen } = useSidebar();

/** The items split where one starts a section: each section is its own list, under its caption. */
const sections = computed(() => {
    const result: { id: string; caption?: string; items: AppNavItem[] }[] = [];

    for (const item of props.navItems) {
        if (item.section || result.length === 0) {
            result.push({ id: item.id, caption: item.section, items: [] });
        }

        result[result.length - 1].items.push(item);
    }

    return result;
});

/**
 * An item with children is a group: its heading opens and closes the list of
 * its pages instead of loading one. A group is open while one of its pages is
 * showing, unless it was opened or closed by hand.
 */
const groupOpenByHand = reactive<Record<string, boolean>>({});

function isGroupOpen(item: AppNavItem): boolean {
    return groupOpenByHand[item.id] ?? item.active;
}

function toggleGroup(item: AppNavItem): void {
    // The icon rail has no room for the pages, so it widens to show them.
    if (state.value === 'collapsed') {
        setOpen(true);
        groupOpenByHand[item.id] = true;

        return;
    }

    groupOpenByHand[item.id] = !isGroupOpen(item);
}

// Arriving on a group's page opens that group again.
watch(
    () => props.navItems.filter((item) => item.active).map((item) => item.id).join(),
    () => {
        for (const item of props.navItems) {
            if (item.active) {
                delete groupOpenByHand[item.id];
            }
        }
    },
);

const navButtonClass = cn(
    'h-auto gap-[11px] rounded-lg px-3 py-2 text-[14px] font-semibold text-sidebar-foreground',
    'transition-[background,color] duration-[120ms]',
    'hover:bg-sidebar-hover hover:text-sidebar-primary-foreground',
    'data-[active=true]:bg-sidebar-accent data-[active=true]:font-bold data-[active=true]:text-sidebar-accent-foreground',
    'group-data-[collapsible=icon]:size-10! group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:px-0!',
    '[&_.midfi-nav-icon]:size-[18px]',
);

const subButtonClass = cn(
    'h-8 rounded-md px-3 text-[13px] font-medium text-sidebar-foreground/75',
    'hover:bg-sidebar-hover hover:text-sidebar-primary-foreground',
    'data-[active=true]:bg-sidebar-hover data-[active=true]:font-semibold data-[active=true]:text-sidebar-primary-foreground',
);
</script>

<template>
    <Sidebar collapsible="icon" class="z-(--z-index-sidebar) border-sidebar-border">
        <SidebarHeader
            class="border-b border-sidebar-border px-3 pt-4 pb-4 group-data-[collapsible=icon]:flex group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:border-b group-data-[collapsible=icon]:px-0"
        >
            <div :class="cn('flex w-full items-center justify-between gap-2', state === 'collapsed' && 'hidden')">
                <slot name="brand" />
                <Button
                    variant="ghost"
                    size="icon-sm"
                    class="shrink-0 text-sidebar-foreground/60"
                    :aria-label="labels.collapseSidebar"
                    @click="toggleSidebar"
                >
                    <IconChevronLeft class="size-icon-sm" />
                </Button>
            </div>

            <div :class="cn('hidden w-full flex-col items-center', state === 'collapsed' && 'flex')">
                <slot name="monogram" />
                <Button
                    variant="ghost"
                    size="icon-sm"
                    class="mt-2 text-sidebar-foreground"
                    :aria-label="labels.expandSidebar"
                    @click="toggleSidebar"
                >
                    <IconChevronRight class="size-icon-sm" />
                </Button>
            </div>
        </SidebarHeader>

        <SidebarContent class="hide-scrollbar flex-1 overflow-x-hidden px-1 pt-3">
            <p
                v-if="labels.menu"
                class="mb-[5px] px-3 text-[10px] font-bold tracking-[0.09em] text-sidebar-foreground/55 uppercase group-data-[collapsible=icon]:hidden"
            >
                {{ labels.menu }}
            </p>
            <div
                v-for="(section, index) in sections"
                :key="section.id"
                :class="index > 0 && 'mt-4 border-t border-sidebar-border pt-3'"
                :data-test="`nav-section-${section.id}`"
            >
                <p
                    v-if="section.caption"
                    :id="`app-nav-section-${section.id}`"
                    class="mb-[5px] px-3 text-[10px] font-bold tracking-[0.09em] text-sidebar-foreground/55 uppercase group-data-[collapsible=icon]:hidden"
                >
                    {{ section.caption }}
                </p>
                <SidebarMenu class="flex flex-col gap-[3px]" :aria-labelledby="section.caption ? `app-nav-section-${section.id}` : undefined">
                    <SidebarMenuItem v-for="item in section.items" :key="item.id">
                        <SidebarMenuButton
                            :tooltip="item.tooltip ?? item.label"
                            :is-active="item.active"
                            :disabled="item.disabled"
                            :class="cn(navButtonClass, item.disabled && 'cursor-default opacity-40 hover:bg-transparent')"
                            as-child
                        >
                            <button
                                v-if="item.children?.length"
                                type="button"
                                class="flex w-full items-center gap-3"
                                :aria-expanded="isGroupOpen(item)"
                                :aria-controls="`app-nav-group-${item.id}`"
                                @click="toggleGroup(item)"
                            >
                                <component :is="item.icon" class="midfi-nav-icon shrink-0" />
                                <span class="truncate group-data-[collapsible=icon]:hidden">{{ item.label }}</span>
                                <IconChevronDown
                                    :class="
                                        cn(
                                            'ml-auto size-4 shrink-0 opacity-60 transition-transform duration-[120ms] group-data-[collapsible=icon]:hidden',
                                            isGroupOpen(item) && 'rotate-180',
                                        )
                                    "
                                    aria-hidden="true"
                                />
                            </button>
                            <Link v-else :href="item.href" class="flex w-full items-center gap-3">
                                <component :is="item.icon" class="midfi-nav-icon shrink-0" />
                                <span class="truncate group-data-[collapsible=icon]:hidden">{{ item.label }}</span>
                                <span
                                    v-if="item.badge"
                                    class="ml-auto rounded border border-sidebar-border bg-sidebar-accent px-1.5 py-0.5 text-[10px] font-bold text-sidebar-foreground/50 group-data-[collapsible=icon]:hidden"
                                >
                                    {{ item.badge }}
                                </span>
                            </Link>
                        </SidebarMenuButton>
                        <SidebarMenuSub
                            v-if="item.children?.length && isGroupOpen(item)"
                            :id="`app-nav-group-${item.id}`"
                            class="mt-[3px] mr-0 mb-1"
                        >
                            <SidebarMenuSubItem v-for="child in item.children" :key="child.id">
                                <SidebarMenuSubButton :is-active="child.active" :class="subButtonClass" as-child>
                                    <Link :href="child.href" :aria-current="child.active ? 'page' : undefined">
                                        <span>{{ child.label }}</span>
                                    </Link>
                                </SidebarMenuSubButton>
                            </SidebarMenuSubItem>
                        </SidebarMenuSub>
                    </SidebarMenuItem>
                </SidebarMenu>
            </div>

            <div v-if="secondaryNavItems?.length" class="mt-4 border-t border-sidebar-border pt-3">
                <SidebarMenu class="flex flex-col gap-0.5">
                    <SidebarMenuItem v-for="item in secondaryNavItems" :key="item.id">
                        <SidebarMenuButton
                            :tooltip="item.tooltip ?? item.label"
                            :is-active="item.active"
                            :disabled="item.disabled"
                            :class="cn(navButtonClass, item.disabled && 'cursor-default opacity-40 hover:bg-transparent')"
                            as-child
                        >
                            <Link :href="item.href" class="flex w-full items-center gap-3">
                                <component :is="item.icon" class="midfi-nav-icon shrink-0" />
                                <span class="truncate group-data-[collapsible=icon]:hidden">{{ item.label }}</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </div>
        </SidebarContent>

        <SidebarFooter class="mt-auto gap-0 px-2 pt-3 pb-4 group-data-[collapsible=icon]:px-2">
            <NavUser :user="user" :labels="labels" :logout-href="logoutHref" :account-url="accountUrl">
                <template v-if="$slots['user-menu-items']" #menu-items>
                    <slot name="user-menu-items" />
                </template>
            </NavUser>

            <p
                class="midfi-genie-by flex items-center gap-1.5 px-2 pt-3 group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:px-0"
                :title="labels.poweredByTitle"
            >
                <IconSparkles class="size-3 shrink-0 opacity-85 group-data-[collapsible=icon]:opacity-85" aria-hidden="true" />
                <span class="group-data-[collapsible=icon]:hidden">
                    {{ labels.poweredBy }}
                    <b class="font-extrabold text-sidebar-primary-foreground">Genie</b>
                </span>
            </p>
        </SidebarFooter>

        <SidebarRail :label="labels.toggleSidebar" />
    </Sidebar>
</template>
