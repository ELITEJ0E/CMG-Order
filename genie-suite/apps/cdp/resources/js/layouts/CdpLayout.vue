<script setup lang="ts">
import { LocaleSwitch } from '@genie/i18n';
import { Alert, AlertDescription } from '@genie/ui/components/alert';
import { DropdownMenuLabel } from '@genie/ui/components/dropdown-menu';
import { Toaster } from '@genie/ui/components/sonner';
import { Head, usePage } from '@inertiajs/vue3';
import {
    IconAlertTriangle,
    IconChartPie,
    IconCircleCheck,
    IconGift,
    IconHome,
    IconPhoto,
    IconReceipt,
    IconSettings,
    IconSpeakerphone,
    IconStar,
    IconTicket,
    IconUsers,
} from '@tabler/icons-vue';
import { computed, onMounted, provide, toRef, watch } from 'vue';
import LeaveDialog from '@/components/form/LeaveDialog.vue';
import CdpShell from '@/components/shell/CdpShell.vue';
import type { PageTrail } from '@/components/shell/pageTrail';
import { periodLinks, visibleGroups } from '@/components/shell/rail';
import type { RailGroup, RailPage } from '@/components/shell/rail';
import RecordSlideIn from '@/components/shell/RecordSlideIn.vue';
import { __, locales } from '@/i18n';
import { pageTitleKey } from '@/pageExport';
import { rememberedLink, rememberedPeriod } from '@/periodScope';
import { embedded, reportPage } from '@/records';
import { showToast } from '@/toasts';
import type { SharedProps } from '@/types/cdp';

const props = defineProps<{
    /** The page title in the top bar and the browser tab, already translated. */
    title: string;
    /** Back to the page this one sits under. */
    backHref?: string;
    /** Back's words when the page names where it goes back to (v1.1's own `a.crumb.back`, "Back to RM5 off"). */
    backLabel?: string;
    /** A record's or a builder's place in the top bar: its list and its kind (prototype v1.1 `trailOf`). */
    trail?: PageTrail;
}>();

defineSlots<{
    default?: () => unknown;
    /** Controls at the right of the top bar. */
    actions?: () => unknown;
}>();

const page = usePage<SharedProps>();

/**
 * Back and the trail's list open on the period the tab last showed when they go to a period page (`rememberedLink`):
 * a record or settings page has no period of its own, and one that has passes its own, which stays.
 */
const backLink = computed(() => (props.backHref === undefined ? undefined : rememberedLink(props.backHref)));
const trailLink = computed(() => (props.trail === undefined ? undefined : { ...props.trail, href: rememberedLink(props.trail.href) }));

// A list's sheet in the page's Excel export is named after the page where no titled card holds it.
provide(pageTitleKey, toRef(props, 'title'));

/** Adds the page when the person may open it. */
function pages(...rows: (RailPage | false)[]): RailPage[] {
    return rows.filter((row): row is RailPage => row !== false);
}

// The prototype's groups (CDP hi-fi v1.0 `shell.js`; the Campaigns group v1.1's), holding the pages the CDP has, each under the label it has as a
// page, Home first. A group with no page the person may open is left out. A link to a period page carries the period
// the tab last showed (`periodLinks`), as v1.1 keeps one for the visit.
const groups = computed<RailGroup[]>(() => {
    const nav = page.props.nav;
    const path = page.url.split('?')[0];
    const campaignPerformance = path === '/campaigns/performance' || path.startsWith('/campaigns/performance/');

    return periodLinks(visibleGroups([
        // Home's own pages, the Calendar and the Setup Guide, light it (CDP hi-fi `shell.js` SUBPAGES).
        { id: 'home', label: __('Home'), icon: IconHome, href: '/', active: ['/', '/calendar', '/setup'].includes(path) },
        {
            id: 'members',
            label: __('Members'),
            icon: IconUsers,
            pages: pages(
                nav.analytics && { id: 'lifecycle', label: __('Member Trends'), href: '/lifecycle', active: path.startsWith('/lifecycle') },
                {
                    id: 'members',
                    label: __('All Members'),
                    href: '/members',
                    active: path.startsWith('/members') && !path.startsWith('/members/imports'),
                },
                nav.import && { id: 'import', label: __('Import Members'), href: '/members/imports', active: path.startsWith('/members/imports') },
            ),
        },
        {
            id: 'orders',
            label: __('Orders'),
            icon: IconReceipt,
            pages: pages(
                nav.analytics && { id: 'contribution', label: __('Member Contribution'), href: '/orders/contribution', active: path.startsWith('/orders/contribution') },
                nav.analytics && { id: 'habits', label: __('Ordering Habits'), href: '/orders/habits', active: path.startsWith('/orders/habits') },
                nav.analytics && { id: 'transactions', label: __('All Orders'), href: '/transactions', active: path.startsWith('/transactions') },
            ),
        },
        {
            id: 'segments',
            label: __('Segments'),
            icon: IconChartPie,
            pages: pages(
                // And Compare Segments, which search reaches (v1.1 `shell.js` SUBPAGES).
                nav.segments && {
                    id: 'segment-performance',
                    label: __('Segment Performance'),
                    href: '/segments',
                    active: path === '/segments' || path === '/segments/compare',
                    subpages: [{ label: __('Compare Segments'), href: '/segments/compare' }],
                },
                nav.segmentLibrary && {
                    id: 'segment-library',
                    label: __('All Segments'),
                    href: '/segments/library',
                    active: path.startsWith('/segments/') && path !== '/segments/compare',
                },
            ),
        },
        {
            id: 'campaigns',
            label: __('Campaigns'),
            icon: IconSpeakerphone,
            // CDP prototype v1.1 `shell.js` NAV: each item lit by its own pages too (PARENT, SUBPAGES, "also").
            pages: pages(
                // And its five figure pages.
                nav.campaigns && { id: 'campaign-performance', label: __('Campaign Performance'), href: '/campaigns/performance', active: campaignPerformance },
                // And a Campaign, the builder and Add Campaign.
                nav.campaigns && { id: 'campaigns', label: __('All Campaigns'), href: '/campaigns', active: path.startsWith('/campaigns') && !campaignPerformance },
                // And an Automation and the builder, Make It Automatic's too.
                nav.campaigns && { id: 'automations', label: __('All Automations'), href: '/automations', active: path.startsWith('/automations') },
                // And its four tabs.
                nav.campaigns && { id: 'messaging-setup', label: __('Messaging Setup'), href: '/messaging', active: path.startsWith('/messaging') },
            ),
        },
        {
            id: 'vouchers',
            label: __('Vouchers'),
            icon: IconTicket,
            pages: pages(
                nav.voucherAnalytics && { id: 'voucher-performance', label: __('Voucher Performance'), href: '/vouchers/performance', active: path.startsWith('/vouchers/performance') },
                // Voucher Settings is reached from All Vouchers, as the prototype's sidebar lists only its pages (HITL 47).
                nav.vouchers && {
                    id: 'vouchers',
                    label: __('All Vouchers'),
                    href: '/vouchers',
                    active: path.startsWith('/vouchers') && !path.startsWith('/vouchers/performance'),
                    // Its named view, which search reaches (v1.1 `shell.js`: Acquisition and Retention is a view of All Vouchers).
                    subpages: [{ label: __('Acquisition and Retention'), href: '/vouchers?view=acquisition' }],
                },
            ),
        },
        {
            id: 'loyalty',
            label: __('Loyalty Programme'),
            icon: IconStar,
            pages: pages(
                nav.analytics && {
                    id: 'loyalty-analytics',
                    label: __('Loyalty Performance'),
                    href: '/loyalty/analytics',
                    active: path === '/loyalty/analytics' || path.startsWith('/loyalty/tiers/') || path.startsWith('/loyalty/performance/'),
                    // Its figure pages, in the prototype's order; Redemption Rate and Redeeming Members only search reaches.
                    subpages: [
                        { label: __('Points Issued'), href: '/loyalty/performance/points-issued' },
                        { label: __('Points Used'), href: '/loyalty/performance/points-used' },
                        { label: __('Points Expired'), href: '/loyalty/performance/points-expired' },
                        { label: __('Redeeming Members'), href: '/loyalty/performance/redeeming-members' },
                        { label: __('Redemption Rate'), href: '/loyalty/performance/redemption-rate' },
                        { label: __('Estimated Liability'), href: '/loyalty/performance/estimated-liability' },
                        { label: __('Points Outstanding'), href: '/loyalty/performance/points-outstanding' },
                    ],
                },
                nav.loyalty && { id: 'loyalty-rules', label: __('Loyalty Rules'), href: '/loyalty', active: path === '/loyalty' || path.startsWith('/loyalty/edit') },
                nav.vouchers && { id: 'rewards', label: __('Points-to-voucher'), href: '/rewards', active: path.startsWith('/rewards') },
            ),
        },
        {
            // Referrals (D5), a Mobile App product.
            id: 'referrals',
            label: __('Referrals'),
            icon: IconGift,
            pages: pages(
                nav.referrals && { id: 'referral-performance', label: __('Referral Performance'), href: '/referrals', active: path === '/referrals' || path.startsWith('/referrals/performance/') },
                nav.referrals && { id: 'referral-rules', label: __('Referral Rules'), href: '/referrals/rules', active: path.startsWith('/referrals/rules') },
                nav.allReferrals && { id: 'all-referrals', label: __('All Referrals'), href: '/referrals/all', active: path.startsWith('/referrals/all') },
            ),
        },
        // Banners and Pop-ups (D6), left with one page, is a single row, as Home (CDP hi-fi `shell.js`, Ivy 13 Nov).
        ...(nav.content ? [{ id: 'content', label: __('Banners and Pop-ups'), icon: IconPhoto, href: '/content', active: path === '/content' || path.startsWith('/content/') }] : []),
    ]), rememberedPeriod.value);
});

// The prototype's Settings, above the person's menu: Products and the Change Log, and the dev-only Fake phone.
const footerGroups = computed<RailGroup[]>(() => {
    const path = page.url.split('?')[0];

    return visibleGroups([
        {
            id: 'settings',
            label: __('Settings'),
            icon: IconSettings,
            pages: pages(
                page.props.nav.products && { id: 'products', label: __('Products'), href: '/settings/products', active: path.startsWith('/settings/products') },
                page.props.nav.changeLog && { id: 'change-log', label: __('Change Log'), href: '/change-log', active: path.startsWith('/change-log') },
                page.props.nav.fakePhone && { id: 'fake-phone', label: __('Fake phone'), href: '/dev/fake-phone', active: path.startsWith('/dev/fake-phone') },
            ),
        },
    ]);
});

const user = computed(() => ({
    name: page.props.auth.user?.name ?? '',
    email: page.props.auth.user?.email,
    tenantName: page.props.auth.tenantName ?? '',
}));

// After mounting, so the Toaster below is listening: a toast fired during setup is lost on a new page.
onMounted(() => {
    showToast(page.props.flash.toast);
    // In a slide-in's frame: the record's name and address, for its header and Open Full Page.
    reportPage();
});
watch(() => page.props.flash.toast, showToast);
</script>

<template>
    <Head :title="props.title" />

    <!-- A record in a slide-in's frame (records.ts): the page alone, the slide-in's header naming it. -->
    <main v-if="embedded" class="cdp-embed-page">
        <Alert v-if="page.props.flash.status" data-test="flash-status">
            <IconCircleCheck />
            <AlertDescription>{{ page.props.flash.status }}</AlertDescription>
        </Alert>
        <Alert v-if="page.props.flash.error" variant="destructive" data-test="flash-error">
            <IconAlertTriangle />
            <AlertDescription>{{ page.props.flash.error }}</AlertDescription>
        </Alert>

        <slot />
    </main>

    <CdpShell
        v-else
        :title="title"
        :back-href="backLink"
        :back-label="backLabel"
        :trail="trailLink"
        :groups="groups"
        :footer-groups="footerGroups"
        :user="user"
        logout-href="/logout"
        :account-url="page.props.auth.accountUrl"
    >
        <template v-if="$slots.actions" #actions><slot name="actions" /></template>

        <!-- Language sits in the person's menu, as on the Dashboard (where it is in their settings). -->
        <template #user-menu-items>
            <DropdownMenuLabel class="flex items-center justify-between gap-3 font-medium">
                {{ __('Language') }}
                <LocaleSwitch :locales="locales" :label="__('Language')" />
            </DropdownMenuLabel>
        </template>

        <!-- 16px between the page's blocks, as the prototype's `.page` (`#page`). -->
        <div class="cdp-page flex flex-col gap-4 p-(--pad-work)">
            <Alert v-if="page.props.flash.status" data-test="flash-status">
                <IconCircleCheck />
                <AlertDescription>{{ page.props.flash.status }}</AlertDescription>
            </Alert>
            <Alert v-if="page.props.flash.error" variant="destructive" data-test="flash-error">
                <IconAlertTriangle />
                <AlertDescription>{{ page.props.flash.error }}</AlertDescription>
            </Alert>

            <slot />
        </div>

        <RecordSlideIn />
        <LeaveDialog />
    </CdpShell>

    <Toaster rich-colors close-button />
</template>
