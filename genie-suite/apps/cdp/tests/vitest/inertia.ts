import { vi } from 'vitest';
import { reactive } from 'vue';

/**
 * The Inertia page a mounted component sees through `usePage()`, and spies in place of `router`'s visits, so a component
 * test needs no app, server or browser. `setup.ts` puts both in place of `@inertiajs/vue3`'s and resets them after each
 * test; `Link`, `useForm` and the rest stay Inertia's own.
 *
 *     setPage({ props: { auth: { user: { name: 'Aina' } } }, url: '/members?sort=-spend' });
 *     await wrapper.find('th button').trigger('click');
 *     expect(router.get).toHaveBeenCalledWith('/members', { sort: 'spend' }, expect.anything());
 */
export interface FakePage {
    component: string;
    url: string;
    props: Record<string, unknown>;
}

function blankPage(): FakePage {
    return { component: '', url: '/', props: { locale: 'en' } };
}

export const page = reactive<FakePage>(blankPage());

/** Change the page: props are merged over the defaults (`locale: 'en'`), so pass only what the component reads. */
export function setPage(changes: { component?: string; url?: string; props?: Record<string, unknown> }): void {
    Object.assign(page, { ...blankPage(), ...changes, props: { ...blankPage().props, ...changes.props } });
}

export const router = {
    visit: vi.fn(),
    get: vi.fn(),
    post: vi.fn(),
    put: vi.fn(),
    patch: vi.fn(),
    delete: vi.fn(),
    reload: vi.fn(),
    replace: vi.fn(),
    on: vi.fn(() => () => {}),
    cancelAll: vi.fn(),
};

export function resetInertia(): void {
    setPage({});
    Object.values(router).forEach((spy) => spy.mockClear());
}
