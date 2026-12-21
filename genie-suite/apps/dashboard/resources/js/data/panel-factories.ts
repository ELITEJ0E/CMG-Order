import type {
    DomainPanelDef,
    DomainPanelRender,
    DomainPanelRow,
} from '@/types/domain-pages';

/** Panel and row builders for config-driven pages (`data/domain-pages/*`). */
export function panel(
    id: string,
    title: string,
    tooltip: string,
    options: {
        subtitle?: string;
        source?: string;
        missingMart?: string;
        render?: DomainPanelRender;
    } = {},
): DomainPanelDef {
    return {
        id,
        title,
        tooltip,
        ...options,
    };
}

export function row(
    columns: 1 | 2 | 3,
    panels: DomainPanelDef[],
): DomainPanelRow {
    return { columns, panels };
}
