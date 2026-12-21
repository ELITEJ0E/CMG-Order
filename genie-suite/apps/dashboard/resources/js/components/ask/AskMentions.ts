import { Link } from '@inertiajs/vue3';
import { computed, defineComponent, h } from 'vue';
import type { PropType } from 'vue';
import {
    PREVIEW_VISIT,
    useDetailPreview,
} from '@/composables/useDetailPreview';
import { mentionSegments } from '@/lib/ask-answer';
import type { AnswerEvidenceData } from '@/types/generated/Ask';

/**
 * A sentence of Beely's answer with each outlet and item it names as a link
 * to that one's slide-in, over the page the person is on. A render function,
 * not a template: the links sit inside the sentence's own spaces, which a
 * template's whitespace rules would add to or take from.
 */
export default defineComponent({
    name: 'AskMentions',
    props: {
        text: { type: String, required: true },
        evidence: {
            type: Array as PropType<readonly AnswerEvidenceData[]>,
            required: true,
        },
    },
    setup(props) {
        const { previewHref } = useDetailPreview();
        const segments = computed(() =>
            mentionSegments(props.text, props.evidence),
        );

        return () =>
            segments.value.map((segment) =>
                segment.target === null
                    ? segment.text
                    : h(
                          Link,
                          {
                              href: previewHref(segment.target, segment.text),
                              ...PREVIEW_VISIT,
                              class: 'ask-mention',
                          },
                          () => segment.text,
                      ),
            );
    },
});
