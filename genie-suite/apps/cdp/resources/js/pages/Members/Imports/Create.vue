<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { IconAlertCircle, IconAlertTriangle, IconCheck, IconChevronDown, IconCloudUpload, IconCoins, IconCopy, IconTrash, IconUsers } from '@tabler/icons-vue';
import { computed, ref, watch } from 'vue';
import Dropdown from '@/components/form/Dropdown.vue';
import FormField from '@/components/form/FormField.vue';
import FormSection from '@/components/form/FormSection.vue';
import StepBar from '@/components/form/StepBar.vue';
import type { DropdownOption, StepState } from '@/components/form/types';
import Panel from '@/components/page/Panel.vue';
import { __, formatNumber } from '@/i18n';
import { fieldForHeader, importKindLabel, importKindLine } from '@/imports';
import CdpLayout from '@/layouts/CdpLayout.vue';
import type { ImportDraft, ImportKind, ImportKindSpec } from '@/types/cdp';

/**
 * New Import (CDP hi-fi v1.0 `import.html?view=new`, HITL 60), in the builders' layout: Upload, then Check & Import.
 * Step 1 picks what the file holds and uploads it; the server reads its header and first row and keeps it as a draft
 * (`draft`), so Step 1 stays put with the file's row, as the prototype's does after its scan, and Continue opens Step 2.
 * Step 2 maps each column to a Beely field, headers that name one matched already, and for balances takes the old
 * system's total; Start Import queues it, and Import History shows how it went. The prototype's file is read in the
 * browser; here the server reads it, so a file it cannot read is refused in Step 1, not after mapping.
 */
const props = defineProps<{
    kinds: ImportKindSpec[];
    draft: ImportDraft | null;
}>();

const SKIP = '__skip';
const MAX_MEGABYTES = 20;

const kind = ref<ImportKind>(props.draft?.kind ?? 'profiles');
const spec = computed<ImportKindSpec>(() => props.kinds.find((one) => one.kind === kind.value) ?? props.kinds[0]);

const steps = [__('Upload'), __('Check & Import')];
const step = ref(0);

// ---- Step 1: the file ------------------------------------------------------------------------------------------

const upload = useForm<{ kind: ImportKind; file: File | null; replaces: number | null }>({ kind: kind.value, file: null, replaces: null });
const picker = ref<HTMLInputElement | null>(null);
const pickError = ref('');
const over = ref(false);
const copied = ref(false);

const fileError = computed(() => pickError.value || upload.errors.file || upload.errors.kind || '');

function browse(): void {
    picker.value?.click();
}

function picked(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';

    if (file) {
        send(file);
    }
}

function dropped(event: DragEvent): void {
    over.value = false;
    const file = event.dataTransfer?.files[0];

    if (file) {
        send(file);
    }
}

/** The prototype's checks before reading: a CSV, up to 20 MB. The server checks again, and reads it. */
function send(file: File): void {
    const extension = (file.name.split('.').pop() ?? '').toLowerCase();
    pickError.value = '';

    if (extension !== 'csv' && extension !== 'txt') {
        pickError.value = extension
            ? __('This file is :type. Use CSV.', { type: extension.toUpperCase() })
            : __('This file is not a known type. Use CSV.');

        return;
    }

    if (file.size > MAX_MEGABYTES * 1024 * 1024) {
        pickError.value = __('This file is :size MB. Use one up to :max MB.', { size: (file.size / 1048576).toFixed(1), max: MAX_MEGABYTES });

        return;
    }

    upload.kind = kind.value;
    upload.file = file;
    upload.replaces = props.draft?.id ?? null;
    upload.post('/members/imports', { forceFormData: true, preserveScroll: true });
}

/** Remove: the draft goes, file and all. */
function remove(): void {
    if (props.draft) {
        router.delete(`/members/imports/${props.draft.id}`, { preserveScroll: true });
    }
}

async function copyTemplate(): Promise<void> {
    try {
        await navigator.clipboard.writeText(template.value);
        copied.value = true;
        window.setTimeout(() => (copied.value = false), 1600);
    } catch {
        // Blocked: the columns can still be selected by hand.
    }
}

const template = computed(() => spec.value.fields.join(', '));
const uploading = computed(() => upload.processing);

// ---- Step 2: the mapping ---------------------------------------------------------------------------------------

/** Each column's Beely field: a field, SKIP, or '' while it needs mapping. One column per field. */
const targets = ref<string[]>([]);

function seed(): void {
    const seen = new Set<string>();

    targets.value = (props.draft?.columns ?? []).map((column) => {
        const field = fieldForHeader(column.header, spec.value.fields);

        if (field === null || seen.has(field)) {
            return '';
        }

        seen.add(field);

        return field;
    });
}

watch([kind, () => props.draft?.id], seed, { immediate: true });

function mapColumn(index: number, value: string): void {
    if (value !== '' && value !== SKIP) {
        targets.value = targets.value.map((target, other) => (other !== index && target === value ? '' : target));
    }

    targets.value[index] = value;
}

const mapped = computed(() => new Set(targets.value.filter((target) => target !== '' && target !== SKIP)));

/** What a file must map: each required field, and for profiles one of the consent columns (consent is never assumed). */
const pills = computed(() => {
    const pills = spec.value.required.map((field) => ({ key: field, label: field, ok: mapped.value.has(field) }));

    if (spec.value.oneOf.length > 0) {
        pills.push({ key: 'one-of', label: spec.value.oneOf.join(' / '), ok: spec.value.oneOf.some((field) => mapped.value.has(field)) });
    }

    return pills;
});

const missing = computed(() => pills.value.filter((pill) => !pill.ok).map((pill) => pill.label));

const fieldOptions = computed<DropdownOption<string>[]>(() => [
    ...spec.value.fields.map((field) => ({ value: field, label: spec.value.required.includes(field) ? __(':field (required)', { field }) : field })),
    { value: SKIP, label: __('Do Not Import') },
]);

/** Balances: the old system's total, as typed, commas and all. */
const expected = ref('');
const expectedPoints = computed<number | null>(() => {
    const digits = expected.value.trim().replace(/,/g, '');

    return /^\d{1,12}$/.test(digits) ? Number(digits) : null;
});

const start = useForm<{ kind: ImportKind; mapping: Record<string, number>; expected_points: number | null }>({ kind: kind.value, mapping: {}, expected_points: null });

const ready = computed(() => props.draft !== null && !uploading.value && missing.value.length === 0 && (kind.value !== 'balances' || expectedPoints.value !== null));

/** The server's reasons, mapping first: a missing field, another import running, a column mapped twice. */
const startErrors = computed(() => Object.values(start.errors));

function submit(): void {
    if (step.value === 0) {
        go(1);

        return;
    }

    if (!ready.value || props.draft === null) {
        return;
    }

    const mapping: Record<string, number> = {};
    targets.value.forEach((target, index) => {
        if (target !== '' && target !== SKIP) {
            mapping[target] = index;
        }
    });

    start.kind = kind.value;
    start.mapping = mapping;
    start.expected_points = kind.value === 'balances' ? expectedPoints.value : null;
    start.put(`/members/imports/${props.draft.id}`, { preserveScroll: true });
}

// ---- The frame -------------------------------------------------------------------------------------------------

function go(next: number): void {
    if (next === 1 && (props.draft === null || uploading.value)) {
        return;
    }

    step.value = Math.max(0, Math.min(steps.length - 1, next));
}

const stepStates = computed(() =>
    steps.map((label, index): { label: string; state: StepState } => ({
        label,
        state: index === 0 ? (props.draft !== null ? 'done' : '') : '',
    })),
);

const columnsText = computed<string | null>(() => {
    if (props.draft === null) {
        return null;
    }

    if (uploading.value) {
        return __('Uploading');
    }

    return missing.value.length > 0 ? __('Needs mapping (:fields)', { fields: missing.value.join(', ') }) : __('All required fields matched');
});

const summary = computed((): [string, string | null][] => [
    [__('Type'), importKindLabel(kind.value)],
    [__('File'), props.draft?.fileName ?? null],
    [__('Rows'), props.draft ? formatNumber(props.draft.rows) : null],
    [__('Columns'), columnsText.value],
]);

const KIND_ICONS = { profiles: IconUsers, balances: IconCoins };
</script>

<template>
    <CdpLayout :title="__('New Import')" back-href="/members/imports">
        <StepBar :steps="stepStates" :current="step" @go="go">
            <Link href="/members/imports" class="page-btn page-btn--sec page-btn--sm" data-test="cancel">{{ __('Cancel') }}</Link>
        </StepBar>

        <div class="@container">
            <div class="bld">
                <div class="bld-work">
                    <Panel
                        panel-class="list-card form-card"
                        :title="step === 1 ? __('Map Columns') : undefined"
                        data-test="import-card"
                    >
                        <form novalidate @submit.prevent="submit">
                            <template v-if="step === 0">
                                <FormSection :title="__('Import Type')">
                                    <div class="ogrid" role="radiogroup" :aria-label="__('Import Type')">
                                        <label v-for="one in kinds" :key="one.kind" class="ochip" :class="{ on: kind === one.kind }" :data-test="`import-kind-${one.kind}`">
                                            <input v-model="kind" type="radio" name="kind" :value="one.kind" class="sr-only" />
                                            <span class="ochip-top">
                                                <b class="imp-kind"><component :is="KIND_ICONS[one.kind]" :size="16" aria-hidden="true" />{{ importKindLabel(one.kind) }}</b>
                                                <i class="ochip-rad" aria-hidden="true" />
                                            </span>
                                            <span>{{ importKindLine(one.kind) }}</span>
                                        </label>
                                    </div>
                                </FormSection>

                                <FormSection :title="__('File')">
                                    <input
                                        ref="picker"
                                        type="file"
                                        accept=".csv,.txt,text/csv"
                                        class="sr-only"
                                        tabindex="-1"
                                        :aria-label="__('The CSV file')"
                                        data-test="import-file"
                                        @change="picked"
                                    />

                                    <div v-if="uploading" class="up-row" data-test="import-uploading">
                                        <div class="up-meta">
                                            <div class="up-thumb">CSV</div>
                                            <div>
                                                <b>{{ upload.file?.name }}</b>
                                                <div class="up-pbar"><span :style="{ width: `${upload.progress?.percentage ?? 10}%` }" /></div>
                                                <div class="up-sub">{{ __('Checking CSV') }}</div>
                                            </div>
                                        </div>
                                        <button type="button" class="page-btn page-btn--sec page-btn--sm" @click="upload.cancel()">{{ __('Cancel') }}</button>
                                    </div>

                                    <div v-else-if="draft" class="up-row" data-test="import-file-row">
                                        <div class="up-meta">
                                            <div class="up-thumb">CSV</div>
                                            <div class="min-w-0">
                                                <b class="up-name">{{ draft.fileName }}</b>
                                                <div class="up-sub">{{ __(':rows rows scanned', { rows: formatNumber(draft.rows) }) }}</div>
                                            </div>
                                        </div>
                                        <div class="up-acts">
                                            <button type="button" class="page-btn page-btn--sec page-btn--sm" data-test="import-replace" @click="browse">{{ __('Replace') }}</button>
                                            <button type="button" class="page-btn page-btn--danger page-btn--sm" data-test="import-remove" @click="remove">
                                                <IconTrash :size="14" aria-hidden="true" />{{ __('Remove') }}
                                            </button>
                                        </div>
                                    </div>

                                    <button
                                        v-else
                                        type="button"
                                        class="up-drop"
                                        :class="{ over, bad: fileError !== '' }"
                                        data-test="import-drop"
                                        @click="browse"
                                        @dragenter.prevent="over = true"
                                        @dragover.prevent="over = true"
                                        @dragleave.prevent="over = false"
                                        @drop.prevent="dropped"
                                    >
                                        <span class="up-icon" aria-hidden="true"><IconCloudUpload :size="18" /></span>
                                        <b>{{ __('Drop CSV file here or browse computer') }}</b>
                                        <span class="up-sub">{{ __('Accepted: CSV up to :max MB', { max: MAX_MEGABYTES }) }}</span>
                                    </button>

                                    <p v-if="fileError" class="fld-err" role="alert" data-test="import-file-error">
                                        <IconAlertCircle :size="14" aria-hidden="true" />{{ fileError }}
                                    </p>

                                    <details class="tpl-box" data-test="import-template">
                                        <summary class="tpl-trig">
                                            <span>{{ __('Template Columns') }}</span>
                                            <span class="tpl-chev"><IconChevronDown :size="14" aria-hidden="true" /></span>
                                        </summary>
                                        <div class="tpl-body">
                                            <span class="up-sub">{{ __('Copy these column headers directly into row 1 of your CSV file:') }}</span>
                                            <div class="tpl-code-row">
                                                <code class="tpl-code" data-test="import-template-columns">{{ template }}</code>
                                                <button type="button" class="page-btn page-btn--sec page-btn--sm" @click="copyTemplate">
                                                    <IconCopy :size="13" aria-hidden="true" />{{ copied ? __('Copied') : __('Copy') }}
                                                </button>
                                            </div>
                                            <span v-if="kind === 'profiles'" class="up-sub">
                                                {{ __('Each consent column says Yes or No for its channel; leave it empty where the old system did not ask.') }}
                                            </span>
                                            <span v-if="kind === 'profiles'" class="up-sub" data-test="import-template-outlet">
                                                {{ __('join_outlet is the outlet they joined at, by its code or name; one the CDP doesn\'t know imports them at no outlet.') }}
                                            </span>
                                        </div>
                                    </details>
                                </FormSection>
                            </template>

                            <div v-else-if="draft" class="imp-check">
                                <p v-if="startErrors.length > 0" class="form-note form-note--bad" role="alert" data-test="import-errors">
                                    <IconAlertCircle aria-hidden="true" />
                                    <span>{{ startErrors.join(' ') }}</span>
                                </p>

                                <div class="up-row">
                                    <div class="up-meta">
                                        <div class="up-thumb">CSV</div>
                                        <div class="min-w-0">
                                            <b class="up-name">{{ draft.fileName }}</b>
                                            <div class="up-sub">{{ __(':rows rows scanned', { rows: formatNumber(draft.rows) }) }}</div>
                                        </div>
                                    </div>
                                </div>

                                <div class="map-guide" data-test="import-required">
                                    <div class="map-guide-h">
                                        <span>{{ __('Required Fields') }}</span>
                                        <span v-if="missing.length > 0" class="mg-s">
                                            {{ missing.length === 1 ? __('Map 1 required field to import') : __('Map :count required fields to import', { count: missing.length }) }}
                                        </span>
                                        <span v-else class="status-chip status-chip--good">{{ __('Ready to import') }}</span>
                                    </div>
                                    <div class="req-pills">
                                        <span v-for="pill in pills" :key="pill.key" class="req-pill" :class="pill.ok ? 'ok' : 'miss'" :data-test="`import-pill-${pill.key}`">
                                            <component :is="pill.ok ? IconCheck : IconAlertTriangle" :size="13" aria-hidden="true" />{{ pill.label }}
                                        </span>
                                    </div>
                                </div>

                                <div class="up-map-wrap">
                                    <table class="data-tbl up-map" data-test="import-mapping">
                                        <colgroup>
                                            <col style="width: 25%" />
                                            <col style="width: 23%" />
                                            <col style="width: 31%" />
                                            <col style="width: 21%" />
                                        </colgroup>
                                        <thead>
                                            <tr>
                                                <th>{{ __('File Column') }}</th>
                                                <th>{{ __('Sample Value') }}</th>
                                                <th>{{ __('Beely Field') }}</th>
                                                <th>{{ __('Status') }}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr v-for="(column, index) in draft.columns" :key="index" :class="{ 'row-attn': targets[index] === '' }" :data-test="`import-column-${index}`">
                                                <td><code :title="column.header">{{ column.header }}</code></td>
                                                <td class="text-(--ink2)" :title="column.sample">{{ column.sample }}</td>
                                                <td>
                                                    <Dropdown
                                                        :id="`map-${index}`"
                                                        :model-value="targets[index]"
                                                        :options="fieldOptions"
                                                        :aria-label="__('Beely field for :column', { column: column.header })"
                                                        :placeholder="__('Choose Field')"
                                                        :test-id="`import-map-${index}`"
                                                        @update:model-value="(value) => mapColumn(index, value as string)"
                                                    />
                                                </td>
                                                <td>
                                                    <span v-if="targets[index] === SKIP" class="status-chip status-chip--muted">{{ __('Skipped') }}</span>
                                                    <span v-else-if="targets[index] !== ''" class="status-chip status-chip--good">{{ __('Matched') }}</span>
                                                    <span v-else class="status-chip status-chip--warn">{{ __('Needs mapping') }}</span>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>

                                <FormField
                                    v-if="kind === 'balances'"
                                    :label="__('Total points in the old system')"
                                    for="expected_points"
                                    :error="start.errors.expected_points"
                                >
                                    <input
                                        id="expected_points"
                                        v-model="expected"
                                        class="inp w-48"
                                        inputmode="numeric"
                                        autocomplete="off"
                                        :placeholder="__('e.g. 1,250,000')"
                                        :aria-invalid="!!start.errors.expected_points || undefined"
                                        data-test="import-expected-points"
                                    />
                                    <p class="fld-hint">{{ __('Every balance in the file, added up by the old system. Nothing is imported unless the file adds up to it.') }}</p>
                                </FormField>
                            </div>

                            <div class="card-f">
                                <div class="card-f-l">
                                    <span class="card-step-meta" data-test="step-meta">{{ __('Step :n of :count', { n: step + 1, count: steps.length }) }}</span>
                                </div>
                                <div class="card-f-r">
                                    <button type="button" class="page-btn page-btn--sec page-btn--sm" :disabled="step === 0" data-test="back" @click="go(step - 1)">
                                        {{ __('Back') }}
                                    </button>
                                    <button v-if="step === 0" type="submit" class="page-btn page-btn--sm" :disabled="draft === null || uploading" data-test="continue">
                                        {{ __('Continue') }}
                                    </button>
                                    <button v-else type="submit" class="page-btn page-btn--sm" :disabled="!ready || start.processing" data-test="start-import">
                                        {{ __('Start Import') }}
                                    </button>
                                </div>
                            </div>
                        </form>
                    </Panel>
                </div>

                <aside class="bld-sum">
                    <Panel :title="__('Summary')" panel-class="side-card" level="h3" data-test="summary">
                        <dl class="bs-rows">
                            <div v-for="[key, value] in summary" :key="key">
                                <dt>{{ key }}</dt>
                                <dd :class="{ 'font-normal! text-(--ink3)': value === null }">
                                    {{ value ?? (key === __('Rows') ? __('Not checked yet') : key === __('File') ? __('None chosen') : __('Pending upload')) }}
                                </dd>
                            </div>
                        </dl>
                        <ul class="imp-rules">
                            <li>{{ __('A mobile number already on file is matched, not duplicated.') }}</li>
                            <li>{{ __('Marketing consent comes only from a consent column, never from the import itself.') }}</li>
                            <li>{{ __('Opening balances must match the source system total before they apply.') }}</li>
                            <li>{{ __('Rows that fail are held back in an error file.') }}</li>
                        </ul>
                    </Panel>
                </aside>
            </div>
        </div>
    </CdpLayout>
</template>
