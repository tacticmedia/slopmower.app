import type { Page } from '@playwright/test';
import { issueDetail, me } from './support/builders';
import { FakeIssues } from './support/fakeIssues';
import { FakeRepositories } from './support/fakeRepositories';
import { FakeReview } from './support/fakeReview';
import { type MockApi, redirect } from './support/mockApi';
import { expect, test } from './support/test';

const CURRENT_USER = '[data-testid="current-user"]';

/** `/` opens the repositories screen. */
async function openShell(page: Page, api: MockApi): Promise<void> {
    new FakeRepositories(api);
    await page.goto('/');
    await expect(page.locator(CURRENT_USER)).toHaveText('jan');
}

async function markWindow(page: Page): Promise<void> {
    await page.evaluate(() => Object.assign(window, { shellMarker: 'kept' }));
}

function windowMarker(page: Page): Promise<unknown> {
    return page.evaluate(() => (window as Window & { shellMarker?: string }).shellMarker);
}

test.describe('Shell', () => {
    test('The header shows the login of the signed-in user', async ({ page, api }) => {
        await openShell(page, api);

        await expect(page.locator(`header ${CURRENT_USER}`)).toHaveText('jan');
    });

    test('A first load of / opens the repository list and reads the caller once', async ({ page, api }) => {
        await openShell(page, api);

        await expect(page).toHaveURL('/repositories');
        expect(api.callsTo('GET', '/api/v1/me')).toHaveLength(1);
    });

    test('The brand link on the project list opens the repository list', async ({ page, api }) => {
        new FakeIssues(api);
        new FakeRepositories(api);
        await page.goto('/projects');
        await expect(page.locator(CURRENT_USER)).toHaveText('jan');

        await page.getByRole('link', { name: 'Slopmower', exact: true }).click();

        await expect(page).toHaveURL('/repositories');
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('Welcome to Slopmower');
    });

    test('At 320, 360, and 390 px the header does not scroll, and Sign out is inside the window', async ({ page, api }) => {
        const caller = me();
        api.me = { ...caller, user: { ...caller.user, avatarUrl: 'https://avatars.githubusercontent.com/u/1?v=4' } };
        await openShell(page, api);
        const header = page.locator('header', { has: page.locator('form[action="/sign-out"]') });

        for (const width of [320, 360, 390]) {
            await page.setViewportSize({ width, height: 800 });

            await expect.poll(() => header.evaluate((element) => element.scrollWidth <= element.clientWidth), `No header scroll at ${width} px.`).toBe(true);
            expect(await header.locator('form[action="/sign-out"] button').evaluate((button) => button.getBoundingClientRect().right), `Sign out inside at ${width} px.`).toBeLessThanOrEqual(width);
        }
        await expect(page.getByRole('link', { name: 'Slopmower', exact: true })).toBeVisible();
    });

    test('The main navigation marks Issues on the project list and an issue page, and Repositories on a review and a request page', async ({ page, api }) => {
        new FakeIssues(api).add(issueDetail());
        const review = new FakeReview(api);
        const request = review.seedGeneral('Use Money instead of float for totals.');
        const current = page.locator('nav[aria-label="Main"] a[aria-current="page"]');

        for (const [path, entry] of [
            ['/projects', 'Issues'],
            ['/issues/BILL-12', 'Issues'],
            [`/reviews/${review.id}`, 'Repositories'],
            [`/requests/${request.id}`, 'Repositories'],
        ] as const) {
            await page.goto(path);
            await expect(current, path).toHaveText([entry]);
        }
    });

    test('Client-side navigation keeps a window marker', async ({ page, api }) => {
        await openShell(page, api);
        await markWindow(page);

        await page.locator('nav[aria-label="Main"] a[href="/settings"]').click();

        await expect(page).toHaveURL('/settings');
        expect(await windowMarker(page)).toBe('kept');
    });

    test('Client-side navigation to an unknown path shows the error boundary', async ({ page, api }) => {
        await openShell(page, api);
        await markWindow(page);

        await page.evaluate(() => {
            history.pushState(null, '', '/no-such-page');
            dispatchEvent(new PopStateEvent('popstate'));
        });

        await expect(page.locator('[data-testid="route-error"] h1')).toHaveText('Page not found');
        await expect(page.getByRole('button', { name: 'Try again' })).toHaveCount(0);
        expect(await windowMarker(page)).toBe('kept');
    });

    test('Sign out posts the CSRF token to /logout and lands on /login', async ({ page, api }) => {
        api.on('POST', '/logout', () => redirect('/login'));
        await openShell(page, api);

        await page.locator('header form[action="/sign-out"] button').click();

        await expect(page).toHaveURL('/login');
        const logouts = api.callsTo('POST', '/logout');
        expect(logouts).toHaveLength(1);
        expect(logouts[0]?.body).toEqual({ _csrf_token: logouts[0]?.headers['csrf-token'] });
    });
});
