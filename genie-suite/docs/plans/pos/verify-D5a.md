# Verify D5a (version gate)

PASS. No blocking findings.

Tests (through slot): VersionGate|ReleaseCompatibility 37/37; Contract|Openapi|Docs filter 135/135 (drift green).

1. Routes: `device` group = AuthenticateDevice, RequireMinimumVersion, RequireIdempotencyKey; all routes in the group are gated except POST sync/commands (withoutMiddleware on that route only). time and pairing are outside the group. Gated by default for new routes. Tests cover 7 GETs + PUT floor; others (members, business-days, leases PUT/DELETE, availability, broadcasting/auth) are not tested individually, but the group wiring covers them (suspected-fine, not run).
2. Exemption is narrow (sync/changes gated, tested). Replay test with minimum 999.0.0 accepts every saved release's commands whole, all pass.
3. Comparison (php version_compare on the part before "+"): 0.10.0 >= 0.9.0 ok; "1.0.0+5" vs "1.0.0" passes; "" and no header pass (by design); "abc"/"x1" compare as below -> 426 (safe, no 500); 5000-char header -> compares fine, passes (no limit on gate, only on recording). Minor: "1.0" < "1.0.0" and "1.0.0-beta" < "1.0.0" are refused; fine for pubspec versions.
4. Recording: writes only if header non-empty, <=50 chars and different from stored; after authentication only (unauthenticated calls never reach it); junk up to 50 chars can be stored (by design, same as pairing). Revoked device: AuthenticateDevice refuses before recording. Not tested: revoked case, >50-char header (read from code only).
5. Contracts: terminal openapi has header param + 426 + minimum_version; admin +5 lines (description of app_version); pipeline +4 lines is only the shared Problem schema's optional `minimum_version` string, additive and harmless. 
6. FINDING (non-blocking): POS_MIN_TERMINAL_VERSION is documented only in config/pos.php. apps/pos/.env.example, apps/pos/README.md and docs/ARCHITECTURE.md contain no POS_* variables at all (grep), so no existing list is broken; slice-D5 says "add to .env.example and ARCHITECTURE.md (if POS_* vars are listed)" - they are not, but an operator still has no pointer; consider a commented line in .env.example.
7. Not checked: full suite, pos-terminal side (D5b), staging env files.
