/** Accepts unknown values that a newer v1 server may send. */
export type OpenSet<Known extends string> = Known | (string & {});

export type Ulid = string;
export type CommitSha = string;
export type CommitShaPrefix = string;
export type ObjectSha = string;
export type RepoPath = string;
/** `https`, at most 2,048 characters, no whitespace. */
export type PullRequestUrl = string;
/** RFC 3339, UTC, `Z` suffix. */
export type DateTime = string;
export type Markdown = string;

/** D107. `answer` is null on an agent comment, and set on a user comment that answers one. */
export type Question = { question: string; detail: Markdown | null; answer: string | null };
/** A unified diff in git format with 1 to 9 files. */
export type UnifiedDiff = string;
export type Cursor = string;
export type EventSeq = number;
/** 2 to 10 upper-case letters. */
export type ProjectKey = string;
/** The project key, a hyphen, and the number of the issue in the project: `SM-12`. */
export type IssueKey = string;

export const REPOSITORY_SOURCES = ['github', 'local'] as const;
export type RepositorySource = (typeof REPOSITORY_SOURCES)[number];

export const CODE_ACCESSES = ['clone', 'pass_through', 'browser'] as const;
/** clone: the server keeps a bare clone. pass_through: the server reads from GitHub per request. Local: always clone. */
export type CodeAccess = (typeof CODE_ACCESSES)[number];

export const REPOSITORY_ACCESSES = ['active', 'removed'] as const;
export type RepositoryAccess = (typeof REPOSITORY_ACCESSES)[number];

export const REVIEW_STATES = ['open', 'closed'] as const;
export type ReviewState = (typeof REVIEW_STATES)[number];

export const INDEX_STATES = ['pending', 'running', 'ready', 'failed'] as const;
export type IndexState = (typeof INDEX_STATES)[number];

export const REQUEST_STATUSES = ['open', 'in_progress', 'ready_for_review', 'verified', 'reopened', 'wont_do'] as const;
export type RequestStatus = (typeof REQUEST_STATUSES)[number];

export const AWAITING_VALUES = ['agent', 'user', 'none'] as const;
export type Awaiting = (typeof AWAITING_VALUES)[number];

export const RESOLUTIONS = ['fixed', 'wont_do'] as const;
export type Resolution = (typeof RESOLUTIONS)[number];

export const ANCHOR_KINDS = ['line', 'range', 'symbol', 'file'] as const;
export type AnchorKind = (typeof ANCHOR_KINDS)[number];

export const ACTOR_KINDS = ['user', 'agent', 'system'] as const;
export type ActorKind = (typeof ACTOR_KINDS)[number];

export const COMMIT_LINK_STATES = ['pending', 'available'] as const;
export type CommitLinkState = (typeof COMMIT_LINK_STATES)[number];

export const LOCATION_STATUSES = ['exact', 'shifted', 'changed', 'orphaned', 'unverified'] as const;
export type LocationStatus = (typeof LOCATION_STATUSES)[number];

export const ORPHAN_REASONS = ['file_deleted', 'region_deleted', 'ambiguous', 'content_not_found'] as const;
export type OrphanReason = (typeof ORPHAN_REASONS)[number];

export const PROPOSAL_STATES = ['pending', 'approved', 'rejected'] as const;
export type ProposalState = (typeof PROPOSAL_STATES)[number];

export const PULL_REQUEST_STATES = ['open', 'draft', 'merged', 'closed', 'unknown'] as const;
/** `unknown`: a local repository, a state not read yet, a pull request that GitHub does not find, or an installation without Pull requests: read. */
export type PullRequestState = (typeof PULL_REQUEST_STATES)[number];

/** The current proposal of a claim. */
export type Proposal = {
    /** The request.proposed event. */
    eventId: Ulid;
    state: ProposalState;
};

export const SUGGESTION_STATES = ['pending', 'accepted', 'dismissed'] as const;
export type SuggestionState = (typeof SUGGESTION_STATES)[number];

export const SYMBOL_KINDS = [
    'class',
    'interface',
    'trait',
    'enum',
    'function',
    'method',
    'property',
    'class_constant',
    'enum_case',
    'constant',
    'struct',
    'type',
    'module',
    'macro',
    'block',
] as const;
export type KnownSymbolKind = (typeof SYMBOL_KINDS)[number];
export type SymbolKind = OpenSet<KnownSymbolKind>;

export const ACTIONS = [
    'reply',
    'claim',
    'release',
    'link_commits',
    'unlink_commit',
    'link_pull_request',
    'unlink_pull_request',
    'mark_ready_for_review',
    'mark_wont_do',
    'verify',
    'reopen',
    'propose_solution',
    'approve_proposal',
    'set_plan_requirement',
    'accept_suggestion',
    'dismiss_suggestion',
    'set_title',
    'set_type',
    'set_group',
] as const;
export type KnownAction = (typeof ACTIONS)[number];
export type Action = OpenSet<KnownAction>;

export const EVENT_TYPES = [
    'review.started',
    'review.closed',
    'request.opened',
    'request.commented',
    'request.claimed',
    'request.released',
    'commit.linked',
    'commit.unlinked',
    'commit.found',
    'pull_request.linked',
    'pull_request.unlinked',
    'request.ready_for_review',
    'request.wont_do',
    'request.verified',
    'request.reopened',
    'request.proposed',
    'request.proposal_approved',
    'request.proposal_rejected',
    'request.plan_required',
    'request.plan_waived',
    'request.suggestion_accepted',
    'request.suggestion_dismissed',
    'request.retitled',
    'request.retyped',
    'request.regrouped',
    'batch.submitted',
] as const;
export type KnownEventType = (typeof EVENT_TYPES)[number];
export type EventType = OpenSet<KnownEventType>;

export const THREAD_ENTRY_TYPES = [
    'request.opened',
    'request.commented',
    'request.claimed',
    'request.released',
    'commit.linked',
    'commit.unlinked',
    'commit.found',
    'pull_request.linked',
    'pull_request.unlinked',
    'request.ready_for_review',
    'request.wont_do',
    'request.verified',
    'request.reopened',
    'request.proposed',
    'request.proposal_approved',
    'request.proposal_rejected',
    'request.plan_required',
    'request.plan_waived',
    'request.suggestion_accepted',
    'request.suggestion_dismissed',
    'request.retitled',
    'request.retyped',
    'request.regrouped',
] as const;
export type KnownThreadEntryType = (typeof THREAD_ENTRY_TYPES)[number];
export type ThreadEntryType = OpenSet<KnownThreadEntryType>;

export const ERROR_CODES = [
    'unauthorized',
    'forbidden',
    'not_found',
    'invalid_input',
    'invalid_transition',
    'review_closed',
    'commits_not_available',
    'commit_not_found',
    'repository_unavailable',
    'rate_limited',
    'limit_exceeded',
    'internal_error',
] as const;
export type KnownErrorCode = (typeof ERROR_CODES)[number];
export type ErrorCode = OpenSet<KnownErrorCode>;

export const USAGE_LIMITS = ['repositories', 'open_reviews', 'requests_per_review', 'repository_size', 'tenant_storage'] as const;
export type KnownUsageLimit = (typeof USAGE_LIMITS)[number];
export type UsageLimit = OpenSet<KnownUsageLimit>;

/** The parts of the review tour. */
export const TOURS = ['code_browser', 'file'] as const;
export type KnownTour = (typeof TOURS)[number];
export type Tour = OpenSet<KnownTour>;

/** Where the agent commits. */
export const WORKSPACES = ['current_branch', 'new_branch', 'worktree'] as const;
export type KnownWorkspace = (typeof WORKSPACES)[number];
export type Workspace = OpenSet<KnownWorkspace>;

/** What the user asks for (D102). */
export const REQUEST_TYPES = ['change', 'question', 'rule'] as const;
export type KnownRequestType = (typeof REQUEST_TYPES)[number];
export type RequestType = OpenSet<KnownRequestType>;

/** `in_review`: ready, not merged. `approved`: accepted, the assignee merges it. `done` and `wont_do` end an issue (D117, D134). */
export const ISSUE_STATUSES = [
    'draft',
    'backlog',
    'todo',
    'in_progress',
    'in_review',
    'approved',
    'done',
    'wont_do',
] as const;
export type IssueStatus = (typeof ISSUE_STATUSES)[number];

/** The role of the party with the next step on an issue (D134). */
export const WAITING_FOR = ['requester', 'assignee'] as const;
export type WaitingFor = (typeof WAITING_FOR)[number];

/** `agent`: any agent of the tenant (D134). */
export const ISSUE_PARTY_KINDS = ['user', 'agent'] as const;
export type IssuePartyKind = (typeof ISSUE_PARTY_KINDS)[number];

/** What an issue is (D133). */
export const ISSUE_CATEGORIES = ['bug', 'change'] as const;
export type IssueCategory = (typeof ISSUE_CATEGORIES)[number];

/** The place of a new issue among the open issues of its category (D137). Not stored. */
export const ISSUE_PRIORITIES = ['top', 'urgent', 'high', 'normal', 'low', 'none'] as const;
export type IssuePriority = (typeof ISSUE_PRIORITIES)[number];

/** Who approves a plan and ends an issue of a project (D117). `by_issue`: the approval of each issue (D129). */
export const APPROVAL_MODES = ['user', 'agent_review', 'self', 'by_issue'] as const;
export type ApprovalMode = (typeof APPROVAL_MODES)[number];

/** The approval mode that binds an issue (D129). */
export const ISSUE_APPROVALS = ['user', 'agent_review', 'self'] as const;
export type IssueApproval = (typeof ISSUE_APPROVALS)[number];

/** What an agent states about a new issue of a `by_issue` project. The project sets the approval from it (D158). */
export const MATERIALS = ['yes', 'no', 'unsure'] as const;
export type Material = (typeof MATERIALS)[number];

export const ISSUE_SECTIONS = ['problem', 'acceptanceCriteria', 'plan', 'result', 'followUps', 'notes'] as const;
export type IssueSection = (typeof ISSUE_SECTIONS)[number];

export const ISSUE_ENTRY_KINDS = ['comment', 'status_changed', 'section_changed', 'plan_approved', 'field_changed'] as const;
export type KnownIssueEntryKind = (typeof ISSUE_ENTRY_KINDS)[number];
export type IssueEntryKind = OpenSet<KnownIssueEntryKind>;

/** The field that a `field_changed` entry names (D149). */
export const ISSUE_FIELDS = ['title', 'category', 'approval', 'requester', 'assignee'] as const;
export type IssueField = (typeof ISSUE_FIELDS)[number];

/** What a comment of an issue is (D121). The server sets `question` and `answer` on a comment with questions, and `dismissal` (D124). */
export const COMMENT_LABELS = ['comment', 'decision', 'question', 'answer', 'dismissal', 'finding', 'deviation', 'scope_creep', 'review', 'coordination'] as const;
export type CommentLabel = (typeof COMMENT_LABELS)[number];

/** What a link is for the issue that is read (D126). `blocks` is a `blocked_by` link, read from its target. */
export const ISSUE_LINK_KINDS = ['relates', 'blocked_by', 'blocks'] as const;
export type IssueLinkKind = (typeof ISSUE_LINK_KINDS)[number];

/** How the agent delivers its work (D85). Null lets the agent decide. */
export type Delivery = {
    workspace: Workspace | null;
    pullRequest: boolean | null;
};

/** What the host of the repository offers. */
export type Capabilities = {
    pullRequests: boolean;
};
