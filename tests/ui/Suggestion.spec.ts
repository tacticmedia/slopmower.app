import type { Page } from '@playwright/test';
import { fixture } from './support/builders';
import { openFile, SAVED_THREAD } from './support/codeView';
import { FakeReview } from './support/fakeReview';
import { SMALL_FILE } from './support/files';
import { apiError } from './support/mockApi';
import { DETAIL, DETAIL_NEXT_STEP, DETAIL_THREAD, openRequest, REQUEST_ROWS, submitNoteDialog } from './support/requestScreens';
import { expect, test } from './support/test';

const TITLE = 'Round half cents up';

const BODY = 'Use `PHP_ROUND_HALF_UP`.';

const { note: NOTE } = fixture<{ note: string }>('inputs.dismiss-suggestion.json');

const { diff: SUGGESTED_DIFF } = fixture<{ diff: string }>('inputs.suggest-request.json');

const LABEL = '[data-testid="suggestion"]';

const FILE_HEADER_LABEL = `[data-testid="file-header"] ${LABEL}`;

const CODE_THREAD = `[data-testid="code-view"] ${SAVED_THREAD}`;

const ACCEPT = '/api/v1/requests/:requestId/accept-suggestion';

function suggestion(review: FakeReview): string {
    return review.agentSuggests({ kind: 'line', path: SMALL_FILE, range: { startLine: 11, endLine: 11 } }, TITLE, BODY).id;
}

function actions(page: Page, container: string) {
    return page.locator(`${container} [data-testid="suggestion-actions"]`);
}

const BULK = '[data-testid="suggestion-bulk-actions"]';

const DISMISS = '/api/v1/requests/:requestId/dismiss-suggestion';

/** General suggestions titled "Suggestion 1" to "Suggestion <count>". */
function suggestions(review: FakeReview, count: number): void {
    for (let number = 1; number <= count; number++) {
        review.agentSuggests(null, `Suggestion ${number}`, BODY);
    }
}

function selectAll(page: Page) {
    return page.getByRole('checkbox', { name: 'Select all suggestions', exact: true });
}

test.describe('Suggestion', () => {
    test('Suggestion shows in the request list, the file header, and the thread', async ({ page, api }) => {
        const review = new FakeReview(api);
        suggestion(review);
        await page.goto(`/reviews/${review.id}/requests`);

        await expect(page.locator(`${REQUEST_ROWS} ${LABEL}`)).toHaveText('Suggestion');

        await openFile(page, review, SMALL_FILE);
        await expect(page.locator(FILE_HEADER_LABEL)).toHaveText('Suggestion');
        await expect(page.locator(`${CODE_THREAD} header ${LABEL}`)).toHaveText('Suggestion');
        await expect(page.locator(`${CODE_THREAD} [data-testid="thread-comment"]`)).toContainText('suggested');
    });

    test('Accept in the code view sends Q21 with Ask for a plan first, and the labels are gone', async ({ page, api }) => {
        const review = new FakeReview(api);
        suggestion(review);
        await openFile(page, review, SMALL_FILE);
        const threadActions = actions(page, CODE_THREAD);
        await expect(threadActions.getByRole('checkbox', { name: 'Ask for a plan first', exact: true })).toBeChecked();

        await threadActions.getByRole('button', { name: 'Accept', exact: true }).click();

        await expect(page.locator(CODE_THREAD)).toContainText('accepted the suggestion');
        await expect(page.locator(FILE_HEADER_LABEL)).toHaveCount(0);
        await expect(page.locator(`${CODE_THREAD} ${LABEL}`)).toHaveCount(0);
        await expect(threadActions).toHaveCount(0);
        expect(api.bodies('POST', ACCEPT)).toEqual([{ requireApproval: true }]);
    });

    test('Accept without Ask for a plan first sends Q21 with false', async ({ page, api }) => {
        const review = new FakeReview(api);
        await openRequest(page, suggestion(review));
        const detailActions = actions(page, DETAIL);

        await detailActions.getByRole('checkbox', { name: 'Ask for a plan first', exact: true }).uncheck();
        await detailActions.getByRole('button', { name: 'Accept', exact: true }).click();

        await expect(page.locator(DETAIL_THREAD)).toContainText('accepted the suggestion');
        await expect(page.locator(DETAIL_NEXT_STEP)).toHaveText('Waiting for an agent to claim this.');
        await expect(detailActions).toHaveCount(0);
        expect(api.bodies('POST', ACCEPT)).toEqual([{ requireApproval: false }]);
    });

    test('Dismiss sends Q22 with the note', async ({ page, api }) => {
        const review = new FakeReview(api);
        await openRequest(page, suggestion(review));

        await actions(page, DETAIL).getByRole('button', { name: 'Dismiss', exact: true }).click();
        await submitNoteDialog(page, NOTE, 'Dismiss');

        await expect(page.locator(DETAIL_THREAD)).toContainText('dismissed the suggestion');
        await expect(page.locator(DETAIL_THREAD)).toContainText(NOTE);
        await expect(page.locator(DETAIL_NEXT_STEP)).toHaveText("Closed as won't do.");
        expect(api.bodies('POST', '/api/v1/requests/:requestId/dismiss-suggestion')).toEqual([{ note: NOTE }]);
    });

    test('A typed dismiss note shows in a notice after the suggestion is decided elsewhere, and "Discard" removes it', async ({ page, api }) => {
        const review = new FakeReview(api);
        const id = suggestion(review);
        await openRequest(page, id);
        await actions(page, DETAIL).getByRole('button', { name: 'Dismiss', exact: true }).click();
        await page.getByRole('dialog').locator('textarea').fill('Out of scope.\nThe rounding is intended.');
        review.command(id, 'accept-suggestion', { requireApproval: true });
        await page.reload();
        const notice = page.locator(DETAIL_THREAD).getByRole('region', { name: 'The suggestion was decided before you sent this note for "Dismiss".' });

        await expect(notice.locator('p')).toHaveText(/^Out of scope\.\nThe rounding is intended\.$/, { useInnerText: true });
        await expect(actions(page, DETAIL)).toHaveCount(0);
        await notice.getByRole('button', { name: 'Discard' }).click();
        await expect(notice).toHaveCount(0);
        await page.reload();
        await expect(page.locator(DETAIL_THREAD)).toContainText('accepted the suggestion');
        await expect(notice).toHaveCount(0);
        expect(await page.evaluate(() => Object.keys(sessionStorage).filter((key) => key.startsWith('slopmower.draft:')))).toEqual([]);
    });

    test('Only the pending suggestions of an open review have a checkbox in the request list', async ({ page, api }) => {
        const review = new FakeReview(api);
        review.seedGeneral('Add a CSV export of the invoice totals.');
        suggestions(review, 1);
        await page.goto(`/reviews/${review.id}/requests`);
        const rows = page.locator(REQUEST_ROWS);
        await expect(rows).toHaveCount(2);

        await expect(rows.getByRole('checkbox')).toHaveCount(1);
        await expect(rows.getByRole('checkbox', { name: 'Select Suggestion 1', exact: true })).toBeVisible();

        review.close();
        await page.reload();
        await expect(rows).toHaveCount(2);
        await expect(page.getByRole('checkbox')).toHaveCount(0);
    });

    test('Accept on the selected suggestions sends Q21 for each, with and without Ask for a plan first', async ({ page, api }) => {
        const review = new FakeReview(api);
        suggestions(review, 3);
        await page.goto(`/reviews/${review.id}/requests`);
        const rows = page.locator(REQUEST_ROWS);
        const bulk = page.locator(BULK);

        await rows.getByRole('checkbox', { name: 'Select Suggestion 1', exact: true }).check();
        await rows.getByRole('checkbox', { name: 'Select Suggestion 2', exact: true }).check();
        await expect(bulk).toContainText('2 selected');
        await expect(bulk.getByRole('checkbox', { name: 'Ask for a plan first', exact: true })).toBeChecked();
        await bulk.getByRole('button', { name: 'Accept', exact: true }).click();

        await expect(bulk).toHaveCount(0);
        await expect(rows.getByRole('checkbox')).toHaveCount(1);
        expect(api.bodies('POST', ACCEPT)).toEqual([{ requireApproval: true }, { requireApproval: true }]);

        await rows.getByRole('checkbox', { name: 'Select Suggestion 3', exact: true }).check();
        await bulk.getByRole('checkbox', { name: 'Ask for a plan first', exact: true }).uncheck();
        await bulk.getByRole('button', { name: 'Accept', exact: true }).click();

        await expect(rows.getByRole('checkbox')).toHaveCount(0);
        expect(api.bodies('POST', ACCEPT).at(-1)).toEqual({ requireApproval: false });
    });

    test('The header checkbox selects every pending suggestion, and Dismiss sends Q22 with the one note for each', async ({ page, api }) => {
        const review = new FakeReview(api);
        suggestions(review, 3);
        await page.goto(`/reviews/${review.id}/requests`);
        const rows = page.locator(REQUEST_ROWS);
        const bulk = page.locator(BULK);

        await selectAll(page).check();
        await expect(bulk).toContainText('3 selected');
        await rows.getByRole('checkbox', { name: 'Select Suggestion 3', exact: true }).uncheck();
        await expect(bulk).toContainText('2 selected');
        await bulk.getByRole('button', { name: 'Dismiss', exact: true }).click();
        await submitNoteDialog(page, NOTE, 'Dismiss');

        await expect(rows.getByRole('checkbox')).toHaveCount(1);
        expect(api.bodies('POST', DISMISS)).toEqual([{ note: NOTE }, { note: NOTE }]);

        await selectAll(page).check();
        await bulk.getByRole('button', { name: 'Dismiss', exact: true }).click();
        await page.getByRole('dialog').getByRole('button', { name: 'Dismiss', exact: true }).click();

        await expect(rows.getByRole('checkbox')).toHaveCount(0);
        expect(api.bodies('POST', DISMISS).at(-1)).toEqual({ note: null });
    });

    test('A refused accept stops the run, says how many changed, and keeps the rest selected', async ({ page, api }) => {
        const review = new FakeReview(api);
        suggestions(review, 3);
        let accepts = 0;
        api.on('POST', ACCEPT, () => {
            accepts += 1;

            return 2 === accepts ? apiError(409, 'review_closed', 'The review is closed.', { reviewId: review.id, closedAt: '2026-11-28T00:00:00Z' }) : undefined;
        });
        await page.goto(`/reviews/${review.id}/requests`);
        const bulk = page.locator(BULK);

        await selectAll(page).check();
        await bulk.getByRole('button', { name: 'Accept', exact: true }).click();

        await expect(bulk.getByTestId('action-error')).toHaveText('Accepted 1 of 3. The review is closed.');
        await expect(bulk).toContainText('2 selected');
        await expect(page.locator(REQUEST_ROWS).getByRole('checkbox', { checked: true })).toHaveCount(2);
        expect(api.bodies('POST', ACCEPT)).toHaveLength(2);
    });

    test('A refused run keeps its error when no suggestion is left selected', async ({ page, api }) => {
        const review = new FakeReview(api);
        suggestions(review, 1);
        await page.goto(`/reviews/${review.id}/requests`);
        const bulk = page.locator(BULK);
        await selectAll(page).check();
        review.command(review.requests[0]?.id ?? '', 'accept-suggestion', { requireApproval: true });

        await bulk.getByRole('button', { name: 'Accept', exact: true }).click();

        await expect(page.locator(REQUEST_ROWS).getByRole('checkbox')).toHaveCount(0);
        await expect(bulk.getByTestId('action-error')).toHaveText(/^Accepted 0 of 1\. /);
    });

    test('A suggested diff shows on the request detail with Download .diff, and the code view links to it', async ({ page, api }) => {
        const review = new FakeReview(api);
        const withDiff = review.agentSuggests({ kind: 'line', path: SMALL_FILE, range: { startLine: 11, endLine: 11 } }, TITLE, BODY, SUGGESTED_DIFF).id;
        const withoutDiff = review.agentSuggests({ kind: 'line', path: SMALL_FILE, range: { startLine: 3, endLine: 3 } }, 'Drop strict types', BODY).id;
        const suggestedDiff = page.locator(DETAIL_THREAD).getByRole('region', { name: 'Suggested diff', exact: true });

        await openRequest(page, withDiff);
        await expect(suggestedDiff.locator('[data-testid="proposal-diff-file"]')).toHaveAttribute('data-path', 'src/Billing/InvoiceTotals.php');
        const downloading = page.waitForEvent('download');
        await suggestedDiff.getByRole('button', { name: 'Download .diff', exact: true }).click();
        expect((await downloading).suggestedFilename()).toBe(`${withDiff}-suggested.diff`);

        await openRequest(page, withoutDiff);
        await expect(page.locator(DETAIL_THREAD)).toContainText('suggested');
        await expect(suggestedDiff).toHaveCount(0);

        await openFile(page, review, SMALL_FILE);
        const links = page.locator(`[data-testid="code-view"] ${SAVED_THREAD}`).getByRole('link', { name: 'Open the suggested diff', exact: true });
        await expect(links).toHaveCount(1);
        await expect(links).toHaveAttribute('href', `/requests/${withDiff}`);
    });

    test('Edit and accept sends Q21 with the edited text, and the thread shows it as accepted with changes', async ({ page, api }) => {
        const review = new FakeReview(api);
        const id = suggestion(review);
        await openRequest(page, id);
        const edited = 'Use `PHP_ROUND_HALF_UP`, also in `TaxRounding`.';

        await actions(page, DETAIL).getByRole('button', { name: 'Edit and accept', exact: true }).click();
        const dialog = page.getByRole('dialog');
        await expect(dialog.getByRole('textbox', { name: 'Description' })).toHaveValue(BODY);
        await dialog.getByRole('textbox', { name: 'Description' }).fill(edited);
        await dialog.getByRole('checkbox', { name: 'Ask for a plan first', exact: true }).uncheck();
        await dialog.getByRole('button', { name: 'Accept', exact: true }).click();

        await expect(page.locator(DETAIL_THREAD)).toContainText('accepted the suggestion with changes');
        await expect(page.locator(DETAIL_THREAD).getByTestId('thread-comment').last()).toContainText('also in TaxRounding');
        expect(api.bodies('POST', ACCEPT)).toEqual([{ requireApproval: false, body: edited }]);
    });

    test('Edit and accept without a change sends Q21 without a body', async ({ page, api }) => {
        const review = new FakeReview(api);
        suggestion(review);
        await openFile(page, review, SMALL_FILE);

        await actions(page, CODE_THREAD).getByRole('button', { name: 'Edit and accept', exact: true }).click();
        await page.getByRole('dialog').getByRole('button', { name: 'Accept', exact: true }).click();

        await expect(page.locator(CODE_THREAD)).toContainText('accepted the suggestion');
        await expect(page.locator(CODE_THREAD)).not.toContainText('with changes');
        expect(api.bodies('POST', ACCEPT)).toEqual([{ requireApproval: true }]);
    });

    test('A typed text of Edit and accept shows in a notice after the suggestion is decided elsewhere, and "Discard" removes it', async ({ page, api }) => {
        const review = new FakeReview(api);
        const id = suggestion(review);
        await openRequest(page, id);
        await actions(page, DETAIL).getByRole('button', { name: 'Edit and accept', exact: true }).click();
        await page.getByRole('dialog').getByRole('textbox', { name: 'Description' }).fill('Round half up.\nAlso in TaxRounding.');
        review.command(id, 'dismiss-suggestion', { note: null });
        await page.reload();
        const notice = page.locator(DETAIL_THREAD).getByRole('region', { name: 'The suggestion was decided before you sent this text for "Edit and accept".' });

        await expect(notice.locator('p')).toHaveText(/^Round half up\.\nAlso in TaxRounding\.$/, { useInnerText: true });
        await notice.getByRole('button', { name: 'Discard' }).click();
        await expect(notice).toHaveCount(0);
        expect(await page.evaluate(() => Object.keys(sessionStorage).filter((key) => key.startsWith('slopmower.draft:')))).toEqual([]);
    });

    test('The Suggestions filter sends suggestion=pending', async ({ page, api }) => {
        const review = new FakeReview(api);
        review.seedGeneral('Add a CSV export of the invoice totals.');
        suggestion(review);
        await page.goto(`/reviews/${review.id}/requests`);
        const rows = page.locator(REQUEST_ROWS);
        await expect(rows).toHaveCount(2);

        await page.locator('[data-testid="request-filters"]').getByRole('button', { name: 'Filters', exact: true }).click();
        await page.getByRole('menuitemcheckbox', { name: 'Suggestions', exact: true }).click();

        await expect(rows).toHaveCount(1);
        await expect(rows).toContainText(TITLE);
        expect(api.callsTo('GET', '/api/v1/reviews/:reviewId/requests').at(-1)?.query.get('suggestion')).toBe('pending');
    });
});
