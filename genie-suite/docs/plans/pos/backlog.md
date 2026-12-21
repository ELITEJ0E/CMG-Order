# POS backlog

Asked for, not designed or scheduled. Each item says who asked and when.

## Asked for

- **The real MyInvois (LHDN)**, B14b of [slice-B14.md](./slice-B14.md) (the user, 2026-12-18: skip the LHDN integration for now). What's there: full tax invoices, consolidated e-invoices and their numbers are built against a fake MyInvois (B14a, B14c: `FakeMyInvois` in tests, `LocalMyInvois` in dev), and staging runs with `MYINVOIS_FAKE=true` (D1). Nothing calls LHDN. B14b is the rest:
  - signing (document version 1.1) with the supplier's or the intermediary's certificate;
  - the real token flow;
  - TIN validation;
  - a sandbox run of every call B14a and B14c make, and fixing B14a's wire shapes where the sandbox disagrees.
  
  It needs Genie's registration as a MyInvois intermediary, sandbox credentials, a test taxpayer TIN and a signing certificate, none of which exist yet. Waiting on it:
  - T17's decision 2: no tax invoice for a person with a MyKad and no TIN until LHDN's rule is checked.
  - B14c's decision 1, option 2: a consolidated credit note through the Back Office, if LHDN confirms it.
