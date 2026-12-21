import { inject, provide } from 'vue';
import type { InjectionKey } from 'vue';
import type { PeriodScope } from './types';

const PERIOD_SCOPE: InjectionKey<PeriodScope> = Symbol('period-scope');

/** Give the Period and Compare pills under this component the app's period and words. */
export function providePeriodScope(scope: PeriodScope): PeriodScope {
    provide(PERIOD_SCOPE, scope);

    return scope;
}

/** The period scope an ancestor provides; the pills cannot work without one. */
export function usePeriodScope(): PeriodScope {
    const scope = inject(PERIOD_SCOPE, null);

    if (!scope) {
        throw new Error('The Period and Compare pills need a period scope: call providePeriodScope() in an ancestor.');
    }

    return scope;
}
