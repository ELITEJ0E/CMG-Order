import { router } from '@inertiajs/vue3';
import { computed, ref, shallowRef } from 'vue';
import { toast } from 'vue-sonner';
import { __ } from '@/i18n';
import { layout as layoutRoute } from '@/routes/dashboard';
import type { CardId } from '@/types/generated/Cards';
import { moveTo } from './board';

/**
 * Customise on My Dashboard (HITL 47 a, 49 a): edit mode over the page's
 * own layout. The board is a draft until Done saves it; Cancel throws the
 * changes away, back to the board as it was when Customise opened. Reset to
 * Default puts the standard board in the draft, and Done on it deletes the
 * user's layout on the server, so they follow the standard again.
 *
 * Done shows the saved board at once and keeps showing it until the page's
 * `layout` comes back with it; a refused save (a 422 naming the card) opens
 * edit mode again on the same draft.
 */
export function useCustomise(options: {
    /** The page's layout, as saved. */
    layout: () => CardId[];
    /** The standard board, which Reset to Default puts back. */
    standard: () => CardId[];
}) {
    const editing = ref(false);
    const draft = ref<CardId[]>([]);
    /** The board when Customise opened, which Cancel goes back to. */
    let opened: CardId[] = [];
    /** The board Done saved, shown until the page's layout has it. */
    const saving = shallowRef<CardId[] | null>(null);

    /** The board the page draws: the one being saved, else the layout. */
    const board = computed(() => saving.value ?? options.layout());

    function start(): void {
        opened = [...board.value];
        draft.value = [...opened];
        editing.value = true;
    }

    function cancel(): void {
        draft.value = [...opened];
        editing.value = false;
    }

    function reset(): void {
        draft.value = [...options.standard()];
    }

    function move(id: CardId, index: number): void {
        draft.value = moveTo(draft.value, id, index);
    }

    function remove(id: CardId): void {
        draft.value = draft.value.filter((card) => card !== id);
    }

    function add(id: CardId): void {
        if (!draft.value.includes(id)) {
            draft.value = [...draft.value, id];
        }
    }

    function done(): void {
        const cards = [...draft.value];
        editing.value = false;

        if (sameBoard(cards, opened)) {
            return;
        }

        saving.value = cards;

        router.put(
            layoutRoute.url(),
            { cards },
            {
                preserveScroll: true,
                preserveState: true,
                onError: (errors) => {
                    draft.value = cards;
                    editing.value = true;
                    toast.error(
                        errors.cards ?? __('Unable to save the dashboard'),
                    );
                },
                onFinish: () => {
                    saving.value = null;
                },
            },
        );
    }

    return {
        editing,
        draft,
        board,
        start,
        cancel,
        reset,
        move,
        remove,
        add,
        done,
    };
}

function sameBoard(a: CardId[], b: CardId[]): boolean {
    return a.length === b.length && a.every((id, i) => id === b[i]);
}
