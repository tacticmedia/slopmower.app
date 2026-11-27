import type { Locator, Page } from '@playwright/test';
import { commitDiff, commitLink, modifiedFile, sha1 } from './support/builders';
import { CODE_HOST, openFile, turnOnWrap, waitForHighlighting } from './support/codeView';
import { FakeReview } from './support/fakeReview';
import { codeViewFiles, SMALL_FILE } from './support/files';
import { apiError, json, type MockApi, text } from './support/mockApi';
import { REQUEST_ROWS } from './support/requestScreens';
import { expect, test } from './support/test';

// Playwright hides the scrollbars of the browser by default.
test.use({ launchOptions: { ignoreDefaultArgs: ['--hide-scrollbars'] } });

const WIDE_FILE = 'src/Legacy/WideTable.php';

const WIDE_FILE_LINES = 3000;

/** Line 4 and the last line before the closing brace are 400 characters long. */
function wideFileText(): string {
    const long = (name: string): string => `    public const ${name} = '${'w'.repeat(400 - `    public const ${name} = '';`.length)}';`;
    const lines = ['<?php', 'final class WideTable', '{', long('FIRST')];
    for (let line = 5; line < WIDE_FILE_LINES - 1; line++) {
        lines.push(`    public const LINE_${line} = ${line};`);
    }
    lines.push(long('LAST'), '}');

    return `${lines.join('\n')}\n`;
}

function wideReview(api: MockApi): FakeReview {
    return new FakeReview(api, { files: { ...codeViewFiles(), [WIDE_FILE]: wideFileText() } });
}

const SCROLLBAR = '[data-testid="code-scrollbar"]';

const CODE = `${CODE_HOST} [data-code]`;

function box(locator: Locator): Promise<{ top: number; bottom: number; left: number }> {
    return locator.evaluate((element) => {
        const { top, bottom, left } = element.getBoundingClientRect();

        return { top, bottom, left };
    });
}

/** The height of the horizontal scrollbar of a scroll element. */
function ownScrollbarPx(locator: Locator): Promise<number> {
    return locator.evaluate((element) => (element instanceof HTMLElement ? element.offsetHeight - element.clientHeight : Number.NaN));
}

function scrollLeft(locator: Locator): Promise<number> {
    return locator.evaluate((element) => element.scrollLeft);
}

/** The second step comes before the other side reports the first one. */
function twoQuickSteps(locator: Locator, firstPx: number, secondPx: number): Promise<void> {
    return locator.evaluate(async (element, { first, second }) => {
        const frame = (): Promise<void> => new Promise((resolve) => requestAnimationFrame(() => resolve()));
        element.scrollLeft = first;
        await frame();
        element.scrollLeft = second;
        await frame();
        await frame();
    }, { first: firstPx, second: secondPx });
}

function scrollWindowTo(page: Page, top: number): Promise<void> {
    return page.evaluate((y) => new Promise<void>((resolve) => {
        window.scrollTo(0, y);
        requestAnimationFrame(() => requestAnimationFrame(() => resolve()));
    }), top);
}

test.describe('StickyScrollbar', () => {
    test('In a long file the scrollbar of the code stays at the window bottom, and at the end of the file it sits below the code', async ({ page, api }) => {
        await openFile(page, wideReview(api), WIDE_FILE);
        const scrollbar = page.locator(SCROLLBAR);

        await expect(scrollbar).toBeVisible();
        expect((await box(scrollbar)).bottom).toBeCloseTo(await page.evaluate(() => window.innerHeight), 0);
        expect(await ownScrollbarPx(page.locator(CODE))).toBe(0);

        await scrollWindowTo(page, await page.evaluate(() => document.documentElement.scrollHeight));

        await expect(scrollbar).toBeVisible();
        await expect.poll(async () => (await box(scrollbar)).top).toBeCloseTo((await box(page.locator(CODE_HOST))).bottom, 0);
        expect((await box(scrollbar)).bottom).toBeLessThan(await page.evaluate(() => window.innerHeight));
    });

    test('A scroll of the scrollbar scrolls the code, and a sideways scroll of the code moves the scrollbar, also in quick steps', async ({ page, api }) => {
        await openFile(page, wideReview(api), WIDE_FILE);
        const scrollbar = page.locator(SCROLLBAR);
        const code = page.locator(CODE);
        await waitForHighlighting(page, 4);

        await twoQuickSteps(scrollbar, 100, 200);

        await expect.poll(() => scrollLeft(code)).toBe(200);
        expect(await scrollLeft(scrollbar)).toBe(200);

        await twoQuickSteps(code, 150, 50);

        await expect.poll(() => scrollLeft(scrollbar)).toBe(50);
        expect(await scrollLeft(code)).toBe(50);
    });

    test('No scrollbar shows while no line is wider than the code, or while lines wrap', async ({ page, api }) => {
        const review = wideReview(api);
        await openFile(page, review, SMALL_FILE);
        await waitForHighlighting(page, 1);
        await expect(page.locator(SCROLLBAR)).toBeHidden();

        await openFile(page, review, WIDE_FILE);
        await expect(page.locator(SCROLLBAR)).toBeVisible();
        await turnOnWrap(page);

        await expect(page.locator(SCROLLBAR)).toBeHidden();
    });

    test('In the blame view the scrollbar starts at the left edge of the code, not of the blame column', async ({ page, api }) => {
        const review = wideReview(api);
        await page.goto(`/reviews/${review.id}/blame/${WIDE_FILE}`);
        const scrollbar = page.locator(SCROLLBAR);

        await expect(scrollbar).toBeVisible();
        const codeLeft = (await box(page.locator(CODE_HOST))).left;
        expect(codeLeft).toBeGreaterThan((await box(page.locator('[data-testid="blame-column"]'))).left);
        expect((await box(scrollbar)).left).toBeCloseTo(codeLeft, 0);
    });

    test('After the code view, a diff of the Changes tab keeps its own scrollbar', async ({ page, api }) => {
        const review = wideReview(api);
        const before = wideFileText();
        const after = before.replace('LINE_5 = 5;', 'LINE_5 = 6;');
        const request = review.seedLines(WIDE_FILE, 4, 4, 'Split the table.');
        const link = commitLink(sha1('Change line 5'), 'Change line 5');
        const blobs = new Map([before, after].map((content) => [sha1(content), content]));
        review.agentClaims(request.id);
        review.agentLinks(request.id, link);
        api.on('GET', '/api/v1/requests/:requestId/commits/:commitSha', () => json('commit-diff.schema.json', commitDiff(review.find(request.id), link, [modifiedFile(WIDE_FILE, before, after, true)])));
        api.on('GET', '/api/v1/repositories/:repositoryId/blobs/:blobSha', ({ params }) => {
            const blob = blobs.get(params.blobSha ?? '');

            return undefined === blob ? apiError(404, 'not_found', `No blob ${params.blobSha} exists.`) : text(blob);
        });
        await openFile(page, review, WIDE_FILE);
        await expect(page.locator(SCROLLBAR)).toBeVisible();

        // In-app navigation: the view library keeps the scrollbar size per page load.
        await page.getByRole('link', { name: 'Requests' }).click();
        await page.locator(`${REQUEST_ROWS}[data-request-id="${request.id}"] a`).first().click();
        await page.locator('nav[aria-label="Request"] a').filter({ hasText: 'Changes' }).click();

        const diffCode = page.locator(`[data-testid="commit-diff-file"] ${CODE_HOST} [data-code]`).first();
        await expect.poll(() => ownScrollbarPx(diffCode)).toBeGreaterThan(0);
    });
});
