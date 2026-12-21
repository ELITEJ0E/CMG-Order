import { __, formatNumber } from '@/i18n';
import type { AutomationTiming, AutomationTrigger, BroadcastStatus, MessageChannel, OfferKind, OfferShown } from '@/types/cdp';

// Labels for the codes the server sends. Call these during render, like __().

export function broadcastStatusLabel(status: BroadcastStatus): string {
    return { scheduled: __('Scheduled'), sending: __('Sending…'), sent: __('Sent'), cancelled: __('Cancelled'), failed: __('Failed') }[status];
}

/** The eight triggers, in the prototype's order. */
export const AUTOMATION_TRIGGERS: AutomationTrigger[] = ['welcome', 'birthday', 'lapsed', 'first_order', 'points_expiring', 'near_tier', 'tier_up', 'profile_completed'];

/** An Automation's trigger, as the prototype names it (K8a). */
export function triggerLabel(trigger: AutomationTrigger): string {
    return {
        welcome: __('Welcome new member'),
        profile_completed: __('Profile completed'),
        first_order: __('After first order'),
        birthday: __('Birthday'),
        points_expiring: __('Points expiring'),
        near_tier: __('Almost at the next tier'),
        tier_up: __('Reached a new tier'),
        lapsed: __('Lapsed member'),
    }[trigger];
}

export function triggerDescription(trigger: AutomationTrigger): string {
    return {
        welcome: __('When someone joins the loyalty programme.'),
        profile_completed: __('When a member completes their profile.'),
        first_order: __('After a member\'s first order, to encourage a second visit.'),
        birthday: __('In the member\'s birthday month.'),
        points_expiring: __('Before a member\'s points expire.'),
        near_tier: __('When a member is close to reaching the next tier.'),
        tier_up: __('When a member moves up to a new tier.'),
        lapsed: __('When a member becomes Lapsing.'),
    }[trigger];
}

/** How often it reaches a Member, fixed per trigger (K8a). */
export function triggerOnceText(trigger: AutomationTrigger): string {
    return {
        welcome: __('Sent once per member, even if they rejoin.'),
        profile_completed: __('Sent once per member.'),
        first_order: __('Sent once per member.'),
        birthday: __('Sent once per member per year.'),
        points_expiring: __('Sent once per expiring points batch.'),
        near_tier: __('Sent once per tier, at most once every 30 days.'),
        tier_up: __('Sent once per tier reached.'),
        lapsed: __('Sent once per lapse, at most once every 90 days.'),
    }[trigger];
}

/** When it goes out, as the prototype's timing sentence: "3 days after their first order", "On the birthday". */
export function automationTimingText(trigger: AutomationTrigger, timing: AutomationTiming, value: number | null): string {
    const days = value ?? 0;

    switch (timing) {
        case 'right_away':
            return trigger === 'lapsed' ? __('When they become Lapsing') : __('Right away');
        case 'on_the_day':
            return __('On the birthday');
        case 'month_start':
            return __('1st of the birthday month');
        case 'within':
            return __('When within :percent% of the next tier', { percent: days });
        case 'days_before':
            if (trigger === 'birthday') {
                return days === 1 ? __('1 day before the birthday') : __(':count days before the birthday', { count: days });
            }

            return days === 1 ? __('1 day before they expire') : __(':count days before they expire', { count: days });
        case 'days_after':
            switch (trigger) {
                case 'welcome':
                    return days === 1 ? __('1 day after joining') : __(':count days after joining', { count: days });
                case 'first_order':
                    return days === 1 ? __('1 day after their first order') : __(':count days after their first order', { count: days });
                case 'lapsed':
                    return days === 1 ? __('1 day after they become Lapsing') : __(':count days after they become Lapsing', { count: days });
                default:
                    return days === 1 ? __('1 day after') : __(':count days after', { count: days });
            }
    }
}

export function messageChannelLabel(channel: MessageChannel | null): string {
    return channel === null ? __('No message') : { sms: __('SMS'), push: __('Push'), push_or_sms: __('Push, or SMS if push cannot reach them') }[channel];
}

/** Characters as the server counts them (mb_strlen): code points, so an emoji is one or two. */
export function characters(text: string): number {
    return [...text].length;
}

export function offerKindLabel(kind: OfferKind): string {
    return { voucher: __('Voucher'), profile: __('Points for a complete profile') }[kind];
}

/** An offer in a line, e.g. "100 points for completing their profile in the app, for 30 days". */
export function offerText(offer: OfferShown): string {
    if (offer.kind === 'voucher') {
        return offer.voucher?.name ?? __('Voucher');
    }

    const days = offer.days === 1 ? __('for 1 day') : __('for :days days', { days: offer.days ?? 0 });

    return __(':points points for completing their profile in the app, :days', { points: formatNumber(offer.points ?? 0), days });
}

// The native select matches the look of @genie/ui's Input.
export const fieldClass =
    'h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-base shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 aria-invalid:border-destructive md:text-sm dark:bg-input/30';
