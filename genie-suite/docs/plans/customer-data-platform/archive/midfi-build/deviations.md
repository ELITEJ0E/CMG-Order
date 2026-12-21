# CDP: intentional deviations from the midfi

The Customer Data Platform (`apps/cdp/`) only; the Dashboard's are in [`../dashboard/deviations.md`](../../../dashboard/deviations.md). Do not “fix” these when matching the midfi kit unless product explicitly asks.

| Area | Kit says | CDP does | Why |
|------|----------|----------|-----|
| All Transactions: amount column | midfi `transactions.html` default columns end with Grand Total | Net Total (collected less refunds, nothing for a voided order) is the default; Grand Total is in *Edit Columns* | A partly refunded order shows what it kept, as a Member's Total Spent counts it (the user, 2026-11-04) |
| All Transactions: Orders KPI | Every order | Refunded orders counted, voided ones not; the card says how many were voided | A voided order never happened (the user, 2026-11-04) |
