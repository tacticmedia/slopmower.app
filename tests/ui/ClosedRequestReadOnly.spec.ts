import type { ProposeSolutionInput } from '../../assets/api/types/inputs';
import { fixture } from './support/builders';
import { FakeReview } from './support/fakeReview';
import { SMALL_FILE } from './support/files';
import { DETAIL, DETAIL_NEXT_STEP, DETAIL_STATUS, DETAIL_THREAD, openRequest, PLAN_STATE, REQUEST_ROWS } from './support/requestScreens';
import { expect, test } from './support/test';

const { plan: PLAN } = fixture<Required<ProposeSolutionInput>>('inputs.propose-solution.json');

test.describe('ClosedRequestReadOnly', () => {
    test('A request of a closed review shows no action buttons and no reply box', async ({ page, api }) => {
        const review = new FakeReview(api);
        const request = review.seedLines(SMALL_FILE, 9, 12, 'Extract the tax calculation.');
        review.close();

        await openRequest(page, request.id);

        await expect(page.locator('[data-testid="review-closed"]')).toBeVisible();
        await expect(page.locator(DETAIL_STATUS)).toHaveText('Open');
        await expect(page.locator('[data-testid="request-actions"]')).toHaveCount(0);
        // The tab navigation always renders its hidden "More" button.
        await expect(page.locator(`${DETAIL} button:not(nav button)`)).toHaveCount(0);
        await expect(page.locator(`${DETAIL} textarea`)).toHaveCount(0);
    });

    test('A closed review asks nobody to act, also where the agent asked or proposed a plan', async ({ page, api }) => {
        const review = new FakeReview(api);
        const asked = review.seedGeneral('Add a PDF export.', false, 'Agent asks');
        review.agentClaims(asked.id);
        review.agentAsks(asked.id, 'Which paper size?');
        const proposed = review.seedGeneral('Add an XLSX export.', true, 'Plan pending');
        review.agentClaims(proposed.id);
        review.agentProposes(proposed.id, PLAN);
        review.close();

        await page.goto(`/reviews/${review.id}/requests`);
        await expect(page.locator(REQUEST_ROWS)).toHaveCount(2);
        await expect(page.locator(`${REQUEST_ROWS} [data-testid="waiting-for-you"]`)).toHaveCount(0);
        await expect(page.locator(`${REQUEST_ROWS} [data-testid="plan-to-approve"]`)).toHaveCount(0);
        await expect(page.locator('[data-testid="request-filters"]').getByRole('button', { name: 'Waiting for you', exact: true })).toHaveCount(0);

        await openRequest(page, proposed.id);
        await expect(page.locator(DETAIL_NEXT_STEP)).toHaveCount(0);
        await expect(page.locator(PLAN_STATE)).toHaveText('Not approved');
        await expect(page.locator(`${DETAIL_THREAD} [data-testid="proposal-state"]`)).toHaveText('Not approved');

        await openRequest(page, asked.id);
        await expect(page.locator(DETAIL_NEXT_STEP)).toHaveCount(0);
    });
});
