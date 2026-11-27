import { Button, Checkbox, FormControl, Select, TextInput } from '@primer/react';
import { InlineMessage } from '@primer/react/experimental';
import { type FormEvent, type KeyboardEvent, type ReactNode, type Ref, useEffect, useId, useImperativeHandle, useMemo, useRef, useState } from 'react';
import { useRouteLoaderData } from 'react-router';
import { REQUEST_TYPES, type RequestType } from '../api/types/common';
import { isPressed, type ModShortcut } from '../layout/modShortcut';
import { removeSessionDraft, useSessionDraft } from '../layout/useSessionDraft';
import { REQUEST_TYPE_NAMES } from '../requests/RequestTypeLabel';
import type { ReviewData } from '../routes/reviews/reviewData';
import styles from './CommentBox.module.css';
import { MarkdownEditor } from './MarkdownEditor';
import { useUnsavedComment } from './UnsavedCommentGuard';

/** About 2 s at 60 frames per second. */
const FOCUS_ATTEMPTS = 120;

const SUBMIT_SHORTCUT: ModShortcut = { key: 'Enter', shift: false };

export const TITLE_MAX_CHARACTERS = 200;

export const GROUP_MAX_CHARACTERS = 80;

/** `title` and `group` are absent without their field or when it is blank, so Q2, D2, and D3 get no such key. */
export type CommentText = { title?: string; body: string; requireApproval: boolean; type: RequestType; group?: string };

export type CommentBoxHandle = {
    /** Appends the text as a Markdown quote and focuses the field. */
    quote(text: string): void;
};

type Props = {
    /** The accessible name of the text field, or of the form when the box has a title field. */
    label: string;
    /** Shows `label` as the header of the box. */
    labelVisible?: boolean;
    submitLabel: string;
    /** The {@link useSessionDraft} key of the text field. The route action removes it when the write succeeds, and Cancel removes it. */
    draftKey: string | null;
    /**
     * False when the submit was not accepted, for example while another write runs. `requireApproval` is the "Ask for a
     * plan first" checkbox, false without it and for a question. `type` is the "Type" select, change without it.
     */
    onSubmit(text: CommentText): boolean;
    /** Shows the "Type" select, the "Group" field, and the "Ask for a plan first" checkbox of a new request, with this initial state. */
    askForPlan?: boolean;
    initialType?: RequestType;
    initialGroup?: string;
    /** The box opens a request: a "Title" field and a "Description" text field. */
    titled?: boolean;
    /** Of the text field of a box without a title field. */
    placeholder?: string;
    onCancel?: () => void;
    initialTitle?: string;
    initialBody?: string;
    /** The initial text is saved, so only a change is unsaved. Otherwise any text is unsaved. */
    initialTextSaved?: boolean;
    error: string | null;
    busy: boolean;
    /** Turns off the submit button and Mod+Enter while the text stays editable. */
    submitDisabled?: boolean;
    focusOnMount?: boolean;
    /** More controls in the action row, before the submit button. */
    actions?: ReactNode;
    ref?: Ref<CommentBoxHandle>;
};

/**
 * The text stays while the write runs and clears when it succeeds, so a failed write keeps it. A reload keeps the text
 * of the description field (D109). Mod+Enter runs `onSubmit`, and Escape runs `onCancel`. Enter in the title field
 * moves to the description.
 */
export function CommentBox({
    label,
    labelVisible = false,
    submitLabel,
    draftKey,
    onSubmit,
    askForPlan,
    initialType = 'change',
    initialGroup = '',
    titled = false,
    placeholder,
    onCancel,
    initialTitle = '',
    initialBody = '',
    initialTextSaved = false,
    error,
    busy,
    submitDisabled = false,
    focusOnMount = false,
    actions,
    ref,
}: Props) {
    const [title, setTitle] = useState(initialTitle);
    const [body, setBody, revertBody] = useSessionDraft(draftKey, initialBody);
    const [requireApproval, setRequireApproval] = useState(askForPlan ?? false);
    const [type, setType] = useState(initialType);
    const [group, setGroup] = useState(initialGroup);
    const [sent, setSent] = useState(false);
    const [preview, setPreview] = useState(false);
    const textarea = useRef<HTMLTextAreaElement>(null);
    const editorId = useId();
    const typeId = useId();
    const groupId = useId();
    const groups = useDraftGroups();
    useUnsavedComment(
        !sent && (initialTextSaved ? title !== initialTitle || body !== initialBody || type !== initialType || group !== initialGroup : '' !== title.trim() || '' !== body.trim()),
        draftKey,
    );

    if (sent && !busy) {
        setSent(false);
        if (null === error) {
            setTitle('');
            // Not a removal: the action removes the key, and a file composer can render once more before its write ends.
            revertBody();
            setGroup('');
            setPreview(false);
        }
    }

    useImperativeHandle(
        ref,
        () => ({
            quote: (text: string) => {
                setPreview(false);
                setBody((current) => `${current}${'' === current ? '' : '\n\n'}${quoted(text)}\n\n`);
                // After a menu that calls this has returned the focus to its button.
                requestAnimationFrame(() => textarea.current?.focus());
            },
        }),
        [setBody],
    );
    const cancel =
        undefined === onCancel
            ? undefined
            : (): void => {
                  if (null !== draftKey) {
                      removeSessionDraft(draftKey);
                  }
                  onCancel();
              };

    useEffect(() => {
        if (focusOnMount) {
            return focusWhenRendered(textarea);
        }
    }, [focusOnMount]);

    const send = (): void => {
        const givenTitle = title.trim();
        const givenGroup = group.trim();
        const text = { ...('' === givenTitle ? {} : { title: givenTitle }), body, requireApproval: 'question' !== type && requireApproval, type, ...('' === givenGroup ? {} : { group: givenGroup }) };
        if ('' !== body.trim() && !busy && !submitDisabled && onSubmit(text)) {
            setSent(true);
        }
    };
    const submit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        send();
    };
    const pressKey = (event: KeyboardEvent<HTMLFormElement>): void => {
        // React bubbles the keys of a portal, for example a menu overlay of `actions`, through the form.
        if (event.nativeEvent.isComposing || !(event.target instanceof Node && event.currentTarget.contains(event.target))) {
            return;
        }
        if (isPressed(SUBMIT_SHORTCUT, event.nativeEvent)) {
            event.preventDefault();
            send();
        } else if ('Escape' === event.key && undefined !== cancel && !busy) {
            event.preventDefault();
            cancel();
        }
    };

    const pressTitleKey = (event: KeyboardEvent<HTMLInputElement>): void => {
        if ('Enter' === event.key && !event.nativeEvent.isComposing && !isPressed(SUBMIT_SHORTCUT, event.nativeEvent)) {
            event.preventDefault();
            textarea.current?.focus();
        }
    };
    const description = (
        <MarkdownEditor
            ref={textarea}
            id={editorId}
            value={body}
            onChange={setBody}
            preview={preview}
            onPreviewChange={setPreview}
            aria-label={titled ? undefined : label}
            placeholder={titled ? 'Description' : placeholder}
            readOnly={busy}
        />
    );

    return (
        <form className={styles.box} onSubmit={submit} onKeyDown={pressKey} aria-label={titled ? label : undefined} data-testid="comment-box">
            {labelVisible && (
                <div className={styles.header} aria-hidden="true" data-testid="comment-box-header">
                    {label}
                </div>
            )}
            {titled ? (
                <>
                    <FormControl>
                        <FormControl.Label visuallyHidden>Title</FormControl.Label>
                        <TextInput value={title} onChange={(event) => setTitle(event.target.value)} onKeyDown={pressTitleKey} maxLength={TITLE_MAX_CHARACTERS} placeholder="Title (optional)" block readOnly={busy} />
                    </FormControl>
                    <FormControl id={editorId}>
                        <FormControl.Label visuallyHidden>Description</FormControl.Label>
                        {description}
                    </FormControl>
                </>
            ) : (
                description
            )}
            {undefined !== askForPlan && (
                <div className={styles.requestOptions}>
                    <span className={styles.option}>
                        <label htmlFor={typeId} className={styles.optionLabel}>
                            Type
                        </label>
                        <Select id={typeId} value={type} onChange={(event) => setType(event.target.value)} disabled={busy}>
                            {REQUEST_TYPES.map((known) => (
                                <Select.Option key={known} value={known}>
                                    {REQUEST_TYPE_NAMES[known]}
                                </Select.Option>
                            ))}
                        </Select>
                    </span>
                    <span className={styles.option}>
                        <label htmlFor={groupId} className={styles.optionLabel}>
                            Group
                        </label>
                        <TextInput
                            id={groupId}
                            value={group}
                            onChange={(event) => setGroup(event.target.value)}
                            list={`${groupId}-labels`}
                            maxLength={GROUP_MAX_CHARACTERS}
                            placeholder="Optional"
                            readOnly={busy}
                        />
                        <datalist id={`${groupId}-labels`}>
                            {groups.map((label) => (
                                <option key={label} value={label} />
                            ))}
                        </datalist>
                    </span>
                    {'question' !== type && (
                        <FormControl disabled={busy}>
                            <Checkbox checked={requireApproval} onChange={(event) => setRequireApproval(event.target.checked)} />
                            <FormControl.Label>Ask for a plan first</FormControl.Label>
                        </FormControl>
                    )}
                </div>
            )}
            {null !== error && (
                <InlineMessage variant="critical" role="alert" data-testid="comment-error">
                    {error}
                </InlineMessage>
            )}
            <div className={styles.actions}>
                {actions}
                {undefined !== cancel && (
                    <Button onClick={cancel} disabled={busy}>
                        Cancel
                    </Button>
                )}
                <Button type="submit" variant="primary" disabled={'' === body.trim() || submitDisabled} loading={busy}>
                    {submitLabel}
                </Button>
            </div>
        </form>
    );
}

/** The group labels of the caller's drafts in this review, so that a typo does not split a group. */
function useDraftGroups(): string[] {
    const drafts = useRouteLoaderData<ReviewData>('review')?.drafts;

    return useMemo(() => [...new Set((drafts ?? []).flatMap(({ group }) => (null === group ? [] : [group])))].sort((a, b) => a.localeCompare(b)), [drafts]);
}

function quoted(text: string): string {
    return text
        .split('\n')
        .map((line) => `> ${line}`)
        .join('\n');
}

/**
 * Content in an annotation slot of the code view renders only after the view adds the slot for its line. While the view
 * lays out, it can hide the slot again, and the browser then drops the focus, so the field takes it back when it shows
 * again and nothing else has it.
 */
function focusWhenRendered(target: { readonly current: HTMLTextAreaElement | null }): () => void {
    let frame = 0;
    let attempts = 0;
    let focused = false;
    const attempt = (): void => {
        const element = target.current;
        const unclaimed = !focused || null === document.activeElement || document.body === document.activeElement;
        if (null !== element && element !== document.activeElement && unclaimed && element.getClientRects().length > 0) {
            // A scroll on a later focus lays the view out again.
            element.focus({ preventScroll: focused });
            focused = true;
        }
        if (++attempts < FOCUS_ATTEMPTS) {
            frame = requestAnimationFrame(attempt);
        }
    };
    attempt();

    return () => cancelAnimationFrame(frame);
}
