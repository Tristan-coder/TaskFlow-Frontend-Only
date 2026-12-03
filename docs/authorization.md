# Workspace and project permission matrix

Verified user required for workspace access. Project Manager is a project role, not a workspace promotion. Owner and administrators may oversee all projects in their workspace; ordinary workspace members cannot see a private project unless explicitly added to it.

| Operation | Owner | Workspace Admin | Project Manager* | Project Member* | Workspace Member without project access |
|---|---|---|---|---|---|
| View workspace home / members | Yes | Yes | Yes | Yes | Yes |
| Update or archive workspace | Yes | No | No | No | No |
| Invite / remove ordinary workspace members | Yes | Yes | No | No | No |
| Appoint/remove workspace admins; transfer ownership | Yes | No | No | No | No |
| Create projects | Yes | Yes | No | No | No |
| View project/board/tasks & project history | All | All | Own project | Own project | No |
| Edit/archive projects; appoint project managers | Yes | Yes | Edit own; no archive or manager promotion | No | No |
| Add/remove ordinary project members | Yes | Yes | Own project | No | No |
| Create/edit/move tasks | Yes | Yes | Own project | Own project | No |
| Assign or archive tasks | Yes | Yes | Own project | No | No |
| Comment on active accessible tasks | Yes | Yes | Yes | Yes | No |
| Edit/delete another user's comment | No | No | No | No | No |
| Workspace insights | All workspace projects | All workspace projects | Visible project subset | Visible project subset | Membership/empty project state |

*Project roles require current workspace membership. A project member can only edit task content, priority and due date; a status change must use the authorized move action so ordering and completion are updated together. Ordinary members cannot submit assignment or archive fields. Staff are not assignable unless explicitly enrolled as project members. Reauthentication required for ownership transfer; no demotion or departure that would leave no owner. Archived workspaces/projects/tasks are read-only for permitted users, apart from explicit restore: owner for a workspace; owner/admin for a project; owner/admin/project manager for a task whose parent remains active.

## How the boundary is enforced

Resolve workspace only from the user's active memberships; bind projects through that workspace and tasks/comments through their parents. Where access to the project itself is absent, hide it as 404. For forbidden writes to visible resources return 403. Use policies for Workspace, WorkspaceMember, WorkspaceInvitation, Project, Task and TaskComment and fail closed if membership is absent. Recheck inside critical transactions before committing. Never use submitted workspace IDs, project IDs, role, audit actor or assignment IDs as authority. `viewAny` alone does not scope list results: dashboard, search, feeds and notifications must use the same visible-project predicate. Return explicit resource fields; do not share raw models, private email addresses, secrets or token-bearing URLs in Inertia props.

Invitations bind to one normalized **verified account email**. Generate a high-entropy single-use token; only the hash is kept in invitation storage. Atomically check role, workspace, expiry and revocation, lock the invite row and consume at most once. Preview cannot accept; require authenticated CSRF-protected POST. Use log redaction/no token capture, no external assets on the landing page, no-referrer, and a redirect to a clean URL once the token is exchanged for server-side pending state. Limit invitation/verification/reset request rates; show neutral errors for invalid or expired invite links. Do not store raw tokens in audit rows or plaintext queue payloads. Account deletion needs a transfer-first flow if the account owns a workspace; otherwise defer deletion behind a documented support procedure until dependent data handling is built.
