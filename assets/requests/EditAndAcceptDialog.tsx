import { Checkbox, Dialog, FormControl } from '@primer/react';
import { InlineMessage } from '@primer/react/experimental';
import { type FormEvent, type RefObject, useId, useRef, useState } from 'react';
import { MarkdownEditor } from '../comments/MarkdownEditor';
import { removeSessionDraft, useSessionDraft } from '../layout/useSessionDraft';
import styles from './Requests.module.css';

type Props = {
    /** The text of the suggestion. */
    text: string;
    /** The {@link useSessionDraft} key of the edited text. Closing removes it. */
    draftKey: string;
    requireApproval: boolean;
    onRequireApprovalChange(requireApproval: boolean): void;
    busy: boolean;
    error: string | null;
    /** Null when the text did not change. */
    onSubmit(body: string | null): void;
    onClose(): void;
    returnFocusRef: RefObject<HTMLElement | null>;
};

/** While the write runs, the dialog neither submits again nor closes. */
export function EditAndAcceptDialog({ text, draftKey, requireApproval, onRequireApprovalChange, busy, error, onSubmit, onClose, returnFocusRef }: Props) {
    const [body, setBody] = useSessionDraft(draftKey, text);
    const [preview, setPreview] = useState(false);
    const field = useRef<HTMLTextAreaElement>(null);
    const formId = useId();
    const fieldId = useId();
    const valid = '' !== body.trim();
    const close = (): void => {
        if (!busy) {
            removeSessionDraft(draftKey);
            onClose();
        }
    };
    const submit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        if (valid && !busy) {
            onSubmit(body === text ? null : body);
        }
    };

    return (
        <Dialog
            title="Edit and accept the suggestion"
            subtitle="The request holds your text. The thread keeps the text of the agent."
            width="xlarge"
            onClose={close}
            initialFocusRef={field}
            returnFocusRef={returnFocusRef}
            footerButtons={[
                { content: 'Cancel', onClick: close, disabled: busy },
                { content: 'Accept', buttonType: 'primary', type: 'submit', form: formId, disabled: !valid, loading: busy },
            ]}
        >
            <form id={formId} onSubmit={submit} className={styles.dialogForm}>
                <FormControl id={fieldId} required>
                    <FormControl.Label>Description</FormControl.Label>
                    <MarkdownEditor ref={field} id={fieldId} value={body} onChange={setBody} preview={preview} onPreviewChange={setPreview} readOnly={busy} />
                </FormControl>
                <FormControl disabled={busy}>
                    <Checkbox checked={requireApproval} onChange={(event) => onRequireApprovalChange(event.target.checked)} />
                    <FormControl.Label>Ask for a plan first</FormControl.Label>
                </FormControl>
                {null !== error && (
                    <InlineMessage variant="critical" role="alert" data-testid="action-error">
                        {error}
                    </InlineMessage>
                )}
            </form>
        </Dialog>
    );
}
