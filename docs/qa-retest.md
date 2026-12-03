# TaskFlow v1.1.3: Nine QA fixes and retest

The nine findings in the v1.1.2 strict QA report are fixed in this release. Hosted release approval still requires staging verification.

| Finding | Change and verification |
| --- | --- |
| QA-01: Concurrent project/workspace saves lost newer changes | The server checks the revision under the write lock. The browser form retains its original revision and draft. The retest used two tabs for both resources and two independently authorized users in the project endpoint test; an older save was rejected and the newer content persisted. |
| QA-02: Same-author comment edits were last-write-wins | Comment edits carry a revision. Two open editors could not overwrite the newer saved comment with an older draft. The stale draft remained visible with a reload prompt. |
| QA-03: Unicode workspace name could yield a server error | Generated slugs are bounded after transliteration, keeping space for the unique suffix. Both the 100-character expanding name and an empty-transliteration name created workspaces. |
| QA-04: Long titles clipped in My Tasks and Notifications | Applied wrapping to both list surfaces. Real text bounds passed at 320, 390, 768 and 1440 CSS pixels using the prior 140-character fixture. |
| QA-05: Completed work hid the only active assignment | My Tasks now defaults to Active and gives Completed its own view. Verified one active assignment is visible with sixteen completed records, which paginate separately. |
| QA-06: Eligible teammates beyond the old selector limit were unreachable | Project and transfer controls now search and page through eligible teammates on the server. Verified access scope and selected a member from a 203-person workspace outside the old visible set. |
| QA-07: The oldest active invitation was not revocable in the list | The invitations panel now has independent pagination. Verified the oldest of 26 active records was reachable and could be revoked without affecting the other 25. |
| QA-08: Rejected project/task search showed no explanation | Both inputs enforce the advertised limit; the server remains authoritative and the form renders inline errors without clearing the rejected input. Verified both screens, then corrected the input successfully. |
| QA-09: Keyboard navigation skipped Show password | Removed the custom auth-page tab ordering and restored the toggle to normal focus order. Verified Tab, Space and Enter behavior on the login form. |

## Verification and upgrade

- PHP 8.6.0, Laravel 13.45.0, PostgreSQL 18.7, Node 24.22.3. 70 backend tests / 977 assertions, 3 frontend tests, 4 shipped Chromium workflows and 1 seeded browser retest. All 90 registered route/method combinations had a successful response, including the new member-options endpoint.
- Whole maintained-source ESLint, Pint, Larastan, TypeScript, the scoped formatting check and the production frontend build passed.
- Local upgrade from the v1.1.2 schema and rollback were verified with linked workspaces, projects and comments. Existing content remained intact. Back up PostgreSQL and stop the older app before migrating; keep the same database volume and app key.
- Hosted CI, HTTPS staging, live SMTP, Windows Docker execution and production load were not verified. See the deployment runbook before launch.
