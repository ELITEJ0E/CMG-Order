import { existsSync, readFileSync, renameSync, writeFileSync } from 'node:fs';

/**
 * Members in one JSON file, written whole on every change. Good enough for one process and a handful of test phones;
 * in the product, Members and the Points Ledger live in the CDP.
 */
export function memberStore(file) {
    const state = existsSync(file) ? JSON.parse(readFileSync(file, 'utf8')) : { lastNumber: 0, members: {} };

    function persist() {
        writeFileSync(`${file}.tmp`, `${JSON.stringify(state, null, 2)}\n`);
        renameSync(`${file}.tmp`, file);
    }

    return {
        all: () => Object.values(state.members),

        get: (number) => state.members[number] ?? null,

        findByPhone: (phone) => Object.values(state.members).find((member) => member.phone === phone) ?? null,

        create(phone) {
            state.lastNumber += 1;
            const number = `HH${String(state.lastNumber).padStart(6, '0')}`;
            state.members[number] = { number, phone, points: 0, joinedAt: new Date().toISOString(), pass: null };
            persist();

            return state.members[number];
        },

        save(member) {
            state.members[member.number] = member;
            persist();
        },
    };
}
