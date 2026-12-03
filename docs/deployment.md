# Verification and deployment gates

## Test matrix
- Pest against PostgreSQL: authentication, owner initialization/transfer, invitation expiry/revocation/replay/wrong verified email, dual-workspace access, revoked members, private project lists, assignment FK and policy, stale writes, archive, own comments only, and notifications after revocation. Exercise mismatched parent IDs and make sure unauthorized data does not appear in Inertia props, error bodies, search, totals, logs or notifications. Include transaction/race tests outside a test-wide wrapping transaction.
- Vitest/RTL: status and priority presentation, capability gates, move intent, validation, keyboard navigation and conflict recovery; Playwright: separate owner/teammate/outsider contexts, registration via local captured email, invitation, project membership, assignment, drag and keyboard move, reload, comment and dashboard total. Use sample data only.
- CI: lockfile installs, deterministic PostgreSQL service, lint/format, PHP static analysis, TS, unit/integration and Playwright, production asset build, known-vulnerability audit, no publication or secrets in pull requests. Commands and versions become authoritative after Phase 1 runs them.

## Later deployment
Verify a host supports PHP 8.6, HTTPS, PostgreSQL 18 over a secure network, supervised Laravel workers, scheduling where enabled, logs and rollback. Publish only the `public/` directory. Use least-privilege runtime DB credentials and separate migration credentials when available. Use trusted proxy configuration, Secure/HttpOnly session cookies with appropriate SameSite, sane headers, secret management, `APP_DEBUG=false`, and log redaction. Build immutable assets, migrate intentionally with a pre-change snapshot, then deploy with health/smoke checks; restart workers with fresh code. Use backward-compatible expand/contract migrations; app rollback is safe only while DB schema is compatible. Rehearse restore to isolated staging. Staging verification includes verification/reset mail, queue retry/deduplication, two-tenant isolation and a backup/restore check. No hosting service has been authorized or provisioned.

Assignment and update jobs are enqueued in the same PostgreSQL transaction as the write. Keep the queue on that connection to retain atomicity. Moving to a separate queue backend requires an outbox or another atomic mechanism. Retries must be bounded, identifiable and recorded; recheck access at delivery and read time and dedupe per event/recipient. A failed job must not undo or repeat the originating task mutation.

## Production command checklist

1. Confirm the chosen host can run PHP 8.6 with PostgreSQL support, a separate queue process, and a web server with a document root of `public/`. Keep the development Compose mail interface private.
2. On a build runner with the final app code, run `composer install --no-interaction --prefer-dist`, `php artisan wayfinder:generate --with-form`, `npm ci`, and `npm run build`. Ship the locked build output with production Composer dependencies (`composer install --no-dev --optimize-autoloader --no-interaction`) and without test mail tools or test data.
3. On staging, inject a stable `APP_KEY`, `APP_URL=https://your-staging-host`, database and SMTP settings, and secure session settings. Generate the key once and store it securely; don't rotate it as part of routine releases. Configure trusted proxies only to the infrastructure's actual proxy addresses. Enforce HTTPS at the edge.
4. Take a consistent PostgreSQL snapshot or custom-format logical backup. Run `php artisan migrate --force` with the migration account, then `php artisan optimize` with final runtime configuration. Do not execute migration-reset commands on staging or production.
5. Supervise `php artisan queue:work database --sleep=1 --tries=4 --timeout=30`. Check failed jobs and protect log/backup access. Do not point the task notification queue at another database. Run one scheduler process, or call `php artisan schedule:run` once per minute from the platform scheduler. Do not do both. Run `php artisan schedule:list` to inspect deadline reminder registration. See [Laravel scheduling](https://laravel.com/docs/13.x/scheduling).
6. Verify `/up` and perform real staging registration, verification, reset, invite and notification smoke tests; the health route alone does not establish DB/mail/worker readiness. Confirm a test user from another workspace cannot open a private project. Use only staging mail recipients and fictional data.
7. If a release breaks, stop new writes if needed, revert app/assets while the schema is compatible, rebuild the configuration cache, and restart workers. Restore a database backup to a separate instance first; validate counts, memberships and task consistency before any recovery switch. Do not overwrite a production database without an approved data-loss window.


## Practice backup and recovery

Take a custom-format logical backup and keep it encrypted and outside source control. Back up configuration separately using an approved secrets manager, not by bundling production `.env` with the database. Use PostgreSQL client tools matching the server major version, and run the following against **non-production data** first. This example uses PostgreSQL's connection environment variables or service configuration; do not put database credentials in command history.

```sh
pg_dump --format=custom --no-owner --no-privileges --file=taskflow.dump --dbname=taskflow_staging
pg_restore --list taskflow.dump
# Create a separate empty rehearsal database first. Never target a live database.
pg_restore --exit-on-error --single-transaction --no-owner --no-privileges --dbname=taskflow_restore_rehearsal taskflow.dump
```

Use a disposable host/database and leave out `--clean`. Confirm the restore is intact by checking users, workspace/project membership, open tasks, task history and notifications. Start the restored application with external email, queue and scheduler disabled until the environment has been isolated and verified. Test a known authorized user and a known outside user. Rehearse the switch before deciding whether to use an archived backup for real recovery.

On the Windows Compose dev install, `docker compose exec -T db pg_dump -U taskflow -d taskflow -Fc -f /tmp/taskflow.dump` writes the archive in the database container. Copy it out with `docker compose cp db:/tmp/taskflow.dump ./taskflow.dump`. Avoid PowerShell binary redirection and keep that backup outside Git.


## TaskFlow 1.1.2 migration

Use a maintenance window. Drain old web and background processes before migrating, so pre-1.1.2 code cannot handle new staged invitations. Run the forward migration with the new code and restart the new app, worker and scheduler together. Existing active links stay active. A schema rollback deliberately revokes staged links before removing the pending-delivery column; do not promise delivery of an in-flight invitation across a rollback.


## TaskFlow 1.1.3 migration

Run the normal stopped-service upgrade. The migration initializes settings/comment revisions to 1 on existing rows without changing their content. Resume only the new code after migration and reload previously opened browser tabs. Workspace/project settings updates and comment edits now require a revision; older clients receive a validation error rather than a stale overwrite. Do not mix old and new writers. In a coordinated rollback, stop the new code before removing the new revision columns and restart the previous package afterward.


## TaskFlow 1.2.0 performance migration

Use the stopped-service upgrade in [Capacity and operational guardrails](capacity.md). The migration creates supporting indexes and backfills transactional dashboard summaries. Benchmark the largest production-like workspace on the target infrastructure, not only average workspaces. Check worker connection budget and backup/recovery before setting a concurrency target.
