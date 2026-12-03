# Architecture and module boundaries

One Laravel deployable, one PostgreSQL database, one same-origin React/Inertia app. Controllers accept named routes and validated Form Requests, authorize via policies, and return typed view data or redirects. Focused Actions own invariant-changing transactions, and query objects handle complex scoped reads (dashboard, project archive, My Tasks). Eloquent owns relationships and simple casts; there is no repository wrapper. React uses Inertia visits/form state and component-local UI state. Route-derived workspace selection is never authoritative.

```text
app/
  Actions/{Workspaces,Invitations,Projects,Tasks,Comments}/
  Enums/
  Http/{Controllers,Requests,Resources,Middleware}/
  Models/
  Policies/
  Queries/
  Notifications/
  Jobs/                           # only for implemented async work
config/
database/{migrations,factories,seeders}/
resources/
  css/
  js/{components,layouts,lib,pages,types}/
routes/{web,console}.php
tests/{Feature,Unit,Browser}/
docs/decisions/
.github/workflows/
compose.yaml
```

- **Identity:** Fortify owns password operations, session rotation, throttling, password reset and verified email. Inertia mounts authenticated pages; JSON isn’t a parallel public API.
- **Workspace:** Membership, invitation lifecycle, ownership, archive and tenant entry.
- **Project / task:** Private projects, explicit project memberships, task lifecycle and board movement. Shared routing scopes guarantee ancestry; policies make the actual authorization decision.
- **Collaboration:** Comments and audit rows commit alongside the mutation. Typed queue jobs deliver database notifications after commit; enqueue reliability and deduplication are Phase 6 release gates. No notification recipient gains access through a notification.
- **Reporting:** Aggregate only visible records; paginate project, task, comment, and audit lists. Fetch selected columns and eager-load only required relationships. Open the board with a bounded initial slice per column, with an accessible paginated list for large datasets. Move by stable neighbor IDs or explicit start/end; never infer global order from a filtered subset. Disable reordering in filtered mode.

Task write rules: any of the four fixed statuses can move to any other status, including reopening Done. Only the server sets or clears `completed_at`. Archive rather than hard-delete tasks/projects, keep authorized historical reads, hide archived entities from active stats, and block edits to archived descendants. Record task deletion as archive in routes/UI. Currency and external multi-organization sharing are outside this project.

Conflict behavior: an edit carries a task version; create/archive/move also change board revision as applicable. A stale board or stale task returns a typed conflict from the same-origin JSON mutation (for drag/keyboard); UI refetches committed state and announces the failure. Standard Inertia edits instead redirect back with a named conflict error and current data, preserving user input. Initial UI waits for success rather than applying speculative reorders.
