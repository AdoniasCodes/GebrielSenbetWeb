
## Applying migrations to production (added 2026-09-04)

There is no Supabase and no separate DB console step here: the database is plain
MySQL/MariaDB on the cPanel account, and migrations are applied by hitting an
endpoint in the app itself.

**Normal path, one call for everything.** The runner applies every pending
migration in file order in a single request, so there is never a need to run
them one at a time:

```sh
curl -X POST -H "X-DEPLOY-TOKEN: <token>" \
  https://mekaneselamss.com/api/admin/deploy/migrate.php
```

It returns
`{applied, skipped, failed, bootstrapped, pruned}`. Deploy the code first, since
the runner reads the `db/migrations` files that the deploy just copied up.

**Fallback path, phpMyAdmin.** If the endpoint cannot be reached, import
`db/bundles/019-032_combined.sql` into `mekanefh_RealDb` from phpMyAdmin's
Import tab. The bundle concatenates the pending migrations *and* writes their
`schema_migrations` rows with each file's real sha256, so the endpoint afterwards
reports them as `skipped` rather than trying to apply them twice. Regenerate it
whenever a migration is added or edited, then re-verify by restoring a
001-018 baseline, importing the bundle, and confirming the endpoint answers
`applied: [], failed: []`.
