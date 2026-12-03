# PostgreSQL entity design

```mermaid
erDiagram
  USERS ||--o{ WORKSPACES : owns
  USERS ||--o{ WORKSPACE_MEMBERS : joins
  WORKSPACES ||--|{ WORKSPACE_MEMBERS : has
  WORKSPACES ||--o{ WORKSPACE_INVITATIONS : issues
  WORKSPACES ||--o{ PROJECTS : contains
  PROJECTS ||--o{ PROJECT_MEMBERS : has
  WORKSPACE_MEMBERS ||--o{ PROJECT_MEMBERS : qualifies
  PROJECTS ||--o{ TASKS : contains
  PROJECT_MEMBERS o|--o{ TASKS : assigned_to
  TASKS ||--o{ TASK_COMMENTS : receives
  USERS ||--o{ TASK_COMMENTS : writes
  WORKSPACES ||--o{ ACTIVITY_LOGS : records
  USERS ||--o{ NOTIFICATIONS : receives
```

| Table | Data/invariants beyond default timestamps and ID |
|---|---|
| users | name, normalized unique email, verification timestamp, hashed password, optional avatar path; no upload flow |
| workspaces | unique slug, name, description, owner_id, archived_at, settings revision (`version`); owner must be a member via deferred composite FK. Owner is derived from owner_id rather than a second stored role |
| workspace_members | workspace_id, user_id, admin/member role, joined_at; unique (workspace_id,user_id) |
| workspace_invitations | workspace_id, normalized email, default member role (owner may invite admins), unique token hash, invited_by, expires_at, accepted_at, revoked_at, delivery_pending. Partial unique open invite on (workspace_id,email) where accepted/revoked are null and delivery is not pending. Replacement emails stage non-redeemable links before send; only confirmed transport acceptance can replace the active row. |
| projects | workspace_id, created_by, name, description, lifecycle status, archived_at, board_version, independent settings revision (`version`); UNIQUE (workspace_id,id) for child scope |
| project_members | project_id, workspace_id, user_id, manager/member role; composite FKs to project scope and active workspace membership; unique (project_id,user_id) |
| tasks | project_id, created_by, nullable assigned_to, title, description, fixed status, priority, due_date (calendar date), position, version, completed_at, archived_at. (project_id,assigned_to) references project_members, with explicit unassign before member removal |
| task_comments | task_id, user_id, bounded plaintext body; timestamp and revision (`version`) for edits |
| activity_logs | workspace_id, optional project_id, actor_id, subject type/id, audited action, bounded allowlisted JSONB metadata, created_at. Composite reference validates project/workspace; retain audited actors or use controlled later anonymization |
| sessions / password_reset_tokens / notifications / jobs / failed_jobs | Laravel migrations; notifications contain minimal references and a deterministic event/recipient identifier for dedupe |

Use constrained strings or database checks for roles, statuses and priority (backed by PHP enums); check Done iff completed_at is set on live and archived rows alike. Store UTC instants separately from calendar due dates. Progress and overdue initially use UTC dates as a documented default. Use restrictive deletion for ownership/membership, except where controlled cleanup is implemented; no v1 normal hard delete for tenants/projects/tasks. Create workspaces and their owner memberships in one transaction. On transfer the owner must reauthenticate, select an existing verified member, and atomically update owner_id, promote the new owner's stored membership role to admin and retain the previous owner as admin. An owner cannot be removed while owner_id still points at them.

Indexes: workspace_members(user_id,workspace_id); projects(workspace_id,archived_at,id); project_members(user_id,project_id); tasks(project_id,status,position,id) filtered to active rows; tasks(assigned_to,due_date) filtered to active assigned rows; comments(task_id,created_at,id); activity_logs(workspace_id,created_at,id) and (project_id,created_at,id); unread notifications by recipient/time. Add search-specific indexes only after observing query plans.

## Ordering and concurrent permissions

- Atomic write lock order: workspace first, then project, then task or member rows in consistent ID order. Content writes take a shared workspace lock; workspace membership changes take an exclusive workspace lock. Project membership changes, archive and board mutations take an exclusive project lock. Task/comment edits hold the exclusive project lock for that affected project. Recheck authorization and archive state after locking.
- For board create/archive/move, compare board_version inside the project lock (check the task version for a move). For any changes to order, compute gap-based integer positions, use a deterministic ordering, and rebalance only the affected column when needed, in the same transaction. Enforce unique active (project_id,status,position) via a partial index; any renumber must use disjoint scratch positions inside that transaction before final positions. Archive/restore operations that change the live board use the same project lock and bump its revision. Increment board version only when the board layout changes. Task version tracks semantic writes, not internal renumbering.
- A move validates neighbor membership in the destination project and column and validates adjacency after removing the moving task in memory. Reject stale or invalid placements without partial writes. Removing a workspace member clears assignments and their project memberships under the same workspace lock; removing just a project member does the same for that project.
- Validate with real PostgreSQL and two independent connections. Two clients submitting from the same revision must produce one commit and one conflict. Neither silent overwrites nor duplicate positions are acceptable.


## Dashboard summaries

`project_task_buckets` maintains exact counts by project, status and due date. A PostgreSQL trigger applies deltas for task creation, deletion, status changes, rescheduling, archive and restore. No due date has its own internal sentinel and is excluded from overdue counts. The trigger and source write commit or roll back together. The backfill locks task writes during the migration. Dashboard reads scope projects to the current viewer before reading summaries. Workspace members, task assignment changes and dashboard permissions are not cached in this table.
