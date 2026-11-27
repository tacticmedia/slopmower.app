import type { Page } from '@playwright/test';
import { COMPOSER, commentBoxButton, lineNumber, openFile, selectedLines, waitForSavedDraft } from './support/codeView';
import { FakeReview } from './support/fakeReview';
import { codeViewFiles, SMALL_FILE } from './support/files';
import type { MockApi } from './support/mockApi';
import { expect, test } from './support/test';

const GUIDE = 'docs/guide.md';

const GUIDE_TEXT = `# Guide

Read [the totals](../src/Billing/InvoiceTotals.php), the [specs](specs), and [the setup](setup.md).

![Logo](img/logo.png)
`;

function markdownReview(api: MockApi): FakeReview {
    return new FakeReview(api, { files: { ...codeViewFiles(), [GUIDE]: GUIDE_TEXT, 'docs/setup.md': '# Setup\n', 'docs/specs/a.md': '# A\n', 'docs/img/logo.png': null } });
}

function preview(page: Page) {
    return page.getByTestId('markdown-preview');
}

function viewButton(page: Page, name: string) {
    return page.locator('[aria-label="File view"]').getByRole('button', { name, exact: true });
}

/** The search part and the hash of the page URL. */
function address(page: Page): string {
    const url = new URL(page.url());

    return `${url.search}${url.hash}`;
}

async function commentOnLine(page: Page, line: number): Promise<void> {
    await page.getByRole('button', { name: 'Comment on lines', exact: true }).click();
    const form = page.getByRole('dialog', { name: 'Comment on lines' });
    await form.getByLabel('Start line').fill(String(line));
    await form.getByLabel('End line').fill(String(line));
    await form.getByRole('button', { name: 'Comment', exact: true }).click();
}

function composerBelow(page: Page, line: number) {
    return page.locator(`[slot="annotation-${line}"] ${COMPOSER}`);
}

test.describe('MarkdownPreview', () => {
    test('A Markdown file opens rendered, and Code shows its source with ?plain=1 and no new read', async ({ page, api }) => {
        const review = markdownReview(api);
        await openFile(page, review, GUIDE);
        await expect(preview(page).getByRole('heading', { name: 'Guide' })).toBeVisible();
        await expect(viewButton(page, 'Preview')).toHaveAttribute('aria-pressed', 'true');
        await expect(lineNumber(page, 1)).toHaveCount(0);
        await expect(page.locator('[data-testid="file-header"]').getByRole('button', { name: 'Wrap lines' })).toHaveCount(0);
        const reads = (): number[] => ['/api/v1/me', '/api/v1/reviews/:reviewId', '/api/v1/reviews/:reviewId/file'].map((path) => api.callsTo('GET', path).length);
        const before = reads();

        await viewButton(page, 'Code').click();

        await expect(lineNumber(page, 1)).toBeVisible();
        await expect(preview(page)).toHaveCount(0);
        expect(address(page)).toBe('?plain=1');
        expect(reads()).toEqual(before);
        await page.goBack();
        await expect(preview(page)).toBeVisible();
        expect(api.callsTo('GET', '/api/v1/reviews/:reviewId/file')).toHaveLength(1);
    });

    test('The links and images of the Preview resolve against its directory in the review', async ({ page, api }) => {
        const review = markdownReview(api);
        await openFile(page, review, GUIDE);
        const body = preview(page);

        await expect(body.getByRole('link', { name: 'specs' })).toHaveAttribute('href', `/reviews/${review.id}/tree/docs/specs`);
        await expect(body.getByRole('link', { name: 'the totals' })).toHaveAttribute('href', review.fileUrl(SMALL_FILE));
        await expect(body.getByRole('img', { name: 'Logo' })).toHaveAttribute('src', `/api/v1/reviews/${review.id}/raw?path=docs%2Fimg%2Flogo.png`);
        await body.getByRole('link', { name: 'the setup' }).click();
        await expect(page.locator('[data-testid="file-header"]')).toContainText('docs/setup.md');
        await expect(preview(page).getByRole('heading', { name: 'Setup' })).toBeVisible();
    });

    test('A line link opens Code with the line selected and adds ?plain=1, and Preview removes the line hash', async ({ page, api }) => {
        const review = markdownReview(api);
        await openFile(page, review, GUIDE, '#L3');

        await expect.poll(() => selectedLines(page)).toEqual(['3']);
        await expect.poll(() => address(page)).toBe('?plain=1#L3');
        await viewButton(page, 'Preview').click();
        await expect(preview(page)).toBeVisible();
        expect(address(page)).toBe('');
    });

    test('Code stays after "Cancel" and after "Add comment" of a line comment', async ({ page, api }) => {
        const review = markdownReview(api);
        await page.goto(`${review.fileUrl(GUIDE)}?plain=1`);

        await commentOnLine(page, 3);
        await expect(composerBelow(page, 3)).toBeFocused();
        await commentBoxButton(page, 'Cancel').click();
        await expect.poll(() => address(page)).toBe('?plain=1');
        await expect(lineNumber(page, 1)).toBeVisible();

        await commentOnLine(page, 3);
        await composerBelow(page, 3).fill('Name the setup steps.');
        await commentBoxButton(page, 'Add comment').click();
        await waitForSavedDraft(page, '[slot="annotation-3"]', 'Name the setup steps.');
        expect(address(page)).toBe('?plain=1');
        await expect(preview(page)).toHaveCount(0);
    });

    test('An unsent comment on lines of a Markdown file opens Code with its box', async ({ page, api }) => {
        page.on('dialog', (dialog) => void dialog.accept());
        const review = markdownReview(api);
        await page.goto(`${review.fileUrl(GUIDE)}?plain=1`);
        await commentOnLine(page, 3);
        await composerBelow(page, 3).fill('Name the setup steps.');

        await page.goto(review.fileUrl(GUIDE));

        await expect(composerBelow(page, 3)).toHaveValue('Name the setup steps.');
        await expect.poll(() => address(page)).toBe('?plain=1#L3');
    });

    test('A file that is not Markdown has no Preview', async ({ page, api }) => {
        const review = markdownReview(api);
        await openFile(page, review, SMALL_FILE);

        await expect(page.locator('[aria-label="File view"]').getByRole('button')).toHaveText(['Code', 'Blame']);
    });
});
