import { Button, Checkbox, FormControl } from '@primer/react';
import { InlineMessage } from '@primer/react/experimental';
import { useState } from 'react';
import type { Ulid } from '../api/types/common';
import { dismissSuggestionsDraftKey } from '../routes/reviews/reviewData';
import { NoteDialog } from './NoteDialog';
import type { SuggestionsIntent } from './requestIntent';
import styles from './Requests.module.css';
import { useRequestCommand } from './useRequestCommand';

type Props = {
    reviewId: Ulid;
    requestIds: readonly Ulid[];
};

/**
 * The decision of the selected suggestions of the request list. The writes run in the action of the list route. The
 * error of the last run stays when no suggestion is left selected.
 */
export function SuggestionBulkActions({ reviewId, requestIds }: Props) {
    const { busy, sent, error, dialog, opener, send, openDialog, closeDialog } = useRequestCommand<'dismiss_suggestions', SuggestionsIntent>();
    const [requireApproval, setRequireApproval] = useState(true);
    const noteKey = dismissSuggestionsDraftKey(reviewId);

    if (0 === requestIds.length && null === dialog && null === error) {
        return null;
    }

    return (
        <div className={styles.requestActions} data-testid="suggestion-bulk-actions">
            {requestIds.length > 0 && (
                <div className={styles.buttons}>
                    <span>{requestIds.length} selected</span>
                    <Button variant="primary" size="small" onClick={() => send({ intent: 'accept_suggestions', requestIds: [...requestIds], input: { requireApproval } })} loading={'accept_suggestions' === sent} disabled={busy}>
                        Accept
                    </Button>
                    <FormControl disabled={busy}>
                        <Checkbox checked={requireApproval} onChange={(event) => setRequireApproval(event.target.checked)} />
                        <FormControl.Label>Ask for a plan first</FormControl.Label>
                    </FormControl>
                    <Button size="small" onClick={(event) => openDialog('dismiss_suggestions', event)} disabled={busy}>
                        Dismiss
                    </Button>
                </div>
            )}
            {null === dialog && null !== error && (
                <InlineMessage variant="critical" role="alert" data-testid="action-error">
                    {error}
                </InlineMessage>
            )}
            {null !== dialog && (
                <NoteDialog
                    title="Dismiss the suggestions"
                    subtitle="The selected suggestions close as won't do."
                    fieldLabel="Note"
                    rule="optional"
                    submitLabel="Dismiss"
                    buttonType="danger"
                    draftKey={noteKey}
                    busy={busy}
                    error={error}
                    onSubmit={(text) => send({ intent: 'dismiss_suggestions', requestIds: [...requestIds], input: { note: '' === text ? null : text }, draftKey: noteKey })}
                    onClose={closeDialog}
                    returnFocusRef={opener}
                />
            )}
        </div>
    );
}
