import { resolve } from 'node:path';

/** The CDP app folder; the config and the global setup run from anywhere. */
export const APP = resolve(import.meta.dirname, '../..');

export const PORT = 8012;
export const BASE_URL = `http://localhost:${PORT}`;

/**
 * The UI server's environment, on top of the dev .env (Laravel never overrides a variable already set): its own
 * databases, copied fresh each run from the templates tests/ui/database.php builds, and nothing shared with the dev
 * server that could leak data between them (sessions and cache live in its own database, jobs run in the request).
 */
export const serverEnv: Record<string, string> = {
    APP_URL: BASE_URL,
    // The dev server's superuser, not the dev .env's cdp_app: tests/ui/database.php creates and drops these databases
    // and migrates them, and builds the warehouse's marts, as the tests do (phpunit.xml).
    DB_USERNAME: 'postgres',
    DB_PASSWORD: 'postgres',
    DB_DATABASE: 'genie_cdp_ui',
    DB_CUSTOMER_DATABASE: 'genie_cdp_customer_ui',
    WAREHOUSE_DATABASE: 'genie_cdp_warehouse_ui',
    WAREHOUSE_USERNAME: 'postgres',
    WAREHOUSE_PASSWORD: 'postgres',
    SESSION_COOKIE: 'cdp_ui_session',
    QUEUE_CONNECTION: 'sync',
    QUEUE_CUSTOMER_DRIVER: 'sync',
    QUEUE_EXPORTS_DRIVER: 'sync',
    MAIL_MAILER: 'array',
    // A dev toolbar over the page would cover what the tests click and look at.
    DEBUGBAR_ENABLED: 'false',
    PULSE_ENABLED: 'false',
    TELESCOPE_ENABLED: 'false',
    NIGHTWATCH_ENABLED: 'false',
    PHP_CLI_SERVER_WORKERS: '8',
    // Add Member's and Replace Mobile Number's journeys: phones with a fixed code, sent nothing (ADR-030's Test Phones).
    OTP_TEST_PHONES: '+60100000009=246810,+60100000008=135790',
};
