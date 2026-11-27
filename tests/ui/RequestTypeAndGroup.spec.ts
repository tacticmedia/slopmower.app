import type { Page } from '@playwright/test';
import type { GroupInput, TypeInput } from '../../assets/api/types/inputs';
import { fixture } from './support/builders';
import { FakeReview } from './support/fakeReview';
import { DETAIL_SIDEBAR, DETAIL_THREAD, openRequest, PLAN_STATE } from './support/requestScreens';
import { expect, test } from './support/test';

const { body: BODY } = fixture<{ body: string }>('inputs.open-general-request.json');
const { type: NEW_TYPE } = fixture<TypeInput>('inputs.type.json');
const { group: NEW_GROUP } = fixture<GroupInput>('inputs.group.json');

const Q24 = '/api/v1/requests/:requestId/type';
const Q25 = '/api/v1/requests/:requestId/group';

function sidebarButton(page: Page, name: string) {
    return page.locator(DETAIL_SIDEBAR).getByRole('button', { name, exact: true });
}

test.describe('RequestTypeAndGroup', () => {
    test('The Type menu sends Q24, and a question no longer asks for a plan', async ({ page, api }) => {
        const review = new FakeReview(api);
        await openRequest(page, review.seedGeneral(BODY, true).id);

        await sidebarButton(page, 'Type: Change').click();
        await page.getByRole('menuitemradio', { name: /^Question/ }).click();

        await expect(sidebarButton(page, 'Type: Question')).toBeVisible();
        await expect(page.locator(DETAIL_THREAD)).toContainText('changed the type to Question');
        await expect(page.locator(PLAN_STATE)).toHaveText('Not required');
        expect(api.bodies('POST', Q24)).toEqual([{ type: NEW_TYPE }]);
    });

    test('Edit of the group sends Q25, and the sidebar and the thread show the new group', async ({ page, api }) => {
        const review = new FakeReview(api);
        await openRequest(page, review.seedGeneral(BODY).id);
        await expect(page.locator(DETAIL_SIDEBAR)).toContainText('None');

        await sidebarButton(page, 'Edit group').click();
        await page.locator(DETAIL_SIDEBAR).getByRole('textbox', { name: 'Group' }).fill(` ${NEW_GROUP} `);
        await sidebarButton(page, 'Save').click();

        await expect(page.locator(DETAIL_SIDEBAR).getByRole('link', { name: NEW_GROUP ?? '' })).toBeVisible();
        await expect(page.locator(DETAIL_THREAD)).toContainText(`moved this to the group ${NEW_GROUP}`);
        expect(api.bodies('POST', Q25)).toEqual([{ group: NEW_GROUP }]);
    });

    test('A request in progress shows the type and the group without a menu or Edit', async ({ page, api }) => {
        const review = new FakeReview(api);
        const { id } = review.seedGeneral(BODY, false, null, 'rule', NEW_GROUP);
        review.agentClaims(id);
        await openRequest(page, id);

        await expect(page.locator(DETAIL_SIDEBAR)).toContainText('Rule');
        await expect(page.locator(DETAIL_SIDEBAR).getByRole('link', { name: NEW_GROUP ?? '' })).toBeVisible();
        await expect(page.locator(`${DETAIL_SIDEBAR} [data-testid="request-type-menu"]`)).toHaveCount(0);
        await expect(sidebarButton(page, 'Edit group')).toHaveCount(0);
    });
});
