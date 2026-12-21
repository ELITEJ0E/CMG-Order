export const TYPEWRITER_CHAR_MS = 16;

export function commonPrefixLength(a: string, b: string): number {
    const limit = Math.min(a.length, b.length);
    let index = 0;

    while (index < limit && a.charAt(index) === b.charAt(index)) {
        index += 1;
    }

    return index;
}

/**
 * Grow `revealed` toward `target` one character at a time.
 * Words (`\S+\s*`) are the unit of the stream; letters animate within the current word.
 */
export function nextTypewriterReveal(revealed: string, target: string): string {
    if (revealed === target) {
        return target;
    }

    if (!target.startsWith(revealed)) {
        return target.slice(0, commonPrefixLength(revealed, target));
    }

    return revealed + target.charAt(revealed.length);
}

export function fastForwardTypewriter(target: string): string {
    return target;
}
