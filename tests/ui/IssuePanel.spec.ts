import type { Locator, Page } from '@playwright/test';
import { issueDetail, now } from './support/builders';
import { FakeIssues } from './support/fakeIssues';
import type { MockApi } from './support/mockApi';
import { expect, test } from './support/test';

const ISSUE_KEY = 'BILL-12';
const WIDTH_KEY = 'slopmower.issue-panel-width';

/** `BILL-12` in progress, and `BILL-13`, a draft that `BILL-12` blocks, so both are nodes of the graph. */
function twoIssues(api: MockApi): FakeIssues {
    const issues = new FakeIssues(api);
    issues.add(issueDetail({ updatedAt: now(-7200) }));
    issues.add(issueDetail({ key: 'BILL-13', title: 'Show the rounding mode on the invoice PDF', category: 'change', status: 'draft', waitingFor: 'requester', claim: null }));
    issues.block('BILL-13', ISSUE_KEY);

    return issues;
}

function panel(page: Page, key = ISSUE_KEY): Locator {
    return page.getByRole('dialog', { name: key });
}

function card(page: Page, key = ISSUE_KEY): Locator {
    return page.getByTestId('issue-board').getByRole('link', { name: new RegExp(`^${key} `) });
}

/** The page reads I1 once more after the first open of its live connection. */
async function openBoard(page: Page, api: MockApi): Promise<void> {
    await page.goto('/projects/BILL/board');
    await expect(page.locator('[data-live="connected"]')).toBeAttached();
    await expect.poll(() => api.callsTo('GET', '/api/v1/projects/:projectKey/issues').length).toBe(2);
}

async function openPanel(page: Page, api: MockApi): Promise<Locator> {
    await openBoard(page, api);
    await card(page).click();
    await expect(panel(page).getByTestId('issue-detail')).toBeVisible();

    return panel(page);
}

async function panelWidth(page: Page): Promise<number> {
    return (await panel(page).boundingBox())?.width ?? 0;
}

/** The box of the sidebar and of the main column of the issue view, which never overlap. */
async function issueColumns(scope: Locator): Promise<{ sidebar: { x: number; y: number; width: number; height: number }; main: { x: number; y: number; width: number; height: number } }> {
    const [sidebar, main] = await Promise.all([scope.getByTestId('issue-sidebar').boundingBox(), scope.getByTestId('issue-current').boundingBox()]);
    if (null === sidebar || null === main) {
        throw new Error('The issue view has no sidebar or no main column.');
    }
    const overlap = sidebar.x < main.x + main.width && main.x < sidebar.x + sidebar.width && sidebar.y < main.y + main.height && main.y < sidebar.y + sidebar.height;
    expect(overlap).toBe(false);

    return { sidebar, main };
}

test.describe('Issue panel', () => {
    test('A card of the board opens its issue in the panel, the address is the issue page, and the board stays behind it', async ({ page, api }) => {
        twoIssues(api);
        await openBoard(page, api);
        await page.evaluate(() => Object.assign(window, { boardLoaded: true }));
        // A remembered filter of the issue page does not redirect the panel (D151).
        await page.evaluate(() => localStorage.setItem('slopmower.filters:/issues/BILL-12', '?label=decision'));

        await card(page).click();

        await expect(panel(page).getByRole('heading', { level: 1 })).toHaveText(`Round invoice totals once per invoice ${ISSUE_KEY}`);
        await expect(page).toHaveURL(`/issues/${ISSUE_KEY}`);
        await expect(page).toHaveTitle(`${ISSUE_KEY} Round invoice totals once per invoice · Slopmower`);
        await expect(page.getByTestId('issue-board')).toBeVisible();
        expect(await page.evaluate(() => 'boardLoaded' in window)).toBe(true);
        expect(api.callsTo('GET', '/api/v1/projects/:projectKey/issues')).toHaveLength(2);
    });

    test('A node of the graph opens its issue, and the close button closes the panel and gives the focus back to the node', async ({ page, api }) => {
        twoIssues(api);
        await page.goto('/projects/BILL/graph');
        const node = page.getByTestId('graph-node').filter({ hasText: 'BILL-13' });

        await node.click();
        await expect(panel(page, 'BILL-13').getByRole('heading', { level: 1 })).toContainText('Show the rounding mode on the invoice PDF');
        await panel(page, 'BILL-13').getByRole('button', { name: 'Close' }).click();

        await expect(panel(page, 'BILL-13')).toHaveCount(0);
        await expect(page).toHaveURL('/projects/BILL/graph');
        await expect(node).toBeFocused();
    });

    test('A row of the comments page opens its issue, the list keeps its label filter, the timeline in the panel has the same filter, and a click beside the panel closes it', async ({ page, api }) => {
        twoIssues(api);
        await page.goto('/projects/BILL/comments?label=decision');
        const rows = page.getByTestId('comment-row');
        await expect(rows).toHaveCount(2);
        await expect(page.locator('[data-live="connected"]')).toBeAttached();
        await expect.poll(() => api.callsTo('GET', '/api/v1/projects/:projectKey/comments').length).toBe(2);

        await rows.getByRole('link', { name: 'Round invoice totals once per invoice' }).click();

        await expect(page).toHaveURL(`/issues/${ISSUE_KEY}`);
        await expect(panel(page).getByRole('button', { name: 'Label: Decision' })).toBeVisible();
        await expect(rows).toHaveCount(2);
        expect(api.callsTo('GET', '/api/v1/projects/:projectKey/comments')).toHaveLength(2);
        await page.mouse.click(10, 400);
        await expect(panel(page)).toHaveCount(0);
        await expect(page).toHaveURL('/projects/BILL/comments?label=decision');
    });

    test('Escape closes the panel, the card has the focus again, and the tab has the title of the board', async ({ page, api }) => {
        twoIssues(api);
        await openPanel(page, api);

        await page.keyboard.press('Escape');

        await expect(panel(page)).toHaveCount(0);
        await expect(page).toHaveURL('/projects/BILL/board');
        await expect(card(page)).toBeFocused();
        await expect(page).toHaveTitle('Board of Billing · Slopmower');
        // Escape went back in the history, so the panel is the next entry.
        await page.goForward();
        await expect(panel(page)).toBeVisible();
    });

    test('The key at the top of the panel opens the issue page', async ({ page, api }) => {
        twoIssues(api);
        await openPanel(page, api);

        await panel(page).getByRole('link', { name: ISSUE_KEY, exact: true }).first().click();

        await expect(panel(page)).toHaveCount(0);
        await expect(page.getByTestId('issue-board')).toHaveCount(0);
        await expect(page.getByTestId('issue-detail')).toBeVisible();
        await expect(page).toHaveURL(`/issues/${ISSUE_KEY}`);
    });

    test('Back closes the panel, and Forward opens it again', async ({ page, api }) => {
        twoIssues(api);
        await openPanel(page, api);

        await page.goBack();
        await expect(panel(page)).toHaveCount(0);
        await expect(page).toHaveURL('/projects/BILL/board');

        await page.goForward();
        await expect(panel(page).getByTestId('issue-detail')).toBeVisible();
        await expect(page).toHaveURL(`/issues/${ISSUE_KEY}`);
    });

    test('A Ctrl or Cmd click on a card is left to the browser, which opens the issue page', async ({ page, api }) => {
        twoIssues(api);
        await openBoard(page, api);
        await expect(card(page)).toHaveAttribute('href', `/issues/${ISSUE_KEY}`);
        await card(page).evaluate((element) => {
            element.addEventListener('click', (event) => setTimeout(() => element.setAttribute('data-prevented', String(event.defaultPrevented))), { once: true });
        });

        await card(page).click({ modifiers: ['ControlOrMeta'] });

        await expect(card(page)).toHaveAttribute('data-prevented', 'false');
        await expect(page).toHaveURL('/projects/BILL/board');
        await expect(panel(page)).toHaveCount(0);
    });

    test('A drag of the edge and the arrow keys change the width, and a reload keeps the panel open with that width', async ({ page, api }) => {
        twoIssues(api);
        await openPanel(page, api);
        const edge = panel(page).getByRole('slider', { name: 'Panel width' });
        // The hover waits for the end of the slide-in.
        await edge.hover();
        const before = await panelWidth(page);
        expect(before).toBe(Math.round((1280 * 2) / 3));
        const box = (await edge.boundingBox()) ?? { x: 0, y: 0, width: 0, height: 0 };

        await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
        await page.mouse.down();
        await page.mouse.move(box.x + box.width / 2 - 100, box.y + box.height / 2, { steps: 5 });
        await page.mouse.up();
        await expect.poll(() => panelWidth(page)).toBe(before + 100);
        await edge.press('ArrowRight');
        await expect.poll(() => panelWidth(page)).toBe(before + 103);
        await expect(edge).toHaveAttribute('aria-valuenow', String(before + 103));
        expect(await page.evaluate((key) => localStorage.getItem(key), WIDTH_KEY)).toBe(String(before + 103));

        await page.reload();

        await expect(panel(page).getByTestId('issue-detail')).toBeVisible();
        await expect(page.getByTestId('issue-board')).toBeVisible();
        await expect.poll(() => panelWidth(page)).toBe(before + 103);
    });

    test('Below 768 px the panel fills the window and has no edge to drag', async ({ page, api }) => {
        twoIssues(api);
        await page.setViewportSize({ width: 375, height: 800 });
        await openPanel(page, api);

        await expect.poll(() => panel(page).boundingBox()).toEqual({ x: 0, y: 0, width: 375, height: 800 });
        await expect(panel(page).getByRole('slider')).toHaveCount(0);
    });

    test('A status change in the panel sends I8, and the card moves to its new column on the board behind it', async ({ page, api }) => {
        twoIssues(api);
        await openPanel(page, api);

        await panel(page).getByRole('button', { name: 'Set status' }).click();
        await page.getByRole('menuitem', { name: /^To do/ }).click();

        await expect(panel(page).locator('header [data-testid="issue-status"]')).toHaveText('To do');
        expect(api.bodies('POST', '/api/v1/issues/:issueKey/status')).toEqual([{ status: 'todo' }]);
        await expect(page.getByRole('list', { name: /^To do \d+$/ }).getByRole('link', { name: /^BILL-12 / })).toBeAttached();
    });

    test('A pushed update of the issue shows in the panel', async ({ page, api, live }) => {
        const issues = twoIssues(api);
        await openPanel(page, api);

        issues.changePlan(ISSUE_KEY, 'Round the total once in `InvoiceTotals::total()`.');
        await live.push({ type: 'issue', issueKey: ISSUE_KEY });

        await expect(panel(page).getByTestId('plan-changed')).toBeVisible();
    });

    test('Escape with unsaved text in the comment box asks first, and "Keep editing" keeps the panel open', async ({ page, api }) => {
        twoIssues(api);
        await openPanel(page, api);
        await panel(page).getByRole('textbox', { name: 'Comment' }).fill('Not sent yet.');
        await panel(page).getByRole('heading', { level: 1 }).click();

        await page.keyboard.press('Escape');
        await page.getByRole('alertdialog', { name: 'Discard your unsaved comment?' }).getByRole('button', { name: 'Keep editing' }).click();

        await expect(panel(page).getByRole('textbox', { name: 'Comment' })).toHaveValue('Not sent yet.');
        await expect(page).toHaveURL(`/issues/${ISSUE_KEY}`);
    });

    test('An issue that does not load shows its error in the panel over the board, and a close of an opened address goes to the board', async ({ page, api }) => {
        twoIssues(api);

        await page.goto('/projects/BILL/board/issues/BILL-99');

        await expect(panel(page, 'BILL-99').getByTestId('route-error')).toBeVisible();
        await expect(page.getByTestId('issue-board')).toBeVisible();
        await page.keyboard.press('Escape');
        await expect(page).toHaveURL('/projects/BILL/board');
        await expect(panel(page, 'BILL-99')).toHaveCount(0);
    });

    test('At the narrowest and the widest panel the issue does not scroll sideways, with the sidebar above the main column and beside it', async ({ page, api }) => {
        twoIssues(api);
        await openBoard(page, api);
        const body = panel(page).locator('[data-component="ScrollableRegion"]');

        for (const [width, beside] of [
            [375, false],
            [1216, true],
        ] as const) {
            await page.evaluate(({ key, value }) => localStorage.setItem(key, value), { key: WIDTH_KEY, value: String(width) });
            await card(page).click();
            await expect(panel(page).getByTestId('issue-detail')).toBeVisible();
            await expect.poll(() => panelWidth(page)).toBe(width);

            expect(await body.evaluate((element) => element.scrollWidth <= element.clientWidth)).toBe(true);
            const { sidebar, main } = await issueColumns(panel(page));
            expect(sidebar.x > main.x).toBe(beside);
            await page.keyboard.press('Escape');
            await expect(panel(page)).toHaveCount(0);
        }
    });

    test('The issue page at a window of 800 px shows the sidebar beside the main column', async ({ page, api }) => {
        twoIssues(api);
        await page.setViewportSize({ width: 800, height: 800 });
        await page.goto(`/issues/${ISSUE_KEY}`);

        const { sidebar, main } = await issueColumns(page.getByTestId('issue-detail'));

        expect(sidebar.x).toBeGreaterThan(main.x);
    });
});
