# TaskFlow v1.2.0: 1,000-account capacity report

The upgraded build completed the local test with **1,000 registered accounts, 60,000 tasks and up to 100 authenticated clients in flight**. This is evidence for the tested workload, not a hosting SLA and not a 1,000-concurrent-user test.

## Same-dataset backend comparison

The exact v1.1.3 controllers and the new controllers ran against the same fixture, before and after migration. Sixty warm observations per route followed five discarded warm-ups. These medians time controller work, PostgreSQL and response serialization; they exclude network, session middleware and browser rendering.

| Read | v1.1.3 median | v1.2.0 median | SQL queries before → after | JSON bytes before → after |
| --- | ---: | ---: | ---: | ---: |
| Busy workspace overview | 36.03 ms | 9.63 ms | 15 → 13 | 6,168 → 3,313 |
| My Tasks | 37.29 ms | 5.52 ms | 15 → 9 | 6,364 → 4,324 |
| Busy board | 54.36 ms | 35.65 ms | 22 → 20 | 53,073 → 39,345 |
| Task detail | 11.76 ms | 6.75 ms | 11 → 12 | 16,621 → 2,483 |
| Inbox | 10.25 ms | 10.30 ms | 2 → 2 | 5,030 → 5,030 |


## End-to-end HTTP workload

One local Linux host ran PostgreSQL 18.7 and PHP 8.6.0 with the CLI server worker setting at 12. Both versions used fresh equivalent fixtures and direct loopback HTTP. The data included 21 workspaces and 184 projects, with 400 members and 36,000 tasks in one busy workspace. Login setup and warm-up requests are excluded. This was a short, closed-loop burst (one outstanding request per client), not a fixed-arrival or endurance test. Payload sizes in the controller probe are uncompressed.

| Phase | Clients | Requests | v1.1.3 p95 | v1.2.0 p95 | Completed req/s before → after |
| --- | ---: | ---: | ---: | ---: | ---: |
| Hot-workspace reads | 36 | 540 | 1049 ms | 1393 ms | 37.6 → 28.5 |
| Mixed across workspaces | 100 | 800 | 4176 ms | 8204 ms | 34.6 → 26.5 |
| Same workspace, different project writes | 48 | 384 | 2124 ms | 4204 ms | 33.9 → 24.6 |


The upgraded build completed **1,724 measured requests with zero unexpected HTTP errors or timeouts**. It persisted all 584 task writes, and every rollup bucket matched the source rows afterward. The 400th member was discoverable through project-assignee search. Same-revision board moves returned one 200 and one expected 409; both a cross-workspace read and write returned 404. Those deliberate negative probes are separate from the workload error count.

The raw HTTP results include queueing in a local development server. The upgraded build was slower in this paired burst run: mixed-traffic p95 rose from 4.2 to 8.2 seconds, and completed throughput fell. Earlier runs fluctuated but did not establish a reliable end-to-end gain. Zero errors does not make that latency acceptable. Use this build for staging validation, not as production-capacity approval. The same-dataset controller timing and payload reductions measure the backend improvement more directly. Repeat the workload on the target HTTPS infrastructure before committing to a response-time objective.

## Verification

73 PostgreSQL-backed Pest tests (1,114 assertions), 3 frontend tests, 4 Chromium workflows and 90/90 registered route/method success checks passed. The migration rehearsal kept 60,584 existing tasks, produced matching dashboard totals, and rolled back without removing source records. This was not a penetration test.

## What changed

- Board columns share one filtered count query. The response carries only names used by visible cards and a 30-person project roster page. Task detail also avoids shipping the full roster; its assignee picker queries only eligible project members, with scope and role checks on the server.
- Overview and My Tasks no longer build and serialize each other's unused results. Project progress and dashboard status/overdue totals read project/date buckets maintained in the same PostgreSQL transaction as task changes. The dashboard still scopes the project set to the current viewer and counts the viewer's assignments separately. No authorization decisions are cached across requests.
- Task and project edits share the parent workspace row lock, then take the existing exclusive project lock. Workspace-wide changes such as membership revocation and archive keep the exclusive parent lock. Writes in unrelated projects can proceed together, while board order and revisions remain guarded.
- Added tenant/query-shaped indexes for task history, archived tasks, My Tasks and the notification timeline. The previous validation, replay handling and revision checks remain active.

## Recommended deployment baseline

Keep the current Laravel and PostgreSQL architecture. Use a production web server and PHP runtime behind HTTPS, separate supervised queue workers, one scheduler, and a managed PostgreSQL instance on a private network. Size the total PHP and worker connection budget below the database limit, with headroom for operations and maintenance. Keep the database-backed session and queue on shared infrastructure and leave auth throttles, CSRF protection, tenant checks and secure cookies enabled. The queue and task writes currently share the database transaction; moving jobs to another backend independently would change that guarantee.

Monitor p50/p95 and error rates by endpoint, database CPU and connection saturation, lock waits, queues, slow queries, and backup restore results. Set a workload-specific service target before deciding how many app replicas are needed. Start with a staging run representative of the busiest workspace and measure for longer than a short burst before inviting a full team. These are deployment recommendations, not a verified production configuration.

Sources: [PostgreSQL 18 row locks](https://www.postgresql.org/docs/18/explicit-locking.html#LOCKING-ROWS), [Laravel deployment guide](https://laravel.com/docs/13.x/deployment).

## Upgrade and rollback

Back up PostgreSQL and take a maintenance window. New indexes and the rollup backfill run in migrations. The backfill briefly blocks task writes so the counts and trigger begin from a consistent state. Stop the old web processes, queue and scheduler before applying the migration; keep the same app key and database. For Windows, follow the README and run the launcher after replacing the app files. On native hosting, run `php artisan migrate --force` and restart the new code. Do not run the development server on a public host.

For a coordinated rollback, stop the new code, roll back these two capacity migrations, and then start the previous release. Rollback removes only the new indexes, derived buckets and their trigger. The underlying tasks, memberships and history are untouched.

## Reproduce locally

Use only a fresh, loopback PostgreSQL database named `taskflow_bench_*` with `APP_ENV=local`. Use test-only credentials and do not run this against production or a shared host. The seed script refuses a nonempty user table and non-loopback database hosts.

1. Prepare dependencies, generate a separate local app key, build the assets, and set environment variables for the disposable database and a loopback `APP_URL`.
2. Run `php artisan migrate --force`, then `php scripts/performance/seed.php`. For repeatable timing, flush the fixture workload before benchmarking; the recorded run used an explicit PostgreSQL checkpoint.
3. On a Unix/POSIX benchmark host, from `public/` start `PHP_CLI_SERVER_WORKERS=12 php -d opcache.enable_cli=1 -S 127.0.0.1:8509 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`. This is a benchmark-only server, not a production target.
4. In the runner terminal, set `TASKFLOW_BENCH_ASSET_VERSION` to the output of `php -r 'echo hash_file("xxh128","public/build/manifest.json");'` and run `node scripts/performance/workload.mjs http://127.0.0.1:8509`. The script only accepts an explicit loopback HTTP origin.
5. On v1.2.0, run `php scripts/performance/check-locks.php` against that fixture to check lock behavior across separate PostgreSQL connections.
6. Use fresh fixtures for comparisons. The workload performs actual task writes inside the disposable database. The low-cost password hash is a fixture-only choice and login setup is not part of the measured timings.
