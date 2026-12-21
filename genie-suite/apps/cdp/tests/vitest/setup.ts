import type * as Inertia from '@inertiajs/vue3';
import { afterEach, vi } from 'vitest';
import { resetInertia } from './inertia';

vi.mock('@inertiajs/vue3', async (original) => {
    const fake = await import('./inertia');

    return { ...(await original<typeof Inertia>()), usePage: () => fake.page, router: fake.router };
});

afterEach(() => {
    resetInertia();
});
