import { apiWrite } from '../api/client';
import type { BatchSubmission } from '../api/types/batch-submission';
import type { SubmitDraftsInput } from '../api/types/inputs';
import type { RequestCommandResult } from '../api/types/request-command-result';
import { eventPositions, rememberEvents } from '../live/eventPositions';
import type { CommentIntent } from './commentIntent';

/** The comment writes of a route below a review that shows comment boxes. */
export async function writeComment(reviewId: string, submitted: CommentIntent, signal: AbortSignal): Promise<unknown> {
    const review = `/api/v1/reviews/${reviewId}`;

    switch (submitted.intent) {
        case 'reply':
            return rememberEvents((await apiWrite<RequestCommandResult>('POST', `/api/v1/requests/${encodeURIComponent(submitted.requestId)}/comments`, submitted.input, signal)).events);
        case 'draft':
            return apiWrite('POST', `${review}/drafts`, submitted.input, signal);
        case 'editDraft':
            return apiWrite('PATCH', `/api/v1/drafts/${encodeURIComponent(submitted.draftId)}`, submitted.input, signal);
        case 'deleteDraft':
            return apiWrite('DELETE', `/api/v1/drafts/${encodeURIComponent(submitted.draftId)}`, undefined, signal);
        case 'sendDraft': {
            const input: SubmitDraftsInput = { draftIds: [submitted.draftId] };
            const submission = await apiWrite<BatchSubmission>('POST', `${review}/drafts/submit`, input, signal);

            return eventPositions.written(submission.reviewId, submission.seq);
        }
    }
}
