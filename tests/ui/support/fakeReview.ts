import type { Actor } from '../../../assets/api/types/actor';
import type { Anchor, AnchorInput } from '../../../assets/api/types/anchor';
import type { Blame } from '../../../assets/api/types/blame';
import type { CommitLink } from '../../../assets/api/types/commit-link';
import type { ActorKind, Awaiting, OrphanReason, Proposal, PullRequestState, Question, RequestStatus, RequestType, Resolution, SuggestionState, ThreadEntryType } from '../../../assets/api/types/common';
import type { Draft } from '../../../assets/api/types/draft';
import type { FileContent } from '../../../assets/api/types/file-content';
import type { RequestThread } from '../../../assets/api/types/lists';
import type {
    AcceptSuggestionInput,
    ApproveProposalInput,
    CloseReviewInput,
    CommentInput,
    CreateDraftInput,
    DismissSuggestionInput,
    GroupInput,
    OpenRequestInput,
    OptionalNoteInput,
    PlanRequirementInput,
    RequiredNoteInput,
    SubmitDraftsInput,
    TitleInput,
    TypeInput,
    UpdateDraftInput,
    ViewedFileInput,
    WontDoInput,
} from '../../../assets/api/types/inputs';
import type { Request } from '../../../assets/api/types/request';
import type { Review } from '../../../assets/api/types/review';
import type { Symbol as CodeSymbol } from '../../../assets/api/types/symbol';
import type { TreeEntry } from '../../../assets/api/types/tree-entry';
import { AGENT, blameContributor, codeToken, commandResult, newId, now, request as openedRequest, requestSummary, review as reviewBuilder, sha1, snapshot, threadEntry, USER, userActions } from './builders';
import { codeViewFiles, codeViewSymbols, type FileSet } from './files';
import { type ApiCall, apiError, json, type MockApi, type MockResponse, noContent, text } from './mockApi';

type StoredFile = { content: FileContent; bytes: string; lines: string[] };

export type FakeReviewOptions = {
    review?: Partial<Review>;
    files?: FileSet;
    symbols?: Record<string, CodeSymbol[]>;
    /** D114: V7 leaves out what needs the blob, V8 and V9 answer `code_in_browser`, and R11 gives a token. */
    browserOnly?: boolean;
};

/** The fields of `RequestState` that `awaiting`, `closed`, and `allowedActions` derive from. */
type Tracking = {
    statusBeforeClaim: RequestStatus | null;
    wontDoBy: ActorKind | null;
    lastUserCommentSeq: number | null;
    lastAgentEventSeq: number | null;
    lastAgentEventIsQuestion: boolean;
};

type Transition = {
    status?: RequestStatus;
    resolution?: Resolution | null;
    proposal?: Proposal | null;
    requireApproval?: boolean;
    suggestion?: SuggestionState;
    title?: string;
    body?: string;
    type?: RequestType;
    group?: string | null;
};

type ThreadEntry = Request['thread'][number];

const LANGUAGES: Record<string, string> = { php: 'php', md: 'markdown', ts: 'typescript' };

/** The V7 languages that V9 parses. */
const SYMBOL_LANGUAGES: ReadonlySet<string | null> = new Set(['php', 'javascript', 'jsx', 'typescript', 'tsx', 'python', 'go', 'rust', 'java', 'csharp', 'ruby', 'shellscript', 'scala', 'zig', 'lua', 'twig']);

/** The `allowedActions` value of each command path of Q4, Q11 to Q13, Q15, Q18, and Q21 to Q25. */
const COMMAND_ACTIONS: Record<string, string> = {
    comments: 'reply',
    title: 'set_title',
    type: 'set_type',
    group: 'set_group',
    'wont-do': 'mark_wont_do',
    'approve-proposal': 'approve_proposal',
    'plan-requirement': 'set_plan_requirement',
    'accept-suggestion': 'accept_suggestion',
    'dismiss-suggestion': 'dismiss_suggestion',
};

function compare(a: string, b: string): number {
    return a < b ? -1 : a > b ? 1 : 0;
}

/** The `sort` orders of Q1. The IDs of `newId()` grow, so `id` order is creation order. */
const REQUEST_ORDERS: Record<string, (a: Request, b: Request) => number> = {
    created: (a, b) => compare(a.id, b.id),
    updated: (a, b) => compare(b.updatedAt, a.updatedAt) || compare(a.id, b.id),
    path: (a, b) => compare(a.anchor?.path ?? '', b.anchor?.path ?? '') || (a.anchor?.range?.startLine ?? 0) - (b.anchor?.range?.startLine ?? 0) || compare(a.id, b.id),
};

/** Rules 1 to 5 of architecture section 6, as `AwaitingPolicy` applies them. A proposal decision and a suggestion accept are user messages. */
function awaitingOf(status: RequestStatus, closed: boolean, tracking: Tracking, proposal: Proposal | null, suggestion: SuggestionState | null): Awaiting {
    if (closed) {
        return 'none';
    }
    if (null !== tracking.lastUserCommentSeq && tracking.lastUserCommentSeq > (tracking.lastAgentEventSeq ?? 0)) {
        return 'agent';
    }
    if (tracking.lastAgentEventIsQuestion || 'pending' === proposal?.state || 'pending' === suggestion) {
        return 'user';
    }

    return 'ready_for_review' === status || 'wont_do' === status ? 'user' : 'agent';
}

/** One review of the docs/specs REST API in memory: V3, V4, V6 to V9, V11 to V13, Q1 to Q4, Q6, Q11 to Q13, Q15, Q18, Q21 to Q23, and D1 to D5, for the user of `me.local-user.json`. */
export class FakeReview {
    review: Review;
    requests: Request[] = [];
    drafts: Draft[] = [];
    viewedPaths: string[] = [];
    /** The entries of a V6 page, so a test can show a directory with more entries than one page. */
    treePageEntries = 1000;
    /** V17 by path. A renderable file without an entry has one commit for all its lines. */
    readonly blames = new Map<string, Pick<Blame, 'ignoreRevsFile' | 'ranges' | 'commits' | 'contributors'>>();
    deleted = false;
    readonly #files = new Map<string, StoredFile>();
    readonly #symbols: Record<string, CodeSymbol[]>;
    readonly #browserOnly: boolean;
    readonly #draftAnchors = new Map<string, AnchorInput | null>();
    readonly #tracking = new Map<string, Tracking>();
    #seq: number;

    constructor(api: MockApi, options: FakeReviewOptions = {}) {
        this.review = reviewBuilder({ id: newId(), ...options.review });
        this.#seq = this.review.lastEventSeq;
        this.#symbols = options.symbols ?? codeViewSymbols();
        this.#browserOnly = options.browserOnly ?? false;
        for (const [path, content] of Object.entries(options.files ?? codeViewFiles())) {
            this.#files.set(path, this.#storedFile(path, content));
        }
        this.#register(api);
        this.#registerRequests(api);
    }

    get id(): string {
        return this.review.id;
    }

    /** The bytes of a blob of the review commit, for the GitHub of Browser only. */
    blob(blobSha: string): string | undefined {
        return [...this.#files.values()].find(({ content }) => content.blobSha === blobSha)?.bytes;
    }

    fileUrl(path: string, hash = ''): string {
        return `/reviews/${this.id}/files/${path}${hash}`;
    }

    seedLines(path: string, startLine: number, endLine: number, body: string, title: string | null = null): Request {
        return this.#openRequest({ kind: startLine === endLine ? 'line' : 'range', path, range: { startLine, endLine } }, body, null, false, title);
    }

    seedSymbol(path: string, fqn: string, body: string): Request {
        return this.#openRequest({ kind: 'symbol', path, symbol: { fqn } }, body);
    }

    seedGeneral(body: string, requireApproval = false, title: string | null = null, type: RequestType = 'change', group: string | null = null): Request {
        return this.#openRequest(null, body, null, requireApproval, title, type, group);
    }

    /** A D2 draft, as if the user had written it earlier. */
    seedDraft(input: CreateDraftInput): Draft {
        return this.#createDraft(input);
    }

    close(note: string | null = null): void {
        this.review = { ...this.review, state: 'closed', closedAt: now(), closedBy: USER, closeNote: note };
        this.drafts = [];
    }

    agentClaims(id: string): void {
        this.#apply(id, this.#entry('request.claimed', AGENT, null, 'in_progress'), { status: 'in_progress' });
    }

    agentLinks(id: string, commit: CommitLink): void {
        const current = this.#apply(id, { ...this.#entry('commit.linked', AGENT, commit.note, 'in_progress'), commitSha: commit.commitSha });
        this.requests[this.requests.indexOf(current)] = { ...current, commits: [...current.commits, commit], commitCount: current.commitCount + 1 };
    }

    /** The state stays `unknown` until {@link githubChangesPullRequest}. */
    agentLinksPullRequest(id: string, url: string, note: string | null = null): void {
        const current = this.#apply(id, { ...this.#entry('pull_request.linked', AGENT, note, this.find(id).status), pullRequestUrl: url });
        this.requests[this.requests.indexOf(current)] = {
            ...current,
            pullRequestUrls: [...current.pullRequestUrls, url],
            pullRequests: [...current.pullRequests, { url, state: 'unknown', title: null }],
        };
    }

    agentUnlinksPullRequest(id: string, url: string): void {
        const current = this.#apply(id, { ...this.#entry('pull_request.unlinked', AGENT, null, this.find(id).status), pullRequestUrl: url });
        this.requests[this.requests.indexOf(current)] = {
            ...current,
            pullRequestUrls: current.pullRequestUrls.filter((linked) => linked !== url),
            pullRequests: current.pullRequests.filter((linked) => linked.url !== url),
        };
    }

    /** A read or a `pull_request` delivery: every request that links the URL shows the new state. */
    githubChangesPullRequest(url: string, state: Exclude<PullRequestState, 'unknown'>, title: string): void {
        this.requests = this.requests.map((request) => ({
            ...request,
            pullRequests: request.pullRequests.map((linked) => (linked.url === url ? { url, state, title } : linked)),
        }));
    }

    agentMarksReady(id: string, note: string): void {
        this.#apply(id, this.#entry('request.ready_for_review', AGENT, note, 'ready_for_review'), { status: 'ready_for_review', resolution: 'fixed' });
    }

    /** Q11 of the claiming agent: the user verifies or reopens the request. */
    agentMarksWontDo(id: string, reason: string): void {
        this.#apply(id, this.#entry('request.wont_do', AGENT, reason, 'wont_do'), { status: 'wont_do', resolution: 'wont_do' });
    }

    agentAsks(id: string, body: string, questions: Question[] = []): void {
        this.#apply(id, { ...this.#entry('request.commented', AGENT, body, this.find(id).status), question: true, questions });
    }

    /** A new proposal replaces the current one. */
    agentProposes(id: string, plan: string, diff: string | null = null): ThreadEntry {
        const entry = { ...this.#entry('request.proposed', AGENT, plan, 'in_progress'), diff };
        this.#apply(id, entry, { proposal: { eventId: entry.eventId, state: 'pending' } });

        return entry;
    }

    /** Q20: a pending suggestion of the agent. */
    agentSuggests(input: AnchorInput | null, title: string, body: string, diff: string | null = null): Request {
        const opened = this.#openRequest(input, body, null, false, title);
        this.#trackingOf(opened.id).lastAgentEventSeq = opened.lastEventSeq;
        const suggested: Request = { ...opened, author: AGENT, suggestion: 'pending', awaiting: 'user', thread: opened.thread.map((entry) => ({ ...entry, actor: AGENT, diff })) };
        this.requests[this.requests.indexOf(opened)] = suggested;

        return suggested;
    }

    /** A location recompute after a default-branch commit changed the anchored lines. */
    markOutdated(id: string, targetSha: string): void {
        const current = this.find(id);
        if (null === current.anchor) {
            throw new Error(`The request ${id} is general and has no location.`);
        }
        const { path, range } = current.anchor;
        this.requests[this.requests.indexOf(current)] = { ...current, outdated: true, location: { target: 'default_branch', targetSha, status: 'changed', path, range, confidence: 0.8, reason: null } };
    }

    /** A location recompute after a default-branch commit removed the anchored lines or file. */
    markOrphaned(id: string, targetSha: string, reason: OrphanReason): void {
        const current = this.find(id);
        this.requests[this.requests.indexOf(current)] = { ...current, outdated: true, location: { target: 'default_branch', targetSha, status: 'orphaned', path: null, range: null, confidence: 0, reason } };
    }

    find(id: string): Request {
        const found = this.requests.find((request) => request.id === id);
        if (undefined === found) {
            throw new Error(`The review has no request ${id}.`);
        }

        return found;
    }

    #owns(requestId: string): boolean {
        return this.requests.some((request) => request.id === requestId);
    }

    /** The request as Q3 shows it to the user now. */
    #present(request: Request): Request {
        const allowedActions = 'closed' === this.review.state ? [] : userActions(request.status, this.#trackingOf(request.id).wontDoBy, request.proposal, request.suggestion);

        return { ...request, reviewState: this.review.state, allowedActions, delivery: this.review.delivery, capabilities: this.review.capabilities };
    }

    #openRequest(input: AnchorInput | null, body: string, batchId: string | null = null, requireApproval = false, title: string | null = null, type: RequestType = 'change', group: string | null = null): Request {
        const seq = ++this.#seq;
        const opened = openedRequest(this.review, null === input ? null : this.#anchor(input), body, seq, requireApproval, title, type, group);
        const [entry] = opened.thread;
        const request = undefined === entry ? opened : { ...opened, thread: [{ ...entry, batchId }] };
        this.requests.push(request);
        this.#tracking.set(request.id, { statusBeforeClaim: null, wontDoBy: null, lastUserCommentSeq: null, lastAgentEventSeq: null, lastAgentEventIsQuestion: false });

        return request;
    }

    #trackingOf(id: string): Tracking {
        const tracking = this.#tracking.get(id);
        if (undefined === tracking) {
            throw new Error(`The review has no request ${id}.`);
        }

        return tracking;
    }

    /**
     * Appends the thread entry and applies the transition as `RequestReducer` does. `claimedBy` lives only in
     * `in_progress`; `closed` and `awaiting` are derived. Release, won't do, and reopen set the proposal to null. Reopen
     * accepts a dismissed suggestion.
     */
    #apply(id: string, entry: ThreadEntry, transition: Transition = {}): Request {
        const current = this.find(id);
        const tracking = this.#trackingOf(id);
        const status = transition.status ?? current.status;
        if ('in_progress' === status && 'in_progress' !== current.status) {
            tracking.statusBeforeClaim = current.status;
        }
        tracking.wontDoBy = 'wont_do' !== status ? null : 'wont_do' === transition.status ? entry.actor.kind : tracking.wontDoBy;
        // A pull request link or unlink and a retitle are no agent events for the `awaiting` rules.
        if ('agent' === entry.actor.kind && !['pull_request.linked', 'pull_request.unlinked', 'request.retitled'].includes(entry.type)) {
            tracking.lastAgentEventSeq = entry.seq;
            tracking.lastAgentEventIsQuestion = 'request.commented' === entry.type && entry.question;
        } else if ('user' === entry.actor.kind && ['request.commented', 'request.proposal_approved', 'request.proposal_rejected', 'request.suggestion_accepted'].includes(entry.type)) {
            tracking.lastUserCommentSeq = entry.seq;
        }
        const closed = 'verified' === status || ('wont_do' === status && 'user' === tracking.wontDoBy);
        const proposalEnds = ['request.released', 'request.wont_do', 'request.reopened'].includes(entry.type);
        const proposal = proposalEnds ? null : undefined === transition.proposal ? current.proposal : transition.proposal;
        const suggestion = 'request.reopened' === entry.type && 'dismissed' === current.suggestion ? 'accepted' : (transition.suggestion ?? current.suggestion);
        const claim = 'in_progress' === status ? { claimedBy: current.claimedBy ?? entry.actor, claimedAt: current.claimedAt ?? entry.occurredAt } : { claimedBy: null, claimedAt: null };
        const title = transition.title ?? current.title;
        const next = {
            ...current,
            ...claim,
            title,
            summary: title ?? current.summary,
            status,
            closed,
            proposal,
            suggestion,
            awaiting: awaitingOf(status, closed, tracking, proposal, suggestion),
            resolution: undefined === transition.resolution ? current.resolution : transition.resolution,
            requireApproval: transition.requireApproval ?? current.requireApproval,
            body: transition.body ?? current.body,
            type: transition.type ?? current.type,
            group: undefined === transition.group ? current.group : transition.group,
            commentCount: current.commentCount + ('request.commented' === entry.type ? 1 : 0),
            thread: [...current.thread, entry],
            updatedAt: entry.occurredAt,
            lastEventSeq: entry.seq,
        } as Request;
        this.requests[this.requests.indexOf(current)] = next;

        return next;
    }

    /** The user commands of the request detail. */
    command(id: string, command: string, input: unknown): Request {
        const { status } = this.find(id);
        switch (command) {
            case 'comments': {
                const { body, questions = [] } = input as CommentInput;

                return this.#apply(id, {
                    ...this.#entry('request.commented', USER, body, status),
                    questions: questions.map(({ question, detail = null, answer = null }) => ({ question, detail, answer })),
                });
            }
            case 'reopen':
                return this.#apply(id, this.#entry('request.reopened', USER, (input as RequiredNoteInput).note, 'reopened'), { status: 'reopened', resolution: null });
            case 'wont-do':
                return this.#apply(id, this.#entry('request.wont_do', USER, (input as WontDoInput).reason, 'wont_do'), { status: 'wont_do', resolution: 'wont_do' });
            case 'release': {
                const before = this.#trackingOf(id).statusBeforeClaim ?? 'open';

                return this.#apply(id, this.#entry('request.released', USER, (input as OptionalNoteInput).note ?? null, before), { status: before });
            }
            case 'verify':
                return this.#apply(id, this.#entry('request.verified', USER, (input as OptionalNoteInput).note ?? null, 'verified'), { status: 'verified' });
            case 'approve-proposal': {
                const { proposalEventId, note } = input as ApproveProposalInput;

                return this.#apply(id, this.#entry('request.proposal_approved', USER, note ?? null, status), { proposal: { eventId: proposalEventId, state: 'approved' } });
            }
            case 'plan-requirement': {
                const { requireApproval } = input as PlanRequirementInput;
                if (requireApproval === this.find(id).requireApproval) {
                    throw new Error('The fake changes the plan requirement only to the other value.');
                }

                return this.#apply(id, this.#entry(requireApproval ? 'request.plan_required' : 'request.plan_waived', USER, null, status), { requireApproval });
            }
            case 'accept-suggestion': {
                const { requireApproval, body } = input as AcceptSuggestionInput;

                return this.#apply(id, this.#entry('request.suggestion_accepted', USER, body ?? null, status), { suggestion: 'accepted', requireApproval: requireApproval ?? undefined, body: body ?? undefined });
            }
            case 'dismiss-suggestion':
                return this.#apply(id, this.#entry('request.suggestion_dismissed', USER, (input as DismissSuggestionInput).note ?? null, 'wont_do'), {
                    status: 'wont_do',
                    resolution: 'wont_do',
                    suggestion: 'dismissed',
                });
            case 'title': {
                const title = (input as TitleInput).title.trim();
                if (title === this.find(id).title) {
                    throw new Error('The fake changes the title only to a new one.');
                }

                return this.#apply(id, this.#entry('request.retitled', USER, title, status), { title });
            }
            case 'type': {
                const { type } = input as TypeInput;
                if (type === this.find(id).type) {
                    throw new Error('The fake changes the type only to another one.');
                }
                const retyped = this.#apply(id, this.#entry('request.retyped', USER, type, status), { type });

                return 'question' === type && retyped.requireApproval ? this.#apply(id, this.#entry('request.plan_waived', USER, null, status), { requireApproval: false }) : retyped;
            }
            case 'group': {
                const { group } = input as GroupInput;
                if (group === this.find(id).group) {
                    throw new Error('The fake changes the group only to another one.');
                }

                return this.#apply(id, this.#entry('request.regrouped', USER, group, status), { group });
            }
            default:
                throw new Error(`The fake knows no command ${command}.`);
        }
    }

    #commandResult(request: Request, status: number): MockResponse {
        return json('request-command-result.schema.json', commandResult(this.#present(request)), status);
    }

    #entry(type: ThreadEntryType, actor: Actor, body: string | null, statusAfter: RequestStatus): ThreadEntry {
        return threadEntry(++this.#seq, type, actor, body, statusAfter);
    }

    #storedFile(path: string, content: string | null): StoredFile {
        const bytes = content ?? '\x89PNG\r\n\x1a\n';
        const lines = null === content ? [] : content.split('\n');
        if (null !== content && content.endsWith('\n')) {
            lines.pop();
        }

        const unread = this.#browserOnly ? { binary: null, renderable: null, lineCount: null, symlinkTarget: null, rawUrl: null } : {};

        return {
            bytes,
            lines,
            content: {
                reviewId: this.id,
                commitSha: this.review.commitSha,
                path,
                blobSha: sha1(bytes),
                mode: '100644',
                type: 'file',
                sizeBytes: bytes.length,
                language: LANGUAGES[path.slice(path.lastIndexOf('.') + 1)] ?? null,
                binary: null === content,
                tooLarge: false,
                renderable: null !== content,
                lineCount: null === content ? null : lines.length,
                symlinkTarget: null,
                rawUrl: `/api/v1/reviews/${this.id}/raw?path=${encodeURIComponent(path)}`,
                ...unread,
            },
        };
    }

    /** V7 to V9 answer 404 for a path that the review commit lacks. */
    #withFile(query: URLSearchParams, respond: (file: StoredFile) => MockResponse): MockResponse {
        const path = query.get('path') ?? '';
        const file = this.#files.get(path);

        return undefined === file ? apiError(404, 'not_found', `No file ${path} exists at the review commit.`) : respond(file);
    }

    #file(path: string | null): StoredFile {
        const file = null === path ? undefined : this.#files.get(path);
        if (undefined === file) {
            throw new Error(`The review has no file ${String(path)}.`);
        }

        return file;
    }

    #anchor(input: AnchorInput): Anchor {
        const file = this.#file(input.path);
        const base = { path: input.path, commitSha: this.review.commitSha, blobSha: file.content.blobSha };

        if ('file' === input.kind) {
            return { ...base, kind: 'file', range: null, symbol: null, snapshot: null };
        }
        if ('symbol' === input.kind) {
            const symbol = this.#symbols[input.path]?.find(({ fqn }) => fqn === input.symbol.fqn);
            const language = file.content.language;
            if (undefined === symbol || null === language) {
                throw new Error(`The file ${input.path} has no symbol ${input.symbol.fqn}.`);
            }

            return { ...base, kind: 'symbol', range: symbol.range, symbol: { language, kind: symbol.kind, fqn: symbol.fqn }, snapshot: snapshot(file.lines, symbol.range) };
        }

        return { ...base, kind: input.kind, range: input.range, symbol: null, snapshot: this.#browserOnly ? null : snapshot(file.lines, input.range) };
    }

    #blame(content: FileContent, lineCount: number): Blame {
        const commit = { sha: this.review.commitSha, authorName: 'Ada Lovelace', authoredAt: now(-30 * 86_400), summary: 'Add the file', contributorIndex: 0, htmlUrl: null };
        const own = this.blames.get(content.path) ?? {
            ignoreRevsFile: false,
            ranges: 0 === lineCount ? [] : [{ startLine: 1, endLine: lineCount, commitSha: commit.sha }],
            commits: 0 === lineCount ? [] : [commit],
            contributors: 0 === lineCount ? [] : [blameContributor(commit.authorName)],
        };

        return { reviewId: this.id, commitSha: this.review.commitSha, path: content.path, blobSha: content.blobSha, ...own };
    }

    #tree(dir: string): TreeEntry[] {
        const prefix = '' === dir ? '' : `${dir}/`;
        const directories = new Set<string>();
        const files: string[] = [];
        for (const path of this.#files.keys()) {
            const rest = path.startsWith(prefix) ? path.slice(prefix.length) : null;
            if (null !== rest) {
                const slash = rest.indexOf('/');
                if (-1 === slash) {
                    files.push(path);
                } else {
                    directories.add(`${prefix}${rest.slice(0, slash)}`);
                }
            }
        }
        const name = (path: string): string => path.slice(path.lastIndexOf('/') + 1);

        return [
            ...[...directories].sort().map((path): TreeEntry => ({ path, name: name(path), type: 'directory', mode: '040000', sha: sha1(path), sizeBytes: null })),
            ...files.sort().map((path): TreeEntry => {
                const { content } = this.#file(path);

                return { path, name: name(path), type: 'file', mode: '100644', sha: content.blobSha, sizeBytes: content.sizeBytes };
            }),
        ];
    }

    #presentReview(): Review {
        const count = (match: (request: Request) => boolean): number => this.requests.filter(match).length;
        const byStatus = Object.fromEntries((['open', 'in_progress', 'ready_for_review', 'verified', 'reopened', 'wont_do'] as const).map((status) => [status, count((request) => request.status === status)]));
        const byAwaiting = Object.fromEntries((['agent', 'user', 'none'] as const).map((awaiting) => [awaiting, count((request) => request.awaiting === awaiting)]));
        const counts = { total: this.requests.length, byStatus, byAwaiting, outdated: count((request) => true === request.outdated) } as Review['counts'];

        return { ...this.review, counts, lastEventSeq: this.#seq };
    }

    #closedError(): MockResponse | null {
        return 'closed' === this.review.state ? apiError(409, 'review_closed', `Review ${this.id} is closed.`, { reviewId: this.id, closedAt: this.review.closedAt }) : null;
    }

    #register(api: MockApi): void {
        const ours = (handler: (call: ApiCall) => MockResponse) => (call: ApiCall) => (call.params.reviewId === this.id && !this.deleted ? handler(call) : undefined);
        const base = '/api/v1/reviews/:reviewId';

        api.on('GET', base, ours(() => json('review.schema.json', this.#presentReview())));
        api.on('GET', `${base}/drafts`, ours(() => json('lists.schema.json#/$defs/DraftList', { reviewId: this.id, items: this.drafts })));
        // The catch-up of a live connection: the events stay out, and the cursor says whether there were any.
        api.on('GET', `${base}/updates`, ours(({ query }) =>
            json('updates-page.schema.json', { reviewId: this.id, reviewState: this.review.state, cursor: Math.max(Number(query.get('cursor') ?? 0), this.#seq), hasMore: false, awaitingTotal: 0, requests: [], reviewEvents: [] }),
        ));
        api.on('GET', `${base}/viewed-files`, ours(() => this.#viewedFiles()));
        api.on('PUT', `${base}/viewed-files`, ours(({ body }) => {
            const closed = this.#closedError();
            if (null !== closed) {
                return closed;
            }
            const { path, viewed } = body as ViewedFileInput;
            this.viewedPaths = viewed ? [...new Set([...this.viewedPaths, path])] : this.viewedPaths.filter((known) => known !== path);

            return this.#viewedFiles();
        }));
        api.on('GET', `${base}/tree`, ours(({ query }) => {
            const dir = query.get('dir') ?? '';
            const items = this.#tree(dir);
            const nextCursor = items.length > this.treePageEntries ? 'next-page' : null;

            return json('lists.schema.json#/$defs/TreeListing', { reviewId: this.id, commitSha: this.review.commitSha, dir, recursive: false, items: items.slice(0, this.treePageEntries), nextCursor });
        }));
        api.on('GET', `${base}/file`, ours(({ query }) => this.#withFile(query, ({ content }) => json('file-content.schema.json', content))));
        api.on('GET', `${base}/raw`, ours(({ query }) => this.#withFile(query, ({ bytes }) => text(bytes))));
        api.on('GET', `${base}/blame`, ours(({ query }) => this.#withFile(query, ({ content, lines }) => (content.renderable ? json('blame.schema.json', this.#blame(content, lines.length)) : apiError(422, 'invalid_input', 'Must name a renderable file.', { violations: [{ field: 'path', message: 'Must name a renderable file.' }] })))));
        api.on('GET', `${base}/symbols`, ours(({ query }) =>
            this.#withFile(query, ({ content }) => {
                const language = SYMBOL_LANGUAGES.has(content.language) ? content.language : null;

                return json('lists.schema.json#/$defs/SymbolList', { reviewId: this.id, path: content.path, blobSha: content.blobSha, language, parseError: false, items: null === language ? [] : (this.#symbols[content.path] ?? []) });
            }),
        ));
        api.on('POST', `${base}/requests`, ours(({ body }) => {
            const { anchor, title, body: comment, requireApproval, type, group } = body as OpenRequestInput;

            return this.#closedError() ?? json('request.schema.json', this.#present(this.#openRequest(anchor ?? null, comment, null, requireApproval ?? false, title?.trim() ?? null, type ?? 'change', group?.trim() ?? null)), 201);
        }));
        api.on('POST', `${base}/drafts`, ours(({ body }) => this.#closedError() ?? json('draft.schema.json', this.#createDraft(body as CreateDraftInput), 201)));
        api.on('POST', `${base}/drafts/submit`, ours(({ body }) => this.#closedError() ?? this.#submitDrafts(body as SubmitDraftsInput)));
        api.on('POST', `${base}/close`, ours(({ body }) => {
            const closed = this.#closedError();
            if (null !== closed) {
                return closed;
            }
            this.close((body as CloseReviewInput).note ?? null);

            return json('review.schema.json', this.#presentReview());
        }));
        api.on('DELETE', base, ours(() => {
            this.deleted = true;

            return noContent();
        }));
        api.on('PATCH', '/api/v1/drafts/:draftId', (call) =>
            this.#withDraft(call, (draft) => {
                const closed = this.#closedError();
                if (null !== closed) {
                    return closed;
                }
                const { title, body, requireApproval, type, group, anchor } = call.body as UpdateDraftInput;
                if (null != requireApproval && 'reply' === draft.kind) {
                    return apiError(422, 'invalid_input', 'Only a new request asks for a plan first.', { violations: [{ field: 'requireApproval', message: 'Only a new request asks for a plan first.' }] });
                }
                if (null != type && 'reply' === draft.kind) {
                    return apiError(422, 'invalid_input', 'Only a new request has a type.', { violations: [{ field: 'type', message: 'Only a new request has a type.' }] });
                }
                if (null != group && 'reply' === draft.kind) {
                    return apiError(422, 'invalid_input', 'Only a new request has a group.', { violations: [{ field: 'group', message: 'Only a new request has a group.' }] });
                }
                if (null != anchor && 'reply' === draft.kind) {
                    return apiError(422, 'invalid_input', 'Only a new request has an anchor.', { violations: [{ field: 'anchor', message: 'Only a new request has an anchor.' }] });
                }
                // D3 replaces the title and the group with the body.
                const updated = { ...draft, title: title?.trim() ?? null, body, requireApproval: requireApproval ?? draft.requireApproval, type: type ?? draft.type, group: group?.trim() ?? null, anchor: null == anchor ? draft.anchor : this.#anchor(anchor), updatedAt: now() } as Draft;
                this.drafts = this.drafts.map((known) => (known.id === draft.id ? updated : known));

                return json('draft.schema.json', updated);
            }),
        );
        // D4 also works on a closed review.
        api.on('DELETE', '/api/v1/drafts/:draftId', (call) =>
            this.#withDraft(call, (draft) => {
                this.drafts = this.drafts.filter((known) => known.id !== draft.id);

                return noContent();
            }),
        );

        if (this.#browserOnly) {
            const inBrowser = () => apiError(409, 'repository_unavailable', 'The repository is unavailable: code_in_browser.', { repositoryId: this.review.repositoryId, reason: 'code_in_browser' });
            api.on('GET', `${base}/raw`, ours(inBrowser));
            api.on('GET', `${base}/symbols`, ours(inBrowser));
            api.on('POST', '/api/v1/repositories/:repositoryId/code-token', ({ params }) => (params.repositoryId === this.review.repositoryId ? json('lists.schema.json#/$defs/CodeToken', codeToken()) : undefined));
        }
    }

    #registerRequests(api: MockApi): void {
        api.on('GET', '/api/v1/reviews/:reviewId/requests', ({ params, query }) => (params.reviewId === this.id && !this.deleted ? this.#requestPage(query) : undefined));
        api.on('GET', '/api/v1/requests/:requestId', ({ params }) => {
            const { requestId = '' } = params;

            return this.#owns(requestId) ? json('request.schema.json', this.#present(this.find(requestId))) : undefined;
        });
        api.on('POST', '/api/v1/requests/:requestId/:command', ({ params, body }) => {
            const { requestId = '', command = '' } = params;
            if (!this.#owns(requestId)) {
                return undefined;
            }
            const current = this.#present(this.find(requestId));
            const action = COMMAND_ACTIONS[command] ?? command;
            const decision = body as Partial<ApproveProposalInput>;
            if ('pending' === current.proposal?.state && 'approve-proposal' === command && decision.proposalEventId !== current.proposal.eventId) {
                return apiError(422, 'invalid_input', 'Is not the current proposal.', { violations: [{ field: 'proposalEventId', message: 'Is not the current proposal.' }] });
            }

            if (!current.allowedActions.includes(action)) {
                return (
                    this.#closedError() ??
                    apiError(409, 'invalid_transition', `The request is ${current.status}.`, { requestId, action, status: current.status, claimedBy: current.claimedBy, allowedActions: current.allowedActions })
                );
            }

            return this.#commandResult(this.command(requestId, command, body), 'comments' === command ? 201 : 200);
        });
    }

    /** Q1 with the filters, the limit, and `thread` that the app sends. */
    #requestPage(query: URLSearchParams): MockResponse {
        const list = (name: string): string[] | null => query.get(name)?.split(',') ?? null;
        const [statuses, awaiting, path, outdated, suggestion, group] = [list('status'), list('awaiting'), query.get('path'), query.get('outdated'), query.get('suggestion'), query.get('group')];
        const order = REQUEST_ORDERS[query.get('sort') ?? 'created'];
        const withThreads = 'true' === query.get('thread');
        if (undefined === order) {
            return apiError(422, 'invalid_input', 'Invalid input. sort: Must be created, updated, or path.', { violations: [{ field: 'sort', message: 'Must be created, updated, or path.' }] });
        }
        const items = this.requests
            .filter((request) => (null === statuses || statuses.includes(request.status)) && (null === awaiting || awaiting.includes(request.awaiting)))
            .filter((request) => (null === path || true === request.anchor?.path.startsWith(path)) && (null === outdated || request.outdated === ('true' === outdated)))
            .filter((request) => (null === suggestion || request.suggestion === suggestion) && (null === group || request.group === group))
            .toSorted(order)
            .map((request) => (withThreads ? this.#requestThread(request) : requestSummary(request)));
        // shortcut: one page without a cursor, add cursors when a test lists more requests than `limit`.
        const limit = Number(query.get('limit') ?? 50);

        return json(withThreads ? 'lists.schema.json#/$defs/RequestThreadPage' : 'lists.schema.json#/$defs/RequestPage', { reviewId: this.id, reviewState: this.review.state, total: items.length, items: items.slice(0, limit), nextCursor: null });
    }

    #requestThread(request: Request): RequestThread {
        const { thread, pullRequests, allowedActions } = this.#present(request);

        return { ...requestSummary(request), thread, pullRequests, allowedActions };
    }

    #viewedFiles(): MockResponse {
        return json('lists.schema.json#/$defs/ViewedFiles', { reviewId: this.id, paths: this.viewedPaths });
    }

    #withDraft(call: ApiCall, handler: (draft: Draft) => MockResponse): MockResponse | undefined {
        const draft = this.drafts.find(({ id }) => id === call.params.draftId);

        return undefined === draft ? undefined : handler(draft);
    }

    #createDraft(input: CreateDraftInput): Draft {
        const createdAt = now();
        const base = { id: newId(), reviewId: this.id, body: input.body, requireApproval: 'new_request' === input.kind && true === input.requireApproval, type: ('new_request' === input.kind ? input.type : null) ?? 'change', group: ('new_request' === input.kind ? input.group?.trim() : null) ?? null, createdAt, updatedAt: createdAt };
        let draft: Draft;
        if ('reply' === input.kind) {
            // shortcut: the summary at creation, read it at each D1 when a test retitles a request with a reply draft.
            const { id, summary } = this.find(input.requestId);
            draft = { ...base, kind: 'reply', anchor: null, requestId: id, requestSummary: summary, title: null };
        } else {
            const anchor = input.anchor ?? null;
            draft = { ...base, kind: 'new_request', anchor: null === anchor ? null : this.#anchor(anchor), requestId: null, requestSummary: null, title: input.title?.trim() ?? null };
            this.#draftAnchors.set(draft.id, anchor);
        }
        this.drafts.push(draft);

        return draft;
    }

    #submitDrafts(input: SubmitDraftsInput): MockResponse {
        const draftIds = input.draftIds ?? null;
        const submitted = null === draftIds ? this.drafts : this.drafts.filter(({ id }) => draftIds.includes(id));
        if (null !== draftIds && submitted.length !== draftIds.length) {
            return apiError(422, 'invalid_input', 'Must name drafts of the caller in this review.', { violations: [{ field: 'draftIds', message: 'Must name drafts of the caller in this review.' }] });
        }
        if (0 === submitted.length) {
            return apiError(422, 'invalid_input', 'There are no drafts to submit.', { violations: [{ field: '', message: 'There are no drafts to submit.' }] });
        }
        if (submitted.some(({ kind }) => 'reply' === kind)) {
            throw new Error('The fake submits new-request drafts only.');
        }
        if (true === input.delivery?.pullRequest && !this.review.capabilities.pullRequests) {
            return apiError(422, 'invalid_input', 'This repository has no pull requests.', { violations: [{ field: 'delivery.pullRequest', message: 'This repository has no pull requests.' }] });
        }
        if (null != input.delivery) {
            this.review = { ...this.review, delivery: { workspace: input.delivery.workspace ?? null, pullRequest: input.delivery.pullRequest ?? null } };
        }
        const batchId = newId();
        const opened = submitted.map((draft) => this.#openRequest(this.#draftAnchors.get(draft.id) ?? null, draft.body, batchId, draft.requireApproval, draft.title, draft.type, draft.group));
        this.drafts = this.drafts.filter((draft) => !submitted.includes(draft));

        return json('batch-submission.schema.json', { batchId, reviewId: this.id, summary: input.summary ?? null, submittedAt: now(), seq: ++this.#seq, openedRequests: opened.map(requestSummary), replies: [] }, 201);
    }
}
