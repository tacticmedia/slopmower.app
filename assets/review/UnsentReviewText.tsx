import { useState } from 'react';
import { UnsentDraft } from '../comments/Questions';
import { sessionDraftKeys } from '../layout/useSessionDraft';
import { closeNoteDraftKey, dismissSuggestionsDraftKey, feedbackSummaryDraftKey, newRequestDraftKey, pendingCommentEditKeyPrefix } from '../routes/reviews/reviewData';
import styles from './UnsentReviewText.module.css';

/**
 * The review-wide text that the tab keeps in a closed review (D109), also the edits of pending comments that the close
 * deleted. It mounts only for a closed review, so a live close reads the keys too.
 */
export function UnsentReviewText({ reviewId }: { reviewId: string }) {
    const [editKeys] = useState(() => sessionDraftKeys(pendingCommentEditKeyPrefix(reviewId)).sort());

    return (
        <div className={styles.unsent}>
            <UnsentDraft title="The review closed before you added this new request." questions={null} draftKey={newRequestDraftKey(reviewId)} />
            {editKeys.map((draftKey) => (
                <UnsentDraft key={draftKey} title="The review closed before you saved this edit of a pending comment." questions={null} draftKey={draftKey} />
            ))}
            <UnsentDraft title="The review closed before you submitted this feedback summary." questions={null} draftKey={feedbackSummaryDraftKey(reviewId)} />
            <UnsentDraft title="The review closed before you closed it with this note." questions={null} draftKey={closeNoteDraftKey(reviewId)} />
            <UnsentDraft title="The review closed before you dismissed the suggestions with this note." questions={null} draftKey={dismissSuggestionsDraftKey(reviewId)} />
        </div>
    );
}
