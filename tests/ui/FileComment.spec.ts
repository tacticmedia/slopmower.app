import type { Page } from '@playwright/test';
import { CODE_HOST, commentAndSubmit, commentBoxButton, COMPOSER, FILE_THREADS, lineNumber, openFile, waitForHighlighting, waitForSavedDraft, waitForSavedThread } from './support/codeView';
import { FakeReview } from './support/fakeReview';
import { BINARY_FILE, SMALL_FILE } from './support/files';
import { apiError } from './support/mockApi';
import { expect, test } from './support/test';

const REQUESTS = '/api/v1/reviews/:reviewId/requests';

const DRAFTS = '/api/v1/reviews/:reviewId/drafts';

async function commentOnFile(page: Page, body: string): Promise<void> {
    await page.getByRole('button', { name: 'Comment on file' }).click();
    const textarea = page.locator(`${FILE_THREADS} ${COMPOSER}`);
    await expect(textarea).toBeVisible();
    await commentAndSubmit(page, textarea, body, FILE_THREADS);
}

test.describe('FileComment', () => {
    test('The file comment button creates a file anchor, also on a binary file', async ({ page, api }) => {
        const review = new FakeReview(api);
        await openFile(page, review, SMALL_FILE);
        await commentOnFile(page, 'Split this class.');

        await openFile(page, review, BINARY_FILE);
        await expect(page.locator('[data-testid="file-placeholder"]')).toBeVisible();
        await commentOnFile(page, 'Use an SVG.');

        expect(api.bodies('POST', DRAFTS)).toEqual([
            { kind: 'new_request', anchor: { kind: 'file', path: SMALL_FILE }, body: 'Split this class.', requireApproval: true, type: 'change' },
            { kind: 'new_request', anchor: { kind: 'file', path: BINARY_FILE }, body: 'Use an SVG.', requireApproval: true, type: 'change' },
        ]);
        await page.reload();
        await waitForSavedThread(page, FILE_THREADS, 'Use an SVG.');
    });

    test('A closed review shows no comment commands and no "+"', async ({ page, api }) => {
        const review = new FakeReview(api);
        review.seedLines(SMALL_FILE, 3, 3, 'Seeded before the close.');
        review.close();

        await openFile(page, review, SMALL_FILE);
        await waitForSavedThread(page, '[slot="annotation-3"]', 'Seeded before the close.');
        await waitForHighlighting(page, 5);
        await lineNumber(page, 5).hover();

        await expect(page.getByRole('button', { name: /^Comment on (file|lines)$/ })).toHaveCount(0);
        await expect(page.locator('textarea[aria-label="Reply"]')).toHaveCount(0);
        await expect(page.locator(`${CODE_HOST} [data-utility-button]`)).toHaveCount(0);
    });

    test('Escape cancels the comment box, and Ctrl+Enter adds a draft, not a request', async ({ page, api }) => {
        const review = new FakeReview(api);
        await openFile(page, review, SMALL_FILE);
        const composer = page.locator(`${FILE_THREADS} ${COMPOSER}`);
        await page.getByRole('button', { name: 'Comment on file' }).click();
        await composer.fill('Discard this.');

        await composer.press('Escape');
        await expect(composer).toHaveCount(0);
        await page.getByRole('button', { name: 'Comment on file' }).click();
        await composer.fill('Split this class.');
        await expect(page.locator('form[data-testid="comment-box"]').getByRole('button').filter({ hasText: /\S/ }), 'The toolbar buttons have no text.').toHaveText(['Cancel', 'Add comment']);
        await composer.press('ControlOrMeta+Enter');

        await waitForSavedDraft(page, FILE_THREADS, 'Split this class.');
        expect(api.bodies('POST', DRAFTS)).toEqual([{ kind: 'new_request', anchor: { kind: 'file', path: SMALL_FILE }, body: 'Split this class.', requireApproval: true, type: 'change' }]);
        expect(api.callsTo('POST', REQUESTS), 'The web UI opens no request with Q2.').toEqual([]);
    });

    test('A failed comment opens its box again with the text and the error', async ({ page, api }) => {
        const review = new FakeReview(api);
        await openFile(page, review, SMALL_FILE);
        await page.getByRole('button', { name: 'Comment on file' }).click();
        const composer = page.locator(`${FILE_THREADS} ${COMPOSER}`);
        await expect(composer).toBeVisible();
        api.on('POST', DRAFTS, () => apiError(500, 'internal_error', 'An unexpected error occurred.'));

        await composer.fill('Too late.');
        await commentBoxButton(page, 'Add comment').click();

        await expect(page.locator(`${FILE_THREADS} [data-testid="comment-error"]`)).toBeVisible();
        await expect(composer).toHaveValue('Too late.');
        await expect(page.locator('[data-testid="draft"]')).toHaveCount(0);
        expect(api.bodies('POST', DRAFTS)).toEqual([{ kind: 'new_request', anchor: { kind: 'file', path: SMALL_FILE }, body: 'Too late.', requireApproval: true, type: 'change' }]);
    });
});
