import { issueDetail } from './support/builders';
import { FakeIssues } from './support/fakeIssues';
import { expect, test } from './support/test';

test.describe('Issue ranking without hover', () => {
    test.use({ hasTouch: true });

    test('On a device without hover, every handle shows without a pointer', async ({ page, api }) => {
        const issues = new FakeIssues(api);
        issues.add(issueDetail());
        issues.add(issueDetail({ key: 'BILL-14', title: 'Show the rounding mode on the invoice PDF', category: 'change', claim: null }));

        await page.goto('/projects/BILL');

        await expect(page.getByRole('button', { name: 'Move BILL-12' })).toHaveCSS('opacity', '1');
        await expect(page.getByRole('button', { name: 'Move BILL-14' })).toHaveCSS('opacity', '1');
    });
});
