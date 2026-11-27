import type { Page } from '@playwright/test';
import { COMPOSER, commentBoxButton, FILE_THREADS, openFile, SUBMIT_FEEDBACK, waitForSavedDraft, waitForSavedThread } from './support/codeView';
import { FakeReview } from './support/fakeReview';
import { codeViewFiles, LARGE_FILE, SMALL_FILE } from './support/files';
import { expect, test } from './support/test';

const SUBMIT = '/api/v1/reviews/:reviewId/drafts/submit';
const FORM = 'form[data-testid="submit-feedback-form"]';
const STUCK_HEADER = '[data-testid="stuck-header"]';
const STUCK_SUBMIT_FEEDBACK = `${STUCK_HEADER} [data-testid="stuck-submit-feedback"]`;

async function addFileDraft(page: Page, body: string): Promise<void> {
    await page.getByRole('button', { name: 'Comment on file', exact: true }).click();
    await page.locator(`${FILE_THREADS} ${COMPOSER}`).fill(body);
    await commentBoxButton(page, 'Add comment').click();
    await waitForSavedDraft(page, FILE_THREADS, body);
}

/** Decision D85. */
test.describe('SubmitFeedback', () => {
    test('The delivery choice goes with D5, and the next dialog starts from it', async ({ page, api }) => {
        const review = new FakeReview(api);
        await openFile(page, review, SMALL_FILE);
        await addFileDraft(page, 'Split this class.');
        await page.locator(SUBMIT_FEEDBACK).click();
        const form = page.locator(FORM);

        await form.getByLabel('Branch').selectOption('new_branch');
        await form.getByLabel('Pull request').selectOption('true');
        await form.getByRole('button', { name: 'Submit feedback', exact: true }).click();
        await waitForSavedThread(page, FILE_THREADS, 'Split this class.');
        await addFileDraft(page, 'Name the constants.');
        await page.locator(SUBMIT_FEEDBACK).click();

        await expect(form.getByLabel('Branch')).toHaveValue('new_branch');
        await expect(form.getByLabel('Pull request')).toHaveValue('true');
        expect(api.bodies('POST', SUBMIT)).toEqual([{ summary: null, delivery: { workspace: 'new_branch', pullRequest: true } }]);
    });

    test('A local repository has no pull request choice, and D5 sends none', async ({ page, api }) => {
        const review = new FakeReview(api, { review: { capabilities: { pullRequests: false } } });
        await openFile(page, review, SMALL_FILE);
        await addFileDraft(page, 'Split this class.');

        await page.locator(SUBMIT_FEEDBACK).click();
        const form = page.locator(FORM);
        await expect(form.getByLabel('Branch')).toHaveValue('');
        await expect(form.getByLabel('Pull request')).toHaveCount(0);
        await form.getByRole('button', { name: 'Submit feedback', exact: true }).click();

        await waitForSavedThread(page, FILE_THREADS, 'Split this class.');
        expect(api.bodies('POST', SUBMIT)).toEqual([{ summary: null, delivery: { workspace: null, pullRequest: null } }]);
    });

    test('In a file, the stuck row has "Submit feedback" with the draft count, and its dialog sends D5', async ({ page, api }) => {
        const review = new FakeReview(api);
        review.seedDraft({ kind: 'new_request', anchor: null, body: 'Split this class.' });
        review.seedDraft({ kind: 'new_request', anchor: null, body: 'Name the constants.' });
        await page.goto(review.fileUrl(LARGE_FILE, '#L250'));
        const stuckSubmit = page.locator(STUCK_SUBMIT_FEEDBACK);
        await expect(stuckSubmit).toContainText('Submit feedback');
        await expect(stuckSubmit).toContainText('2');

        await stuckSubmit.click();
        const form = page.locator(FORM);
        await form.locator('textarea[name="summary"]').fill('First pass.');
        await form.getByLabel('Branch').selectOption('worktree');
        await form.getByRole('button', { name: 'Submit feedback', exact: true }).click();

        await expect(stuckSubmit).toHaveCount(0);
        await expect(page.locator(STUCK_HEADER)).toBeVisible();
        expect(api.bodies('POST', SUBMIT)).toEqual([{ summary: 'First pass.', delivery: { workspace: 'worktree', pullRequest: null } }]);
    });

    test('In the root directory, the stuck row has "Submit feedback", and its dialog sends D5', async ({ page, api }) => {
        const notes = Object.fromEntries(Array.from({ length: 60 }, (_, index) => [`notes-${index}.md`, '# Note\n']));
        const review = new FakeReview(api, { files: { ...codeViewFiles(), ...notes } });
        review.seedDraft({ kind: 'new_request', anchor: null, body: 'Split this class.' });
        await page.goto(`/reviews/${review.id}`);
        await expect(page.locator('[data-testid="file-header"]')).toBeVisible();
        await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight));
        const stuckSubmit = page.locator(STUCK_SUBMIT_FEEDBACK);

        await stuckSubmit.click();
        await page.locator(FORM).getByRole('button', { name: 'Submit feedback', exact: true }).click();

        await expect(stuckSubmit).toHaveCount(0);
        await expect(page.locator(STUCK_HEADER)).toBeVisible();
        expect(api.bodies('POST', SUBMIT)).toEqual([{ summary: null, delivery: { workspace: null, pullRequest: null } }]);
    });

    test('A summary typed in the stuck dialog shows in the dialog of the review header', async ({ page, api }) => {
        const review = new FakeReview(api);
        review.seedDraft({ kind: 'new_request', anchor: null, body: 'Split this class.' });
        await page.goto(review.fileUrl(LARGE_FILE, '#L250'));
        await page.locator(STUCK_SUBMIT_FEEDBACK).click();
        await page.locator(`${FORM} textarea[name="summary"]`).fill('First pass.');

        // Not "Top": its click is outside the dialog, which closes the dialog and removes the summary.
        await page.evaluate(() => window.scrollTo(0, 0));
        await expect(page.locator(STUCK_HEADER)).toHaveCount(0);
        await page.locator(SUBMIT_FEEDBACK).click();

        await expect(page.locator(`${FORM} textarea[name="summary"]`)).toHaveValue('First pass.');
    });

    test('Without drafts, and in a closed review, the stuck row has no "Submit feedback"', async ({ page, api }) => {
        const review = new FakeReview(api);
        await page.goto(review.fileUrl(LARGE_FILE, '#L250'));
        await expect(page.locator(STUCK_HEADER)).toBeVisible();
        await expect(page.locator(STUCK_SUBMIT_FEEDBACK)).toHaveCount(0);

        review.close();
        // A close by another user leaves the drafts of this user.
        review.seedDraft({ kind: 'new_request', anchor: null, body: 'Split this class.' });
        await page.reload();

        await expect(page.locator(STUCK_HEADER)).toBeVisible();
        await expect(page.locator(STUCK_SUBMIT_FEEDBACK)).toHaveCount(0);
    });
});
