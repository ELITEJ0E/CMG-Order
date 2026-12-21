# No shared-table migrations here

All four Genie apps share one database (`genie`). To avoid conflicting
`CREATE TABLE` migrations, **shared/business tables are owned and migrated only by
`apps/api`** (users, cache, jobs, personal_access_tokens, businesses, products, orders, ...).

Do NOT add migrations for shared tables here. Run migrations from `apps/api`:

```bash
php apps/api/artisan migrate
```

The only migrations that belong in this folder are tables that are **private to this
app** and prefixed with `DB_PREFIX` (`portal_`). Example: `portal_audit_logs`.
If you create one, prefix the table name and never duplicate a table api already owns.
