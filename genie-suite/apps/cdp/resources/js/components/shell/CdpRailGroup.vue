<script setup lang="ts">
import { SidebarMenuButton, SidebarMenuItem, useSidebar } from '@genie/ui/components/sidebar';
import { cn } from '@genie/ui/lib/utils';
import { Link } from '@inertiajs/vue3';
import { IconChevronDown } from '@tabler/icons-vue';
import { computed } from 'vue';
import type { RailGroup } from './rail';

/** One row of the sidebar: a page, or a group heading with its pages under it. */
const props = defineProps<{
    group: RailGroup;
    open: boolean;
}>();

const emit = defineEmits<{ toggle: [] }>();

const { state } = useSidebar();

const active = computed(() => (props.group.pages ? props.group.pages.some((page) => page.active) : props.group.active));

/** An open group marks its current page, not itself, its heading only white; a closed one (or the collapsed sidebar) marks the heading. */
const marked = computed(() => active.value && !(props.group.pages && props.open && state.value === 'expanded'));

// A row (38px, 14/600); the current one filled, with the yellow mark just outside the row.
const rowClass = cn(
    'relative h-[38px] gap-[11px] overflow-visible rounded-(--r-inner) px-3 text-[14px] font-semibold text-sidebar-foreground',
    'transition-[background,color] duration-[120ms]',
    'hover:bg-sidebar-hover hover:text-white',
    'data-[active=true]:bg-white/10 data-[active=true]:font-semibold data-[active=true]:text-white',
    'data-[active=true]:before:absolute data-[active=true]:before:top-2 data-[active=true]:before:-left-1.5 data-[active=true]:before:h-[22px] data-[active=true]:before:w-[3px] data-[active=true]:before:rounded-[2px] data-[active=true]:before:bg-(--beely-yellow)',
    'group-data-[collapsible=icon]:h-11! group-data-[collapsible=icon]:w-14! group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:px-0!',
    '[&>svg]:size-5',
);

// A page under a group (34px, 14/500); the current one filled and marked as a row is, its mark 18px tall.
const pageClass = cn(
    'relative flex h-[34px] items-center rounded-(--r-inner) pr-3 pl-[43px] text-[14px] font-medium text-(--rail-ink3)',
    'transition-[background,color] duration-[120ms] hover:bg-sidebar-hover hover:text-white',
    'aria-[current=page]:bg-white/10 aria-[current=page]:font-semibold aria-[current=page]:text-white',
    'aria-[current=page]:before:absolute aria-[current=page]:before:top-2 aria-[current=page]:before:-left-1.5 aria-[current=page]:before:h-[18px] aria-[current=page]:before:w-[3px] aria-[current=page]:before:rounded-[2px] aria-[current=page]:before:bg-(--beely-yellow)',
);
</script>

<template>
    <SidebarMenuItem>
        <SidebarMenuButton :tooltip="group.label" :is-active="marked" :class="[rowClass, active && !marked && 'text-white']" as-child>
            <button
                v-if="group.pages"
                type="button"
                :aria-expanded="open"
                :aria-controls="`rail-group-${group.id}`"
                :data-test="`rail-group-${group.id}`"
                @click="emit('toggle')"
            >
                <component :is="group.icon" class="shrink-0" aria-hidden="true" />
                <span class="truncate group-data-[collapsible=icon]:hidden">{{ group.label }}</span>
                <IconChevronDown
                    :class="
                        cn(
                            'ml-auto size-4! shrink-0 opacity-70 transition-transform duration-[120ms] group-data-[collapsible=icon]:hidden',
                            !open && '-rotate-90',
                        )
                    "
                    aria-hidden="true"
                />
            </button>
            <Link v-else :href="group.href" :aria-current="group.active ? 'page' : undefined" :data-test="`rail-page-${group.id}`">
                <component :is="group.icon" class="shrink-0" aria-hidden="true" />
                <span class="truncate group-data-[collapsible=icon]:hidden">{{ group.label }}</span>
            </Link>
        </SidebarMenuButton>

        <ul v-if="group.pages && open" :id="`rail-group-${group.id}`" class="mt-0.5 flex flex-col gap-0.5 group-data-[collapsible=icon]:hidden">
            <li v-for="page in group.pages" :key="page.id">
                <Link :href="page.href" :class="pageClass" :aria-current="page.active ? 'page' : undefined" :data-test="`rail-page-${page.id}`">
                    <span class="truncate">{{ page.label }}</span>
                </Link>
            </li>
        </ul>
    </SidebarMenuItem>
</template>
