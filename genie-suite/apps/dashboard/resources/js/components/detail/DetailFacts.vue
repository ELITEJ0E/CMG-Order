<script setup lang="ts">
import { useExportSection } from '@genie/ui/lib/page-export';
import { textCell } from '@genie/ui/lib/page-export';
import { __ } from '@/i18n';
import type { DetailFact } from '@/lib/detail-facts';

/**
 * A detail's Profile (hi-fi v0.1 `.bz-facts`): label and value rows in a
 * narrow card, such as the slide-in, and a grid of tiles in a wide one.
 * The width is the card's own (`@container detail`), not the window's.
 */
const props = defineProps<{
    facts: DetailFact[];
}>();

/**
 * In the Excel export: a row a fact, as shown; the chips as one list, the
 * line under a value in a column of its own.
 */
useExportSection(() => {
    if (props.facts.length === 0) {
        return null;
    }

    const notes = props.facts.some((fact) => fact.sub);

    return {
        columns: [__('Detail'), __('Value'), ...(notes ? [__('Note')] : [])],
        rows: props.facts.map((fact) => [
            textCell(fact.count ? `${fact.label} (${fact.count})` : fact.label),
            textCell(fact.chips ? fact.chips.join(', ') : fact.value),
            ...(notes ? [textCell(fact.sub)] : []),
        ]),
    };
});
</script>

<template>
    <dl class="detail-facts">
        <div v-for="fact in facts" :key="fact.label">
            <dt>
                {{ fact.label }}
                <span v-if="fact.count" class="detail-facts-count">{{
                    fact.count
                }}</span>
            </dt>
            <dd>
                <span v-if="fact.chips" class="detail-chips">
                    <span
                        v-for="chip in fact.chips"
                        :key="chip"
                        class="detail-chip"
                        >{{ chip }}</span
                    >
                </span>
                <template v-else>{{ fact.value }}</template>
                <span v-if="fact.sub" class="detail-facts-sub">{{
                    fact.sub
                }}</span>
            </dd>
        </div>
    </dl>
</template>
