<script setup lang="ts">
import { useExportSection } from '@genie/ui/lib/page-export';
import { Link } from '@inertiajs/vue3';
import { IconChevronRight } from '@tabler/icons-vue';
import { computed, useTemplateRef } from 'vue';
import { figureCell, textCell } from '@/exportCells';
import { __, formatNumber, formatShare } from '@/i18n';

/** A part of the whole: its name, count and colour; in a keyed bar, what it came to and the page it opens. */
export type DistPart = { key: string; label: string; count: number; color: string; sub?: string; href?: string };

/**
 * A whole in parts (CDP hi-fi v1.0 `voucher.html`'s `dist`, the Pattern Kit's distribution): one 100% bar, then a
 * one-line row per part with its swatch, count and share. A part with none keeps its row but takes no room on the bar.
 * `keyed` gives the bar a one-line key instead of the table, each part's share beside its name, where a ranking
 * follows (`voucher-performance.html`'s `distHtml`); each part's count is then in its bar's tip. In the page's Excel
 * export: each part's count and share, and what it came to where the key says.
 */
const props = defineProps<{
    parts: DistPart[];
    /** The name and count columns' headers. */
    heads?: [string, string];
    keyed?: boolean;
}>();

const bar = useTemplateRef<HTMLElement>('bar');
const total = computed(() => props.parts.reduce((sum, part) => sum + part.count, 0));
const subs = computed(() => props.parts.some((part) => part.sub));

useExportSection(() =>
    props.parts.length === 0
        ? null
        : {
              columns: [props.heads?.[0] ?? '', props.heads?.[1] ?? __('Count'), __('Share'), ...(subs.value ? [''] : [])],
              rows: props.parts.map((part) => [
                  textCell(part.label),
                  figureCell(formatNumber(part.count)),
                  figureCell(formatShare(total.value === 0 ? 0 : part.count / total.value)),
                  ...(subs.value ? [textCell(part.sub)] : []),
              ]),
          },
    // Two roots: the section is the bar's.
    () => bar.value,
);

const label = computed(() => props.parts.map((part) => `${part.label} ${formatShare(part.count / total.value)}`).join(', '));
</script>

<template>
    <div ref="bar" class="dist-bar" role="img" :aria-label="label">
        <template v-for="part in parts" :key="part.key">
            <i v-if="part.count > 0" :style="{ width: `${(part.count / total) * 100}%`, background: part.color }" :title="`${part.label}: ${formatNumber(part.count)}, ${formatShare(part.count / total)}`" />
        </template>
    </div>
    <div v-if="keyed" class="dist-key" data-test="dist-key">
        <component :is="part.href ? Link : 'span'" v-for="part in parts" :key="part.key" :href="part.href" :class="{ 'dist-key-link': part.href }" :data-test="`dist-${part.key}`">
            <i :style="{ background: part.color }" aria-hidden="true" />{{ part.label }}<b class="tabular-nums">{{ formatShare(total === 0 ? 0 : part.count / total) }}</b>
            <span v-if="part.sub" class="dist-key-sub tabular-nums">({{ part.sub }})</span>
            <IconChevronRight v-if="part.href" class="dist-key-go" aria-hidden="true" />
        </component>
    </div>
    <div v-else class="data-tbl-wrap">
        <table class="data-tbl dist-tbl">
            <colgroup>
                <col />
                <col class="dist-tbl-n" />
                <col class="dist-tbl-n" />
            </colgroup>
            <thead>
                <tr>
                    <th>{{ heads?.[0] }}</th>
                    <th class="r">{{ heads?.[1] }}</th>
                    <th class="r">{{ __('Share') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="part in parts" :key="part.key" :data-test="`dist-${part.key}`">
                    <td>
                        <span class="dist-tbl-name"><i :style="{ background: part.color }" aria-hidden="true" />{{ part.label }}</span>
                    </td>
                    <td class="r tabular-nums">{{ formatNumber(part.count) }}</td>
                    <td class="r tabular-nums">{{ formatShare(part.count / total) }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
