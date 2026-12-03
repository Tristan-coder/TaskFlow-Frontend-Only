import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { appendFileSync, mkdirSync, readFileSync } from 'node:fs';

function mailLink(address: string, path: string): string {
    const raw = readFileSync(process.env.MAIL_CAPTURE!, 'utf8');
    for (const line of raw.trim().split('\n').reverse()) {
        const message = String(JSON.parse(line))
            .replace(/=\n/g, '')
            .replace(/=3D/g, '=')
            .replace(/&amp;/g, '&');
        if (!message.includes(address)) continue;
        const match = message.match(/https?:\/\/[^\s"'<>]+/g)?.find((url) => url.includes(path));
        if (match) return match;
    }
    throw new Error('Expected local test message for ' + address);
}

async function register(page: Page, name: string, address: string) {
    expect((await page.goto('/register'))?.status()).toBe(200);
    await page.getByLabel('Name', { exact: true }).fill(name);
    await page.getByLabel('Email address', { exact: true }).fill(address);
    await page.getByLabel('Password', { exact: true }).fill('SamplePassword_2026!');
    await page.getByLabel('Confirm password', { exact: true }).fill('SamplePassword_2026!');
    await page.getByRole('button', { name: 'Create account', exact: true }).click();
    await expect(page).toHaveURL(/email\/verify$/);
    await page.goto(mailLink(address, '/email/verify/'));
    await expect(page.getByRole('heading', { name: 'Your workspaces' })).toBeVisible();
}

test('registers, verifies, collaborates, persists and isolates tenants', async ({ browser, page }) => {
    const teammate = await browser.newContext();
    const out = await browser.newContext();
    const suffix = Date.now();
    const memberName = 'Jamie Test';
    const memberEmail = 'jamie' + suffix + '@example.test';
    const t = await teammate.newPage();
    const outsider = await out.newPage();

    await register(page, 'Taylor Test', 'taylor' + suffix + '@example.test');
    const unconfirmedWrite = await page.request.post('/workspaces', {
        headers: { Accept: 'application/json' },
        data: { name: 'Should not be created without a request token' },
    });
    expect(unconfirmedWrite.status()).toBe(419);
    await page.reload();
    await expect(
        page.getByText('Should not be created without a request token', { exact: true }),
    ).toHaveCount(0);
    await page.getByLabel('Workspace name').fill('Launch Studio');
    await page.getByRole('button', { name: 'Create workspace', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Launch Studio' })).toBeVisible();
    const workspace = page.url();
    await page.getByRole('link', { name: 'Members', exact: true }).click();
    await page.getByLabel('Teammate email').fill(memberEmail);
    await page.getByRole('button', { name: 'Send invitation', exact: true }).click();
    await expect(page.getByText(memberEmail, { exact: false })).toBeVisible();

    await register(t, memberName, memberEmail);
    await t.goto(mailLink(memberEmail, '/invite/'));
    await t.getByRole('button', { name: 'Accept invitation' }).click();
    await expect(t.getByRole('heading', { name: 'Launch Studio' })).toBeVisible();

    await page.goto(workspace);
    await page.getByLabel('Project name').fill('Roadmap');
    await page.getByRole('button', { name: 'Create project' }).click();
    await expect(page.getByRole('heading', { name: 'Roadmap' })).toBeVisible();
    const project = page.url();
    await page.getByLabel('Find a teammate by name').fill(memberName);
    await page.getByRole('button', { name: 'Find teammates' }).click();
    await expect(page.getByRole('status').filter({ hasText: '1 teammate option' })).toBeVisible();
    await page.getByLabel('Workspace teammate').selectOption({ label: memberName });
    await page.getByRole('button', { name: 'Save project membership' }).click();
    await expect(page.getByRole('button', { name: 'Remove ' + memberName })).toBeVisible();
    await page.getByLabel('Task title').fill('Prepare release notes');
    const nextDay = new Date(Date.now() + 86400000).toISOString().slice(0, 10);
    await page.getByLabel('Due date').fill(nextDay);
    await page.getByRole('button', { name: 'Create task' }).click();
    await expect(page.getByRole('status').filter({ hasText: 'Task created.' })).toBeVisible();
    await page.getByRole('link', { name: 'Prepare release notes' }).click();
    await expect(page).toHaveURL(new RegExp('/tasks/[0-9]+$'));
    const task = page.url();
    await page.getByLabel('Assignee').selectOption({ label: memberName });
    await page.getByRole('button', { name: 'Save assignment' }).click();
    await expect(page.locator('input[name=version]').first()).toHaveValue('2');

    await t.goto('/notifications');
    await expect
        .poll(async () => {
            await t.reload();
            return t.getByRole('link', { name: 'Prepare release notes' }).count();
        })
        .toBe(1);
    // An ordinary browser user sees a field-specific server error and retains their draft.
    const editor = page.getByRole('button', { name: 'Save task', exact: true });
    const title = page.getByLabel('Task title', { exact: true });
    const draft = page.getByLabel('Description', { exact: true });
    await title.fill('   ');
    await draft.fill('Unsaved draft that should survive validation.');
    await editor.click();
    await expect(page.getByRole('alert').filter({ hasText: 'title field is required' })).toBeFocused();
    await expect(title).toHaveAttribute('aria-invalid', 'true');
    await expect(title).toHaveAccessibleDescription('The title field is required.');
    await expect(draft).toHaveValue('Unsaved draft that should survive validation.');
    await expect(page.getByRole('status').filter({ hasText: 'Task details saved.' })).toHaveCount(0);
    await page.reload();

    execFileSync('php', ['artisan', 'taskflow:remind-deadlines'], { stdio: 'pipe' });
    execFileSync('php', ['artisan', 'taskflow:remind-deadlines'], { stdio: 'pipe' });
    await t.reload();
    await expect(t.getByText(/^Deadline reminder ·/)).toHaveCount(1);

    const commentEndpoint = task + '/comments';
    await page.route(
        commentEndpoint,
        (route) => route.fulfill({ status: 503, body: 'Temporary maintenance' }),
        { times: 1 },
    );
    await page.getByLabel('Comment', { exact: true }).fill('Owner note for the release.');
    await page.getByRole('button', { name: 'Add comment' }).click();
    await expect(
        page.getByRole('alert').filter({ hasText: 'The server could not confirm the save' }),
    ).toBeVisible();
    await expect(page.getByLabel('Comment', { exact: true })).toHaveValue('Owner note for the release.');
    await expect(page.getByText('Owner note for the release.', { exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Add comment' }).click();
    await expect(page.getByRole('status').filter({ hasText: 'Comment posted.' })).toBeVisible();
    await expect(page.getByLabel('Comment', { exact: true })).toHaveValue('');
    await expect
        .poll(async () => {
            await t.reload();
            return t.getByText('New comment', { exact: false }).count();
        })
        .toBe(1);
    await t.getByRole('button', { name: 'Mark all read' }).click();
    await expect(
        t.getByRole('status').filter({ hasText: 'All visible notifications marked as read.' }),
    ).toBeVisible();
    await expect(t.getByText('Unread', { exact: true })).toHaveCount(0);
    if (process.env.TASKFLOW_SCREENSHOTS) {
        await t.screenshot({ path: process.env.TASKFLOW_SCREENSHOTS + '/TaskFlow-Notifications.png' });
    }
    await t.goto(project);

    // Exercise the actual pointer sensor, not a synthetic HTML5 drag event.
    const drag = t.getByRole('button', { name: 'Drag Prepare release notes' });
    await drag.scrollIntoViewIfNeeded();
    const handle = await drag.boundingBox();
    const destination = await t.getByRole('region', { name: 'In progress', exact: true }).boundingBox();
    if (!handle || !destination) throw new Error('Board elements are not visible');
    await t.mouse.move(handle.x + handle.width / 2, handle.y + handle.height / 2);
    await t.mouse.down();
    const shift = destination.x + destination.width / 2 - handle.x - handle.width / 2;
    await t.mouse.move(handle.x + handle.width / 2 + shift, handle.y + handle.height / 2, { steps: 16 });
    await t.mouse.up();
    await expect(
        t
            .getByRole('region', { name: 'In progress', exact: true })
            .getByRole('link', { name: 'Prepare release notes' }),
    ).toBeVisible();

    // Two independent authenticated clients submit from the same revision.
    async function moveRequest(client: Page, status: string) {
        const cookie = (await client.context().cookies()).find((c) => c.name === 'XSRF-TOKEN');
        return client.request.patch(task + '/move', {
            headers: {
                Accept: 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent(cookie?.value ?? ''),
                Origin: new URL(task).origin,
            },
            data: { status, version: 3, board_version: 3, before: null },
        });
    }
    const concurrent = await Promise.all([moveRequest(page, 'TODO'), moveRequest(t, 'IN_REVIEW')]);
    expect(concurrent.map((response) => response.status()).sort()).toEqual([200, 409]);
    await t.reload();
    await t.getByText('Move or reorder', { exact: false }).click();
    await t.getByLabel('Move Prepare release notes to column').selectOption('DONE');
    await expect(
        t
            .getByRole('region', { name: 'Done', exact: true })
            .getByRole('link', { name: 'Prepare release notes' }),
    ).toBeVisible();
    await t.reload();
    await expect(
        t
            .getByRole('region', { name: 'Done', exact: true })
            .getByRole('link', { name: 'Prepare release notes' }),
    ).toBeVisible();
    await t.getByRole('link', { name: 'Prepare release notes' }).click();
    await t.getByLabel('Comment', { exact: true }).fill('Reviewed and ready.');
    await t.getByRole('button', { name: 'Add comment' }).click();
    const posted = t.getByRole('paragraph').filter({ hasText: 'Reviewed and ready.' });
    await expect(posted).toBeVisible();
    await posted.locator('..').getByText('Manage comment').click();
    t.once('dialog', (dialog) => dialog.dismiss());
    await posted.locator('..').getByRole('button', { name: 'Delete comment' }).click();
    await expect(posted).toBeVisible();
    // The owner kept the old form open while the board changed elsewhere.
    await page.getByLabel('Task title', { exact: true }).fill('My stale draft');
    await editor.click();
    await expect(page.getByText('This task changed. Reload and try again.')).toBeVisible();
    await expect(page.getByLabel('Task title', { exact: true })).toHaveValue('My stale draft');
    await expect(editor).toBeDisabled();
    await page.getByRole('button', { name: 'Reload page' }).click();
    await expect(page.getByLabel('Task title', { exact: true })).toHaveValue('Prepare release notes');
    await expect(editor).toBeEnabled();

    // TF-01: A field error may refresh server props, but must not rebase a dirty draft.
    await t.goto(task);
    const baseRevision = await page.locator('input[name=version]').first().inputValue();
    await page.getByLabel('Task title', { exact: true }).fill(' ');
    await page.getByLabel('Description', { exact: true }).fill('Owner unsaved draft');
    await t.getByLabel('Description', { exact: true }).fill('Teammate newer description');
    await t.getByRole('button', { name: 'Save task', exact: true }).click();
    await expect(t.getByRole('status').filter({ hasText: 'Task details saved.' })).toBeVisible();
    await editor.click();
    await expect(page.getByRole('alert').filter({ hasText: 'title field is required' })).toBeVisible();
    await expect(page.locator('input[name=version]').first()).toHaveValue(baseRevision);
    await expect(page.getByLabel('Description', { exact: true })).toHaveValue('Owner unsaved draft');
    await page.getByLabel('Task title', { exact: true }).fill('Prepare release notes');
    await editor.click();
    await expect(page.getByText('This task changed. Reload and try again.')).toBeVisible();
    await expect(page.getByLabel('Description', { exact: true })).toHaveValue('Owner unsaved draft');
    await t.reload();
    await expect(t.getByLabel('Description', { exact: true })).toHaveValue('Teammate newer description');

    await t.goto('/notifications');
    await expect(t.getByText(/^Deadline reminder ·/)).toHaveCount(0);
    await t.goto(workspace);
    await expect(t.getByText('Completed', { exact: true }).locator('..')).toContainText('1');

    const output = process.env.TASKFLOW_SCREENSHOTS;
    if (output) {
        mkdirSync(output, { recursive: true });
        await t.screenshot({ path: output + '/TaskFlow-Workspace.png' });
        await t.goto(project);
        await t.screenshot({ path: output + '/TaskFlow-Kanban.png' });
    }
    await t.setViewportSize({ width: 390, height: 844 });
    await t.goto(project);
    await expect(t.getByRole('heading', { name: 'Roadmap' })).toBeVisible();
    expect(await t.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBeTruthy();
    const audit = await new AxeBuilder({ page: t })
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
        .analyze();
    expect(audit.violations.map((v) => ({ id: v.id, nodes: v.nodes.map((n) => n.target) }))).toEqual([]);
    if (output) await t.screenshot({ path: output + '/TaskFlow-Mobile.png' });

    await register(outsider, 'Outside Test', 'outside' + suffix + '@example.test');
    expect((await outsider.goto(task))?.status()).toBe(404);
    await teammate.close();
    await out.close();
});

test('registers, verifies, confirms and removes a local browser passkey', async ({ page }) => {
    const cdp = await page.context().newCDPSession(page);
    await cdp.send('WebAuthn.enable');
    const authenticator = await cdp.send('WebAuthn.addVirtualAuthenticator', {
        options: {
            protocol: 'ctap2',
            transport: 'internal',
            hasResidentKey: true,
            hasUserVerification: true,
            isUserVerified: true,
            automaticPresenceSimulation: true,
        },
    });

    function observed(method: string, route: string, status: number) {
        if (process.env.TASKFLOW_ROUTE_TRACE) {
            appendFileSync(
                process.env.TASKFLOW_ROUTE_TRACE,
                JSON.stringify({ method, route, status }) + '\n',
            );
        }
    }

    function response(path: string, method = 'GET') {
        return page.waitForResponse(
            (r) => new URL(r.url()).pathname === path && r.request().method() === method,
        );
    }

    try {
        await register(page, 'Passkey Test', 'passkey' + Date.now() + '@example.test');
        await page.goto('/settings/security');
        await expect(page).toHaveURL(/\/user\/confirm-password$/);
        await page.getByLabel('Password', { exact: true }).fill('SamplePassword_2026!');
        await page.getByRole('button', { name: 'Confirm password', exact: true }).click();
        await expect(page).toHaveURL(/\/settings\/security$/);

        await page.getByRole('button', { name: 'Add passkey' }).click();
        await page.getByLabel('Passkey name').fill('Local virtual passkey');
        const registrationOptions = response('/user/passkeys/options');
        const enrolled = response('/user/passkeys', 'POST');
        await page.getByRole('button', { name: 'Register passkey' }).click();
        expect((await registrationOptions).status()).toBe(200);
        await expect(page.getByText('Local virtual passkey', { exact: true })).toBeVisible({
            timeout: 10000,
        });
        const enrollmentResult = await enrolled;
        expect(enrollmentResult.ok()).toBeTruthy();
        observed('POST', 'user/passkeys', enrollmentResult.status());
        await expect(page.getByText('Local virtual passkey', { exact: true })).toBeVisible();

        const csrf = (await page.context().cookies()).find((c) => c.name === 'XSRF-TOKEN');
        const signedOut = await page.request.post('/logout', {
            headers: {
                Accept: 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent(csrf?.value ?? ''),
                Origin: new URL(page.url()).origin,
            },
        });
        expect(signedOut.ok()).toBeTruthy();
        await page.goto('/login');
        const loginOptions = response('/passkeys/login/options');
        const login = response('/passkeys/login', 'POST');
        await page.getByRole('button', { name: 'Sign in with a passkey' }).click();
        expect((await loginOptions).status()).toBe(200);
        const loginResult = await login;
        expect(loginResult.ok()).toBeTruthy();
        observed('POST', 'passkeys/login', loginResult.status());
        await expect(page.getByRole('heading', { name: 'Your workspaces' })).toBeVisible();

        await page.goto('/settings/security');
        await expect(page).toHaveURL(/\/user\/confirm-password$/);
        const confirmOptions = response('/passkeys/confirm/options');
        const confirmed = response('/passkeys/confirm', 'POST');
        await page.getByRole('button', { name: 'Confirm with passkey' }).click();
        expect((await confirmOptions).status()).toBe(200);
        const confirmationResult = await confirmed;
        expect(confirmationResult.ok()).toBeTruthy();
        observed('POST', 'passkeys/confirm', confirmationResult.status());
        await expect(page).toHaveURL(/\/settings\/security$/);
        await expect(page.getByText('Local virtual passkey', { exact: true })).toBeVisible();

        await page.getByRole('button', { name: 'Remove', exact: true }).click();
        const removed = page.waitForResponse(
            (r) =>
                /\/user\/passkeys\/\d+$/.test(new URL(r.url()).pathname) && r.request().method() === 'DELETE',
        );
        await page.getByRole('button', { name: 'Remove passkey', exact: true }).click();
        const removeResult = await removed;
        expect(removeResult.status()).toBeLessThan(400);
        observed('DELETE', 'user/passkeys/{passkey}', removeResult.status());
        await expect(page.getByText('No passkeys yet')).toBeVisible();
    } finally {
        await cdp.send('WebAuthn.removeVirtualAuthenticator', {
            authenticatorId: authenticator.authenticatorId,
        });
        await cdp.detach();
    }
});

test('keeps paginated and filtered boards movable, long titles readable and account warnings accessible', async ({
    page,
}) => {
    await register(page, 'Release Regression', 'regression' + Date.now() + '@example.test');
    await page.getByLabel('Workspace name').fill('Regression workspace');
    await page.getByRole('button', { name: 'Create workspace' }).click();
    await page.getByLabel('Project name').fill('Scaled board');
    await page.getByRole('button', { name: 'Create project' }).click();
    await expect(page.getByRole('heading', { name: 'Scaled board' })).toBeVisible();
    const project = page.url();
    const csrf = (await page.context().cookies()).find((c) => c.name === 'XSRF-TOKEN');
    const headers = {
        Accept: 'application/json',
        'X-XSRF-TOKEN': decodeURIComponent(csrf?.value ?? ''),
        Origin: new URL(project).origin,
    };
    const long = 'ReleaseTracking' + 'Z'.repeat(125);

    async function seed(from: number, to: number) {
        for (let i = from; i <= to; i++) {
            const result = await page.request.post(project + '/tasks', {
                headers,
                data: { title: i === 1 ? long : 'Fixture task ' + i, priority: i === 41 ? 'URGENT' : 'LOW' },
                maxRedirects: 0,
            });
            expect(result.status()).toBe(302);
        }
    }
    const todo = page.getByRole('region', { name: 'To do', exact: true });
    await seed(1, 40);
    await page.reload();
    await expect(todo.getByRole('button', { name: /^Drag / })).toHaveCount(40);

    await seed(41, 41);
    await page.reload();
    await expect(todo.getByRole('button', { name: /^Drag / })).toHaveCount(0);
    await expect(todo.locator('summary')).toHaveCount(40);
    await todo.getByText('Change status Fixture task 2', { exact: true }).focus();
    await page.keyboard.press('Enter');
    await todo.getByLabel('Move Fixture task 2 to column').selectOption('IN_PROGRESS');
    const progress = page.getByRole('region', { name: 'In progress', exact: true });
    await expect(progress.getByRole('link', { name: 'Fixture task 2' })).toBeVisible();

    await seed(42, 81); // 80 To do cards and one card already moved.
    await page.goto(project + '?todo_page=2');
    const pageTwoCard = todo.getByRole('link', { name: 'Fixture task 81', exact: true });
    await expect(pageTwoCard).toBeVisible();
    await pageTwoCard.locator('..').locator('..').locator('summary').click();
    await todo.getByLabel('Move Fixture task 81 to column').selectOption('IN_REVIEW');
    const review = page.getByRole('region', { name: 'In review', exact: true });
    await expect(review.getByRole('link', { name: 'Fixture task 81', exact: true })).toBeVisible();
    await page.reload();
    await expect(review.getByRole('link', { name: 'Fixture task 81', exact: true })).toBeVisible();

    await page.goto(project + '?priority=URGENT');
    await expect(todo.getByRole('link', { name: 'Fixture task 41', exact: true })).toBeVisible();
    await expect(todo.getByRole('button', { name: /^Drag / })).toHaveCount(0);
    await todo.locator('summary').click();
    await todo.getByLabel('Move Fixture task 41 to column').selectOption('DONE');
    await expect(
        page
            .getByRole('region', { name: 'Done', exact: true })
            .getByRole('link', { name: 'Fixture task 41', exact: true }),
    ).toBeVisible();

    await page.goto(project);
    const cardTitle = todo.getByRole('link', { name: long, exact: true });
    const taskUrl = await cardTitle.getAttribute('href');
    if (!taskUrl) throw new Error('Missing task detail link');
    async function fits(locator: ReturnType<Page['locator']>) {
        return locator.evaluate((node) => {
            const text = document.createRange();
            text.selectNodeContents(node);
            const width = document.documentElement.clientWidth;
            return [...text.getClientRects()].every((rect) => rect.left >= 0 && rect.right <= width + 1);
        });
    }
    for (const width of [320, 390, 768, 1440]) {
        await page.setViewportSize({ width, height: 860 });
        expect(await fits(cardTitle)).toBeTruthy();
        await page.goto(taskUrl);
        expect(await fits(page.getByRole('heading', { name: long, exact: true }))).toBeTruthy();
        await page.goto(project);
    }

    await page.setViewportSize({ width: 390, height: 860 });
    await page.goto('/settings/profile');
    await expect(page.getByText('Account deletion unavailable')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Delete account', exact: true })).toHaveCount(0);
    const checks = await new AxeBuilder({ page })
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
        .analyze();
    expect(checks.violations.map((v) => v.id)).not.toContain('color-contrast');
});

test('repairs stale settings and comments, accessible search errors, and password toggle focus', async ({
    page,
}) => {
    await page.goto('/login');
    const password = page.getByLabel('Password', { exact: true });
    await password.focus();
    await password.press('Tab');
    const toggle = page.getByRole('button', { name: 'Show password' });
    await expect(toggle).toBeFocused();
    await toggle.press('Space');
    await expect(password).toHaveAttribute('type', 'text');
    await page.getByRole('button', { name: 'Hide password' }).press('Enter');
    await expect(password).toHaveAttribute('type', 'password');

    await register(page, 'Settings Regression', 'settings' + Date.now() + '@example.test');
    await page.getByLabel('Workspace name').fill('Revision workspace');
    await page.getByRole('button', { name: 'Create workspace' }).click();
    await expect(page.getByRole('heading', { name: 'Revision workspace', exact: true })).toBeVisible();
    const workspace = page.url();
    await page.getByLabel('Project name').fill('Revision board');
    await page.getByRole('button', { name: 'Create project' }).click();
    await expect(page.getByRole('heading', { name: 'Revision board', exact: true })).toBeVisible();
    const project = page.url();
    const peer = await page.context().newPage();

    try {
        for (const [url, heading, name, save] of [
            [project, 'Project settings', 'Project name', 'Save project'],
            [workspace + '/settings', 'Workspace details', 'Workspace name', 'Save workspace'],
        ]) {
            await page.goto(url);
            await peer.goto(url);
            const local = page.getByRole('heading', { name: heading, exact: true }).locator('..');
            const other = peer.getByRole('heading', { name: heading, exact: true }).locator('..');
            await local.getByLabel(name).fill('An unsaved rename');
            await other.getByLabel('Description', { exact: true }).fill('Newer committed description');
            await other.getByRole('button', { name: save }).click();
            await expect(other.getByRole('status')).toHaveText('Saved.');
            await local.getByRole('button', { name: save }).click();
            await expect(local.getByRole('alert').filter({ hasText: 'This record changed' })).toBeVisible();
            await expect(local.getByLabel(name)).toHaveValue('An unsaved rename');
            await expect(local.getByRole('button', { name: save })).toBeDisabled();
            await peer.reload();
            await expect(other.getByLabel('Description', { exact: true })).toHaveValue(
                'Newer committed description',
            );
        }

        await page.goto(project);
        await page.getByLabel('Task title', { exact: true }).fill('Comment revision task');
        await page.getByRole('button', { name: 'Create task', exact: true }).click();
        await page.getByRole('link', { name: 'Comment revision task', exact: true }).click();
        await expect(page).toHaveURL(/\/tasks\/\d+$/);
        const task = page.url();
        await page.getByLabel('Comment', { exact: true }).fill('First comment for the retest');
        await page.getByRole('button', { name: 'Add comment', exact: true }).click();
        await expect(
            page.getByRole('paragraph').filter({ hasText: 'First comment for the retest' }),
        ).toBeVisible();
        await peer.goto(task);
        for (const tab of [page, peer]) await tab.getByText('Manage comment', { exact: true }).click();
        await page.getByLabel('Edit comment', { exact: true }).fill('Unsaved comment draft');
        await peer.getByLabel('Edit comment', { exact: true }).fill('Newer saved comment');
        await peer.getByRole('button', { name: 'Save comment', exact: true }).click();
        await expect(peer.getByRole('paragraph').filter({ hasText: 'Newer saved comment' })).toBeVisible();
        await page.getByRole('button', { name: 'Save comment', exact: true }).click();
        await expect(page.getByRole('alert').filter({ hasText: 'This record changed' })).toBeVisible();
        await expect(page.getByLabel('Edit comment', { exact: true })).toHaveValue('Unsaved comment draft');
        await peer.reload();
        await expect(peer.getByRole('paragraph').filter({ hasText: 'Newer saved comment' })).toBeVisible();

        for (const [url, field] of [
            [project, 'Search tasks'],
            [workspace, 'Search projects'],
        ]) {
            await page.goto(url);
            const search = page.getByLabel(field, { exact: true });
            await expect(search).toHaveAttribute('maxlength', '100');
            // Force a value past the browser limit to verify the server-side error also reaches the form.
            await search.evaluate((input) => input.removeAttribute('maxlength'));
            await search.fill('Z'.repeat(101));
            await page.getByRole('button', { name: 'Filter', exact: true }).click();
            await expect(
                page
                    .getByRole('alert')
                    .filter({ hasText: 'search field must not be greater than 100 characters' }),
            ).toBeVisible();
            await expect(search).toHaveAttribute('aria-invalid', 'true');
            await expect(search).toHaveValue('Z'.repeat(101));
            await search.fill('');
            await page.getByRole('button', { name: 'Filter', exact: true }).click();
            await expect(page.getByRole('alert')).toHaveCount(0);
        }
    } finally {
        await peer.close();
    }
});
