<?php

/*
 * LHDN's MyInvois (B14a): the POS submits each tax invoice and refund note and polls LHDN's validation. Hosts and paths
 * are LHDN's as we read its SDK [LHDN: check]: sandbox https://preprod-api.myinvois.hasil.gov.my (identity on the same
 * host), portal https://preprod.myinvois.hasil.gov.my; production https://api.myinvois.hasil.gov.my and
 * https://myinvois.hasil.gov.my. Unset, every call fails as unavailable and the outbox waits.
 */
return [
    // The API, e.g. https://preprod-api.myinvois.hasil.gov.my.
    'api_url' => env('MYINVOIS_API_URL'),
    // The identity service's base: POST {identity_url}/connect/token. Defaults to the API's host.
    'identity_url' => env('MYINVOIS_IDENTITY_URL') ?: env('MYINVOIS_API_URL'),
    // The portal, for the validation link: {portal_url}/{uuid}/share/{longId}.
    'portal_url' => env('MYINVOIS_PORTAL_URL'),

    // Seconds a call may take.
    'timeout' => (int) env('MYINVOIS_TIMEOUT', 30),
    // LHDN's limits for a submission [LHDN: check]: documents, and bytes of the documents as sent.
    'submit_batch' => 100,
    'submit_bytes' => 5 * 1024 * 1024,
    // Submissions a delivery run makes at most.
    'batches_per_run' => 10,
    // Seconds before each poll of a submission, then hourly.
    'poll_after' => [5, 15, 60, 300],

    // Genie's credentials as intermediary (submitting on behalf of each supplier by its TIN); a supplier with its own
    // client ID and secret uses those instead.
    'client_id' => env('MYINVOIS_CLIENT_ID'),
    'client_secret' => env('MYINVOIS_CLIENT_SECRET'),

    // Consolidated e-invoices (B14c) [LHDN: check 13, 19, 21]: a sale above this (sen, tax included, strictly above)
    // is never consolidated and gets its own general-public invoice; a consolidated document's encoded bytes at most
    // (room under LHDN's 300 KB for B14b's signature), split on day boundaries past it.
    'consolidation_limit' => 1_000_000,
    'consolidated_max_bytes' => 250_000,
    // The month is built from this day of the next (Malaysian time), once no business day of it is open at the outlet;
    // from the second day regardless; until the third, after which it waits for the next month's build.
    'consolidate_from_day' => 1,
    'consolidate_anyway_day' => 5,
    'consolidate_until_day' => 7,
    // Corrections (B14c) [LHDN: check 23, 27]: a document is cancelled within this many hours of validation; an order
    // whose invoice was cancelled or credited waits this long for the Back Office to re-issue it before it goes to the
    // month or to General Public; a valid full invoice is read again at these seconds after validation, for its buyer's
    // rejection request.
    'cancel_hours' => 72,
    'reissue_grace_hours' => 24,
    'watch_after' => [86_400, 172_800, 255_600],
    // For the dev stack before B14b: a local MyInvois that takes every document and validates it on the first poll.
    'fake' => (bool) env('MYINVOIS_FAKE', false),
];
