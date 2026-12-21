<?php

return [

    /*
    |--------------------------------------------------------------------------
    | CDP pages
    |--------------------------------------------------------------------------
    |
    | Members and Loyalty show only for merchants with the CDP. In SSO mode the
    | Tenant's `cdp` entitlement decides; local mode has no entitlements, so
    | this flag stands in for it.
    |
    */

    'local_cdp' => (bool) env('DASHBOARD_LOCAL_CDP', true),

    /*
    |--------------------------------------------------------------------------
    | Loyalty plan page
    |--------------------------------------------------------------------------
    |
    | Where Loyalty's unlock page sends Get Loyalty: the page of the plan that
    | adds the CDP. Empty until there is one; the button then goes nowhere.
    |
    */

    'loyalty_plan_url' => env('DASHBOARD_LOYALTY_PLAN_URL'),

    /*
    |--------------------------------------------------------------------------
    | Business timezone
    |--------------------------------------------------------------------------
    |
    | The calendar business dates follow: dbt's var('business_timezone'). The
    | app runs in UTC, so "today" for figures comes from here (BusinessDay).
    |
    */

    'business_timezone' => env('DASHBOARD_BUSINESS_TIMEZONE', 'Asia/Kuala_Lumpur'),

    /*
    |--------------------------------------------------------------------------
    | Points value
    |--------------------------------------------------------------------------
    |
    | Points to the ringgit, for a point's value on Rewards: Reward Cost and
    | Points Outstanding. The EIOS points ledger carries no value, and Hungry
    | House redeems 100 points for RM 1 (the hi-fi prototype's rate).
    |
    */

    'points_per_ringgit' => (int) env('DASHBOARD_POINTS_PER_RINGGIT', 100),

    /*
    |--------------------------------------------------------------------------
    | Excel export
    |--------------------------------------------------------------------------
    |
    | Export as Excel builds the workbook on the `exports` queue
    | (App\Jobs\BuildWorkbook). The job stops after `timeout` seconds; the
    | file is kept `keep_hours` for its download, then pruned
    | (WorkbookExport).
    |
    */

    'export' => [
        'timeout' => (int) env('DASHBOARD_EXPORT_TIMEOUT', 900),
        'keep_hours' => (int) env('DASHBOARD_EXPORT_KEEP_HOURS', 24),
    ],

];
