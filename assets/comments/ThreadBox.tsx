import { HubotIcon, KebabHorizontalIcon, PersonIcon } from '@primer/octicons-react';
import { ActionList, ActionMenu, Avatar, IconButton, Label, Link, RelativeTime } from '@primer/react';
import { lazy, type ReactNode, Suspense, useOptimistic, useRef, useTransition } from 'react';
import { Link as RouterLink, useFetcher } from 'react-router';
import type { ActionResult } from '../api/actionResult';
import type { Actor } from '../api/types/actor';
import type { KnownRequestType, ThreadEntryType, Ulid } from '../api/types/common';
import { acceptSuggestionDraftKey, NOTE_BUTTON_LABELS, NOTE_BUTTONS, type NoteButton, noteDraftKey } from '../requests/allowedActions';
import { OutdatedLabel } from '../requests/OutdatedLabel';
import { PlanToApproveLabel } from '../requests/PlanToApproveLabel';
import { ProposalDecision, ProposalEntry } from '../requests/ProposalEntry';
import { PullRequestStateLabel } from '../requests/PullRequestStateLabel';
import { REQUEST_TYPE_NAMES } from '../requests/RequestTypeLabel';
import { StatusLabel } from '../requests/StatusLabel';
import { SuggestedDiff } from '../requests/SuggestedDiff';
import { SuggestionActions } from '../requests/SuggestionActions';
import { SuggestionLabel } from '../requests/SuggestionLabel';
import { CommentBox, type CommentBoxHandle, type CommentText } from './CommentBox';
import { QuestionForm, QuestionList, UnsentDraft } from './Questions';
import type { CommentIntent } from './commentIntent';
import styles from './ThreadBox.module.css';
import { type CommentView, linesText, pendingComment, type ThreadView } from './threadView';

// A separate chunk, so the Markdown libraries stay out of the bundles that import this box.
const MarkdownBody = lazy(() => import('./MarkdownBody').then(({ MarkdownBody }) => ({ default: MarkdownBody })));

/** What a thread entry did, after the author name. */
const CAPTIONS: Record<string, string> = {
    'commit.linked': 'linked a commit',
    'pull_request.linked': 'linked a pull request',
    'pull_request.unlinked': 'unlinked a pull request',
    'request.released': 'unassigned this',
    'request.ready_for_review': 'marked this ready for review',
    'request.wont_do': "closed this as won't do",
    'request.verified': 'resolved this conversation',
    'request.reopened': 'reopened this',
    'request.proposed': 'proposed a solution',
    'request.proposal_approved': 'approved the proposal',
    'request.proposal_rejected': 'requested changes',
    'request.plan_required': 'asked for a plan first',
    'request.plan_waived': 'no longer asks for a plan',
    'request.suggestion_accepted': 'accepted the suggestion',
    'request.suggestion_dismissed': 'dismissed the suggestion',
    'request.retitled': 'set the title',
};

/** Entries whose body is the new value, which their caption names. */
const VALUE_IN_CAPTION: readonly ThreadEntryType[] = ['request.retyped', 'request.regrouped'];

type Props = {
    thread: ThreadView;
    /** The author of a reply that the server has not confirmed yet. */
    caller: Actor;
    /** False where the page shows the status and the lines already. */
    showHeader?: boolean;
    /** On the request detail: proposal diffs and decisions. Elsewhere a proposal links to the request detail, and the suggestion decisions show in the thread. */
    detail?: boolean;
    /** After the comments, above the reply box. */
    beforeReply?: ReactNode;
};

/**
 * Decision D2. A reply shows at once and disappears again if Q4 fails.
 */
export function ThreadBox({ thread, caller, showHeader = true, detail = false, beforeReply }: Props) {
    const fetcher = useFetcher<ActionResult>();
    const [replying, startReply] = useTransition();
    const [comments, addComment] = useOptimistic(thread.comments, (current: CommentView[], added: CommentView) => [...current, added]);
    const replyBox = useRef<CommentBoxHandle>(null);
    const { requestId } = thread;
    const draftKey = null === requestId ? null : `request:${requestId}:reply`;
    const pendingProposal = detail && thread.decidable ? (comments.find(({ proposal }) => 'pending' === proposal?.state)?.proposal ?? null) : null;

    const reply = ({ body }: CommentText): boolean => {
        if (replying || null === requestId || null === draftKey) {
            return false;
        }
        const intent: CommentIntent = { intent: 'reply', requestId, input: { body }, draftKey };
        startReply(async () => {
            addComment(pendingComment('request.commented', body, caller));
            await fetcher.submit(intent, { method: 'post', encType: 'application/json' });
        });

        return true;
    };

    return (
        <article className={styles.thread} data-testid="thread" data-request-id={requestId ?? undefined} aria-busy={null === requestId}>
            {showHeader && (
                <header className={`${styles.header} ${styles.stacked}`}>
                    <p className={styles.title} data-testid="thread-title">
                        {null === requestId ? (
                            thread.summary
                        ) : (
                            <Link as={RouterLink} to={`/requests/${requestId}`} aria-label={null === thread.title ? `Open request: ${thread.summary}` : undefined}>
                                {thread.title ?? 'Open request'}
                            </Link>
                        )}
                    </p>
                    <div className={styles.labels}>
                        <StatusLabel status={thread.status} />
                        <OutdatedLabel outdated={thread.outdated} />
                        <PlanToApproveLabel pending={thread.proposalPending} />
                        <SuggestionLabel pending={'pending' === thread.suggestion} />
                        <span className={styles.lines}>{linesText(thread.range)}</span>
                        {null !== thread.symbol && (
                            <code className={styles.symbol} data-testid="thread-symbol">
                                {thread.symbol}
                            </code>
                        )}
                    </div>
                </header>
            )}
            {null !== thread.carriedFrom && (
                <p className={styles.carriedFrom} data-testid="carried-from">
                    Carried from the{' '}
                    <Link as={RouterLink} to={`/requests/${thread.carriedFrom.requestId}`}>
                        source request
                    </Link>
                </p>
            )}
            <ol className={styles.comments}>
                {comments.map((comment) => {
                    const { proposal, suggestedDiff } = comment;
                    const body = VALUE_IN_CAPTION.includes(comment.type) ? null : comment.body;

                    return (
                        <ThreadComment
                            key={comment.key}
                            comment={{ ...comment, body }}
                            questionsOpen={thread.replyable && comment.key === thread.openQuestions?.key}
                            caption={caption(comment, thread)}
                            onQuote={thread.replyable && null !== body ? () => replyBox.current?.quote(body) : null}
                        >
                            {null !== proposal && <ProposalEntry proposal={proposal} requestId={requestId} detail={detail} />}
                            {null !== suggestedDiff && <SuggestedDiff diff={suggestedDiff} eventId={comment.key} requestId={requestId} detail={detail} />}
                        </ThreadComment>
                    );
                })}
            </ol>
            {!detail && null !== requestId && thread.suggestionButtons.length > 0 && (
                <div className={styles.decision}>
                    <SuggestionActions requestId={requestId} buttons={thread.suggestionButtons} text={comments.find(({ type }) => 'request.opened' === type)?.body ?? ''} />
                </div>
            )}
            {beforeReply}
            {null !== requestId && (
                <div className={styles.unsent}>
                    {thread.withdrawnQuestions.map(({ key, questions }) => (
                        <UnsentDraft key={key} title="The agent replaced these questions." questions={questions} draftKey={answersDraftKey(requestId, key)} />
                    ))}
                    {!thread.replyable && null !== thread.openQuestions && (
                        <UnsentDraft
                            key={thread.openQuestions.key}
                            title="The review closed before you sent these answers."
                            questions={thread.openQuestions.questions}
                            draftKey={answersDraftKey(requestId, thread.openQuestions.key)}
                        />
                    )}
                    {!thread.replyable && null !== draftKey && <UnsentDraft title="The review closed before you sent this reply." questions={null} draftKey={draftKey} />}
                    {!thread.replyable &&
                        NOTE_BUTTONS.filter((button) => 'dismiss_suggestion' !== button).map((button) => (
                            <UnsentDraft key={button} title={closedReviewNoteTitle(button)} questions={null} draftKey={noteDraftKey(requestId, button)} />
                        ))}
                    {/* A decided suggestion never shows "Dismiss" or "Edit and accept" again. */}
                    {null !== thread.suggestion && ('pending' !== thread.suggestion || !thread.replyable) && (
                        <>
                            <UnsentDraft
                                title={
                                    'pending' === thread.suggestion
                                        ? closedReviewNoteTitle('dismiss_suggestion')
                                        : `The suggestion was decided before you sent this note for "${NOTE_BUTTON_LABELS.dismiss_suggestion}".`
                                }
                                questions={null}
                                draftKey={noteDraftKey(requestId, 'dismiss_suggestion')}
                            />
                            <UnsentDraft
                                title={
                                    'pending' === thread.suggestion
                                        ? 'The review closed before you sent this text for "Edit and accept".'
                                        : 'The suggestion was decided before you sent this text for "Edit and accept".'
                                }
                                questions={null}
                                draftKey={acceptSuggestionDraftKey(requestId)}
                            />
                        </>
                    )}
                </div>
            )}
            {thread.replyable && null !== requestId && null !== thread.openQuestions && (
                <QuestionForm
                    key={thread.openQuestions.key}
                    label="Questions of the agent"
                    questions={thread.openQuestions.questions}
                    draftKey={answersDraftKey(requestId, thread.openQuestions.key)}
                    intent={(questions, answersKey): CommentIntent => ({ intent: 'reply', requestId, input: { body: '', questions }, draftKey: answersKey })}
                />
            )}
            {thread.replyable && (
                <div className={styles.reply}>
                    <CommentBox
                        ref={replyBox}
                        label="Reply"
                        submitLabel="Reply"
                        draftKey={draftKey}
                        onSubmit={reply}
                        error={replying ? null : (fetcher.data?.error ?? null)}
                        busy={replying}
                        actions={null !== pendingProposal && <ProposalDecision proposalEventId={pendingProposal.eventId} />}
                    />
                </div>
            )}
        </article>
    );
}

function answersDraftKey(requestId: Ulid, questionsKey: string): string {
    return `request:${requestId}:answers:${questionsKey}`;
}

function caption({ type, body }: CommentView, thread: ThreadView): string | undefined {
    if ('request.opened' === type && null !== thread.suggestion) {
        return 'suggested';
    }
    if ('request.retyped' === type) {
        return `changed the type to ${REQUEST_TYPE_NAMES[body as KnownRequestType] ?? body}`;
    }
    if ('request.regrouped' === type) {
        return null === body ? 'removed this from its group' : `moved this to the group ${body}`;
    }

    return 'request.suggestion_accepted' === type && null !== body ? 'accepted the suggestion with changes' : CAPTIONS[type];
}

function closedReviewNoteTitle(button: NoteButton): string {
    return `The review closed before you sent this note for "${NOTE_BUTTON_LABELS[button]}".`;
}

type ThreadCommentProps = {
    comment: CommentView;
    caption: string | undefined;
    /** Its questions show in the form above the reply box. */
    questionsOpen: boolean;
    onQuote: (() => void) | null;
    children?: ReactNode;
};

function ThreadComment({ comment, caption, questionsOpen, onQuote, children }: ThreadCommentProps) {
    const { author, pullRequestUrl } = comment;

    return (
        <li className={styles.comment} data-testid="thread-comment" aria-busy={comment.pending}>
            <div className={styles.meta}>
                <AuthorPicture author={author} />
                <strong>{author.name}</strong>
                {'agent' === author.kind && <Label variant="secondary">Agent</Label>}
                {comment.question && <Label variant="attention">Question</Label>}
                {undefined !== caption && <span className={styles.muted}>{caption}</span>}
                {comment.pending ? <span className={styles.muted}>Sending</span> : <RelativeTime datetime={comment.occurredAt} className={styles.muted} />}
                {null !== onQuote && (
                    <ActionMenu>
                        <ActionMenu.Anchor>
                            <IconButton icon={KebabHorizontalIcon} aria-label="Comment actions" variant="invisible" size="small" className={styles.menu} />
                        </ActionMenu.Anchor>
                        <ActionMenu.Overlay>
                            <ActionList>
                                <ActionList.Item onSelect={onQuote}>Quote reply</ActionList.Item>
                            </ActionList>
                        </ActionMenu.Overlay>
                    </ActionMenu>
                )}
            </div>
            {null !== pullRequestUrl && (
                <span className={styles.pullRequest}>
                    <Link href={pullRequestUrl} target="_blank" rel="noreferrer" data-testid="thread-pull-request">
                        {pullRequestUrl}
                    </Link>
                    <PullRequestStateLabel state={comment.pullRequestState} />
                </span>
            )}
            {null !== comment.body && (
                <Suspense fallback={<p className={styles.plain} data-markdown-pending="">{comment.body}</p>}>
                    <MarkdownBody markdown={comment.body} />
                </Suspense>
            )}
            {comment.questions.length > 0 && !questionsOpen && <QuestionList questions={comment.questions} />}
            {children}
        </li>
    );
}

function AuthorPicture({ author }: { author: Actor }) {
    if (null !== author.avatarUrl) {
        return <Avatar src={author.avatarUrl} alt="" size={20} />;
    }

    return 'agent' === author.kind ? <HubotIcon size={20} aria-hidden /> : <PersonIcon size={20} aria-hidden />;
}
