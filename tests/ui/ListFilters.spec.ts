import type { Page } from '@playwright/test';
import { issueDetail, project } from './support/builders';
import { FakeIssues } from './support/fakeIssues';
import { FakeRepositories } from './support/fakeRepositories';
import { FakeReview } from './support/fakeReview';
import { type MockApi, redirect } from './support/mockApi';
import { REQUEST_ROWS } from './support/requestScreens';
import { expect, test } from './support/test';

const BILL_12 = 'Round invoice totals once per invoice';
/** The current plan of `issue.detail.json`, an entry without a label. */
const PLAN_ENTRY = 'entry-01K7F3C5D6E7F8G9H0J1K2M3N4';

/** `BILL-12` of `issue.detail.json`, a bug in progress, and the draft change `BILL-13`. */
function twoIssues(api: MockApi): FakeIssues {
    const issues = new FakeIssues(api);
    issues.add(issueDetail());
    issues.add(issueDetail({ key: 'BILL-13', title: 'Show the rounding mode on the invoice PDF', category: 'change', status: 'draft', updatedAt: '2026-10-02T09:04:18Z' }));

    return issues;
}

async function choose(page: Page, menu: string, item: string): Promise<void> {
    await page.getByRole('button', { name: menu, exact: true }).click();
    await page.getByRole('menuitemradio', { name: item, exact: true }).click();
}

async function openIssue(page: Page, title: string): Promise<void> {
    await page.getByTestId('issue-row').getByRole('link', { name: title, exact: true }).click();
    await expect(page.getByTestId('issue-detail')).toBeVisible();
}

function storedFilterKeys(page: Page): Promise<string[]> {
    return page.evaluate(() => Object.keys(localStorage).filter((key) => key.startsWith('slopmower.filters:')).toSorted());
}

test.describe('ListFilters', () => {
    test('The link back from an issue shows the filters of the issue list, and Back returns to the issue', async ({ page, api }) => {
        twoIssues(api);
        await page.goto('/projects/BILL');
        await choose(page, 'Status: Open', 'In progress');
        await choose(page, 'Category: All', 'Bug reports');
        await openIssue(page, BILL_12);

        await page.getByRole('link', { name: 'Issues of Billing' }).click();

        await expect(page).toHaveURL('/projects/BILL?status=in_progress&category=bug');
        await expect(page.getByRole('button', { name: 'Status: In progress' })).toBeVisible();
        await expect(page.getByRole('button', { name: 'Category: Bug reports' })).toBeVisible();
        await page.goBack();
        await expect(page).toHaveURL('/issues/BILL-12');
    });

    test('A new page load of the issue list shows its filters, and Back returns to the page before it', async ({ page, api }) => {
        twoIssues(api);
        await page.goto('/projects/BILL');
        await choose(page, 'Status: Open', 'Draft');
        await page.goto('/issues/BILL-12');

        await page.goto('/projects/BILL');

        await expect(page).toHaveURL('/projects/BILL?status=draft');
        await expect(page.getByTestId('issue-row')).toHaveText([/Show the rounding mode on the invoice PDF/]);
        await page.goBack();
        await expect(page).toHaveURL('/issues/BILL-12');
    });

    test('A live update keeps a list without filters when another tab stored filters', async ({ page, api, live }) => {
        const issues = new FakeIssues(api);
        issues.add(issueDetail());
        await page.goto('/projects/BILL');
        await expect(page.locator('[data-live="connected"]')).toBeAttached();
        await page.evaluate(() => localStorage.setItem('slopmower.filters:/projects/BILL', '?status=draft'));

        issues.add(issueDetail({ key: 'BILL-13', title: 'Show the rounding mode on the invoice PDF', status: 'draft', updatedAt: '2026-10-02T09:04:18Z' }));
        await live.push({ type: 'issue', issueKey: 'BILL-13' });

        await expect(page.getByTestId('issue-row')).toHaveText([new RegExp(BILL_12), /Show the rounding mode on the invoice PDF/]);
        await expect(page).toHaveURL('/projects/BILL');
    });

    test('An address with filters wins over the stored filters, and the list then remembers it', async ({ page, api }) => {
        twoIssues(api);
        await page.goto('/projects/BILL');
        await choose(page, 'Status: Open', 'Draft');

        await page.goto('/projects/BILL?status=in_progress');
        await expect(page.getByRole('button', { name: 'Status: In progress' })).toBeVisible();
        await openIssue(page, BILL_12);
        await page.getByRole('link', { name: 'Issues of Billing' }).click();

        await expect(page).toHaveURL('/projects/BILL?status=in_progress');
    });

    test('"Clear the filters" is remembered: a link back shows no filter', async ({ page, api }) => {
        twoIssues(api);
        await page.goto('/projects/BILL?status=in_progress&category=change');
        await page.getByRole('link', { name: 'Clear the filters' }).click();
        await expect(page).toHaveURL('/projects/BILL');

        await page.getByRole('link', { name: 'Comments', exact: true }).click();
        await page.getByRole('link', { name: 'Issues of Billing' }).click();

        await expect(page).toHaveURL('/projects/BILL');
        await expect(page.getByRole('button', { name: 'Status: Open' })).toBeVisible();
    });

    test('Back to the list before a filter shows no filter, and a later link shows none either', async ({ page, api }) => {
        twoIssues(api);
        await page.goto('/projects/BILL');
        await choose(page, 'Status: Open', 'Draft');
        await expect(page).toHaveURL('/projects/BILL?status=draft');

        await page.goBack();
        await expect(page).toHaveURL('/projects/BILL');
        await expect(page.getByRole('button', { name: 'Status: Open' })).toBeVisible();
        await openIssue(page, BILL_12);
        await page.getByRole('link', { name: 'Issues of Billing' }).click();

        await expect(page).toHaveURL('/projects/BILL');
    });

    test('The filters of one project do not show on another project', async ({ page, api }) => {
        const issues = twoIssues(api);
        issues.projects = [...issues.projects, project({ key: 'PAY', name: 'Payments' })];
        await page.goto('/projects/BILL');
        await choose(page, 'Status: Open', 'Draft');

        await page.getByRole('link', { name: 'Projects', exact: true }).click();
        await page.getByRole('link', { name: 'PAY', exact: true }).click();

        await expect(page).toHaveURL('/projects/PAY');
        await expect(page.getByRole('button', { name: 'Status: Open' })).toBeVisible();
    });

    test('The link to the comments page shows its label filter', async ({ page, api }) => {
        twoIssues(api);
        await page.goto('/projects/BILL/comments');
        await choose(page, 'Label: All', 'Decision');
        await page.getByRole('link', { name: 'Issues of Billing' }).click();

        await page.getByRole('link', { name: 'Comments', exact: true }).click();

        await expect(page).toHaveURL('/projects/BILL/comments?label=decision');
        await expect(page.getByRole('button', { name: 'Label: Decision' })).toBeVisible();
    });

    test('Each issue keeps its own label filter of the timeline', async ({ page, api }) => {
        twoIssues(api);
        await page.goto('/issues/BILL-12');
        await choose(page, 'Label: All', 'Decision');
        await page.getByRole('link', { name: 'Issues of Billing' }).click();

        await openIssue(page, 'Show the rounding mode on the invoice PDF');
        await expect(page).toHaveURL('/issues/BILL-13');
        await expect(page.getByRole('button', { name: 'Label: All' })).toBeVisible();
        await page.getByRole('link', { name: 'Issues of Billing' }).click();
        await openIssue(page, BILL_12);

        await expect(page).toHaveURL('/issues/BILL-12?label=decision');
        await expect(page.getByRole('button', { name: 'Label: Decision' })).toBeVisible();
    });

    test('A first load of a link to one timeline entry shows the entry without the stored label filter', async ({ page, api }) => {
        twoIssues(api);
        await page.goto('/issues/BILL-12');
        await choose(page, 'Label: All', 'Decision');

        await page.goto(`/issues/BILL-12#${PLAN_ENTRY}`);

        await expect(page.locator(`#${PLAN_ENTRY}`)).toBeVisible();
        await expect(page).toHaveURL(`/issues/BILL-12#${PLAN_ENTRY}`);
        await expect(page.getByRole('button', { name: 'Label: All' })).toBeVisible();
    });

    test('A Markdown link to an entry of another issue opens it with the entry linked', async ({ page, api }) => {
        const issues = twoIssues(api);
        issues.agentComments('BILL-13', `See [the plan of BILL-12](/issues/BILL-12#${PLAN_ENTRY}).`);
        await page.goto('/issues/BILL-12');
        await choose(page, 'Label: All', 'Decision');
        await page.goto('/issues/BILL-13');

        await page.getByRole('link', { name: 'the plan of BILL-12' }).click();

        await expect(page).toHaveURL(`/issues/BILL-12#${PLAN_ENTRY}`);
        await expect(page.locator(`#${PLAN_ENTRY}`)).toBeInViewport();
    });

    test('The link back from a request shows the filters of the request list', async ({ page, api }) => {
        const review = new FakeReview(api);
        review.seedGeneral('Add a CSV export.');
        const asked = review.seedGeneral('Add a PDF export.');
        review.agentClaims(asked.id);
        review.agentAsks(asked.id, 'Which paper size?');
        await page.goto(`/reviews/${review.id}/requests`);
        const waiting = page.locator('[data-testid="request-filters"]').getByRole('button', { name: 'Waiting for you', exact: true });
        await waiting.click();
        await expect(page.locator(REQUEST_ROWS)).toHaveCount(1);

        await page.locator(REQUEST_ROWS).getByRole('link').first().click();
        await page.getByRole('link', { name: 'Requests of this review' }).click();

        await expect(page).toHaveURL(`/reviews/${review.id}/requests?awaiting=user`);
        await expect(waiting).toHaveAttribute('aria-pressed', 'true');
    });

    test('The link back from a review shows the closed reviews of the repository again', async ({ page, api }) => {
        const repositories = new FakeRepositories(api);
        const repository = repositories.addLocal('billing');
        repositories.addReview(repository, { review: { title: 'Open review' } });
        repositories.addReview(repository, { review: { title: 'Closed review' } }).close();
        await page.goto(`/repositories/${repository.id}`);
        await page.getByRole('checkbox', { name: 'Show closed' }).click();
        await expect(page).toHaveURL(`/repositories/${repository.id}?state=all`);

        await page.getByRole('link', { name: 'Open review' }).click();
        await page.locator(`header a[href="/repositories/${repository.id}"]`).click();

        await expect(page).toHaveURL(`/repositories/${repository.id}?state=all`);
        await expect(page.getByRole('checkbox', { name: 'Show closed' })).toBeChecked();
    });

    test('Sign-out removes the stored filters', async ({ page, api }) => {
        twoIssues(api);
        api.on('POST', '/logout', () => redirect('/login'));
        await page.goto('/projects/BILL?status=draft');
        await page.goto('/issues/BILL-12?label=decision');
        expect(await storedFilterKeys(page)).toEqual(['slopmower.filters:/issues/BILL-12', 'slopmower.filters:/projects/BILL']);

        await page.locator('header form[action="/sign-out"] button').click();

        await expect(page).toHaveURL('/login');
        expect(await storedFilterKeys(page)).toEqual([]);
    });
});
