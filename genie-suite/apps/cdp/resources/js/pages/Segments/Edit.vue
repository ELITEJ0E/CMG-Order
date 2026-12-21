<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { IconAlertCircle, IconChartPie, IconInfoCircle, IconPlus } from '@tabler/icons-vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import FormField from '@/components/form/FormField.vue';
import FormSection from '@/components/form/FormSection.vue';
import ListSearch from '@/components/list/ListSearch.vue';
import RecordLink from '@/components/list/RecordLink.vue';
import Panel from '@/components/page/Panel.vue';
import StageChip from '@/components/page/StageChip.vue';
import TagChip from '@/components/page/TagChip.vue';
import ConditionEditor from '@/components/segments/ConditionEditor.vue';
import { handoffOpener } from '@/handoff';
import { xsrfToken } from '@/http';
import { __, formatDate, formatDateTime, formatMoneyWhole, formatNumber } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { formatPhone } from '@/members';
import { rememberedLink } from '@/periodScope';
import { openRecord } from '@/records';
import { lineText, outsideText, ruleText } from '@/segments';
import type {
    CatalogueFact,
    SegmentChoices,
    SegmentCondition,
    SegmentDetails,
    SegmentLine,
    SegmentOutsideMember,
    SegmentPreview,
    SegmentRules,
    SegmentVersionRow,
} from '@/types/cdp';
import { useUnsaved } from '@/unsaved';

/**
 * New Segment, Duplicate Segment and Edit Rule (CDP prototype v1.1 `builder.html`, the builder layout of FORM-STANDARD
 * B1). Duplicate opens on an unsaved copy of a Segment, saved only on Save, its Back and Cancel going to the Segment
 * copied. The work column
 * holds one form card (name, then the rules, a footer with whether anything is unsaved, Cancel and Save Segment) and
 * Matching Members; the Summary sits beside it and sticks, one column when the page is narrow. The live panel (D10):
 * each change to the rules asks the warehouse again, after a pause. Prebuilt and archived Segments open read-only.
 */
const props = defineProps<{
    /** Null for a new Segment. */
    segment: SegmentDetails | null;
    rules: SegmentRules;
    /** A new Segment's name when *Save as Segment* or Duplicate opened the builder (slice 12, D10). */
    suggestedName?: string | null;
    /** The Segment Duplicate copies: the new one starts from its rules and description. */
    copyOf?: { id: number; name: string; description: string | null } | null;
    /** The latest versions, newest first. */
    versions: SegmentVersionRow[];
    catalogue: CatalogueFact[];
    presetDays: number[];
    choices: SegmentChoices;
    /** The last Closed Day the facts are as of; null before the first refresh. */
    asOf: string | null;
    can: { viewPersonal: boolean };
}>();

/** The live panel waits this long after the last change before it asks for a count (slice 8b). */
const PREVIEW_DELAY_MS = 400;

const readOnly = computed(() => props.segment !== null && (props.segment.prebuilt || props.segment.archived));
const tiers = computed(() => Object.fromEntries(props.choices.tiers.map((tier) => [tier.code, tier.name])));

/** A new Segment opens on one condition, as the prototype's builder does; an empty rule matches every Member. */
function startingRules(): SegmentRules {
    const rules = JSON.parse(JSON.stringify(props.rules)) as SegmentRules;

    return props.segment === null && rules.all.length === 0 ? { all: [{ fact: 'lifecycle_stage', operator: 'in', value: ['lapsing'] }] } : rules;
}

const form = useForm({
    name: props.segment?.name ?? props.suggestedName ?? '',
    description: props.segment?.description ?? props.copyOf?.description ?? '',
    // A deep copy, so editing never changes the page's props; they are reactive proxies, which structuredClone refuses.
    rules: startingRules(),
});

const { state: saveState, label: saveStateText } = useUnsaved(() => form.isDirty, { isNew: () => props.segment === null });

/** A Campaign builder opened this one in a new tab (W8): the save comes back here as the done card. */
const opener = handoffOpener();

// The page starts again from what was saved (rules come back normalised), unless the server refused them.
function save(): void {
    if (props.segment) {
        form.put(`/segments/${props.segment.id}`, { preserveScroll: true, preserveState: 'errors', onSuccess: () => form.defaults() });

        return;
    }

    // A copy names the Segment it copied, for the Change Log.
    form.transform((data) => ({ ...data, copy_of: props.copyOf?.id ?? null, ...(opener ? { handoff: opener } : {}) }));
    // From a Campaign builder's tab, replacing the builder in the tab's history, so Close Tab can close the tab it opened.
    form.post('/segments', { preserveState: 'errors', replace: opener !== null });
}

/** An open Segment goes back to its page, and a copy to the Segment it copies; a new one to All Segments. */
const cancelHref = computed(() => rememberedLink(props.segment !== null ? `/segments/${props.segment.id}` : props.copyOf ? `/segments/${props.copyOf.id}` : '/segments/library'));

function newCondition(): SegmentCondition {
    return { fact: 'visits', operator: 'gte', value: 1 };
}

function isGroup(line: SegmentLine): line is { any: SegmentCondition[] } {
    return 'any' in line;
}

function addCondition(): void {
    form.rules.all.push(newCondition());
}

function addGroup(): void {
    form.rules.all.push({ any: [newCondition(), { fact: 'spend', operator: 'gte', value: 20000 }] });
}

/** The rule's conditions, a group's each counted: the last one cannot be removed (HITL 24). */
const conditionCount = computed(() => form.rules.all.reduce((sum, line) => sum + (isGroup(line) ? line.any.length : 1), 0));

function removeFromGroup(line: number, position: number): void {
    const group = form.rules.all[line] as { any: SegmentCondition[] };
    group.any.splice(position, 1);

    if (group.any.length === 0) {
        form.rules.all.splice(line, 1);
    }
}

// ---- The live panel (D10): the count, the reach and the Matching Members, for the rules and the list's search.

const preview = ref<SegmentPreview | null>(null);
const previewState = ref<'loading' | 'ready' | 'invalid' | 'failed'>('loading');
const previewMessage = ref('');
const previewErrors = ref<Record<string, string>>({});
const search = ref('');
let timer: ReturnType<typeof setTimeout> | undefined;
let inFlight: AbortController | undefined;

async function runPreview(): Promise<void> {
    inFlight?.abort();
    const controller = new AbortController();
    inFlight = controller;
    previewState.value = 'loading';

    try {
        const response = await fetch('/segments/preview', {
            method: 'POST',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrfToken() },
            body: JSON.stringify({ rules: form.rules, q: search.value || null }),
            signal: controller.signal,
        });
        const body = await response.json();

        if (response.status === 422) {
            previewErrors.value = Object.fromEntries(Object.entries(body.errors as Record<string, string[]>).map(([key, messages]) => [key, messages[0]]));
            previewState.value = 'invalid';

            return;
        }

        if (!response.ok) {
            previewMessage.value = body.message ?? '';
            previewState.value = 'failed';

            return;
        }

        previewErrors.value = {};
        preview.value = body as SegmentPreview;
        previewState.value = 'ready';
    } catch (error) {
        if ((error as Error).name !== 'AbortError') {
            previewMessage.value = '';
            previewState.value = 'failed';
        }
    }
}

watch(
    () => form.rules,
    () => {
        clearTimeout(timer);
        timer = setTimeout(runPreview, PREVIEW_DELAY_MS);
    },
    { deep: true },
);
// The search box waits for typing to stop itself.
watch(search, runPreview);
onMounted(runPreview);
onBeforeUnmount(() => {
    clearTimeout(timer);
    inFlight?.abort();
});

/** A condition's errors, from saving or previewing, by the part that is wrong. */
function conditionErrors(path: string): Partial<Record<'' | 'fact' | 'operator' | 'value' | 'days', string>> {
    const all: Record<string, string | undefined> = { ...previewErrors.value, ...(form.errors as Record<string, string | undefined>) };
    const parts = ['', 'fact', 'operator', 'value', 'days'] as const;

    return Object.fromEntries(
        parts.flatMap((part) => {
            const message = all[part === '' ? path : `${path}.${part}`];

            return message ? [[part, message]] : [];
        }),
    );
}

function lineError(path: string): string | undefined {
    return previewErrors.value[path] ?? (form.errors as Record<string, string | undefined>)[path];
}

const factsAsOf = computed(() => preview.value?.asOf ?? props.asOf);
const counted = computed(() => (preview.value && preview.value.members !== null ? preview.value : null));

/** "42d ago": days from the Member's last Visit to the facts' date, as the prototype's Last Seen. */
function lastSeen(on: string | null): string {
    if (on === null) {
        return __('Never visited');
    }

    const days = factsAsOf.value === null ? null : Math.round((Date.parse(factsAsOf.value) - Date.parse(on)) / 86_400_000);

    return days === null ? formatDate(on) : days <= 0 ? __('Today') : __(':daysd ago', { days: formatNumber(days) });
}

const listCount = computed(() => {
    const sample = preview.value?.sample;

    if (!sample || counted.value === null) {
        return '';
    }

    return search.value
        ? __(':shown of :total match the search', { shown: formatNumber(sample.length), total: formatNumber(counted.value.members ?? 0) })
        : __('Showing :shown of :total', { shown: formatNumber(sample.length), total: formatNumber(counted.value.members ?? 0) });
});

/**
 * Why a Member the search found is not in the Segment (CDP prototype v1.1 `builder.html` `notIn`): an anonymised
 * account, or the condition that keeps them out with their own value of it; a group of "any of" conditions as a whole.
 */
function outsideReason(member: SegmentOutsideMember): string {
    if (member.anonymised) {
        return __('The account is anonymised.');
    }

    if (member.line === null) {
        return __('Not in the Member facts yet: they arrive with the next nightly build.');
    }

    if (member.condition !== null) {
        return outsideText(member.condition, member.value, tiers.value, factsAsOf.value);
    }

    const rule = form.rules.all[member.line];

    return rule === undefined ? '' : __('Does not meet: :rule.', { rule: lineText(rule, tiers.value) });
}

function openMember(id: string, event: MouseEvent): void {
    if ((event.target as HTMLElement).closest('a, button') || window.getSelection()?.toString()) {
        return;
    }

    openRecord(`/members/${id}`, { opener: (event.currentTarget as HTMLElement).querySelector<HTMLElement>('a[href]') });
}

const title = computed(() => (props.segment !== null ? (readOnly.value ? props.segment.name : __('Edit Rule')) : props.copyOf ? __('Duplicate Segment') : __('New Segment')));
</script>

<template>
    <CdpLayout :title="title" :back-href="cancelHref" :trail="{ list: __('All Segments'), href: '/segments/library', kind: __('Segment'), tile: 'seg', icon: IconChartPie }">
        <p v-if="segment?.prebuilt" class="form-note" data-test="prebuilt-notice">
            <IconInfoCircle aria-hidden="true" />{{ __('Genie maintains this Segment and may update its rules as a new version. Duplicate it from its page, under More actions (⋯), to make one of your own.') }}
        </p>
        <p v-else-if="segment?.archived" class="form-note" data-test="archived-notice">
            <IconInfoCircle aria-hidden="true" />{{ __('This Segment is archived. Restore it from its page, under More actions (⋯), to edit it.') }}
        </p>

        <div class="@container">
            <div class="bld">
                <div class="bld-work">
                    <Panel panel-class="list-card form-card">
                        <form data-test="segment-form" @submit.prevent="save">
                            <FormSection :title="__('Segment Name')">
                                <FormField :label="__('Name')" for="name" :error="form.errors.name">
                                    <input id="name" v-model="form.name" class="inp" required maxlength="100" :disabled="readOnly" :aria-invalid="!!form.errors.name || undefined" autocomplete="off" data-test="segment-name" />
                                </FormField>
                                <FormField :label="__('Description')" for="description" optional :error="form.errors.description">
                                    <input id="description" v-model="form.description" class="inp" maxlength="500" :disabled="readOnly" autocomplete="off" data-test="segment-description" />
                                </FormField>
                            </FormSection>

                            <FormSection :title="__('Segment Rules')" :description="__('Members match when all conditions are true. In a group, one of its conditions is enough.')">
                                <p v-if="lineError('rules.all') ?? lineError('rules')" class="fld-err" role="alert"><IconAlertCircle aria-hidden="true" />{{ lineError('rules.all') ?? lineError('rules') }}</p>

                                <p v-if="form.rules.all.length === 0" class="fld-hint" data-test="no-rules">{{ __('Add at least one condition.') }}</p>

                                <ol class="cond-list" data-test="rule-lines">
                                    <li v-for="(line, index) in form.rules.all" :key="index" :data-test="`line-${index}`">
                                        <div v-if="isGroup(line)" class="cond-group">
                                            <p class="cond-group-h">
                                                <span class="cond-op">{{ index === 0 ? __('If') : __('And') }}</span>{{ __('any of these') }}
                                            </p>
                                            <ConditionEditor
                                                v-for="(condition, position) in line.any"
                                                :key="position"
                                                v-model="line.any[position]"
                                                :lead="position === 0 ? __('Either') : __('Or')"
                                                :catalogue="catalogue"
                                                :choices="choices"
                                                :preset-days="presetDays"
                                                :read-only="readOnly"
                                                :errors="conditionErrors(`rules.all.${index}.any.${position}`)"
                                                :test-id="`condition-${index}-${position}`"
                                                :removable="conditionCount > 1"
                                                @remove="removeFromGroup(index, position)"
                                            />
                                            <p v-if="lineError(`rules.all.${index}`)" class="fld-err" role="alert"><IconAlertCircle aria-hidden="true" />{{ lineError(`rules.all.${index}`) }}</p>
                                            <div v-if="!readOnly">
                                                <button type="button" class="page-btn page-btn--sec page-btn--sm" :data-test="`add-to-group-${index}`" @click="line.any.push(newCondition())">
                                                    <IconPlus aria-hidden="true" />{{ __('Add an alternative') }}
                                                </button>
                                            </div>
                                        </div>

                                        <ConditionEditor
                                            v-else
                                            v-model="form.rules.all[index] as SegmentCondition"
                                            :lead="index === 0 ? __('If') : __('And')"
                                            :catalogue="catalogue"
                                            :choices="choices"
                                            :preset-days="presetDays"
                                            :read-only="readOnly"
                                            :errors="conditionErrors(`rules.all.${index}`)"
                                            :test-id="`condition-${index}`"
                                            :removable="conditionCount > 1"
                                            @remove="form.rules.all.splice(index, 1)"
                                        />
                                    </li>
                                </ol>

                                <div v-if="!readOnly" class="flex flex-wrap gap-2">
                                    <button type="button" class="page-btn page-btn--sec page-btn--sm" data-test="add-condition" @click="addCondition"><IconPlus aria-hidden="true" />{{ __('Add Condition') }}</button>
                                    <button type="button" class="page-btn page-btn--sec page-btn--sm" data-test="add-group" @click="addGroup"><IconPlus aria-hidden="true" />{{ __('Add a Group (Any Of)') }}</button>
                                </div>
                            </FormSection>

                            <div v-if="!readOnly" class="card-f">
                                <div class="card-f-l">
                                    <span class="save-state" :data-state="saveState" data-test="save-state">{{ saveStateText }}</span>
                                    <span v-if="segment" class="card-f-note">{{ __('Changed rules save as a new version; earlier versions never change.') }}</span>
                                </div>
                                <div class="card-f-r">
                                    <Link :href="cancelHref" class="page-btn page-btn--sec page-btn--sm" data-test="cancel">{{ __('Cancel') }}</Link>
                                    <button type="submit" class="page-btn page-btn--sm" :disabled="form.processing" data-test="save-segment">{{ __('Save Segment') }}</button>
                                </div>
                            </div>
                        </form>
                    </Panel>

                    <Panel :title="__('Matching Members')" :description="__('Sample members who meet every condition today, the most recent visit first')" panel-class="list-card list-card--kit" level="h3" data-test="live-panel">
                        <template v-if="can.viewPersonal">
                            <div class="wt-bar">
                                <ListSearch v-model="search" :placeholder="__('Search name or mobile')" />
                                <span class="wt-count" data-test="list-count">{{ listCount }}</span>
                            </div>

                            <div v-if="preview?.outside?.length" class="form-note form-note--in" data-test="outside">
                                <IconInfoCircle aria-hidden="true" />
                                <div>
                                    <b>{{ __('No member in this segment matches ":words".', { words: search }) }}</b>
                                    {{ __('Matching profiles outside this segment:') }}
                                    <ul>
                                        <li v-for="member in preview.outside" :key="member.id" :data-test="`outside-${member.id}`">
                                            <RecordLink :href="`/members/${member.id}`" :name="formatPhone(member.phone)"><b>{{ member.name ?? formatPhone(member.phone) }}</b></RecordLink>
                                            <span v-if="member.name" class="text-(--ink3)"> {{ formatPhone(member.phone) }}</span>: {{ outsideReason(member) }}
                                        </li>
                                    </ul>
                                </div>
                            </div>

                            <div class="data-tbl-wrap">
                                <table class="data-tbl data-tbl--list mm-tbl" :class="{ 'opacity-60': previewState === 'loading' }" data-test="preview-sample">
                                    <thead>
                                        <tr>
                                            <th>{{ __('Mobile') }}</th>
                                            <th>{{ __('Name') }}</th>
                                            <th>{{ __('Stage') }}</th>
                                            <th>{{ __('Last Seen') }}</th>
                                            <th class="r">{{ __('Visits (90d)') }}</th>
                                            <th class="r">{{ __('Lifetime Spend') }}</th>
                                            <th>{{ __('Can Be Messaged') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="member in preview?.sample ?? []" :key="member.id" class="data-tbl-opens" @click="openMember(member.id, $event)">
                                            <td><RecordLink :href="`/members/${member.id}`" :name="formatPhone(member.phone)" class="font-semibold">{{ formatPhone(member.phone) }}</RecordLink></td>
                                            <td :class="{ 'text-(--ink3)': !member.name }">{{ member.name ?? __('No name') }}</td>
                                            <td><StageChip v-if="member.stage" :stage="member.stage" /></td>
                                            <td>{{ lastSeen(member.lastVisitOn) }}</td>
                                            <td class="r">{{ formatNumber(member.recentVisits) }}</td>
                                            <td class="r">{{ formatMoneyWhole(member.spend, 'MYR') }}</td>
                                            <td>
                                                <TagChip v-if="member.reachable" tone="pos">{{ __('Yes') }}</TagChip>
                                                <span v-else class="text-(--ink3)">{{ __('No') }}</span>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                                <p v-if="previewState === 'ready' && preview?.sample?.length === 0 && !preview.outside?.length" class="data-tbl-empty" data-test="sample-empty">
                                    {{ search ? __('No member in this segment matches the search.') : __('No member matches. Try loosening a condition.') }}
                                </p>
                            </div>
                        </template>
                        <p v-else class="data-tbl-empty">{{ __('The Matching Members list needs access to personal data. The count and reach are in the Summary.') }}</p>
                    </Panel>
                </div>

                <aside class="bld-sum">
                    <Panel :title="__('Summary')" panel-class="side-card" level="h3" :description="form.name || __('Untitled segment')" data-test="summary">
                        <p class="bs-rule" data-test="summary-rule">{{ ruleText(form.rules, tiers) }}</p>

                        <p v-if="previewState === 'invalid'" class="fld-hint" data-test="preview-invalid">{{ __('Finish the highlighted conditions to see who matches.') }}</p>
                        <p v-else-if="previewState === 'failed'" class="fld-err" data-test="preview-failed"><IconAlertCircle aria-hidden="true" />{{ previewMessage || __('The count could not be loaded.') }}</p>

                        <dl v-if="counted" class="bs-rows" :class="{ 'opacity-60': previewState !== 'ready' }">
                            <div>
                                <dt>{{ __('Members') }}</dt>
                                <dd data-test="preview-count">{{ formatNumber(counted.members ?? 0) }}</dd>
                            </div>
                            <div>
                                <dt>{{ __('Can Be Messaged') }}</dt>
                                <dd data-test="preview-reachable">{{ formatNumber(counted.anyChannel ?? 0) }}</dd>
                            </div>
                            <div>
                                <dt>{{ __('Cannot Be Messaged') }}</dt>
                                <dd>{{ formatNumber(Math.max(0, (counted.members ?? 0) - (counted.anyChannel ?? 0))) }}</dd>
                            </div>
                            <!-- v1.1 \`builder.html\`: what the matching Members have paid over all time, on average, in whole ringgit. -->
                            <div>
                                <dt>{{ __('Average Lifetime Spend') }}</dt>
                                <dd data-test="preview-average-spend">{{ counted.averageSpend === null ? '—' : formatMoneyWhole(Math.round(counted.averageSpend), 'MYR') }}</dd>
                            </div>
                        </dl>

                        <p class="bs-note" data-test="facts-as-of">
                            {{ factsAsOf ? __('Counted on the Member facts as of :date. Push also needs the app on a phone.', { date: formatDate(factsAsOf) }) : __('The Member facts have not been built yet. They refresh every night.') }}
                        </p>
                    </Panel>

                    <Panel v-if="versions.length > 0" :title="__('Versions')" data-test="versions">
                        <ul class="bs-versions">
                            <li v-for="version in versions" :key="version.version" :data-test="`version-${version.version}`">
                                <b>{{ __('Version :version', { version: version.version }) }}</b>
                                <span>{{ version.by ?? __('Genie') }} · {{ formatDateTime(version.at) }}</span>
                            </li>
                        </ul>
                    </Panel>
                </aside>
            </div>
        </div>
    </CdpLayout>
</template>
