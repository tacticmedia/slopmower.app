import type { Locator, Page } from '@playwright/test';
import type { UpdateProjectInput } from '../../assets/api/types/inputs';
import type { IssueEntry } from '../../assets/api/types/issue';
import { issueDetail, newId, project } from './support/builders';
import { FakeIssues } from './support/fakeIssues';
import { FakeRepositories } from './support/fakeRepositories';
import { expect, test } from './support/test';

const ISSUE_KEY = 'BILL-12';

/** The text of the current version of a section, in its entry of the timeline. */
function section(page: Page, name: string): Locator {
    return page.locator(`[data-testid="issue-section"][data-section="${name}"]`);
}

test.describe('Issue projects', () => {
    test('The comments page of a project filters by label and opens the issue of each comment in the issue panel', async ({ page, api }) => {
        const issues = new FakeIssues(api);
        issues.add(issueDetail());
        const rows = page.getByTestId('comment-row');
        await page.goto('/projects/BILL');
        await page.getByRole('link', { name: 'Comments', exact: true }).click();
        await expect(page).toHaveURL('/projects/BILL/comments');
        await expect(rows).toHaveText([/Round invoice totals once per invoice.*BILL-12.*TaxRounding::perInvoice\(\) is in/, /Round invoice totals once per invoice.*Decision.*BILL-12.*InvoiceTotals::round\(\) stays/]);

        await page.getByRole('button', { name: 'Label: All' }).click();
        await page.getByRole('menuitemradio', { name: 'Decision' }).click();

        await expect(page).toHaveURL('/projects/BILL/comments?label=decision');
        await expect(rows).toHaveCount(1);
        expect(api.callsTo('GET', '/api/v1/projects/:projectKey/comments').at(-1)?.query.get('label')).toBe('decision');
        await rows.getByRole('link', { name: 'Round invoice totals once per invoice' }).click();
        await expect(page).toHaveURL(`/issues/${ISSUE_KEY}`);
        await expect(page.getByRole('dialog', { name: ISSUE_KEY }).getByTestId('issue-detail')).toBeVisible();
    });

    test('The comments page hides a coordination comment until "Show coordination" is checked', async ({ page, api }) => {
        const detail = issueDetail();
        const comment = detail.thread.find(({ kind, replacedBy }) => 'comment' === kind && null === replacedBy) as IssueEntry;
        new FakeIssues(api).add({ ...detail, thread: [...detail.thread, { ...comment, id: newId(), label: 'coordination', body: 'Merge after BILL-9.' }] });
        const rows = page.getByTestId('comment-row');
        await page.goto('/projects/BILL/comments');
        await expect(rows).toHaveCount(2);

        await page.getByRole('checkbox', { name: 'Show coordination' }).click();

        await expect(page.getByRole('checkbox', { name: 'Show coordination' })).toBeChecked();
        await expect(rows).toHaveCount(3);
        await expect(rows.filter({ hasText: 'Merge after BILL-9.' }).getByTestId('comment-label')).toHaveText('Coordination');
    });

    test('"New project" shows the error of a taken key at the Key field, and a new project opens its page', async ({ page, api }) => {
        new FakeIssues(api);
        await page.goto('/projects');
        await page.getByRole('button', { name: 'New project' }).click();
        const dialog = page.getByRole('dialog');
        const key = dialog.getByRole('textbox', { name: 'Key' });

        await key.fill('bill');
        await dialog.getByRole('textbox', { name: 'Name' }).fill('Documentation');
        await dialog.getByRole('button', { name: 'Create project' }).click();
        await expect(key).toHaveAccessibleDescription(/The project BILL exists already\./);

        await key.fill('doc');
        await dialog.getByRole('radio', { name: 'No approval' }).check();
        await dialog.getByRole('button', { name: 'Create project' }).click();

        await expect(page).toHaveURL('/projects/DOC');
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('Documentation');
        expect(api.bodies('POST', '/api/v1/projects')).toEqual([
            { key: 'BILL', name: 'Documentation', approvalMode: 'user' },
            { key: 'DOC', name: 'Documentation', approvalMode: 'self' },
        ]);
    });

    test('The project settings save the mode and the checked repositories, and a repository of another project is disabled', async ({ page, api }) => {
        const repositories = new FakeRepositories(api);
        const [, beta] = ['alpha', 'beta', 'gamma'].map((name) => repositories.addLocal(name));
        const issues = new FakeIssues(api, () => repositories.repositories);
        issues.projects = [project({ repositories: ['alpha'] }), project({ key: 'DOC', name: 'Documentation', repositories: ['gamma'] })];
        await page.goto('/projects/BILL');
        await page.getByRole('link', { name: 'Project settings' }).click();
        await expect(page).toHaveURL('/projects/BILL/settings');
        const gamma = page.getByRole('checkbox', { name: 'gamma' });
        await expect(page.getByRole('checkbox', { name: 'alpha' })).toBeChecked();
        await expect(gamma).toBeDisabled();
        await expect(gamma).toHaveAccessibleDescription('Belongs to the project Documentation.');

        await page.getByRole('radio', { name: 'User approval' }).check();
        await page.getByRole('checkbox', { name: 'alpha' }).uncheck();
        await page.getByRole('checkbox', { name: 'beta' }).check();
        await page.getByRole('button', { name: 'Save' }).click();

        await expect(page.getByTestId('settings-saved')).toBeVisible();
        expect(api.bodies('PATCH', '/api/v1/projects/:projectKey')).toEqual([{ name: 'Billing', approvalMode: 'user', yoloMode: false, repositoryIds: [beta?.id] }]);
        expect(issues.projects[0]).toEqual(project({ approvalMode: 'user', repositories: ['beta'] }));
    });

    test('The project settings show the guidelines and the two approvals by material below the mode "Per issue" only, with their help texts as the descriptions, and save them with the mode', async ({ page, api }) => {
        new FakeRepositories(api);
        const issues = new FakeIssues(api);
        issues.projects = [project({ repositories: [] })];
        const guidelines = '- A fix of a typo: `self`.';
        await page.goto('/projects/BILL/settings');
        const field = page.getByRole('textbox', { name: 'Guidelines for the agent' });
        const notMaterial = page.getByRole('combobox', { name: 'Approval of an issue that is not material' });
        const unsure = page.getByRole('combobox', { name: 'Approval of an issue when the agent is not sure' });
        await expect(field).toBeHidden();
        await expect(notMaterial).toBeHidden();
        await expect(unsure).toBeHidden();

        await page.getByRole('radio', { name: 'Per issue' }).check();
        await expect(field).toHaveAccessibleDescription('An agent reads them when it creates an issue, and says whether the issue is material. A material issue gets User approval.');
        await expect(notMaterial).toHaveAccessibleDescription('For a new issue that the agent states as not material by your guidelines.');
        await expect(unsure).toHaveAccessibleDescription('For a new issue when the agent cannot tell from your guidelines whether it is material.');
        await expect(notMaterial).toHaveValue('agent_review');
        await expect(unsure).toHaveValue('agent_review');
        await field.fill(guidelines);
        await notMaterial.selectOption({ label: 'No approval' });
        await page.getByRole('button', { name: 'Save' }).click();

        await expect(page.getByTestId('settings-saved')).toBeVisible();
        expect(api.bodies('PATCH', '/api/v1/projects/:projectKey')).toEqual([
            { name: 'Billing', approvalMode: 'by_issue', approvalGuidelines: guidelines, notMaterialApproval: 'self', unsureApproval: 'agent_review', yoloMode: false, repositoryIds: [] },
        ]);
        expect(issues.projects[0]).toEqual(project({ approvalMode: 'by_issue', approvalGuidelines: guidelines, notMaterialApproval: 'self', repositories: [] }));
    });

    test('The project settings turn YOLO mode on and off with P3', async ({ page, api }) => {
        new FakeRepositories(api);
        const issues = new FakeIssues(api);
        issues.projects = [project({ repositories: [] })];
        await page.goto('/projects/BILL/settings');
        const yoloMode = page.getByRole('checkbox', { name: 'YOLO mode' });
        await expect(yoloMode).not.toBeChecked();

        await yoloMode.check();
        await page.getByRole('button', { name: 'Save' }).click();
        await expect(page.getByTestId('settings-saved')).toBeVisible();
        await yoloMode.uncheck();
        await page.getByRole('button', { name: 'Save' }).click();

        // "Saved." shows again for a moment before the second write starts, so wait for its body.
        await expect.poll(() => api.bodies('PATCH', '/api/v1/projects/:projectKey').map((body) => (body as UpdateProjectInput).yoloMode)).toEqual([true, false]);
        expect(issues.projects[0]?.yoloMode).toBe(false);
    });

    test('An unknown project key shows the not-found error on the project settings and on the new issue form', async ({ page, api }) => {
        new FakeRepositories(api);
        new FakeIssues(api);

        for (const path of ['/projects/NOPE/settings', '/projects/NOPE/issues/new']) {
            await page.goto(path);
            await expect(page.locator('main [data-testid="route-error"]'), path).toContainText('The resource does not exist.');
        }
    });

    test('"New issue" is off without a category, describes each editor with its help text, and creates a draft with the title, the category, the priority, the problem, and the acceptance criteria', async ({ page, api }) => {
        const issues = new FakeIssues(api);
        issues.add(issueDetail());
        await page.goto('/projects/BILL');
        await page.getByRole('link', { name: 'New issue' }).click();
        await expect(page).toHaveURL('/projects/BILL/issues/new');
        const criteria = page.getByRole('textbox', { name: 'Acceptance criteria' });
        const optional = 'Optional. The issue starts as a draft, and its page sets the status. Backlog and To do need a problem.';
        await expect(page.getByRole('textbox', { name: 'Problem or task' })).toHaveAccessibleDescription(`What is wrong or wanted. ${optional}`);
        await expect(criteria).toHaveAccessibleDescription('How to tell that it is done: outcomes that you can see. Not how to get there.');

        await page.getByRole('textbox', { name: 'Title' }).fill('Show the rounding mode on the invoice PDF');
        await expect(page.getByRole('button', { name: 'Create issue' })).toBeDisabled();
        await page.getByRole('radio', { name: 'Bug report' }).check();
        await expect(page.getByRole('textbox', { name: 'Problem', exact: true })).toHaveAccessibleDescription(`What is wrong, and how to see it. Not the fix. ${optional}`);
        await page.getByRole('radio', { name: 'Change request' }).check();
        const task = page.getByRole('textbox', { name: 'Task', exact: true });
        await expect(task).toHaveAccessibleDescription(`What is wanted. Not how to build it. ${optional}`);
        await expect(task).toHaveAttribute('placeholder', 'What is wanted. Not how to build it.');
        await task.fill('The PDF does not say how the total rounds.');
        await criteria.fill('The footer of the PDF names the rounding mode.');
        await expect(page.getByRole('radio', { name: 'Normal' })).toBeChecked();
        await expect(page.getByTestId('new-issue').getByText('After the first 10 percent of the open issues.')).toBeVisible();
        await page.getByRole('radio', { name: 'Urgent' }).check();
        await page.getByRole('button', { name: 'Create issue' }).click();

        await expect(page).toHaveURL('/issues/BILL-13');
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('Show the rounding mode on the invoice PDF BILL-13');
        await expect(page.getByTestId('issue-status').first()).toHaveText('Draft');
        await expect(section(page, 'problem')).toContainText('The PDF does not say how the total rounds.');
        await expect(section(page, 'acceptanceCriteria')).toContainText('The footer of the PDF names the rounding mode.');
        expect(api.bodies('POST', '/api/v1/projects/:projectKey/issues')).toEqual([
            { title: 'Show the rounding mode on the invoice PDF', category: 'change', priority: 'urgent', problem: 'The PDF does not say how the total rounds.', acceptanceCriteria: 'The footer of the PDF names the rounding mode.' },
        ]);
    });
});
