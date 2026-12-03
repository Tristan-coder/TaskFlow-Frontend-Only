# Page and route map

The route table is backed by explicit tenant-scoped lookups and policies. See `php artisan route:list` for the complete inventory.

| Page / workflow | Reads | Mutations |
|---|---|---|
| Landing / auth screens | GET /, Fortify login/register/forgot/reset/verify screens | Fortify credentials, verification resend and logout endpoints |
| Workspace selector | GET /workspaces | POST /workspaces |
| Dashboard / workspace home | GET /dashboard and /w/{workspace} | Selector navigates to workspace URL |
| Workspace settings | GET /w/{workspace}/settings | PATCH workspace details; POST /archive, /restore and /ownership-transfer under workspace |
| Workspace members | GET /w/{workspace}/members | POST /invitations; POST /invitations/{invitation}/revoke; PATCH/DELETE /members/{member} under workspace |
| Accept invitation | GET /invite/{token}, then clean GET /invite | POST /invite/accept, authenticated and verified |
| Project list | GET /w/{workspace}/projects?search=&status=&page= | POST /w/{workspace}/projects |
| Project detail / members | GET /w/{workspace}/projects/{project} | PATCH project; POST /archive and /restore; POST/DELETE /members beneath project |
| Project board | GET …/projects/{project}/board | POST …/tasks; PATCH …/tasks/{task}/move with expected versions/status/neighbor IDs |
| Task detail | GET …/projects/{project}/tasks/{task} | PATCH task; dedicated PATCH /assignee; POST /archive and /restore |
| Comments / project and task history | Task detail and project pages include paginated comments and recent activity as applicable | POST comments; PATCH/DELETE …/comments/{comment} |
| My Tasks | GET /w/{workspace}/my-tasks | Uses same task routes |
| Notifications | GET /notifications | PATCH /notifications/{notification}/read; POST /notifications/read-all |
| Profile / account | GET /settings/profile and /settings/security | PATCH profile; Fortify password/security actions |

Shared Inertia props: minimal authenticated identity, CSRF handling provided by Laravel/Inertia and sidebar state. Page props: documented typed resource fields, field errors, pagination metadata, and board revision only on board. JSON move requests use application/json and same-origin CSRF; 409 includes a reload instruction, not unauthorized snapshots.
