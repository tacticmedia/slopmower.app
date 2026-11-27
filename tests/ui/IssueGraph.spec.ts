import type { Locator, Page } from '@playwright/test';
import type { Issue, IssueDetail } from '../../assets/api/types/issue';
import { issueDetail } from './support/builders';
import { FakeIssues } from './support/fakeIssues';
import type { MockApi } from './support/mockApi';
import { expect, test } from './support/test';

/**
 * `BILL-14`, which waits for the user in todo, blocks `BILL-12` in progress, a bug, which blocks `BILL-13`, a draft: the
 * blocker has the higher key, so the key order is not the reading order. `DOC-2` of another project is in review and
 * blocks `BILL-13` too. `BILL-15` is in review and `BILL-16` is a draft, both without a dependency. Each issue but
 * `BILL-12` is a change. A draft and an issue in review wait for the requester, the user.
 */
async function openGraph(page: Page, api: MockApi): Promise<void> {
    const issues = new FakeIssues(api);
    const change = (overrides: Partial<Issue>): IssueDetail => issueDetail({ category: 'change', waitingFor: ['draft', 'in_review'].includes(overrides.status ?? '') ? 'requester' : 'assignee', ...overrides });
    issues.add(issueDetail());
    issues.add(change({ key: 'BILL-13', title: 'Show the rounding mode on the invoice PDF', status: 'draft' }));
    issues.add(change({ key: 'BILL-14', title: 'Round the totals of credit notes', status: 'todo', waitingFor: 'requester' }));
    issues.add(change({ key: 'BILL-15', title: 'Name the rounding mode in the README', status: 'in_review' }));
    issues.add(change({ key: 'BILL-16', title: 'Round the totals of quotes', status: 'draft' }));
    issues.add(change({ key: 'DOC-2', title: 'Name the rounding modes', status: 'in_review', project: { key: 'DOC', name: 'Docs', approvalMode: 'user' } }));
    issues.block('BILL-13', 'BILL-12');
    issues.block('BILL-13', 'DOC-2');
    issues.block('BILL-12', 'BILL-14');
    await page.goto('/projects/BILL');
    await page.getByRole('link', { name: 'Graph', exact: true }).click();
    await expect(page.getByTestId('issue-graph')).toBeVisible();
}

function node(page: Page, key: string): Locator {
    return page.getByRole('link', { name: new RegExp(`^${key}: `) });
}

/** The end and the last bend of each arrow, in the coordinates of the page. */
async function arrowEnds(page: Page): Promise<{ x: number; y: number; lastBendY: number }[]> {
    return page.locator('[data-testid="issue-graph"] svg[aria-hidden="true"] polyline').evaluateAll((lines: SVGPolylineElement[]) =>
        lines.map((line) => {
            const origin = line.ownerSVGElement?.getBoundingClientRect() ?? { left: 0, top: 0 };
            const [lastBend, end] = Array.from(line.points).slice(-2);

            return { x: origin.left + (end?.x ?? 0), y: origin.top + (end?.y ?? 0), lastBendY: origin.top + (lastBend?.y ?? 0) };
        }),
    );
}

test.describe('Dependency graph of a project', () => {
    test('A blocker stands left of each issue that waits for it and comes before it in the list, with one arrow per dependency, each with its own end', async ({ page, api }) => {
        await openGraph(page, api);

        const [first, second, third] = await Promise.all(['BILL-14', 'BILL-12', 'BILL-13'].map((key) => node(page, key).boundingBox()));
        const order = await page.getByTestId('graph-node').evaluateAll((nodes) => nodes.map((each) => (each.getAttribute('aria-label') ?? '').split(':')[0]));

        expect((first?.x ?? 0) + (first?.width ?? 0)).toBeLessThan(second?.x ?? 0);
        expect((second?.x ?? 0) + (second?.width ?? 0)).toBeLessThan(third?.x ?? 0);
        expect(order.toSorted()).toEqual(['BILL-12', 'BILL-13', 'BILL-14', 'BILL-15', 'DOC-2']);
        expect(order.indexOf('BILL-14')).toBeLessThan(order.indexOf('BILL-12'));
        expect(order.indexOf('BILL-12')).toBeLessThan(order.indexOf('BILL-13'));
        await expect(page.locator('[data-testid="issue-graph"] svg[aria-hidden="true"] polyline')).toHaveCount(3);
        expect(new Set((await arrowEnds(page)).map(({ x, y }) => `${x},${y}`)).size).toBe(3);
    });

    // The 20 arrows into `BILL-13` decide its height. The text of `BILL-14` decides its height.
    test('A node grows until each key that blocks it shows, and the arrows into it end a head apart on its side, in the order of their last bends', async ({ page, api }) => {
        const issues = new FakeIssues(api);
        const blockers = Array.from({ length: 20 }, (_, index) => `BILL-${100 + index}`);
        issues.add(issueDetail({ key: 'BILL-13', title: 'Show the rounding mode on the invoice PDF' }));
        issues.add(issueDetail({ key: 'BILL-14', title: 'Round the totals of credit notes, of quotes, and of each invoice in more than one currency' }));
        for (const key of blockers) {
            issues.add(issueDetail({ key }));
            issues.block('BILL-13', key);
        }
        for (const key of blockers.slice(0, 8)) {
            issues.block('BILL-14', key);
        }

        await page.goto('/projects/BILL/graph');

        for (const [key, keys] of [['BILL-13', blockers], ['BILL-14', blockers.slice(0, 8)]] as const) {
            const box = (await node(page, key).boundingBox()) ?? { x: 0, y: 0, width: 0, height: 0 };
            await expect(node(page, key)).toContainText(`Blocked by ${keys.join(', ')}`);
            for (const shown of [node(page, key), node(page, key).getByText('Blocked by')]) {
                expect(await shown.evaluate((element) => element.scrollWidth <= element.clientWidth && element.scrollHeight <= element.clientHeight)).toBe(true);
            }
            const ends = (await arrowEnds(page)).filter(({ x, y }) => Math.abs(x - box.x) < 1 && y > box.y && y < box.y + box.height).toSorted((first, second) => first.lastBendY - second.lastBendY);
            expect(ends).toHaveLength(keys.length);
            for (const [index, end] of ends.slice(1).entries()) {
                expect(end.y - (ends[index]?.y ?? 0)).toBeGreaterThanOrEqual(10.5);
            }
            expect(ends.reduce((sum, { y }) => sum + y, 0) / ends.length).toBeCloseTo(box.y + box.height / 2, 0);
        }
        const boxes = await page.getByTestId('graph-node').evaluateAll((nodes) =>
            nodes.map((each) => {
                const { left, right, top, bottom } = each.getBoundingClientRect();

                return { left, right, top, bottom };
            }),
        );
        expect(boxes.filter((box, index) => boxes.slice(index + 1).some((other) => box.left < other.right && other.left < box.right && box.top < other.bottom && other.top < box.bottom))).toEqual([]);
    });

    test('A node says its status, "Bug report" for a bug, the party that it waits for, and the keys that block it, in its name and in its text', async ({ page, api }) => {
        await openGraph(page, api);

        await expect(node(page, 'BILL-12')).toHaveAccessibleName('BILL-12: Round invoice totals once per invoice. In progress. Bug report. Waiting for the agent. Blocked by BILL-14.');
        await expect(node(page, 'BILL-12').getByTestId('bug-label')).toHaveText('Bug report');
        await expect(node(page, 'BILL-13').getByTestId('bug-label')).toHaveCount(0);
        await expect(node(page, 'BILL-15')).toHaveAccessibleName('BILL-15: Name the rounding mode in the README. In review. Waiting for jan.');
        await expect(node(page, 'BILL-14')).toHaveAccessibleName('BILL-14: Round the totals of credit notes. To do. Waiting for jan.');
        await expect(node(page, 'BILL-15').getByTestId('waiting-label')).toHaveText('Waiting for jan');
        await expect(node(page, 'BILL-13')).toContainText('Blocked by BILL-12, DOC-2');
        await expect(node(page, 'BILL-12').getByTestId('waiting-label')).toHaveText('Waiting for the agent');
    });

    test('The marks are on an issue of the project that waits for the user, and on a node with an open blocker', async ({ page, api }) => {
        await openGraph(page, api);

        for (const key of ['BILL-14', 'BILL-15']) {
            await expect(node(page, key)).toHaveAttribute('data-waits', 'true');
        }
        for (const key of ['BILL-12', 'BILL-13']) {
            await expect(node(page, key)).toHaveAttribute('data-blocked', 'true');
        }
        // I9 has no blocker of an issue of another project, so the page does not say that it is next.
        await expect(node(page, 'DOC-2')).toHaveAccessibleName('DOC-2: Name the rounding modes. In review. Waiting for jan.');
        await expect(node(page, 'DOC-2')).not.toHaveAttribute('data-waits');
        await expect(node(page, 'BILL-14')).not.toHaveAttribute('data-blocked');
    });

    test('A draft is a node only with a dependency, although it waits for the user', async ({ page, api }) => {
        await openGraph(page, api);

        await expect(node(page, 'BILL-13').getByTestId('waiting-label')).toHaveText('Waiting for jan');
        await expect(node(page, 'BILL-16')).toHaveCount(0);
    });

    test('A node opens its issue in the issue panel', async ({ page, api }) => {
        await openGraph(page, api);

        await node(page, 'BILL-13').click();

        await expect(page).toHaveURL('/issues/BILL-13');
        await expect(page.getByRole('dialog', { name: 'BILL-13' }).getByRole('heading', { level: 1 })).toContainText('Show the rounding mode on the invoice PDF');
    });

    test('The line under the graph counts the other open issues and opens the list', async ({ page, api }) => {
        await openGraph(page, api);

        await page.getByRole('link', { name: '1 more open issue has no dependency' }).click();

        await expect(page).toHaveURL('/projects/BILL');
        await expect(page.getByTestId('issue-row')).toHaveCount(5);
    });

    test('A project without a dependency and without an issue that waits for the user shows the empty state', async ({ page, api }) => {
        const issues = new FakeIssues(api);
        issues.add(issueDetail());
        issues.add(issueDetail({ key: 'BILL-13', title: 'Show the rounding mode on the invoice PDF', status: 'draft' }));

        await page.goto('/projects/BILL/graph');

        await expect(page.getByTestId('issue-graph-empty')).toHaveText('No open issue has a dependency or waits for you.');
        await expect(page.getByRole('link', { name: '2 open issues have no dependency' })).toBeVisible();
        await expect(page.getByTestId('issue-graph')).toHaveCount(0);
    });
});
