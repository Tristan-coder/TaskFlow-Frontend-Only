# TaskFlow HTTP endpoint audit

| Area | Successful request observed | Registered combinations |
| --- | ---: | ---: |
| TaskFlow | 42 | 42 |
| Account | 38 | 38 |
| Platform | 10 | 10 |
| **Total** | **90** | **90** |

The inventory uses the production route table with development-only tools disabled. Each entry is one explicit HTTP method and route template. Automatic HEAD aliases are not counted. A successful request means the tests observed a 2xx response or an expected redirect; it does not imply every input, response status, role, or branch was tested.

| Route | Area | Observed HTTP statuses |
| --- | --- | --- |
| `GET /.well-known/passkey-endpoints` | Account | 200 |
| `GET /` | TaskFlow | 200 |
| `GET /dashboard` | TaskFlow | 200, 302, 401 |
| `POST /email/verification-notification` | Account | 302, 401 |
| `GET /email/verify` | Account | 200, 302, 401 |
| `GET /email/verify/{id}/{hash}` | Account | 302, 401, 403 |
| `GET /forgot-password` | Account | 200 |
| `POST /forgot-password` | Account | 302 |
| `GET /invite` | TaskFlow | 200 |
| `POST /invite/accept` | TaskFlow | 302, 401, 403 |
| `GET /invite/{token}` | TaskFlow | 302 |
| `GET /login` | Account | 200 |
| `POST /login` | Account | 302, 429 |
| `POST /logout` | Account | 302, 401 |
| `GET /notifications` | TaskFlow | 200, 302, 401 |
| `POST /notifications/read-all` | TaskFlow | 302, 401 |
| `PATCH /notifications/{notification}/read` | TaskFlow | 302, 401, 404 |
| `POST /passkeys/confirm` | Account | 200, 401, 422 |
| `GET /passkeys/confirm/options` | Account | 200, 401 |
| `POST /passkeys/login` | Account | 200, 422 |
| `GET /passkeys/login/options` | Account | 200 |
| `GET /register` | Account | 200 |
| `POST /register` | Account | 302 |
| `POST /reset-password` | Account | 302 |
| `GET /reset-password/{token}` | Account | 200 |
| `GET /settings` | Platform | 302, 401 |
| `POST /settings` | Platform | 302, 401 |
| `PUT /settings` | Platform | 302, 401 |
| `PATCH /settings` | Platform | 302, 401 |
| `DELETE /settings` | Platform | 302, 401 |
| `OPTIONS /settings` | Platform | 302, 401 |
| `QUERY /settings` | Platform | 302, 401 |
| `GET /settings/appearance` | Account | 200, 302, 401 |
| `PUT /settings/password` | Account | 302, 401 |
| `GET /settings/profile` | Account | 200, 401 |
| `PATCH /settings/profile` | Account | 302, 401 |
| `DELETE /settings/profile` | Account | 302, 401 |
| `GET /settings/security` | Account | 200, 302, 401 |
| `GET /storage/{path}` | Platform | 200, 403 |
| `PUT /storage/{path}` | Platform | 204, 403 |
| `GET /two-factor-challenge` | Account | 200, 302 |
| `POST /two-factor-challenge` | Account | 204, 422 |
| `GET /up` | Platform | 200 |
| `GET /user/confirm-password` | Account | 200, 302, 401 |
| `POST /user/confirm-password` | Account | 201, 401, 422 |
| `GET /user/confirmed-password-status` | Account | 200, 401 |
| `POST /user/confirmed-two-factor-authentication` | Account | 200, 401, 422 |
| `POST /user/passkeys` | Account | 200, 401, 422, 423 |
| `GET /user/passkeys/options` | Account | 200, 401, 423 |
| `DELETE /user/passkeys/{passkey}` | Account | 303, 401, 404 |
| `POST /user/two-factor-authentication` | Account | 200, 401, 423 |
| `DELETE /user/two-factor-authentication` | Account | 200, 401 |
| `GET /user/two-factor-qr-code` | Account | 200, 401 |
| `GET /user/two-factor-recovery-codes` | Account | 200, 401 |
| `POST /user/two-factor-recovery-codes` | Account | 200, 401 |
| `GET /user/two-factor-secret-key` | Account | 200, 401 |
| `GET /w/{workspace}` | TaskFlow | 200, 401, 404 |
| `PATCH /w/{workspace}` | TaskFlow | 302, 401, 403, 422 |
| `POST /w/{workspace}/archive` | TaskFlow | 302, 401, 403 |
| `POST /w/{workspace}/invitations` | TaskFlow | 302, 401, 403, 422 |
| `POST /w/{workspace}/invitations/{invite}/revoke` | TaskFlow | 302, 401, 403, 404 |
| `GET /w/{workspace}/member-options` | TaskFlow | 200, 401, 403, 404 |
| `GET /w/{workspace}/members` | TaskFlow | 200, 401, 404 |
| `PATCH /w/{workspace}/members/{member}` | TaskFlow | 302, 401, 403, 422 |
| `DELETE /w/{workspace}/members/{member}` | TaskFlow | 302, 401, 403 |
| `GET /w/{workspace}/my-tasks` | TaskFlow | 200, 401 |
| `POST /w/{workspace}/ownership-transfer` | TaskFlow | 302, 401, 403, 422 |
| `GET /w/{workspace}/projects` | TaskFlow | 200, 401, 422 |
| `POST /w/{workspace}/projects` | TaskFlow | 302, 401, 403, 422 |
| `GET /w/{workspace}/projects/{project}` | TaskFlow | 200, 401 |
| `PATCH /w/{workspace}/projects/{project}` | TaskFlow | 302, 401, 403, 422 |
| `POST /w/{workspace}/projects/{project}/archive` | TaskFlow | 302, 401, 403 |
| `GET /w/{workspace}/projects/{project}/board` | TaskFlow | 200, 401, 404, 422 |
| `POST /w/{workspace}/projects/{project}/members` | TaskFlow | 302, 401, 422 |
| `DELETE /w/{workspace}/projects/{project}/members` | TaskFlow | 302, 401, 403, 422 |
| `POST /w/{workspace}/projects/{project}/restore` | TaskFlow | 302, 401, 403 |
| `POST /w/{workspace}/projects/{project}/tasks` | TaskFlow | 302, 401, 403, 422 |
| `GET /w/{workspace}/projects/{project}/tasks/{task}` | TaskFlow | 200, 401, 404 |
| `PATCH /w/{workspace}/projects/{project}/tasks/{task}` | TaskFlow | 302, 401, 422 |
| `POST /w/{workspace}/projects/{project}/tasks/{task}/archive` | TaskFlow | 302, 401, 403 |
| `PATCH /w/{workspace}/projects/{project}/tasks/{task}/assignee` | TaskFlow | 302, 401, 403, 422 |
| `POST /w/{workspace}/projects/{project}/tasks/{task}/comments` | TaskFlow | 302, 401, 422 |
| `PATCH /w/{workspace}/projects/{project}/tasks/{task}/comments/{comment}` | TaskFlow | 302, 401, 403, 422 |
| `DELETE /w/{workspace}/projects/{project}/tasks/{task}/comments/{comment}` | TaskFlow | 302, 401, 403 |
| `PATCH /w/{workspace}/projects/{project}/tasks/{task}/move` | TaskFlow | 200, 401, 404, 409, 422 |
| `POST /w/{workspace}/projects/{project}/tasks/{task}/restore` | TaskFlow | 302, 401, 403 |
| `POST /w/{workspace}/restore` | TaskFlow | 302, 401, 403 |
| `GET /w/{workspace}/settings` | TaskFlow | 200, 401, 403 |
| `GET /workspaces` | TaskFlow | 200, 302, 401 |
| `POST /workspaces` | TaskFlow | 302, 401, 403, 422 |

## Test procedure and boundaries

- Ran the full Pest suite on PHP 8.6.0, Laravel 13.45.0 and PostgreSQL 18.7. The suite covers a successful request for each entry (or uses a successful browser request where a real WebAuthn ceremony is needed), and checks every route with authentication middleware denies unauthenticated requests.
- Representative negative cases cover invalid fields, failed invitation delivery, expired or revoked links, roles and project membership, cross-workspace access, stale task versions, and unsigned/expired storage requests. Web form tests verify errors in the session or inline in Chromium; JSON callers are verified separately using their status and validation response.
- In a live local HTTP browser test, a protected write with no request token is rejected (419) and saves nothing. Laravel feature tests do not enforce request forgery protection in the normal way. The browser suite also tests signed links using a local mail sink and tests passkeys using a virtual Chromium authenticator on localhost.
- The production route inventory excludes two development-only Inertia DevTools routes. Automatic HEAD aliases are not in the denominator; HEAD /up was checked separately. The /up result does not certify deployed database, email, queue, or other infrastructure readiness.
- This is not exhaustive input or code-path coverage, and it is not a hosted security or performance audit. GitHub Actions, a deployed HTTPS host, real email, proxy/cookie settings, and physical authenticators/browser platforms remain unverified.
- The CI workflow records only HTTP methods, route templates, and response statuses. It does not record bodies, identifiers, cookies, passwords, or logs.
