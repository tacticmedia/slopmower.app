import type { Locator, Page } from '@playwright/test';
import { issueDetail } from './support/builders';
import { FakeIssues } from './support/fakeIssues';
import type { MockApi } from './support/mockApi';
import { expect, test } from './support/test';

const RANK = '/api/v1/issues/:issueKey/rank';
const SHORT_WINDOW = { width: 1280, height: 400 };
/** Inside the band of the own edge scroll, outside the band of the browser. */
const EDGE_DISTANCE_PX = 30;

/** The bugs BILL-12 and BILL-13, which has no activity, and the changes BILL-14 to BILL-16, each in this rank order. */
async function openList(page: Page, api: MockApi): Promise<FakeIssues> {
    const issues = new FakeIssues(api);
    issues.add(issueDetail());
    issues.add(issueDetail({ key: 'BILL-13', title: 'Round the shipping totals once', status: 'draft', waitingFor: 'requester', claim: null, lastActivityAt: null }));
    issues.add(issueDetail({ key: 'BILL-14', title: 'Show the rounding mode on the invoice PDF', category: 'change', claim: null }));
    issues.add(issueDetail({ key: 'BILL-15', title: 'Name the rounding mode in the README', category: 'change', claim: null }));
    issues.add(issueDetail({ key: 'BILL-16', title: 'Round the totals of credit notes', category: 'change', claim: null }));
    await page.goto('/projects/BILL');
    await expect(page.getByTestId('issue-row')).toHaveCount(5);

    return issues;
}

/** The changes BILL-20 to BILL-49 in this rank order, in a window that shows only a few of them. */
async function openLongList(page: Page, api: MockApi): Promise<void> {
    const issues = new FakeIssues(api);
    for (let number = 20; number < 50; number++) {
        issues.add(issueDetail({ key: `BILL-${number}`, title: `Round the totals of document ${number}`, category: 'change', claim: null }));
    }
    await page.setViewportSize(SHORT_WINDOW);
    await page.goto('/projects/BILL');
    await expect(page.getByTestId('issue-row')).toHaveCount(30);
}

/** Starts a drag of the handle of `issueKey` and holds the pointer at `y` of the window. */
async function holdDrag(page: Page, issueKey: string, y: number): Promise<void> {
    await page.getByRole('button', { name: `Move ${issueKey}` }).hover();
    await page.mouse.down();
    await page.mouse.move(SHORT_WINDOW.width / 2, y, { steps: 5 });
}

/** Ends the drag at `heightShare` of the height of `row`, from its top. */
async function dropOnRow(page: Page, row: Locator, heightShare: number): Promise<void> {
    const box = await row.boundingBox();
    if (null === box) {
        throw new Error('The row has a size.');
    }
    await page.mouse.move(box.x + 40, box.y + box.height * heightShare);
    await page.mouse.up();
}

function changes(page: Page) {
    return page.getByRole('list', { name: 'Change requests' }).getByTestId('issue-row');
}

async function expectHandleOpacity(scope: Page | Locator, opacity: string): Promise<void> {
    for (const handle of await scope.getByRole('button', { name: /^Move / }).all()) {
        await expect(handle).toHaveCSS('opacity', opacity);
    }
}

async function chooseMove(page: Page, issueKey: string, name: string): Promise<void> {
    await page.getByRole('button', { name: `Move ${issueKey}` }).click();
    await page.getByRole('menuitem', { name }).click();
}

test.describe('Issue ranking', () => {
    test('The issue list has the bug reports and the change requests, each in rank order, with the age of the last activity', async ({ page, api }) => {
        await openList(page, api);
        const bugs = page.getByRole('list', { name: 'Bug reports' }).getByTestId('issue-row');

        await expect(bugs).toHaveText([/BILL-12.*active/, /BILL-13.*No activity yet/]);
        await expect(changes(page)).toHaveText([/BILL-14/, /BILL-15/, /BILL-16/]);
    });

    test('The handles of a list show at the right end of its rows only while the pointer is over that list', async ({ page, api }) => {
        await openList(page, api);
        await expectHandleOpacity(page, '0');

        await changes(page).first().hover();

        await expectHandleOpacity(page.getByRole('list', { name: 'Change requests' }), '1');
        await expectHandleOpacity(page.getByRole('list', { name: 'Bug reports' }), '0');
        const row = await changes(page).first().boundingBox();
        const handle = await page.getByRole('button', { name: 'Move BILL-14' }).boundingBox();
        expect(null !== row && null !== handle && handle.x > row.x + row.width / 2).toBe(true);
    });

    test('"Move up" sends I13 with before and the key of the row above', async ({ page, api }) => {
        await openList(page, api);

        await chooseMove(page, 'BILL-15', 'Move up');

        await expect(changes(page)).toHaveText([/BILL-15/, /BILL-14/, /BILL-16/]);
        expect(api.callsTo('POST', RANK).map(({ params, body }) => [params.issueKey, body])).toEqual([['BILL-15', { before: 'BILL-14' }]]);
    });

    test('"Move to top" and "Move up" are off on the first row', async ({ page, api }) => {
        await openList(page, api);

        await page.getByRole('button', { name: 'Move BILL-14' }).click();

        await expect(page.getByRole('menuitem', { name: 'Move to top' })).toBeDisabled();
        await expect(page.getByRole('menuitem', { name: 'Move up' })).toBeDisabled();
        await expect(page.getByRole('menuitem', { name: 'Move to bottom' })).toBeEnabled();
    });

    test('A drag of the handle to the upper half of a row sends I13 with before, and a drop on the other list sends nothing', async ({ page, api }) => {
        await openList(page, api);

        await page.getByRole('button', { name: 'Move BILL-16' }).dragTo(changes(page).first(), { targetPosition: { x: 40, y: 4 } });
        await expect(changes(page)).toHaveText([/BILL-16/, /BILL-14/, /BILL-15/]);
        await page.getByRole('button', { name: 'Move BILL-13' }).dragTo(changes(page).first(), { targetPosition: { x: 40, y: 4 } });

        await expect(changes(page)).toHaveText([/BILL-16/, /BILL-14/, /BILL-15/]);
        expect(api.bodies('POST', RANK)).toEqual([{ before: 'BILL-14' }]);
    });

    test('A drag held near the bottom of the window scrolls the page to its end, and a drop on the lower half of the last row sends I13 with after', async ({ page, api }) => {
        await openLongList(page, api);

        await holdDrag(page, 'BILL-20', SHORT_WINDOW.height - EDGE_DISTANCE_PX);
        await expect.poll(() => page.evaluate(() => document.documentElement.scrollHeight - window.innerHeight - window.scrollY)).toBeLessThan(1);
        await dropOnRow(page, changes(page).last(), 0.75);

        await expect(changes(page).last()).toContainText('BILL-20');
        expect(api.callsTo('POST', RANK).map(({ params, body }) => [params.issueKey, body])).toEqual([['BILL-20', { after: 'BILL-49' }]]);
    });

    test('A drag held near the top of the window scrolls the page to its top, and a drop on the upper half of the first row sends I13 with before', async ({ page, api }) => {
        await openLongList(page, api);
        await page.evaluate(() => window.scrollTo({ top: document.documentElement.scrollHeight, behavior: 'instant' }));

        await holdDrag(page, 'BILL-49', EDGE_DISTANCE_PX);
        await expect.poll(() => page.evaluate(() => window.scrollY)).toBe(0);
        await dropOnRow(page, changes(page).first(), 0.25);

        await expect(changes(page).first()).toContainText('BILL-49');
        expect(api.callsTo('POST', RANK).map(({ params, body }) => [params.issueKey, body])).toEqual([['BILL-49', { before: 'BILL-20' }]]);
    });

    test('A move with the keyboard says the new place, and the focus stays on the handle', async ({ page, api }) => {
        await openList(page, api);
        const handle = page.getByRole('button', { name: 'Move BILL-16' });
        await page.mouse.move(0, 0);
        await expect(handle).toHaveCSS('opacity', '0');

        await handle.focus();
        await expect(handle).toHaveCSS('opacity', '1');
        await page.keyboard.press('Enter');
        await expect(page.getByRole('menuitem', { name: 'Move to top' })).toBeFocused();
        await expect(handle).toHaveCSS('opacity', '1');
        await page.keyboard.press('Enter');

        await expect(changes(page)).toHaveText([/BILL-16/, /BILL-14/, /BILL-15/]);
        await expect(page.getByRole('list', { name: 'Change requests' }).locator('..').getByRole('status')).toHaveText('BILL-16 is now 1 of 3.');
        await expect(handle).toBeFocused();
    });

    test('The "Activity" menu sets one activity filter of I1, and the sort "Last update" shows the update age and no handle', async ({ page, api }) => {
        await openList(page, api);
        const lastQuery = () => api.callsTo('GET', '/api/v1/projects/:projectKey/issues').at(-1)?.query;

        await page.getByRole('button', { name: 'Activity: Any' }).click();
        await page.getByRole('menuitemradio', { name: 'None for 3 days' }).click();
        await expect(page).toHaveURL('/projects/BILL?idleForHours=72');
        await page.getByRole('button', { name: 'Activity: None for 3 days' }).click();
        await page.getByRole('menuitemradio', { name: 'Last 24 hours' }).click();
        await expect(page).toHaveURL('/projects/BILL?activeWithinHours=24');
        expect([lastQuery()?.get('activeWithinHours'), lastQuery()?.has('idleForHours')]).toEqual(['24', false]);
        await page.getByRole('button', { name: 'Activity: Last 24 hours' }).click();
        await page.getByRole('menuitemradio', { name: 'Any' }).click();
        await page.getByRole('button', { name: 'Sort: Rank' }).click();
        await page.getByRole('menuitemradio', { name: 'Last update' }).click();

        await expect(page).toHaveURL('/projects/BILL?sort=updated');
        expect(lastQuery()?.get('sort')).toBe('updated');
        await expect(page.getByRole('button', { name: 'Status: All' })).toBeVisible();
        await expect(page.getByRole('button', { name: /^Move / })).toHaveCount(0);
        await expect(page.getByTestId('issue-row')).toHaveText(Array(5).fill(/updated/));
    });
});
