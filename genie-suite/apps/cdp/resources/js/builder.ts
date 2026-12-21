import { toast } from '@genie/ui/components/sonner';
import { usePage } from '@inertiajs/vue3';
import type { ComputedRef, Ref } from 'vue';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import type { BuilderSegment, BuilderTemplate, BuilderVoucher, MessagePlan, Reach, SharedBuilderProps } from '@/campaignBuilder';
import { defaultFill, pushFrom, smsFrom } from '@/campaignBuilder';
import type { StepState } from '@/components/form/types';
import type { HandedBack, HandoffField, HandoffFrom, HandoffOpener } from '@/handoff';
import { useHandoff } from '@/handoff';
import { xsrfToken } from '@/http';
import { __ } from '@/i18n';
import { smsBody } from '@/sms';
import { blanksIn } from '@/whatsapp';

/**
 * What the Campaign builder and its automation mode (CDP prototype v1.1 `campaign-builder.html`, K5, K8b) both do with
 * a plan as staff fill it in: its message, one text mirrored on every channel; Reach and Cost, and what it still needs,
 * from the server as it changes; and the steps, each marked done or missing once it has been left.
 */

/**
 * The plan's message: its WhatsApp template, the blanks its texts hold, each with its fill, and one message on every
 * channel (`syncMsg`): SMS and push follow the WhatsApp template until staff write their own; with no WhatsApp, push
 * follows the SMS.
 */
export function usePlanMessage(plan: MessagePlan, page: SharedBuilderProps, brand: ComputedRef<string>) {
    const template = computed<BuilderTemplate | null>(() => page.templates.find((one) => one.id === plan.whatsapp_template_id) ?? null);

    /** The blanks the texts being sent hold, each once, in the order they first appear. */
    const blanks = computed(() => {
        const texts = [
            plan.channels.includes('whatsapp') ? `${template.value?.content.header_text ?? ''} ${template.value?.content.body ?? ''}` : '',
            plan.channels.includes('sms') ? plan.sms_body : '',
            plan.channels.includes('sms') && plan.voucher_id !== null ? plan.no_app_body : '',
            plan.channels.includes('push') ? `${plan.push_title ?? ''} ${plan.push_body ?? ''}` : '',
        ];

        return [...new Set(texts.flatMap((text) => blanksIn(text)))];
    });

    /** Every blank in the texts has its fill: a new one starts from the Member's own value, or text staff write. */
    function fillBlanks(): void {
        for (const key of blanks.value) {
            plan.fills[key] ??= defaultFill(key, brand.value);
        }
    }

    function mirror(): void {
        const body = template.value?.content.body ?? null;
        const whatsapp = plan.channels.includes('whatsapp') && body !== null;

        if (plan.channels.includes('sms') && whatsapp && !plan.sms_own) {
            plan.sms_body = smsBody(smsFrom(body), brand.value);
        }

        if (plan.channels.includes('sms') && plan.no_app_body === null) {
            plan.no_app_body = __('Hi {{first_name}}, come by :brand this week. We would love to see you.', { brand: brand.value });
        }

        if (plan.channels.includes('push') && !plan.push_own) {
            const source = whatsapp ? body : plan.channels.includes('sms') ? plan.sms_body : null;
            const push = source ? pushFrom(source) : null;

            if (push) {
                plan.push_title = push.title || plan.name;
                plan.push_body = push.body;
            } else if (!plan.push_body) {
                plan.push_title = plan.name;
                plan.push_body = __('Tap to see what is new.');
            }
        }

        fillBlanks();
    }

    // As staff write, at once where the texts change from here.
    watch(blanks, fillBlanks, { immediate: true });

    return { template, blanks, mirror };
}

/** The Beely starter a message with no voucher sends ("No voucher: come by soon", StarterTemplate::MessageOnly). */
export const MESSAGE_ONLY_STARTER = 'no_voucher_come_by_soon';

/**
 * Picking the voucher (v1.1 `pickV`, CP-11): "No voucher: message only" swaps a WhatsApp template that names
 * {{voucher_name}} for the message-only starter, and a voucher picked swaps that starter back for the goal's or the
 * trigger's own template (`own`; We miss you when it has none). A swap happens only to a template the Tenant has
 * approved; otherwise the template stays, and the Message step says what it needs.
 */
export function useVoucherPick(plan: MessagePlan, page: SharedBuilderProps, template: ComputedRef<BuilderTemplate | null>, mirror: () => void, own: () => string | undefined) {
    return (id: number | null): void => {
        plan.voucher_id = id;
        const current = template.value;
        const named = current !== null && blanksIn(`${current.content.header_text ?? ''} ${current.content.body}`).includes('voucher_name');
        const swap = id === null && named ? MESSAGE_ONLY_STARTER : id !== null && current?.metaName === MESSAGE_ONLY_STARTER ? (own() ?? 'we_miss_you') : null;
        const to = swap === null ? undefined : page.templates.find((one) => one.metaName === swap && one.sendable);

        if (to) {
            plan.whatsapp_template_id = to.id;
            mirror();
        }
    };
}

/**
 * Reach and Cost, and what the plan still needs, from the server as the plan changes: read once the page is up, then
 * a moment after each change, an answer overtaken by a newer one set aside. Each check is let run to its end rather
 * than cut off, so a save can wait for them all (`settle`).
 */
export function useLiveCheck(url: string, body: () => Record<string, unknown>) {
    const reach = ref<Reach | null>(null);
    const reachState = ref<'idle' | 'loading' | 'error'>('idle');
    const problems = ref<Record<string, string>>({});
    const running = new Set<Promise<void>>();
    let latest = 0;
    let timer: number | undefined;
    let gone = false;

    async function check(): Promise<void> {
        const mine = ++latest;
        reachState.value = 'loading';

        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken() },
                body: JSON.stringify(body()),
            });

            if (!response.ok) {
                throw new Error(String(response.status));
            }

            const answer = (await response.json()) as { reach: Reach | null; problems: Record<string, string> };

            if (mine === latest && !gone) {
                reach.value = answer.reach;
                problems.value = answer.problems;
                reachState.value = 'idle';
            }
        } catch {
            if (mine === latest && !gone) {
                reachState.value = 'error';
            }
        }
    }

    function refresh(): Promise<void> {
        window.clearTimeout(timer);
        const one = check();
        running.add(one);
        void one.finally(() => running.delete(one));

        return one;
    }

    watch(
        () => JSON.stringify(body()),
        () => {
            window.clearTimeout(timer);
            timer = window.setTimeout(refresh, 350);
        },
    );

    onMounted(() => void refresh());

    onBeforeUnmount(() => {
        gone = true;
        window.clearTimeout(timer);
    });

    /**
     * Before a save: no check left to send, and every check sent answered. The server keeps the whole session per
     * request, so a check still running as the save redirects writes its session back over the save's and the toast the
     * save flashed is lost; one sent after it would take the toast meant for the page the save opens.
     */
    async function settle(): Promise<void> {
        window.clearTimeout(timer);
        await Promise.allSettled([...running]);
    }

    return { reach, reachState, problems, refresh, settle };
}

/**
 * The steps (`stepState`, `goStep`): a field's error shows once its step has been left, or as the server said it on a
 * save; a step is done or missing something once left, and before that done when nothing is missing and the plan has
 * what the rest hang on (a goal, a trigger), Review excepted. Continue checks the step first and stays on it while
 * something there is missing.
 */
export function useBuilderSteps<K extends string>(options: {
    steps: ComputedRef<K[]>;
    step: Ref<number>;
    stepOf: (field: string) => K;
    label: (step: K) => string;
    problems: Ref<Record<string, string>>;
    refresh: () => Promise<void>;
    /** The steps left already: every step for a saved plan opened again, the ones before its step for a draft. */
    touched: K[];
    /** Whether an untouched step with nothing missing shows done. */
    started: () => boolean;
}) {
    const page = usePage();
    const { steps, step } = options;
    const stepKey = computed<K>(() => steps.value[step.value]);
    const last = computed(() => step.value === steps.value.length - 1);
    const touched = ref(new Set<K>(options.touched)) as Ref<Set<K>>;
    const submitted = computed(() => page.props.errors as Record<string, string>);
    const allProblems = computed(() => ({ ...options.problems.value, ...submitted.value }));

    function error(field: string): string | undefined {
        return submitted.value[field] ?? (touched.value.has(options.stepOf(field)) ? options.problems.value[field] : undefined);
    }

    const missingIn = (key: K): string[] => Object.keys(allProblems.value).filter((field) => options.stepOf(field) === key);

    const stepStates = computed<{ label: string; state: StepState }[]>(() =>
        steps.value.map((key, index) => {
            const bad = missingIn(key).length > 0;
            const state: StepState = touched.value.has(key) ? (bad ? 'miss' : 'done') : !bad && index < steps.value.length - 1 && options.started() ? 'done' : '';

            return { label: options.label(key), state };
        }),
    );

    function go(target: K | number): void {
        const index = typeof target === 'number' ? target : steps.value.indexOf(target);
        touched.value = new Set([...touched.value, stepKey.value]);
        step.value = Math.max(0, Math.min(steps.value.length - 1, index));
        window.scrollTo({ top: 0 });
    }

    async function next(): Promise<void> {
        await options.refresh();
        touched.value = new Set([...touched.value, stepKey.value]);

        if (missingIn(stepKey.value).length > 0) {
            await nextTick();
            document.querySelector('[data-test="builder-step"] .fld-err')?.scrollIntoView({ block: 'center' });

            return;
        }

        go(step.value + 1);
    }

    /** After a save the server refused: every step shows what it is missing, and the first field's step opens. */
    function refused(errors: Record<string, string>, keep: string[] = []): void {
        touched.value = new Set(steps.value);
        const first = Object.keys(errors)[0];

        if (first && !keep.includes(first)) {
            step.value = Math.max(0, steps.value.indexOf(options.stepOf(first)));
        }
    }

    return { stepKey, last, touched, error, problems: allProblems, stepStates, go, next, refused };
}

/**
 * What a Segment or Voucher builder opened from this builder in a new tab hands back (CDP prototype v1.1
 * `campaign-builder.html` `handoff.listen`, W8): it joins the builder's lists (the page's list was read before it was
 * made), is picked in its field, an edit like any other, and a toast says so. `pick` names the
 * fields this builder has: an Automation has no Segment, and a Campaign whose voucher has gone out keeps it.
 */
export function useHandoffPicks(
    from: HandoffFrom,
    page: { vouchers: BuilderVoucher[] | null; segments?: BuilderSegment[] },
    pick: { segment?: (id: number) => void; voucher?: (id: number) => void },
) {
    const made = ref<HandedBack[]>([]);

    const tab = useHandoff((one) => {
        const into = one.kind === 'segment' ? pick.segment : pick.voucher;

        if (!into) {
            return;
        }

        made.value = [...made.value.filter((other) => other.kind !== one.kind || other.id !== one.id), one];
        into(one.id);
        toast.success(one.kind === 'segment' ? __('Segment :name picked', { name: one.name }) : __('Voucher :name picked', { name: one.name }));
    });

    const madeOf = (kind: HandedBack['kind'], listed: { id: number }[]): HandedBack[] =>
        made.value.filter((one) => one.kind === kind && !listed.some((other) => other.id === one.id));

    const vouchers = computed<BuilderVoucher[] | null>(() =>
        page.vouchers === null ? null : [...page.vouchers, ...madeOf('voucher', page.vouchers).map(({ id, name }) => ({ id, name }))],
    );

    const segments = computed<BuilderSegment[]>(() => [...(page.segments ?? []), ...madeOf('segment', page.segments ?? []).map(({ id, name }) => ({ id, name, prebuilt: null }))]);

    /** The link's query for the Segment or Voucher builder this one opens in a new tab. */
    const handoff = (field: HandoffField): HandoffOpener => ({ from, field, tab });

    return { vouchers, segments, handoff };
}
