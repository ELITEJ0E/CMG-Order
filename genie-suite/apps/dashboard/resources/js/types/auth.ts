export type User = {
    id?: number;
    name: string;
    email: string;
    avatar?: string;
    initials?: string | null;
    tenantName?: string | null;
    tenantInitial?: string | null;
    /** The Tenant's outlets trading on the business day, for the rail. */
    outletCount?: number | null;
    role?: string | null;
    email_verified_at?: string | null;
    created_at?: string;
    updated_at?: string;
    [key: string]: unknown;
};

export type Auth = {
    /** sso: signed in through Genie's Keycloak, which owns the profile, password and 2FA. */
    mode: 'local' | 'sso';
    /** Keycloak account page in sso mode. */
    accountUrl: string | null;
    /** What the user's roles let them do (the catalogue's permissions). */
    can: {
        /** The top bar's Export (`dashboard.export`). */
        export: boolean;
    };
    user: User;
};
