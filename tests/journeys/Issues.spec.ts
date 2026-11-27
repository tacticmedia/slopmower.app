import type { CommentLabel, Question } from '../../assets/api/types/common';
import type { Issue, IssueDetail, IssueEntry } from '../../assets/api/types/issue';
import { issueCommits, issueDetail, project } from '../ui/support/builders';
import { FakeIssues } from '../ui/support/fakeIssues';
import { FakeRepositories } from '../ui/support/fakeRepositories';
import { expect, test } from './support/test';

/** A comment of the agent of `issue.detail.json`. I5 sorts by `id`, so the IDs rise with the times. */
function comment(id: string, label: CommentLabel, body: string, createdAt: string, questions: Question[] = []): IssueEntry {
    return { ...(issueDetail().thread.at(-1) as IssueEntry), id, label, body, createdAt, questions };
}

const NOTES = '- `InvoiceTotals::total()` rounds each line. Source: `src/Billing/InvoiceTotals.php:42`.\n- Steps: add `TaxRounding::perInvoice()`, call it in `total()`.\n- Test: three lines of 0.335 in `TaxRoundingTest`.\n- Not checked: credit notes.';

/** A version of the notes of the agent of `issue.detail.json`. */
function notes(id: string, body: string, createdAt: string): IssueEntry {
    return { ...(issueDetail().thread[0] as IssueEntry), id, section: 'notes', body, createdAt };
}

/** A change without the claim of `BILL-12`, unless `overrides` says otherwise. */
function issue(overrides: Partial<Issue>, ...thread: IssueEntry[]): IssueDetail {
    return { ...issueDetail({ category: 'change', claim: null, ...overrides }), thread };
}

test.describe('Issues', () => {
    test('The projects, the issues of a project, an issue with its timeline, its questions with their answers and a dismissal, the comments of a project, its dependency graph, and its board', async ({ page, api, live, captureScreen }) => {
        const issues = new FakeIssues(api);
        issues.projects = [project(), project({ key: 'DOC', name: 'Documentation', approvalMode: 'user', repositories: [] })];
        issues.add(
            issue(
                { category: 'bug', claim: issueDetail().issue.claim, notes: NOTES },
                ...issueDetail().thread,
                comment('01K7F3G0G9H0J1K2M3N4P5Q6R7', 'finding', '`InvoiceTotalsTest` has no case with more than one line. Source: `tests/Billing/InvoiceTotalsTest.php`.', '2026-10-02T09:22:10Z'),
                notes('01K7F3G5G9H0J1K2M3N4P5Q6R7', NOTES, '2026-10-02T09:23:00Z'),
                comment('01K7F3H0G9H0J1K2M3N4P5Q6R7', 'deviation', 'The test is in `TaxRoundingTest`, not in `InvoiceTotalsTest`, because the rule is in `TaxRounding`.', '2026-10-02T09:24:31Z'),
                comment('01K7F3J0G9H0J1K2M3N4P5Q6R7', 'scope_creep', 'Credit notes round each line too. Left out: BILL-14.', '2026-10-02T09:25:02Z'),
                comment('01K7F3K0G9H0J1K2M3N4P5Q6R7', 'review', 'The result matches the plan. One finding: the README still names `round()`.', '2026-10-02T09:31:45Z'),
            ),
        );
        issues.add(
            issue(
                { key: 'BILL-14', title: 'Round the totals of credit notes', status: 'todo', waitingFor: 'requester', updatedAt: '2026-10-02T09:16:40Z' },
                comment('01K7F3F0G9H0J1K2M3N4P5Q6R7', 'question', 'Two choices before the plan.', '2026-10-02T09:16:40Z', [
                    { question: 'Does a credit note round with the rule of today?', detail: 'Its invoice rounded each line. `TaxRounding::perInvoice()` rounds once.', answer: null },
                    { question: 'Which invoices get a corrected credit note?', detail: null, answer: null },
                ]),
            ),
        );
        issues.add(issue({ key: 'BILL-13', title: 'Show the rounding mode on the invoice PDF', status: 'draft', waitingFor: 'requester', updatedAt: '2026-10-02T09:04:18Z', lastActivityAt: null }));
        issues.add(
            issue(
                { key: 'BILL-9', title: 'Round shipping totals per line', status: 'done', waitingFor: null, updatedAt: '2026-10-02T09:03:30Z' },
                comment('01K7F3A2B3C4D5E6F7G8H9J0K1', 'finding', '`tests/Billing` needs the `billing_test` database, and `README.md` does not name it.', '2026-10-02T09:02:10Z'),
            ),
        );
        issues.add(issue({ key: 'BILL-15', title: 'Name the rounding mode in the README', status: 'in_review', waitingFor: 'requester', updatedAt: '2026-10-02T09:18:22Z' }));
        issues.commits.set('BILL-12', issueCommits());
        issues.block('BILL-13', 'BILL-12');
        issues.block('BILL-14', 'BILL-12');

        await page.goto('/projects');
        await captureScreen('Projects', page.getByTestId('projects').locator('table'));

        await page.getByRole('link', { name: 'BILL', exact: true }).click();
        await page.getByTestId('issue-row').first().hover();
        await captureScreen('Issues of a project', page.getByTestId('issue-list'));
        await page.getByRole('button', { name: 'Move BILL-13' }).click();
        await captureScreen('Issues move menu', page.getByRole('menuitem', { name: 'Move to bottom' }));
        await page.keyboard.press('Escape');

        await page.getByRole('link', { name: 'Round invoice totals once per invoice' }).click();
        await captureScreen('Issue', page.getByTestId('issue-thread'));
        await captureScreen('Issue sidebar', page.getByTestId('issue-sidebar'));
        await page.getByTestId('notes-entry').locator('summary').click();
        await captureScreen('Issue notes', page.getByTestId('notes-entry'));

        await page.locator('[data-testid="issue-entry"][data-replaced="true"] summary').first().click({ position: { x: 8, y: 8 } });
        await captureScreen('Issue replaced version', page.getByText('Round the total in'));
        await page.getByRole('button', { name: 'Hand over to jan' }).click();
        await page.locator('[data-testid="issue-section"][data-section="plan"]').getByRole('button', { name: 'Request changes' }).click();
        await captureScreen('Issue request changes', page.getByRole('textbox', { name: 'Changes to the plan' }));
        await page.getByRole('textbox', { name: 'Changes to the plan' }).fill('Round the shipping totals in BILL-9, not here.');
        await page.locator('[data-testid="issue-section"][data-section="plan"]').getByRole('button', { name: 'Request changes' }).click();
        await captureScreen('Issue changes requested', page.getByTestId('plan-changes-requested'));

        await page.goto('/issues/BILL-14');
        const questions = page.getByTestId('open-questions');
        await captureScreen('Issue open questions', questions);
        await questions.getByRole('button', { name: 'Yes', exact: true }).first().click();
        await questions.getByRole('textbox', { name: 'Other answer' }).last().fill('Those of this year.');
        await questions.getByRole('button', { name: 'Send answers', exact: true }).click();
        await captureScreen('Issue answered questions', page.getByTestId('answer').last());

        await page.goto('/projects/BILL/comments');
        await captureScreen('Comments of a project', page.getByTestId('comment-list'));

        await page.goto('/projects/BILL/graph');
        await captureScreen('Dependency graph of a project', page.getByTestId('issue-graph'));

        await page.goto('/projects/BILL/board');
        await captureScreen('Board of a project', page.getByTestId('issue-board'));
        await page.getByTestId('issue-board').getByRole('link', { name: /^BILL-12 / }).click();
        await captureScreen('Issue panel over the board', page.getByRole('dialog', { name: 'BILL-12' }).getByTestId('issue-detail'));
        await page.keyboard.press('Escape');

        const question = { question: 'Name the mode in the README of the package too?', detail: null, answer: null };
        const asked = issues.agentAsks('BILL-15', 'One choice before the review.', [question]);
        await page.goto('/issues/BILL-15');
        await page.getByRole('button', { name: 'Yes', exact: true }).click();
        issues.agentAsks('BILL-15', 'One choice before the review, with the package named.', [{ ...question, question: 'Name the mode in the README of `billing-core` too?' }], asked.id);
        await page.reload();
        await captureScreen('Issue replaced questions', page.getByRole('region', { name: 'The agent replaced these questions.' }));
        await page.getByTestId('open-questions').getByRole('button', { name: 'Dismiss', exact: true }).click();
        await captureScreen('Issue dismissed questions', page.getByTestId('issue-thread'));

        await page.goto('/issues/BILL-12');
        await expect(page.locator('[data-live="connected"]')).toBeAttached();
        issues.changePlan('BILL-12', '1. Round the total once in `InvoiceTotals::total()`.\n2. Test: a case with three lines of 0.335.');
        await live.push({ type: 'issue', issueKey: 'BILL-12' });
        await captureScreen('Issue plan changed', page.getByTestId('plan-changed'));
        await page.getByTestId('plan-changed').getByRole('button', { name: 'Show changes' }).click();
        const plan = page.locator('[data-testid="issue-section"][data-section="plan"]');
        await expect(plan.locator('[data-diff-span]').first()).toBeAttached();
        await captureScreen('Issue plan changes', plan);
    });

    test('A new project, the settings of a project, a new issue, and the edits and the status of an issue', async ({ page, api, captureScreen }) => {
        const repositories = new FakeRepositories(api);
        for (const name of ['billing', 'ledger', 'handbook']) {
            repositories.addLocal(name);
        }
        const issues = new FakeIssues(api, () => repositories.repositories);
        issues.projects = [project({ repositories: ['billing'] }), project({ key: 'DOC', name: 'Documentation', approvalMode: 'user', repositories: ['handbook'] })];
        issues.add(issueDetail({ approval: 'user', project: { key: 'BILL', name: 'Billing', approvalMode: 'by_issue' } }));
        const dialog = page.getByRole('dialog');

        await page.goto('/projects');
        await page.getByRole('button', { name: 'New project' }).click();
        await dialog.getByRole('textbox', { name: 'Key' }).fill('BILL');
        await dialog.getByRole('textbox', { name: 'Name' }).fill('Billing of the shop');
        await dialog.getByRole('button', { name: 'Create project' }).click();
        await captureScreen('New project', dialog.getByText('The project BILL exists already.'));

        await page.goto('/projects/BILL');
        await page.getByRole('link', { name: 'Project settings' }).click();
        await captureScreen('Project settings', page.getByRole('button', { name: 'Save' }));
        await page.getByRole('radio', { name: 'Per issue' }).check();
        await page.getByRole('textbox', { name: 'Guidelines for the agent' }).fill('- A change of an API, a schema, or a dependency: `user`.\n- A fix of a test, a typo, or a log line: `self`.');
        await captureScreen('Project settings per issue', page.getByRole('textbox', { name: 'Guidelines for the agent' }));

        await page.goto('/projects/BILL/issues/new');
        await page.getByRole('textbox', { name: 'Title' }).fill('Show the rounding mode on the invoice PDF');
        await page.getByRole('radio', { name: 'Change request' }).check();
        await page.getByRole('textbox', { name: 'Task', exact: true }).fill('The PDF does not say how the total rounds.');
        await page.getByRole('textbox', { name: 'Acceptance criteria' }).fill('The footer of the PDF names the rounding mode.');
        await captureScreen('New issue', page.getByRole('button', { name: 'Create issue' }));
        await page.getByRole('button', { name: 'Create issue' }).click();
        await page.waitForURL('/issues/BILL-13');

        await page.goto('/issues/BILL-12');
        await page.getByRole('button', { name: 'Write Result' }).click();
        await page.getByRole('textbox', { name: 'Result' }).fill('Added `TaxRounding::perInvoice()` in a1b2c3d. No deviation.');
        await captureScreen('Issue section editor', page.getByRole('textbox', { name: 'Result' }));
        await page.getByRole('button', { name: 'Cancel' }).click();

        await page.getByTestId('issue-approval').click();
        await captureScreen('Issue approval menu', page.getByRole('menuitemradio', { name: 'No approval' }));
        await page.keyboard.press('Escape');

        await page.getByRole('button', { name: 'Set status' }).click();
        await captureScreen('Issue status menu', page.getByRole('menuitem', { name: "Won't do" }));
        await page.getByRole('menuitem', { name: "Won't do" }).click();
        await dialog.getByRole('textbox', { name: 'Note' }).fill('BILL-9 rounds the shipping totals, and the invoice totals follow them.');
        await captureScreen("Issue won't do", dialog.getByRole('button', { name: "Set won't do" }));
        await dialog.getByRole('button', { name: 'Cancel' }).click();

        await page.getByRole('button', { name: 'Set status' }).click();
        await page.getByRole('menuitem', { name: 'Done' }).click();
        await captureScreen('Issue status refused', page.getByTestId('status-error'));
    });
});
