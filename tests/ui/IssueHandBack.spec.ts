import type { Locator, Page } from '@playwright/test';
import type { Question } from '../../assets/api/types/common';
import type { Issue, IssueDetail, IssueEntry } from '../../assets/api/types/issue';
import { issueDetail, newId, now } from './support/builders';
import { FakeIssues } from './support/fakeIssues';
import { hold } from './support/mockApi';
import { expect, test } from './support/test';

const ISSUE_KEY = 'BILL-12';
const COMMENTS = '/api/v1/issues/:issueKey/comments';
const PLAN_APPROVAL = '/api/v1/issues/:issueKey/plan-approval';
const QUESTIONS: Question[] = [
    { question: 'Cover the shipping totals too?', detail: null, answer: null },
    { question: 'Which type holds the amounts?', detail: null, answer: null },
];
const ANSWERS = [
    { question: QUESTIONS[0]?.question, answer: 'Yes' },
    { question: QUESTIONS[1]?.question, answer: 'Money' },
];

const CHANGES = 'Round the shipping totals in BILL-9, not here.';
const RESULT = 'Added `TaxRounding::perInvoice()` on the branch `bill-12-round-once`.';

function section(page: Page, name: string): Locator {
    return page.locator(`[data-testid="issue-section"][data-section="${name}"]`);
}

/** `BILL-12` of `issue.detail.json` with a current version of the result. */
function withResult(overrides: Partial<Issue>): IssueDetail {
    const detail = issueDetail({ result: RESULT, ...overrides });

    return { ...detail, thread: [...detail.thread, { ...(detail.thread[0] as IssueEntry), id: newId(), createdAt: now(), section: 'result', body: RESULT }] };
}

/** "Request changes" on a section, with the text `CHANGES`. */
async function requestChanges(entry: Locator): Promise<void> {
    await entry.getByRole('button', { name: 'Request changes' }).click();
    await entry.getByRole('textbox', { name: /^Changes to the / }).fill(CHANGES);
    await entry.getByRole('button', { name: 'Request changes' }).click();
}

/** Answers "Yes" to the first question and "Money" to the second one. */
async function answer(form: Locator): Promise<void> {
    await form.getByRole('group', { name: QUESTIONS[0]?.question }).getByRole('button', { name: 'Yes', exact: true }).click();
    await form.getByRole('group', { name: QUESTIONS[1]?.question }).getByRole('textbox', { name: 'Other answer' }).fill('Money');
}

test.describe('Issue hand-back', () => {
    test('"Send answers and hand over" sends the answers with waitingFor, and the issue then waits for the agent', async ({ page, api }) => {
        const issues = new FakeIssues(api);
        issues.add(issueDetail({ waitingFor: 'requester' }));
        const asked = issues.agentAsks(ISSUE_KEY, 'Two choices before the test.', QUESTIONS);
        await page.goto(`/issues/${ISSUE_KEY}`);
        const form = page.getByRole('form', { name: /^Questions of / });
        await answer(form);

        await form.getByRole('button', { name: 'Send answers and hand over' }).click();

        await expect(form).toHaveCount(0);
        expect(api.bodies('POST', COMMENTS)).toEqual([{ body: '', replaces: asked.id, questions: ANSWERS, waitingFor: 'assignee' }]);
        await expect(page.getByTestId('waiting-label').first()).toHaveText('Waiting for the agent');
        await expect(page.getByTestId('issue-entry').last()).toHaveText(/jan handed the issue to the agent/);
    });

    test('Enter in an answer sends the answers without a hand-over', async ({ page, api }) => {
        const issues = new FakeIssues(api);
        issues.add(issueDetail({ waitingFor: 'requester' }));
        const asked = issues.agentAsks(ISSUE_KEY, 'Two choices before the test.', QUESTIONS);
        await page.goto(`/issues/${ISSUE_KEY}`);
        const form = page.getByRole('form', { name: /^Questions of / });
        await answer(form);

        await form.getByRole('group', { name: QUESTIONS[1]?.question }).getByRole('textbox', { name: 'Other answer' }).press('Enter');

        await expect(form).toHaveCount(0);
        expect(api.bodies('POST', COMMENTS)).toEqual([{ body: '', replaces: asked.id, questions: ANSWERS }]);
        await expect(page.getByTestId('waiting-label').first()).toHaveText('Waiting for jan');
    });

    test('A reworded question comment shows the reason of the agent and links the earlier comment', async ({ page, api }) => {
        const issues = new FakeIssues(api);
        issues.add(issueDetail({ waitingFor: 'requester' }));
        const asked = issues.agentAsks(ISSUE_KEY, 'Two choices before the test.', QUESTIONS);
        issues.agentAsks(ISSUE_KEY, 'One choice before the test.', QUESTIONS.slice(1), asked.id, 'BILL-9 covers the shipping totals.');
        await page.goto(`/issues/${ISSUE_KEY}`);
        const reason = page.getByTestId('replacement-reason');

        await expect(reason).toHaveText('Replaces an earlier comment: BILL-9 covers the shipping totals.');
        await expect(reason.getByRole('link', { name: 'earlier comment' })).toHaveAttribute('href', new RegExp(`#entry-${asked.id}$`));
    });

    test('On an issue that waits for the agent, the answer form has only "Send answers"', async ({ page, api }) => {
        const issues = new FakeIssues(api);
        issues.add(issueDetail());
        issues.agentAsks(ISSUE_KEY, 'Two choices before the test.', QUESTIONS);
        await page.goto(`/issues/${ISSUE_KEY}`);
        const form = page.getByRole('form', { name: /^Questions of / });

        await expect(form.getByRole('button', { name: 'Send answers', exact: true })).toHaveAttribute('data-variant', 'primary');
        await expect(form.getByRole('button', { name: 'Send answers and hand over' })).toHaveCount(0);
    });

    test('While a write of the answer form runs, only the clicked button shows the spinner, and the other buttons are disabled', async ({ page, api }) => {
        const issues = new FakeIssues(api);
        const buttons = ['Send answers', 'Send answers and hand over', 'Dismiss'];

        for (const [index, clicked] of buttons.entries()) {
            const key = `BILL-${12 + index}`;
            issues.add(issueDetail({ key, waitingFor: 'requester' }));
            issues.agentAsks(key, 'Two choices before the test.', QUESTIONS);
            const release = hold(api, 'POST', COMMENTS);
            await page.goto(`/issues/${key}`);
            const form = page.getByRole('form', { name: /^Questions of / });
            await answer(form);

            await form.getByRole('button', { name: clicked, exact: true }).click();

            await expect(form.getByRole('button', { name: clicked, exact: true }), clicked).toHaveAttribute('data-loading', 'true');
            for (const other of buttons.filter((name) => name !== clicked)) {
                await expect(form.getByRole('button', { name: other, exact: true }), `${other} after ${clicked}`).toHaveAttribute('data-loading', 'false');
                await expect(form.getByRole('button', { name: other, exact: true }), `${other} after ${clicked}`).toBeDisabled();
            }
            release();
            await expect(form).toHaveCount(0);
        }
        expect(api.callsTo('POST', COMMENTS)).toHaveLength(3);
    });

    test('"Request changes" on the plan sends the text with the label review, waitingFor assignee, and the plan revision, and the issue then waits for the agent', async ({ page, api }) => {
        const issues = new FakeIssues(api);
        const detail = issueDetail({ waitingFor: 'requester' });
        issues.add(detail);
        await page.goto(`/issues/${ISSUE_KEY}`);
        const plan = section(page, 'plan');

        await requestChanges(plan);

        await expect(plan.getByRole('textbox', { name: 'Changes to the plan' })).toHaveCount(0);
        expect(api.bodies('POST', COMMENTS)).toEqual([{ body: CHANGES, label: 'review', waitingFor: 'assignee', planRevision: detail.issue.planRevision }]);
        await expect(page.getByTestId('waiting-label').first()).toHaveText('Waiting for the agent');
    });

    test('A plan revision with a request for changes shows "Changes requested" in the place of "Approve plan", and a new revision shows "Approve plan" again', async ({ page, api }) => {
        const issues = new FakeIssues(api);
        issues.add(issueDetail({ waitingFor: 'requester' }));
        await page.goto(`/issues/${ISSUE_KEY}`);
        const plan = section(page, 'plan');
        const request = page.getByTestId('issue-entry').filter({ hasText: CHANGES });

        await requestChanges(plan);

        await expect(plan.getByTestId('plan-changes-requested')).toHaveText(/^Changes requested\s*jan asked for changes of this plan\.\s*Read the request$/);
        await expect(plan.getByRole('button', { name: 'Approve plan' })).toHaveCount(0);
        await expect(request).toContainText('requested changes to the plan');
        await plan.getByRole('link', { name: 'Read the request' }).click();
        await expect(request).toBeFocused();

        issues.changePlan(ISSUE_KEY, 'Round once per invoice, and keep the shipping totals as they are.');
        await page.goto(`/issues/${ISSUE_KEY}`);

        await expect(plan.getByTestId('plan-changes-requested')).toHaveCount(0);
        await expect(plan.getByRole('button', { name: 'Approve plan' })).toBeEnabled();
        await expect(request).toContainText('requested changes to the plan');
    });

    test('While a question is open, the plan shows "Answer the questions first." in the place of its buttons, and the answers bring them back with the next step', async ({ page, api }) => {
        const issues = new FakeIssues(api);
        issues.add(issueDetail({ waitingFor: 'requester', approval: 'user' }));
        issues.agentAsks(ISSUE_KEY, 'Two choices before the test.', QUESTIONS);
        await page.goto(`/issues/${ISSUE_KEY}`);
        const plan = section(page, 'plan');
        const form = page.getByRole('form', { name: /^Questions of / });

        await expect(plan.getByTestId('plan-questions-open')).toHaveText(/^Answer the questions first\.\s*Go to the questions$/);
        await expect(plan.getByRole('button', { name: 'Approve plan' })).toHaveCount(0);
        await expect(plan.getByRole('button', { name: 'Request changes' })).toHaveCount(0);
        await plan.getByRole('link', { name: 'Go to the questions' }).click();
        await expect(page.getByTestId('issue-questions')).toBeFocused();

        await answer(form);
        await form.getByRole('button', { name: 'Send answers', exact: true }).click();

        await expect(plan.getByTestId('plan-answered')).toHaveText('Approve the plan with your answers, or request changes.');
        await expect(plan.getByRole('button', { name: 'Approve plan' })).toBeEnabled();
        await expect(plan.getByRole('button', { name: 'Request changes' })).toBeVisible();
        expect(api.bodies('POST', PLAN_APPROVAL)).toEqual([]);
    });

    test('After "Send answers and hand over", the plan says "Approve the plan with your answers." without "Request changes"', async ({ page, api }) => {
        const issues = new FakeIssues(api);
        issues.add(issueDetail({ waitingFor: 'requester', approval: 'user' }));
        issues.agentAsks(ISSUE_KEY, 'Two choices before the test.', QUESTIONS);
        await page.goto(`/issues/${ISSUE_KEY}`);
        const plan = section(page, 'plan');
        const form = page.getByRole('form', { name: /^Questions of / });
        await answer(form);

        await form.getByRole('button', { name: 'Send answers and hand over' }).click();

        await expect(plan.getByTestId('plan-answered')).toHaveText('Approve the plan with your answers.');
        await expect(plan.getByRole('button', { name: 'Approve plan' })).toBeEnabled();
        await expect(plan.getByRole('button', { name: 'Request changes' })).toHaveCount(0);
    });

    test('A question older than the plan also holds back "Approve plan", "Dismiss" brings the next step, and a newer plan shows the buttons without it', async ({ page, api }) => {
        const issues = new FakeIssues(api);
        issues.add(issueDetail({ waitingFor: 'requester' }));
        issues.agentAsks(ISSUE_KEY, 'Two choices before the test.', QUESTIONS);
        issues.changePlan(ISSUE_KEY, 'Round once per invoice.');
        await page.goto(`/issues/${ISSUE_KEY}`);
        const plan = section(page, 'plan');

        await expect(plan.getByTestId('plan-questions-open')).toBeVisible();
        await expect(plan.getByRole('button', { name: 'Approve plan' })).toHaveCount(0);

        await page.getByRole('form', { name: /^Questions of / }).getByRole('button', { name: 'Dismiss' }).click();

        await expect(plan.getByTestId('plan-answered')).toHaveText('Approve the plan with your answers, or request changes.');

        issues.changePlan(ISSUE_KEY, 'Round once per invoice, and keep the shipping totals as they are.');
        await page.goto(`/issues/${ISSUE_KEY}`);

        await expect(plan.getByRole('button', { name: 'Approve plan' })).toBeEnabled();
        await expect(plan.getByRole('button', { name: 'Request changes' })).toBeVisible();
        await expect(plan.getByTestId('plan-answered')).toHaveCount(0);
    });

    test('The plan has no "Request changes" while the issue waits for the agent, and in backlog, in review, or approved', async ({ page, api }) => {
        const issues = new FakeIssues(api);
        issues.add(issueDetail({ approval: 'user' }));
        issues.add(issueDetail({ key: 'BILL-13', approval: 'user', status: 'backlog', waitingFor: null }));
        issues.add(withResult({ key: 'BILL-14', approval: 'user', status: 'in_review', waitingFor: 'requester' }));
        issues.add(withResult({ key: 'BILL-15', approval: 'user', status: 'approved', waitingFor: 'requester' }));

        for (const key of [ISSUE_KEY, 'BILL-13', 'BILL-14', 'BILL-15']) {
            await page.goto(`/issues/${key}`);
            await expect(section(page, 'plan').getByRole('button', { name: 'Approve plan' })).toBeVisible();
            await expect(section(page, 'plan').getByRole('button', { name: 'Request changes' }), key).toHaveCount(0);
        }
    });

    test('"Request changes" on the result of an issue in review sends the same body, and the result of an issue in progress has none', async ({ page, api }) => {
        const issues = new FakeIssues(api);
        issues.add(withResult({ status: 'in_review', waitingFor: 'requester' }));
        issues.add(withResult({ key: 'BILL-13', waitingFor: 'requester' }));
        await page.goto(`/issues/${ISSUE_KEY}`);
        const result = section(page, 'result');

        await result.getByRole('button', { name: 'Request changes' }).click();
        await result.getByRole('textbox', { name: 'Changes to the result' }).fill(CHANGES);
        await result.getByRole('button', { name: 'Request changes' }).click();

        await expect(page.getByTestId('waiting-label').first()).toHaveText('Waiting for the agent');
        expect(api.bodies('POST', COMMENTS)).toEqual([{ body: CHANGES, label: 'review', waitingFor: 'assignee' }]);
        await page.goto('/issues/BILL-13');
        await expect(section(page, 'result')).toBeVisible();
        await expect(section(page, 'result').getByRole('button', { name: 'Request changes' })).toHaveCount(0);
    });
});
