import { Button, Checkbox, FormControl } from '@primer/react';
import { InlineMessage } from '@primer/react/experimental';
import { useState } from 'react';
import type { Ulid } from '../api/types/common';
import { acceptSuggestionDraftKey, NOTE_BUTTON_LABELS, noteDraftKey, type SuggestionButton } from './allowedActions';
import { EditAndAcceptDialog } from './EditAndAcceptDialog';
import { NoteDialog } from './NoteDialog';
import styles from './Requests.module.css';
import { SplitDecisionButton } from './SplitDecisionButton';
import { useRequestCommand } from './useRequestCommand';

type Props = {
    requestId: Ulid;
    buttons: readonly SuggestionButton[];
    /** The text of the suggestion, which "Edit and accept" edits. */
    text: string;
    /** On the request detail, "Accept" also offers to go to the next request. */
    detail?: boolean;
};

/**
 * "Accept" sends Q21 at once, "Edit and accept" sends Q21 with the edited text, and "Dismiss" sends Q22 with an
 * optional note. The writes run in the action of the request detail route, also from the code view.
 */
export function SuggestionActions({ requestId, buttons, text, detail = false }: Props) {
    const { busy, sent, error, dialog, opener, send, openDialog, closeDialog } = useRequestCommand<'dismiss_suggestion' | 'accept_suggestion'>(`/requests/${encodeURIComponent(requestId)}`);
    const [requireApproval, setRequireApproval] = useState(true);
    const accept = (next: boolean): void => send({ intent: 'accept_suggestion', input: { requireApproval }, next });
    const noteKey = noteDraftKey(requestId, 'dismiss_suggestion');
    const editKey = acceptSuggestionDraftKey(requestId);

    if (0 === buttons.length) {
        return null;
    }

    return (
        <div className={styles.requestActions} data-testid="suggestion-actions">
            <div className={styles.buttons}>
                {buttons.includes('accept_suggestion') && (
                    <>
                        {detail ? (
                            <SplitDecisionButton label="Accept" onSend={accept} loading={'accept_suggestion' === sent} disabled={busy} />
                        ) : (
                            <Button variant="primary" onClick={() => accept(false)} loading={'accept_suggestion' === sent} disabled={busy}>
                                Accept
                            </Button>
                        )}
                        <Button onClick={(event) => openDialog('accept_suggestion', event)} disabled={busy}>
                            Edit and accept
                        </Button>
                        <FormControl disabled={busy}>
                            <Checkbox checked={requireApproval} onChange={(event) => setRequireApproval(event.target.checked)} />
                            <FormControl.Label>Ask for a plan first</FormControl.Label>
                        </FormControl>
                    </>
                )}
                {buttons.includes('dismiss_suggestion') && (
                    <Button onClick={(event) => openDialog('dismiss_suggestion', event)} disabled={busy}>
                        {NOTE_BUTTON_LABELS.dismiss_suggestion}
                    </Button>
                )}
            </div>
            {null === dialog && null !== error && (
                <InlineMessage variant="critical" role="alert" data-testid="action-error">
                    {error}
                </InlineMessage>
            )}
            {'accept_suggestion' === dialog && (
                <EditAndAcceptDialog
                    text={text}
                    draftKey={editKey}
                    requireApproval={requireApproval}
                    onRequireApprovalChange={setRequireApproval}
                    busy={busy}
                    error={error}
                    onSubmit={(body) => send({ intent: 'accept_suggestion', input: null === body ? { requireApproval } : { requireApproval, body }, draftKey: editKey })}
                    onClose={closeDialog}
                    returnFocusRef={opener}
                />
            )}
            {'dismiss_suggestion' === dialog && (
                <NoteDialog
                    title="Dismiss the suggestion"
                    subtitle="The suggestion closes as won't do."
                    fieldLabel="Note"
                    rule="optional"
                    submitLabel="Dismiss"
                    buttonType="danger"
                    draftKey={noteKey}
                    busy={busy}
                    error={error}
                    onSubmit={(text) => send({ intent: 'dismiss_suggestion', input: { note: '' === text ? null : text }, draftKey: noteKey })}
                    onClose={closeDialog}
                    returnFocusRef={opener}
                />
            )}
        </div>
    );
}
