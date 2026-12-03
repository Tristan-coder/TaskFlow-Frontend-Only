# TaskFlow

TaskFlow is a PostgreSQL-backed project management app with private workspaces, team invitations, Kanban, comments, and an in-app notification inbox. PHP 8.6.0 and Laravel 13.45.0 were used for the verified build. Laravel handles sessions, authorization, routing and data; Inertia 3 renders React 19 and strict TypeScript on the same origin.

## Run it on Windows

1. Install and start Docker Desktop. Extract the ZIP to a normal project folder, not into an existing TaskFlow install.
2. Double-click **Start TaskFlow.cmd**. The first run downloads dependencies and compiles PHP 8.6.0 in the container, so allow it time. It creates a local app key, migrates the database, builds the React assets, then starts the app, queue worker, and reminder scheduler.
3. Open **http://localhost:8080**. Create an account. View verification, invitation, and reset email at **http://127.0.0.1:8025**; this inbox is local and does not send email to real addresses.
4. Use `docker compose down` to stop local services without deleting database data. Do not add `--volumes` unless you intentionally want to erase the local database.

The Windows launcher is a prepared convenience path, not a claim that Docker Desktop or Windows was tested in this environment. The native setup below was exercised on Linux with PHP 8.6.0 and PostgreSQL 18.7.

## Native development

Install PHP 8.6 with Laravel's required extensions, including **pdo_pgsql**, Composer 2, Node 24, PostgreSQL 18, and an SMTP development sink. Make a local database and separate test database named **taskflow_test**. Copy `.env.example` to `.env` and set database and mail connection values.

```sh
composer install
php artisan key:generate
php artisan migrate
php artisan wayfinder:generate --with-form
npm ci
npm run build
php artisan serve --no-reload --host=127.0.0.1 --port=8080
```

In separate terminals, run `php artisan queue:work database --sleep=1 --tries=4 --timeout=30` and `php artisan schedule:work`. To check deadlines on demand, run `php artisan taskflow:remind-deadlines`. On Windows Compose, use `docker compose exec app php artisan taskflow:remind-deadlines`. The app can use Vite dev assets instead by running `npm run dev` alongside PHP. Keep `APP_URL` equal to your actual origin so account verification links work. For local passkey enrollment and sign-in, use `http://localhost:8080`, not the numeric loopback URL. Existing installs: if your `.env` uses an IP address for local development, change just `APP_URL` to `http://localhost:8080`, restart TaskFlow, and sign in at the new address. Leave your app key and database settings unchanged.

## Walkthrough

1. Create an owner and teammate using two separate browser profiles. Verify both with the local inbox.
2. In the owner profile, create a workspace, open **Members**, and send the teammate an invite. Open that invite in the teammate profile, then accept it.
3. The owner creates a project and adds the teammate under **Project members**. Make a task and assign it on the task detail page.
4. Set the task’s due date to tomorrow (UTC). Edit its details, change its status, or add a comment from the owner account. In the teammate’s **Notifications**, verify the corresponding alerts. For a deadline reminder, wait for the five-minute scheduler or run the on-demand command above.
5. The teammate moves it into **Done** using drag-and-drop or **Move or reorder**, reloads, and adds a comment. The workspace count and My Tasks update from the database; the notification worker writes an assignment notification.
6. A verified third account outside the workspace gets a 404 for that same task URL. Removing the teammate also revokes access and clears their assignments.

## Upgrade to 1.2.0

1. Back up PostgreSQL. Keep your existing database volume and `.env` (including `APP_KEY`). Renaming the Compose project folder can make Docker use a different volume.
2. Stop the old app, worker and scheduler before applying the update. On Windows Compose use `docker compose down` from the existing project folder and do not delete the volume.
3. Update the files in the same folder and run **Start TaskFlow.cmd** again. For native PHP, apply `php artisan migrate --force` with the updated code before restarting services. No reset or reseed is needed.
4. Verify an existing workspace, comment, and active invitation. Reload browser tabs left open during the upgrade so they pick up the required settings and comment revisions. See [backup and recovery](docs/deployment.md#practice-backup-and-recovery), the [QA retest](docs/qa-retest.md), and the [capacity report](docs/capacity.md).

Use **Change status** on filtered or paginated boards. Drag and relative ordering require a complete unfiltered board view. If someone changes a task, workspace setting, project setting, or comment while you have it open, an older draft stays unsaved; copy your edits before reloading. My Tasks defaults to Active, with a separate Completed view. To find someone beyond the first page, use the teammate search. Outstanding invitations have their own pagination.

## Notification rules
- Assigning a task to a teammate, editing its details, changing columns, and posting a new comment notify the current assignee. Saving unchanged details, moving within a column, and actions performed by the assignee themselves do not generate update alerts.
- An open assigned task due today or tomorrow in **UTC** generates at most one reminder per assignee and due date. Completion, archive, reassignment, access removal, or a changed due date hides reminders that no longer apply.
- Notifications are in-app. Account verification, password reset, and invitations use the configured mail provider. The local Docker setup uses Mailpit.

## Quality checks

```sh
composer validate --strict
composer check-platform-reqs
composer audit --locked
vendor/bin/pint --test
vendor/bin/phpstan analyse --no-progress --memory-limit=1G
php artisan test
npm run lint
npm run format:check
npm run typecheck
npm test
npm audit --audit-level=high
npm run build
```

Backend tests refuse to run migrations against databases other than `taskflow_test`. The browser test requires a fresh development instance using `scripts/test-mail.mjs`, a disposable capture path in `MAIL_CAPTURE`, the worker, and `npx playwright install chromium`. See the [CI workflow](.github/workflows/tests.yml) for the exact sequence. The [endpoint audit](docs/endpoint-audit.md) includes the full local HTTP status matrix. The embedded Chromium option is for the Linux test environment only.

## Project map

- `app/Queries/Tenant.php`: tenant and project-scoped queries.
- `app/Actions/TaskFlow/`: audit, invitations, memberships, and board ordering.
- `app/Policies/`, `app/Http/Requests/`: permissions and request validation.
- `database/migrations/`: PostgreSQL schema, composite foreign keys and unique ordering.
- `resources/js/pages/` and `resources/js/components/taskflow/`: reusable Inertia pages and UI.
- `docs/`: architecture, data model, role rules, deploy and test plans. These began as Phase 0 design documents; see [implementation notes](docs/implementation.md) for differences and [verification](docs/verification.md) for test results.

## Production boundary

No public deployment, SMTP delivery to real users, or hosted GitHub Actions run is included. Before inviting real users, deploy behind HTTPS with secure cookies, a managed PostgreSQL database, a validated SMTP provider, and supervised queues. Follow the [deployment runbook](docs/deployment.md). This is not a static hosting project.
