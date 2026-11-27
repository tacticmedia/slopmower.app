import type { Page } from '@playwright/test';
import type { ProposeSolutionInput } from '../../assets/api/types/inputs';
import { commitLink, fixture, sha1 } from '../ui/support/builders';
import { FakeReview } from '../ui/support/fakeReview';
import { SMALL_FILE, SYMBOL_FILE } from '../ui/support/files';
import { REQUEST_ROWS } from '../ui/support/requestScreens';
import { expect, test } from './support/test';

const { plan: PLAN, diff: DIFF } = fixture<Required<ProposeSolutionInput>>('inputs.propose-solution.json');

const SUGGESTION_BODY = 'Use `PHP_ROUND_HALF_UP`. `PHP_ROUND_HALF_EVEN` rounds a tax of 12.5 cents to 12 cents, and invoices round a half cent up.';

/** A review with a request in every status, a suggestion, an outdated request, and a plan to approve. */
function reviewWithEveryStatus(review: FakeReview): void {
    review.seedLines(SMALL_FILE, 3, 3, 'Is strict_types needed here?');
    const outdated = review.seedLines(SMALL_FILE, 9, 12, 'Move the rounding of `total()` into its own method.', 'Extract the tax calculation');
    review.markOutdated(outdated.id, sha1('Use percent'));
    const planned = review.seedGeneral('Add a CSV export of the invoice totals.', true, 'CSV export of the invoice totals');
    review.agentClaims(planned.id);
    review.agentProposes(planned.id, PLAN, DIFF);
    const asked = review.seedLines(SYMBOL_FILE, 19, 22, 'Add a test for an amount of zero.');
    review.agentClaims(asked.id);
    review.agentAsks(asked.id, 'Should the test cover a negative amount too?');
    const ready = review.seedLines(SYMBOL_FILE, 9, 9, 'Rename `SCALE`, so that its name says it counts basis points.', 'Name the scale after its unit');
    review.agentClaims(ready.id);
    review.agentLinks(ready.id, commitLink(sha1('Rename SCALE'), 'Rename SCALE to BASIS_POINTS'));
    review.agentMarksReady(ready.id, 'Renamed the constant and its uses.');
    const verified = review.seedGeneral('Wrap long lines in the code view.');
    review.agentClaims(verified.id);
    review.agentMarksReady(verified.id, 'Wrapped.');
    review.command(verified.id, 'verify', {});
    const reopened = review.seedGeneral('Add a changelog entry.');
    review.agentClaims(reopened.id);
    review.agentMarksReady(reopened.id, 'Added.');
    review.command(reopened.id, 'reopen', { note: 'The entry names the wrong version.' });
    const declined = review.seedLines(SMALL_FILE, 1, 1, 'Drop the opening tag.');
    review.command(declined.id, 'wont-do', { reason: 'Every PHP file needs the opening tag.' });
    review.agentSuggests({ kind: 'line', path: SMALL_FILE, range: { startLine: 11, endLine: 11 } }, 'Round half cents up', SUGGESTION_BODY);
}

function menu(page: Page, button: string) {
    return page.locator('[data-testid="request-filters"]').getByRole('button', { name: button, exact: true });
}

test.describe('ReviewRequests', () => {
    test('The review header keeps the agent prompts one click away', async ({ page, api, captureScreen }) => {
        const review = new FakeReview(api);
        reviewWithEveryStatus(review);

        await page.goto(`/reviews/${review.id}/requests`);
        await captureScreen('Review header', page.locator('header').getByRole('button', { name: 'Review actions', exact: true }));

        await page.locator('header').getByRole('button', { name: 'Agent prompts', exact: true }).click();
        await captureScreen('Agent prompts', page.getByRole('dialog', { name: 'Agent prompts' }).locator('[data-testid="suggestion-prompt"]'));
    });

    test('The requests tab lists, filters, and shows the pending drafts', async ({ page, api, captureScreen }) => {
        const review = new FakeReview(api);
        reviewWithEveryStatus(review);

        await page.goto(`/reviews/${review.id}/requests`);
        await expect(page.locator(REQUEST_ROWS)).toHaveCount(review.requests.filter(({ closed }) => !closed).length);
        await captureScreen('Open requests', page.locator(REQUEST_ROWS).last());

        await page.getByRole('link', { name: /^Closed/ }).click();
        await expect(page).toHaveURL(/awaiting=none/);
        await expect(page.locator(REQUEST_ROWS)).toHaveCount(review.requests.filter(({ closed }) => closed).length);
        await captureScreen('Closed requests', page.locator(REQUEST_ROWS).last());

        await page.getByRole('link', { name: /^Open/ }).click();
        await page.getByRole('button', { name: 'Waiting for you', exact: true }).click();
        await expect(page).toHaveURL(/awaiting=user/);
        await expect(page.locator(REQUEST_ROWS)).toHaveCount(review.requests.filter(({ awaiting }) => 'user' === awaiting).length);
        await captureScreen('Requests waiting for you', page.locator(REQUEST_ROWS).last());

        await menu(page, 'Status').click();
        await captureScreen('Status menu', page.getByRole('menuitemradio', { name: "Won't do", exact: true }));
        await page.keyboard.press('Escape');
        await menu(page, 'Filters').click();
        await captureScreen('Filters menu', page.getByRole('menuitemcheckbox', { name: 'Suggestions', exact: true }));
        await page.keyboard.press('Escape');
        await menu(page, 'Sort').click();
        await captureScreen('Sort menu', page.getByRole('menuitemradio', { name: 'Path', exact: true }));
        await page.getByRole('menuitemradio', { name: 'Path', exact: true }).click();
        await expect(page).toHaveURL(/sort=path/);

        await page.getByRole('search').getByRole('textbox', { name: 'Path prefix' }).fill('docs/');
        await page.getByRole('search').getByRole('button', { name: 'Filter' }).click();
        await captureScreen('No request matches the filters', page.locator('[data-testid="request-list-empty"]'));

        const [first] = review.requests;
        review.seedDraft({ kind: 'new_request', anchor: { kind: 'range', path: SYMBOL_FILE, range: { startLine: 11, endLine: 17 } }, body: 'Document the rounding mode.', group: 'Rounding' });
        review.seedDraft({ kind: 'reply', requestId: first?.id ?? '', body: 'Yes, keep it.' });
        review.seedDraft({ kind: 'new_request', anchor: null, title: 'Dark mode screenshot', body: 'Add a dark mode screenshot to the README.' });
        await page.goto(`/reviews/${review.id}/requests`);
        await captureScreen('Pending drafts', page.locator('[data-testid="pending-drafts"] [data-testid="draft"]').last());

        await page.getByRole('button', { name: 'New request', exact: true }).click();
        const newRequest = page.locator('form[aria-label="New request"]');
        await newRequest.getByRole('textbox', { name: 'Title', exact: true }).fill('Keyboard shortcut help');
        await newRequest.getByRole('textbox', { name: 'Description', exact: true }).fill('List the keyboard shortcuts in a dialog that `?` opens.');
        await captureScreen('New request with a title', newRequest);
    });

    test('The requests tab decides several suggestions at once', async ({ page, api, captureScreen }) => {
        const review = new FakeReview(api);
        reviewWithEveryStatus(review);
        review.agentSuggests(null, 'Name the rounding mode in the README', 'Say in the README that invoices round a half cent up.');

        await page.goto(`/reviews/${review.id}/requests`);
        await page.getByRole('checkbox', { name: 'Select all suggestions', exact: true }).check();
        const bulk = page.locator('[data-testid="suggestion-bulk-actions"]');
        await expect(bulk).toContainText('2 selected');
        await captureScreen('Selected suggestions', bulk);
    });
});
