import type { Locator, Page } from '@playwright/test';
import { CODE_HOST, openFile, SAVED_DRAFT, waitForHighlighting } from './support/codeView';
import { FakeReview } from './support/fakeReview';
import { LARGE_FILE, SMALL_FILE, SMALL_FILE_TEXT } from './support/files';
import { expect, test } from './support/test';

function options(page: Page, line: number): Locator {
    return page.getByRole('button', { name: `Line ${line} options` });
}

async function copyWith(page: Page, line: number, item: string): Promise<string> {
    await page.context().grantPermissions(['clipboard-read', 'clipboard-write']);
    await options(page, line).click();
    await page.getByRole('menuitem', { name: item }).click();
    await expect(page.getByRole('status').filter({ hasText: 'Copied.' })).toHaveCount(1);

    return page.evaluate(() => navigator.clipboard.readText());
}

/** The button covers the row of the line number, from its left edge to the digits. */
async function besideDigits(page: Page, line: number): Promise<boolean> {
    const number = page.locator(`${CODE_HOST} [data-column-number="${line}"]`);
    const button = await options(page, line).boundingBox();
    const cell = await number.boundingBox();
    const digitsLeft = await number.evaluate((element) => {
        const digits = document.createRange();
        digits.selectNodeContents(document.createTreeWalker(element, NodeFilter.SHOW_TEXT).nextNode() ?? element);

        return digits.getBoundingClientRect().left;
    });

    return null !== button && null !== cell && Math.abs(button.y - cell.y) <= 1 && button.height === cell.height && Math.abs(button.x - cell.x) <= 1 && button.x + button.width <= digitsLeft + 1;
}

test.describe('LineOptions', () => {
    test('A selected range below a thread shows "Line N options" at the left of its first line number, one row high, beside the digits, also after the thread grows', async ({ page, api }) => {
        const review = new FakeReview(api);
        review.seedLines(SMALL_FILE, 5, 5, 'Name the namespace after the module.');
        await openFile(page, review, SMALL_FILE);
        await waitForHighlighting(page, 12);
        await expect(page.getByRole('button', { name: /^Line \d+ options$/ })).toHaveCount(0);

        await openFile(page, review, SMALL_FILE, '#L10-L12');
        await expect.poll(() => besideDigits(page, 10)).toBe(true);

        await page.locator('[slot="annotation-5"] textarea').evaluate((reply: HTMLElement) => {
            reply.style.height = '300px';
        });
        await expect.poll(() => besideDigits(page, 10)).toBe(true);
    });

    test('A link to a range far down a large file shows the button at the first line of the range', async ({ page, api }) => {
        await openFile(page, new FakeReview(api), LARGE_FILE, '#L3000-L3002');

        await expect.poll(() => besideDigits(page, 3000)).toBe(true);
    });

    test('Copy lines, chosen with the keyboard, copies the text of the range and shows a check mark', async ({ page, api }) => {
        await page.context().grantPermissions(['clipboard-read', 'clipboard-write']);
        await openFile(page, new FakeReview(api), SMALL_FILE, '#L3-L5');

        await options(page, 3).focus();
        await page.keyboard.press('Enter');
        await expect(page.getByRole('menuitem', { name: 'Copy lines' })).toBeFocused();
        await page.keyboard.press('Enter');

        await expect(options(page, 3).locator('svg.octicon-check')).toHaveCount(1);
        expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(SMALL_FILE_TEXT.split('\n').slice(2, 5).join('\n'));
    });

    test('On a closed review, Copy permalink copies the address of the file view with the range', async ({ page, api }) => {
        const review = new FakeReview(api);
        review.close();
        await openFile(page, review, SMALL_FILE, '#L3-L5');

        const copied = await copyWith(page, 3, 'Copy permalink');

        expect(copied).toBe(`${new URL(page.url()).origin}/reviews/${review.id}/files/${SMALL_FILE}#L3-L5`);
    });

    test('In the blame view, the button sits at the left of the code, and Copy permalink copies the blame address', async ({ page, api }) => {
        const review = new FakeReview(api);
        await page.goto(`/reviews/${review.id}/blame/${SMALL_FILE}#L7`);

        const button = await options(page, 7).boundingBox();
        const code = await page.locator(CODE_HOST).boundingBox();
        expect(null !== button && null !== code && Math.abs(button.x - code.x) <= 1).toBe(true);
        expect(await copyWith(page, 7, 'Copy permalink')).toBe(`${new URL(page.url()).origin}/reviews/${review.id}/blame/${SMALL_FILE}#L7`);
    });

    test('The edit of a pending comment hides the button while it highlights its lines', async ({ page, api }) => {
        const review = new FakeReview(api);
        review.seedDraft({ kind: 'new_request', anchor: { kind: 'range', path: SMALL_FILE, range: { startLine: 9, endLine: 12 } }, body: 'Extract the tax calculation.' });
        await openFile(page, review, SMALL_FILE, '#L3');
        await expect(options(page, 3)).toBeVisible();

        const draft = page.locator(SAVED_DRAFT).filter({ hasText: 'Extract the tax calculation.' });
        await draft.getByRole('button', { name: 'Pending comment actions' }).click();
        await page.getByRole('menuitem', { name: 'Edit', exact: true }).click();
        await expect(options(page, 3)).toHaveCount(0);

        await draft.getByRole('button', { name: 'Cancel', exact: true }).click();
        await expect(options(page, 3)).toBeVisible();
    });

    test('A failed copy says so, also to a screen reader', async ({ page, api }) => {
        await openFile(page, new FakeReview(api), SMALL_FILE, '#L3');
        await page.evaluate(() => {
            navigator.clipboard.writeText = () => Promise.reject(new Error('Denied.'));
        });

        await options(page, 3).click();
        await page.getByRole('menuitem', { name: 'Copy lines' }).click();

        await expect(page.getByText('Copy failed', { exact: true })).toBeVisible();
        await expect(page.getByRole('status').filter({ hasText: 'Copy failed.' })).toHaveCount(1);
    });
});
