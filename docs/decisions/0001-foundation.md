# Decision records — proposed for approval

| ADR | Decision and trade-off |
|---|---|
| 001 | Laravel + official React/Inertia/Fortify starter, same-origin cookies. One app to deploy; avoids duplicating API/auth concerns. No SSR service at launch. |
| 002 | Shared PostgreSQL with explicit scoped bindings, policies, and composite constraints. Lower operational cost vs database-per-workspace. Requires negative permission tests on every read surface; no implicit global tenant scope or RLS relied on in v1. |
| 003 | Workspace owner is a single canonical pointer to a current membership. Changes require reauthentication and one transaction; no split owner state. Workspace admins oversee all projects, while regular members require explicit project membership. |
| 004 | Fixed Kanban statuses, project lock, optimistic versions and sparse positions. Simple correctness at team scale; profile contention before adopting finer-grained locking. |
| 005 | Archive and controlled restore rather than destructive deletion. Historical reads remain scoped; default metrics exclude archived data. |
| 006 | Audit inside domain transactions, queue notifications outside commit with dedupe. Keeps slow IO off writes; reliable fan-out requires retry and outbox tests before release. |
