<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { IconChevronUp, IconExternalLink, IconLogout } from '@tabler/icons-vue';
import { computed } from 'vue';
import { Avatar, AvatarFallback, AvatarImage } from '../avatar';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '../dropdown-menu';
import { SidebarMenu, SidebarMenuButton, SidebarMenuItem, useSidebar } from '../sidebar';
import type { AppShellLabels, AppShellUser } from './index';

const props = defineProps<{
    user: AppShellUser;
    labels: Pick<AppShellLabels, 'manageAccount' | 'logOut'>;
    /** Where signing out posts to. */
    logoutHref: string;
    /** The identity provider's account page; no "Manage account" item when omitted. */
    accountUrl?: string | null;
}>();

defineSlots<{
    /** Extra items above the separator, such as the Dashboard's local-mode profile settings. */
    'menu-items'?: () => unknown;
}>();

const { isMobile } = useSidebar();

const initials = computed(() => {
    if (props.user.initials) {
        return props.user.initials;
    }

    return props.user.name
        .split(/\s+/)
        .filter(Boolean)
        .map((part) => part.charAt(0))
        .join('')
        .slice(0, 2)
        .toUpperCase();
});

const secondaryLine = computed(() => props.user.role || props.user.email || '');
</script>

<template>
    <SidebarMenu>
        <SidebarMenuItem>
            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <SidebarMenuButton
                        size="lg"
                        class="h-auto gap-[9px] rounded-xl border border-white/20 bg-[var(--midfi-color-rail-fill)] px-3 py-2 text-[var(--midfi-color-rail-ink)] hover:bg-white/10 hover:text-[var(--midfi-color-rail-ink)] data-[state=open]:bg-white/10 data-[state=open]:text-[var(--midfi-color-rail-ink)] data-[state=open]:hover:bg-white/10"
                        :tooltip="user.name"
                        data-test="user-menu"
                    >
                        <Avatar class="size-8 rounded-lg">
                            <AvatarImage v-if="user.avatar" :src="user.avatar" :alt="user.name" />
                            <AvatarFallback class="rounded-lg bg-[var(--midfi-color-rail-on-bg)] text-[14px] font-bold text-white">
                                {{ initials }}
                            </AvatarFallback>
                        </Avatar>
                        <div class="grid flex-1 text-left leading-[1.15]">
                            <span class="truncate text-[13.5px] font-bold text-[var(--midfi-color-rail-ink)]">{{ user.name }}</span>
                            <span v-if="secondaryLine" class="truncate text-[11.5px] text-[var(--midfi-color-rail-ink3)]">{{ secondaryLine }}</span>
                        </div>
                        <IconChevronUp class="ml-auto size-[15px] text-[var(--midfi-color-rail-ink3)]" />
                    </SidebarMenuButton>
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    class="w-(--reka-dropdown-menu-trigger-width) min-w-56 rounded-lg"
                    :side="isMobile ? 'bottom' : 'top'"
                    align="start"
                    :side-offset="8"
                >
                    <DropdownMenuGroup v-if="accountUrl || $slots['menu-items']">
                        <DropdownMenuItem v-if="accountUrl" as-child>
                            <a :href="accountUrl" data-test="manage-account">
                                <IconExternalLink />
                                {{ labels.manageAccount }}
                            </a>
                        </DropdownMenuItem>
                        <slot name="menu-items" />
                    </DropdownMenuGroup>
                    <DropdownMenuSeparator v-if="accountUrl || $slots['menu-items']" />
                    <DropdownMenuItem as-child>
                        <Link :href="logoutHref" method="post" as="button" class="w-full cursor-pointer" data-test="log-out">
                            <IconLogout />
                            {{ labels.logOut }}
                        </Link>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </SidebarMenuItem>
    </SidebarMenu>
</template>
