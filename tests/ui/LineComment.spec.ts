import { CODE_HOST, commentAndSubmit, commentBoxButton, dragFromPlus, focusedCommentBoxBelow, openFile, waitForHighlighting, waitForSavedThread } from './support/codeView';
import { FakeReview } from './support/fakeReview';
import { SMALL_FILE } from './support/files';
import { apiError } from './support/mockApi';
import { expect, test } from './support/test';

test.describe('LineComment', () => {
    test('A comment through + on line 10 without a title is saved and shows on line 10 after a reload', async ({ page, api }) => {
        const review = new FakeReview(api);
        await openFile(page, review, SMALL_FILE);
        await waitForHighlighting(page, 10);

        await dragFromPlus(page, 10, 10);
        await commentAndSubmit(page, await focusedCommentBoxBelow(page, 10), 'Use a named constant.', '[slot="annotation-10"]');

        expect(api.bodies('POST', '/api/v1/reviews/:reviewId/drafts'), 'A comment without a title sends no title key.').toEqual([
            { kind: 'new_request', anchor: { kind: 'line', path: SMALL_FILE, range: { startLine: 10, endLine: 10 } }, body: 'Use a named constant.', requireApproval: true, type: 'change' },
        ]);
        expect(await page.evaluate(() => location.hash), 'The submit clears the selection and its line hash.').toBe('');

        await page.reload();
        await waitForSavedThread(page, '[slot="annotation-10"]', 'Use a named constant.');
        const threadTitle = page.locator('[slot="annotation-10"] [data-testid="thread-title"]');
        await expect(threadTitle, 'The header does not repeat the first line of the comment.').toHaveText('Open request');
        await expect(threadTitle.getByRole('link')).toHaveAccessibleName('Open request: Use a named constant.');
        await expect(page.locator(`${CODE_HOST} slot[name="annotation-10"]`)).toHaveCount(1);
    });

    test('The title in the header of a thread links to its request page', async ({ page, api }) => {
        const review = new FakeReview(api);
        const request = review.seedLines(SMALL_FILE, 10, 10, 'Use a named constant.', 'Name the tax rate');
        await openFile(page, review, SMALL_FILE);

        await page.locator('[slot="annotation-10"] [data-testid="thread-title"]').getByRole('link', { name: 'Name the tax rate', exact: true }).click();

        await expect(page).toHaveURL(`/requests/${request.id}`);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('Name the tax rate');
    });

    test('A failed comment on lines 5 to 9 opens its box again with the lines selected', async ({ page, api }) => {
        const review = new FakeReview(api);
        await openFile(page, review, SMALL_FILE);
        await waitForHighlighting(page, 9);
        await dragFromPlus(page, 5, 9);
        const textarea = await focusedCommentBoxBelow(page, 9);
        api.on('POST', '/api/v1/reviews/:reviewId/drafts', () => apiError(500, 'internal_error', 'An unexpected error occurred.'));

        await textarea.fill('Too late.');
        await commentBoxButton(page, 'Add comment').click();

        await expect(page.locator('[slot="annotation-9"] [data-testid="comment-error"]')).toBeVisible();
        await expect.poll(() => page.evaluate(() => location.hash)).toBe('#L5-L9');
    });
});
