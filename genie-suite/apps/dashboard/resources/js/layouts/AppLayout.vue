<script setup lang="ts">
import type { AppNavChild, AppNavItem } from '@genie/ui/components/app-shell';
import { DropdownMenuItem } from '@genie/ui/components/dropdown-menu';
import { Toaster } from '@genie/ui/components/sonner';
import { usePage } from '@inertiajs/vue3';
import { IconSettings } from '@tabler/icons-vue';
import { computed, ref } from 'vue';
import DetailSlideIn from '@/components/detail/DetailSlideIn.vue';
import DashboardShell from '@/components/layout/DashboardShell.vue';
import ToolPanelHost from '@/components/layout/ToolPanelHost.vue';
import TopbarActions from '@/components/layout/TopbarActions.vue';
import UserSettingsModal from '@/components/layout/UserSettingsModal.vue';
import type { SettingsSection } from '@/components/layout/UserSettingsModal.vue';
import { useBackTrail } from '@/composables/useBackTrail';
import { useDashboardFilters } from '@/composables/useDashboardFilters';
import { useToolPanel } from '@/composables/useToolPanel';
import {
    childMatch,
    railItems,
    pageTitleForPath,
    pathWithin,
} from '@/data/navigation';
import { __ } from '@/i18n';
import { logout } from '@/routes';
import type { Auth } from '@/types/auth';
import type { NavChild, NavItem } from '@/types/navigation';

interface AuthUser {
    name: string;
    email?: string | null;
    initials?: string | null;
    avatar?: string | null;
    tenantName?: string | null;
    tenantInitial?: string | null;
    outletCount?: number | null;
    role?: string | null;
}

const props = withDefaults(
    defineProps<{
        /**
         * A record page's own name, such as the outlet or the item, set through the
         * page's `defineOptions({ layout })`. Other pages take theirs from the path.
         */
        title?: string;
        /** What kind of record the page is, such as "Outlet Details"; translated here. */
        subtitle?: string;
        /**
         * The path of the page this one sits under. The top bar's Back
         * returns to the page the person came from, or here when the visit
         * started on this page; either way it keeps the filters.
         */
        back?: string;
        /** 1680px wide (the default) rather than 1440px. */
        wideContent?: boolean;
    }>(),
    {
        wideContent: true,
    },
);

const page = usePage<{
    features?: { cdp?: boolean };
    auth: Omit<Auth, 'user'> & { user: AuthUser | null };
}>();

const { href: scopedHref } = useDashboardFilters();
const { active: activeTool, foldsRail } = useToolPanel();

const currentPath = computed(() => page.url.split('?')[0] || '/');

/** Nav links keep the current filters. */
function navHref(href: string, disabled?: boolean): string {
    return disabled || !href.startsWith('/') ? href : scopedHref(href);
}

function isActive(item: NavItem): boolean {
    if (item.href === '/') {
        return currentPath.value === '/';
    }

    return (item.activePrefixes ?? [item.href]).some((prefix) =>
        pathWithin(currentPath.value, prefix),
    );
}

function toShellChildren(children: NavChild[]): AppNavChild[] {
    const matches = children.map((child) =>
        childMatch(currentPath.value, child),
    );
    const closest = Math.max(0, ...matches);

    return children.map((child, index) => ({
        id: child.id,
        label: __(child.label),
        href: navHref(child.href),
        active: closest > 0 && matches[index] === closest,
    }));
}

function toShellItem(item: NavItem): AppNavItem {
    const label = __(item.label);

    return {
        id: item.id,
        label,
        icon: item.icon,
        href: navHref(item.href, item.disabled),
        active: isActive(item),
        tooltip: item.badge
            ? `${label}, ${item.badge.toLowerCase()} phase`
            : undefined,
        badge: item.badge,
        disabled: item.disabled,
        children: item.children && toShellChildren(item.children),
    };
}

const shellNavItems = computed(() =>
    railItems(page.props.features?.cdp ?? false).map(toShellItem),
);

const accountUrl = computed(() =>
    page.props.auth.mode === 'sso' ? page.props.auth.accountUrl : null,
);

const settingsOpen = ref(false);
const settingsSection = ref<SettingsSection>('profile');

const pageTitle = computed(
    () => props.title || __(pageTitleForPath(currentPath.value)),
);
const { previous: previousPage } = useBackTrail();
const backHref = computed(() =>
    props.back ? scopedHref(previousPage.value ?? props.back) : undefined,
);
const pageSubtitle = computed(() =>
    props.subtitle ? __(props.subtitle) : undefined,
);

const resolvedUser = computed(() => {
    const authUser = page.props.auth.user;

    return {
        name: authUser?.name ?? 'User',
        email: authUser?.email ?? null,
        avatar: authUser?.avatar ?? null,
        initials: authUser?.initials ?? null,
        tenantName: authUser?.tenantName ?? null,
        outletCount: authUser?.outletCount ?? null,
        role: authUser?.role ?? 'CEO',
    };
});
</script>

<template>
    <DashboardShell
        data-page-export-root
        :title="pageTitle"
        :subtitle="pageSubtitle"
        :back-href="backHref"
        :nav-items="shellNavItems"
        :user="resolvedUser"
        :logout-href="logout().url"
        :account-url="accountUrl"
        :wide-content="props.wideContent"
        :aside-open="activeTool !== null"
        :fold-rail="activeTool !== null && foldsRail"
    >
        <template #logo>
            <img
                src="/brand/logo-dark.png"
                :alt="resolvedUser.tenantName ?? ''"
                class="size-full object-contain"
            />
        </template>

        <template #title-end>
            <!-- A page's controls after the title, such as Customise on My Dashboard, teleported here. -->
            <div id="page-title-end" class="contents" />
        </template>

        <template #actions>
            <TopbarActions :page-title="pageTitle" />
        </template>

        <template #user-menu-items>
            <DropdownMenuItem @click="settingsOpen = true">
                <IconSettings />
                {{ __('Settings') }}
            </DropdownMenuItem>
        </template>

        <div data-midfi-content class="min-w-0 flex-1">
            <slot />
        </div>

        <template #aside>
            <ToolPanelHost />
        </template>
    </DashboardShell>
    <UserSettingsModal
        v-model:open="settingsOpen"
        v-model:section="settingsSection"
        :user="resolvedUser"
        :local-account="!accountUrl"
    />
    <DetailSlideIn />
    <Toaster />
</template>
