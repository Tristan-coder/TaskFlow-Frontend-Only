# TaskFlow verification

**Current (v1.2.0):** 73 backend tests, 3 frontend tests, 4 Chromium workflows and 90/90 route checks passed locally. See the [capacity report](capacity.md) for exact workload limits, comparative latency, and migration and permission checks.

## Historical 1.1.3 verification

**Test environment:** PHP CLI 8.6.0 compiled from the official PHP release archive (published SHA-256 matched), Laravel Framework 13.45.0 resolved by Composer, PostgreSQL server 18.7, Node 24.22.3. No existing TaskFlow repository was modified; this is a new scaffold based on the official starter. Versions were checked against the [PHP release announcement](https://www.php.net/releases/8.6/en.php) and [Laravel release](https://github.com/laravel/framework/releases/tag/v13.45.0) on December 3, 2026.

| Check | Result |
|---|---|
| Composer manifest validation and platform requirements | Passed |
| Dependency audits | Composer reported no advisories; npm reported zero vulnerabilities at time of verification |
| PostgreSQL fresh migrations | Passed |
| Laravel/Pest | 70 passed, 977 assertions |
| Pint and Larastan level 7 | Passed; no baseline added |
| ESLint, strict TypeScript, Prettier and production build | Passed |
| Vitest / React Testing Library | 3 passed |
| Playwright / Chromium | 4 shipped workflows passed plus one seeded browser retest |
| Independent PostgreSQL backup and restore | Passed using PostgreSQL 18.7 tools and a separate cluster. Compared 10 tables and checked the restored completed task and assignee relation. |
| HTTP route/method coverage | 90/90 registered combinations had a successful tested request. See [the matrix](endpoint-audit.md). |
| Invitation migration | v1.1.1 → v1.1.2 rehearsal preserved an existing active invite. Schema rollback invalidated the staged replacement before removing the new column. |
| Settings/comment revision migration | v1.1.2 → v1.1.3 initialized existing rows to revision 1; rollback retained existing content. |
| Reminder schedule | Registered every five minutes; two consecutive runs yielded one alert per assignee and due date. |
| Accessibility and responsive spot check | 390px board fit without horizontal overflow; axe reported no violations for the tested board and selected WCAG A/AA tags |

The browser workflow covered three independently registered and verified users, delivery to a local SMTP sink, invite acceptance, workspace/project membership, task creation, assignment, worker-delivered notification, pointer drag, simultaneous moves with one success and one HTTP 409, accessible non-drag movement, reload persistence, comments, dashboard totals, and denial for an outside account. It also exercised inline validation and focus, draft retention after a rejected form and a simulated HTTP 503, recovery without losing edits, stale-version protection, removal cancellation, a new comment alert, deadline deduplication, and marking the inbox as read. The browser suite also covers a protected write without a request token (HTTP 419, no write), and real WebAuthn enrollment, login, reauthentication, and removal using Chromium’s virtual authenticator. The earlier numeric loopback local URL was unsuitable for passkey registration in Chromium; the tested and documented URL is now localhost. The [QA retest](qa-retest.md) documents the fixes and what each new test proves. Automated accessibility checks do not replace an accessibility audit.

**Not verified:** Windows/Docker launch, hosted GitHub Actions run, public HTTPS staging, live SMTP provider, production load, and a restore against the target host’s backup system. The implementation can be used locally; a controlled staging release still needs an approved repository/host and infrastructure checks. See [deployment](deployment.md).
