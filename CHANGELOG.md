# Changelog

## 1.2.0

- Added transactional task-count and due-date summaries for dashboard and project progress, with a migration that backfills existing task data.
- Allowed writes in different projects of one workspace to proceed independently while keeping permission changes and per-project board revisions serialized.
- Bounded project rosters and assignment options and reduced dashboard, board and task detail payloads. Added indexes on common reads.
- Added an isolated 1,000-account workload, controller timing probe, and PostgreSQL lock check. See the [capacity report](docs/capacity.md) for measured results and hosting limits.

## 1.1.3

- Protect workspace and project settings and comment edits with revision-aware writes. Stale forms retain drafts and cannot overwrite newer records.
- Bound derived workspace slugs, including names that expand or become empty during transliteration.
- Wrap long titles in My Tasks and Notifications, and make active and completed assignments separate views.
- Add permission-scoped, paged teammate search for projects and ownership transfers. Paginate outstanding invitations separately from the member directory.
- Show board and project-search validation feedback, preserve rejected search text, and restore keyboard access to password visibility.

## 1.1.2

- Pin task and assignment revisions to their drafts across validation responses. Stale drafts can no longer silently adopt the new revision and overwrite another teammate's change.
- Allow status changes on paginated and filtered boards, while keeping relative ordering disabled where surrounding positions are unknown.
- Wrap long titles in the task header and Kanban cards. Improve contrast and explain when account deletion is unavailable before asking for a password.
- Stage replacement invitation links until the mail transport accepts them. A send failure keeps the previous link usable. Reject stale or revoked in-flight delivery attempts.
- Make workspace/project archive retries idempotent, and lint all maintained TypeScript source.

## 1.1.1

- Audited the production route table: 89/89 explicit HTTP method and route combinations had a passing success case; automatic HEAD aliases are counted separately. Included route coverage checks in CI.
- Added endpoint tests for authentication, validation, permissions, signed storage, invitations, membership, recovery, and passkeys.
- Changed the fresh install's local URL to `http://localhost:8080` so Chromium passkey enrollment works locally.

## 1.1.0

- Added in-app alerts for assignee-facing changes to task details and status and for new comments. Existing assignment notifications remain compatible.
- Added UTC deadline reminders, retry deduplication, a deadline index, and a local Compose scheduler.
- Improved shared form validation and feedback, including linked inline messages, error focus, pending state, draft retention on failure, confirmations on selected irreversible actions, and a reload path for stale task edits.
- Verified a separate PostgreSQL backup restore with sample data and expanded browser and feature tests. See `docs/verification.md`.
