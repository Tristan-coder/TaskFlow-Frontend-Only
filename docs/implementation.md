# Implementation and release boundaries

| Phase | Implemented |
|---|---|
| 1 | Laravel 13.45.0 locked and run on PHP 8.6.0; official React/Inertia starter, PostgreSQL migrations, strict TS, Pest, Pint, Larastan, ESLint/Prettier, Vitest, Playwright, Compose and CI workflow. |
| 2 | Fortify registration/sign-in/sign-out, throttling, verified-email gate, reset, profile/email/security/appearance. Account deletion is blocked for referenced workspace users rather than cascading records. |
| 3 | Tenant-scoped workspace selector, settings, archives, member roles/removal, reauthenticated ownership transfer, hashed 72-hour verified-email invitations and revocation. |
| 4 | Private project creation, updates, archive/restore, search, pagination, membership and progress. |
| 5 | Task create/edit/archive/restore, eligible assignment, due dates/priorities, four statuses, dnd-kit board, accessible move controls and version conflict handling. |
| 6 | Plain-text comments with author-only editing/deletion, scoped history, and queued assignment, task-change and comment notifications plus scheduled deadline reminders. |
| 7 | PostgreSQL aggregates, visible project lists, overdue calculation, status totals, My Tasks, recent activity and project completion. |
| 8 | Local security checks, code-quality checks and browser verification; CI workflow and deployment instructions supplied. Public HTTPS staging, external email, hosted CI and host-specific disaster recovery remain infrastructure checks. |

## Deviations from Phase 0 design

- Routes use explicit scoped query lookups instead of implicit binding for workspaces, projects, tasks and comments. Business lookups return 404 when the resource is not visible. Membership management and invitation rules are enforced via workspace/project policies plus operation-specific checks; there are not separate Eloquent classes for the two membership tables.
- Mutation transactions take the workspace row lock first and the project row lock second. Project-scoped writes share the workspace lock and exclusively lock their own project. Workspace-wide changes retain the exclusive workspace lock. Authorization is checked after acquiring those locks. A move carries the latest task and board versions plus an optional target card ID (insert before that card); a null target means append. Invalid or stale changes use HTTP 409. Filtering and pagination permit status moves that append to the destination column; relative reorder and pointer dragging require a complete board. Dirty detail, assignment, workspace/project settings and comment forms pin their own revision until a successful save or explicit reload. Workspace/project settings and comment checks execute under the same lock as their writes; revisions advance only when content changes.
- Assignment and task-update jobs are inserted into the same PostgreSQL transaction on the database queue; they become observable to the worker on commit. Deduplication uses a deterministic notification ID. Do not redirect this queue to a different database without adding an outbox or another atomic delivery mechanism. Notification visibility is re-evaluated from current membership and assignment when reading. Deadline reminders are bulk-inserted every five minutes with stable keys derived from task ID, due date and assignee. They use UTC dates and do not replay missed past-date reminders. Mark-all-read updates only currently visible notifications.
- The invite mail step is synchronous after a staged row commits; the mail call is outside the workspace lock. An inactive link becomes usable only after transport acceptance and a fresh permission check. If sending fails, the staged link is revoked and any previous active link remains usable. A process interruption before activation leaves the new link inactive. The sender can retry; transport acceptance does not prove inbox delivery. On production reverse proxies, redact the initial invitation URL path and sensitive mail headers. No tokens are placed in audit events.
- Operational load limits: no custom workflow editor, file uploads, billing, webhooks or real-time collaboration. Project membership and ownership transfer use permission-scoped teammate search with pages of 30; active invitations paginate independently with 25 per page. My Tasks defaults to active assignments and a separate completed view. Relative ordering controls are disabled in filtered or paginated views to avoid ambiguous moves. Status changes stay available. No performance SLA is claimed.
- Docker/Windows launcher and GitHub CI are included as configuration. Validating PHP/PostgreSQL and the browser locally does not establish that those deployment paths ran.

## Production prerequisites

Run CI on the target repository and verify HTTPS staging, SMTP delivery, queued retries, and database backups/restores with nonproduction data first. Use `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, private database networking and a trusted PostgreSQL certificate/TLS configuration. Serve only `public/` from a production web server. Do not expose the development server or test mail inbox on the Internet.


Project/task counts and calendar-day buckets are transactionally derived in PostgreSQL. Reads apply the same tenant/project scope before using the summaries, and the actor-specific assignment count is computed independently from authoritative tasks. The indexed task rows remain the source of truth.
