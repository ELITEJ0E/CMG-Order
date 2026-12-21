/**
 * The hi-fi prototype the parity specs measure against: the only line to change when a new hi-fi arrives.
 * Relative to the repository root.
 */
export const PROTOTYPE = 'docs/plans/customer-data-platform/reference/CDP Hi-Fi v1.0';

/**
 * Prototype v1.1, which the Campaign module follows (K10): the sidebar's Campaigns group is measured against it, the
 * rest against PROTOTYPE until the CDP moves to v1.1 as a whole.
 */
export const CAMPAIGN_PROTOTYPE = 'docs/plans/customer-data-platform/reference/CDP Prototype v1.1';

/** Hungry House's owner in the dev Keycloak realm (infra/keycloak/realm-genie.json). */
export const STAFF = { email: 'owner@genie.test', password: 'password' };
