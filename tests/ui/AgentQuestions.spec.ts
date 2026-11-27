import type { Question } from '../../assets/api/types/common';
import { FakeReview } from './support/fakeReview';
import { DETAIL_THREAD, openRequest } from './support/requestScreens';
import { expect, test } from './support/test';

const FORM = `${DETAIL_THREAD} [data-testid="open-questions"]`;

const QUESTIONS: Question[] = [
    { question: 'Cover the shipping totals too?', detail: 'Shipping uses its own **rounding** today.', answer: null },
    { question: 'Which type holds the amounts?', detail: null, answer: null },
];

test.describe('AgentQuestions', () => {
    test('Open questions show above the reply box, and Send answers sends every question with its answer', async ({ page, api }) => {
        const review = new FakeReview(api);
        const request = review.seedGeneral('Use Money instead of float for totals.');
        review.agentAsks(request.id, 'Two questions before I start.', QUESTIONS);
        await openRequest(page, request.id);

        const form = page.locator(FORM);
        await expect(form.locator('strong')).toHaveText('rounding');
        await expect(page.locator(`${DETAIL_THREAD} [data-testid="comment-questions"]`), 'The open questions show only in the form.').toHaveCount(0);
        const formBox = await form.boundingBox();
        const replyBox = await page.locator(`${DETAIL_THREAD} [data-testid="comment-box"]`).boundingBox();
        expect(formBox?.y ?? Infinity).toBeLessThan(replyBox?.y ?? 0);

        const send = form.getByRole('button', { name: 'Send answers', exact: true });
        await form.getByRole('group', { name: QUESTIONS[0]?.question }).getByRole('button', { name: 'Yes', exact: true }).click();
        await expect(send, 'Every question needs an answer.').toBeDisabled();
        await form.getByRole('group', { name: QUESTIONS[1]?.question }).getByRole('textbox', { name: 'Other answer' }).fill('Money');
        await send.click();

        await expect(form).toHaveCount(0);
        expect(api.bodies('POST', '/api/v1/requests/:requestId/comments')).toEqual([
            {
                body: '',
                questions: [
                    { question: QUESTIONS[0]?.question, answer: 'Yes' },
                    { question: QUESTIONS[1]?.question, answer: 'Money' },
                ],
            },
        ]);
        const answers = page.locator(`${DETAIL_THREAD} [data-testid="thread-comment"]`).last().locator('[data-testid="answer"]');
        await expect(answers).toHaveText(['Yes', 'Money']);
        await expect(page.locator(`${DETAIL_THREAD} [data-testid="comment-questions"]`)).toHaveCount(2);
    });

    test('After the review closes, typed answers show in a notice, and "Discard" removes them', async ({ page, api }) => {
        const review = new FakeReview(api);
        const request = review.seedGeneral('Use Money instead of float for totals.');
        review.agentAsks(request.id, 'Two questions before I start.', QUESTIONS);
        await openRequest(page, request.id);
        const notice = page.locator(DETAIL_THREAD).getByRole('region', { name: 'The review closed before you sent these answers.' });
        await page.locator(FORM).getByRole('group', { name: QUESTIONS[0]?.question }).getByRole('button', { name: 'Yes', exact: true }).click();
        await page.reload();
        await expect(page.locator(FORM)).toBeVisible();
        await expect(notice, 'An open review shows the form, not the notice.').toHaveCount(0);
        review.close();
        await page.reload();

        await expect(notice.locator('[data-testid="comment-questions"] > li')).toHaveText(['Cover the shipping totals too?Yes', 'Which type holds the amounts?']);
        await expect(page.locator(FORM)).toHaveCount(0);
        await notice.getByRole('button', { name: 'Discard' }).click();
        await expect(notice).toHaveCount(0);
        await page.reload();
        await expect(page.locator(DETAIL_THREAD).getByText('Two questions before I start.')).toBeVisible();
        await expect(notice).toHaveCount(0);
    });

    test('Questions that the agent asked again show the typed answers without a link, and "Discard" removes them', async ({ page, api }) => {
        const review = new FakeReview(api);
        const request = review.seedGeneral('Use Money instead of float for totals.');
        review.agentAsks(request.id, 'Two questions before I start.', QUESTIONS);
        await openRequest(page, request.id);
        await page.locator(FORM).getByRole('group', { name: QUESTIONS[0]?.question }).getByRole('button', { name: 'Yes', exact: true }).click();
        review.agentAsks(request.id, 'One question is left.', QUESTIONS.slice(1));
        await page.reload();
        const notice = page.locator(DETAIL_THREAD).getByRole('region', { name: 'The agent replaced these questions.' });

        await expect(notice.locator('[data-testid="comment-questions"] > li')).toHaveText(['Cover the shipping totals too?Yes', 'Which type holds the amounts?']);
        await expect(notice.getByRole('link')).toHaveCount(0);
        await notice.getByRole('button', { name: 'Discard' }).click();
        await expect(notice).toHaveCount(0);
        await page.reload();
        await expect(page.locator(FORM)).toBeVisible();
        await expect(notice).toHaveCount(0);
    });

    test('A question line shows inline Markdown in the form and in the answer comment, and a list marker stays as typed', async ({ page, api }) => {
        const review = new FakeReview(api);
        const request = review.seedGeneral('Use Money instead of float for totals.');
        review.agentAsks(request.id, 'One question.', [{ question: '- Use `Money` for **totals**?', detail: null, answer: null }]);
        await openRequest(page, request.id);
        const form = page.locator(FORM);
        const line = form.getByRole('group', { name: '- Use Money for totals?', exact: true });

        await expect(line.locator('code')).toHaveText('Money');
        await expect(line.locator('strong')).toHaveText('totals');
        await line.getByRole('button', { name: 'Yes', exact: true }).click();
        await form.getByRole('button', { name: 'Send answers', exact: true }).click();

        const answered = page.locator(`${DETAIL_THREAD} [data-testid="thread-comment"]`).last().locator('[data-testid="comment-questions"] > li > strong');
        await expect(answered).toHaveText('- Use Money for totals?');
        await expect(answered.locator('code')).toHaveText('Money');
        await expect(answered.locator('strong')).toHaveText('totals');
    });

    test('In a closed review, the open questions show in the agent comment', async ({ page, api }) => {
        const review = new FakeReview(api);
        const request = review.seedGeneral('Use Money instead of float for totals.');
        review.agentAsks(request.id, '', QUESTIONS);
        review.close();
        await openRequest(page, request.id);

        await expect(page.locator(`${DETAIL_THREAD} [data-testid="comment-questions"] > li`)).toHaveText([/Cover the shipping totals too\?\s*Shipping uses its own rounding today\./, 'Which type holds the amounts?']);
        await expect(page.locator(FORM)).toHaveCount(0);
    });
});
