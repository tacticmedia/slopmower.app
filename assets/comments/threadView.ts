import type { Actor } from '../api/types/actor';
import type { DateTime, EventSeq, Proposal, ProposalState, PullRequestState, PullRequestUrl, Question, RequestStatus, SuggestionState, ThreadEntryType, Ulid, UnifiedDiff } from '../api/types/common';
import type { RequestThread } from '../api/types/lists';
import type { ThreadEntry } from '../api/types/thread-entry';
import type { CarriedFrom } from '../api/types/request-summary';
import type { LineRange } from '../code/lineHash';
import { type SuggestionButton, suggestionButtons } from '../requests/allowedActions';

/** A `request.proposed` entry and what became of it. */
export type ProposalView = {
    eventId: Ulid;
    seq: EventSeq;
    diff: UnifiedDiff | null;
    /** First match: `not_approved` for the pending proposal of a closed review, the state of the current proposal, the decision before the next proposal, `superseded`, `withdrawn`. */
    state: ProposalState | 'not_approved' | 'superseded' | 'withdrawn';
};

/** A thread entry with a body, a diff, or a pull request, or an entry of {@link BODILESS_TYPES}. */
export type CommentView = {
    key: string;
    type: ThreadEntryType;
    author: Actor;
    occurredAt: DateTime;
    /** Null for an entry of {@link BODILESS_TYPES}, a pull request link without a note, or answers without a comment. */
    body: string | null;
    pullRequestUrl: PullRequestUrl | null;
    /** The state of a pull request that is still linked, else `unknown`. */
    pullRequestState: PullRequestState;
    question: boolean;
    questions: Question[];
    /** Shown before the server confirms it. */
    pending: boolean;
    proposal: ProposalView | null;
    /** The diff that an agent attached to its suggestion, on the `request.opened` entry. */
    suggestedDiff: UnifiedDiff | null;
};

export type ThreadView = {
    key: string;
    /** Null until Q2 answers. */
    requestId: Ulid | null;
    title: string | null;
    summary: string;
    status: RequestStatus;
    outdated: boolean | null;
    /** Null for a file anchor. */
    range: LineRange | null;
    /** The FQN of a symbol anchor. */
    symbol: string | null;
    comments: CommentView[];
    replyable: boolean;
    /** The caller may approve the pending proposal. */
    decidable: boolean;
    /** A proposal of an open review is pending, and the turn is the user's. */
    proposalPending: boolean;
    /** Null for a request of the user. */
    suggestion: SuggestionState | null;
    /** The decisions on the pending suggestion that the caller may take. */
    suggestionButtons: SuggestionButton[];
    carriedFrom: CarriedFrom | null;
    /** The questions of the latest agent comment with questions, until a later user comment answers them (D107). */
    openQuestions: { key: string; questions: Question[] } | null;
    /** The agent comments with questions that a later agent comment with questions replaced (D124). */
    withdrawnQuestions: { key: string; questions: Question[] }[];
};

/** Entries that show without a body, a diff, or a pull request: their caption says what happened. */
const BODILESS_TYPES: readonly ThreadEntryType[] = ['request.proposal_approved', 'request.plan_required', 'request.plan_waived', 'request.suggestion_accepted', 'request.suggestion_dismissed', 'request.regrouped'];

/**
 * Entries without a body, a diff, or a pull request, such as a claim, are left out, except {@link BODILESS_TYPES}.
 */
export function threadView(request: RequestThread): ThreadView {
    const range = request.anchor?.range ?? null;
    // A reply is allowed in each request status of an open review, and no action in a closed one (AllowedActions).
    const reviewOpen = request.allowedActions.includes('reply');
    const comments: CommentView[] = [];

    for (const [index, entry] of request.thread.entries()) {
        if (null !== entry.body || null !== entry.diff || null !== entry.pullRequestUrl || BODILESS_TYPES.includes(entry.type)) {
            const body = '' === entry.body && entry.questions.length > 0 ? null : entry.body;
            comments.push({
                key: entry.eventId,
                type: entry.type,
                author: entry.actor,
                occurredAt: entry.occurredAt,
                body,
                pullRequestUrl: entry.pullRequestUrl,
                pullRequestState: request.pullRequests.find(({ url }) => url === entry.pullRequestUrl)?.state ?? 'unknown',
                question: entry.question,
                questions: entry.questions,
                pending: false,
                proposal: 'request.proposed' === entry.type ? proposalView(entry, request.thread.slice(index + 1), request.proposal, reviewOpen) : null,
                suggestedDiff: 'request.opened' === entry.type ? entry.diff : null,
            });
        }
    }

    return {
        key: request.id,
        requestId: request.id,
        title: request.title,
        summary: request.summary,
        status: request.status,
        outdated: request.outdated,
        range: null === range ? null : { start: range.startLine, end: range.endLine },
        symbol: request.anchor?.symbol?.fqn ?? null,
        comments,
        replyable: reviewOpen,
        decidable: request.allowedActions.includes('approve_proposal'),
        proposalPending: reviewOpen && 'pending' === request.proposal?.state && 'user' === request.awaiting,
        suggestion: request.suggestion,
        suggestionButtons: suggestionButtons(request.allowedActions),
        carriedFrom: request.carriedFrom,
        openQuestions: openQuestions(request.thread),
        withdrawnQuestions: withdrawnQuestions(request.thread),
    };
}

/** The agent comments that ask questions and the user comments that answer them. */
function withQuestions(thread: readonly ThreadEntry[]): ThreadEntry[] {
    return thread.filter(({ type, questions }) => 'request.commented' === type && questions.length > 0);
}

function openQuestions(thread: readonly ThreadEntry[]): ThreadView['openQuestions'] {
    const asked = withQuestions(thread).at(-1);

    return undefined !== asked && 'agent' === asked.actor.kind ? { key: asked.eventId, questions: asked.questions } : null;
}

function withdrawnQuestions(thread: readonly ThreadEntry[]): ThreadView['withdrawnQuestions'] {
    const asked = withQuestions(thread);

    return asked.filter(({ actor }, index) => 'agent' === actor.kind && 'agent' === asked[index + 1]?.actor.kind).map(({ eventId, questions }) => ({ key: eventId, questions }));
}

function proposalView(entry: ThreadEntry, laterEntries: readonly ThreadEntry[], current: Proposal | null, reviewOpen: boolean): ProposalView {
    const state = current?.eventId === entry.eventId ? current.state : laterState(laterEntries);

    return { eventId: entry.eventId, seq: entry.seq, diff: entry.diff, state: 'pending' === state && !reviewOpen ? 'not_approved' : state };
}

/**
 * A decision always names the pending proposal, which is the latest earlier one, so the thread order is enough.
 */
function laterState(laterEntries: readonly ThreadEntry[]): ProposalView['state'] {
    for (const { type } of laterEntries) {
        switch (type) {
            case 'request.proposal_approved':
                return 'approved';
            case 'request.proposal_rejected':
                return 'rejected';
            case 'request.proposed':
                return 'superseded';
        }
    }

    return 'withdrawn';
}

let pendingCount = 0;

export function pendingComment(type: ThreadEntryType, body: string, author: Actor): CommentView {
    pendingCount += 1;

    return { key: `pending-${pendingCount}`, type, author, occurredAt: new Date().toISOString(), body, pullRequestUrl: null, pullRequestState: 'unknown', question: false, questions: [], pending: true, proposal: null, suggestedDiff: null };
}

export function linesText(range: LineRange | null): string {
    if (null === range) {
        return 'File';
    }

    return range.start === range.end ? `Line ${range.start}` : `Lines ${range.start} to ${range.end}`;
}
