/**
 * Midfi shell.js tip-flip: when a [data-tip] sits near the content's right edge
 * (against a tool panel or the window), open the tip leftward so it isn't clipped.
 */
export function useMidfiTipFlip() {
    function onTipMouseOver(event: MouseEvent) {
        const target = event.target;

        if (!(target instanceof Element)) {
            return;
        }

        const el = target.closest('[data-tip]');

        if (!(el instanceof HTMLElement)) {
            return;
        }

        const content =
            document.querySelector('[data-midfi-content]') ??
            document.querySelector('[data-dashboard]');

        if (!(content instanceof HTMLElement)) {
            return;
        }

        const tipWidth = 232;
        const rect = el.getBoundingClientRect();
        const wouldOverflow =
            rect.left - 8 + tipWidth >
            content.getBoundingClientRect().right - 14;

        el.classList.toggle('midfi-tip-flip', wouldOverflow);
    }

    return { onTipMouseOver };
}
