import type { Actor } from './actor';
import type {
    ApprovalMode,
    CommentLabel,
    CommitSha,
    DateTime,
    IssueApproval,
    IssueCategory,
    IssueEntryKind,
    IssueField,
    IssueKey,
    IssueLinkKind,
    IssuePartyKind,
    IssueSection,
    IssueStatus,
    Markdown,
    ProjectKey,
    Question,
    Ulid,
    WaitingFor,
} from './common';

/** The requester or the assignee of an issue (D134). `userId` and `name`, the login, are null for the agent. */
export type IssueParty = {
    kind: IssuePartyKind;
    userId: Ulid | null;
    name: string | null;
};

/** The approval of the plan of `Issue.planRevision`. `reviewer` and `reviewNote` are null for an approval of a user. */
export type PlanApproval = {
    approvedBy: Actor;
    approvedAt: DateTime;
    reviewer: string | null;
    reviewNote: Markdown | null;
};

/** A lease of one agent session on the issue (D130). It ends at `until`, with a status change that passes the issue on, or with I11. */
export type IssueClaim = {
    holder: Actor;
    session: string;
    since: DateTime;
    until: DateTime;
};

/** An issue without its links and its thread: the result of every issue write. */
export type Issue = {
    key: IssueKey;
    title: string;
    category: IssueCategory;
    status: IssueStatus;
    /** Null for an ended issue without a stored approval (D163). */
    approval: IssueApproval | null;
    /** Null without a claim and after its end. */
    claim: IssueClaim | null;
    requester: IssueParty;
    assignee: IssueParty;
    /** The party with the next step. Null in `backlog`, `done`, and `wont_do`. */
    waitingFor: WaitingFor | null;
    problem: Markdown | null;
    /** How to tell that the issue is done. A new version keeps the plan approval (D147). */
    acceptanceCriteria: Markdown | null;
    plan: Markdown | null;
    result: Markdown | null;
    followUps: Markdown | null;
    /** The working memory of the agents. A new version keeps the plan approval (D143). */
    notes: Markdown | null;
    project: { key: ProjectKey; name: string; approvalMode: ApprovalMode };
    /** The ID of the newest `section_changed` entry of the plan. */
    planRevision: Ulid | null;
    /** A plan with new text clears it. */
    planApproval: PlanApproval | null;
    /** The statuses that the caller can set now, with a note and a reviewer where the rules need them. */
    allowedStatuses: IssueStatus[];
    createdBy: Actor;
    createdAt: DateTime;
    updatedAt: DateTime;
    /** The newest thread entry after the creation. Null without one (D137). */
    lastActivityAt: DateTime | null;
};

export type IssueSummary = {
    key: IssueKey;
    title: string;
    category: IssueCategory;
    status: IssueStatus;
    /** Null for an ended issue without a stored approval (D163). */
    approval: IssueApproval | null;
    claim: IssueClaim | null;
    requester: IssueParty;
    assignee: IssueParty;
    waitingFor: WaitingFor | null;
    updatedAt: DateTime;
    lastActivityAt: DateTime | null;
    /** The first commit that an agent stated for the issue came before its plan approval, or the plan has none (D167). */
    commitsBeforeApproval: true | null;
    /** The open issues that block it, in key order. Null for none (D172). */
    blockedBy: IssueKey[] | null;
};

/** `issue` is the other issue. With `blocked_by`, the issue that is read waits for it. */
export type IssueLink = {
    issue: IssueSummary;
    kind: IssueLinkKind;
    note: Markdown;
    createdBy: Actor;
    createdAt: DateTime;
};

/** One entry of the thread. The fields of another kind are null. A new version replaces an entry, and the replaced entry stays. */
export type IssueEntry = {
    id: Ulid;
    kind: IssueEntryKind;
    /** Null for an entry that is no comment. */
    label: CommentLabel | null;
    actor: Actor;
    /** The agent session that wrote the entry (D130). Null for an entry of a user, of a `create_issue` without `session`, or from before the column. */
    session: string | null;
    createdAt: DateTime;
    /** A comment, empty for the answers of a user, or with `history` the text of this version of a section. */
    body: Markdown | null;
    /** With `bodies=false`: the size of the text that the entry leaves out. Else null. */
    chars: number | null;
    /** Of a comment with the label `question` or `dismissal`, or with their answers of one with the label `answer` (D124). Else empty. */
    questions: Question[];
    section: IssueSection | null;
    /** Equal to `to` for a hand-over. */
    from: IssueStatus | null;
    to: IssueStatus | null;
    /** `status_changed`: the party after the change. Null on an older entry. */
    waitingFor: WaitingFor | null;
    note: Markdown | null;
    reviewer: string | null;
    reviewNote: Markdown | null;
    /** `plan_approved`: the approved revision. A `review` comment: the revision that it asks to change (D136). */
    planRevision: Ulid | null;
    /** `plan_approved`: the agent session that wrote the approved revision, to compare with `reviewer` (D166). */
    planSession: string | null;
    field: IssueField | null;
    /** `field_changed`: the title, the value of the category or the approval, or the kind of a party. Null for an approval that the issue did not store (D163). */
    oldValue: string | null;
    newValue: string | null;
    /** The entry that this entry replaced. */
    replaces: Ulid | null;
    /** A comment that replaces another: one line on why the comment changed (D171). */
    reason: string | null;
    /** The entry that replaced this entry. Null for a current entry. */
    replacedBy: Ulid | null;
};

/** A comment entry with its issue: an item of I5. */
export type IssueComment = {
    id: Ulid;
    issue: IssueSummary;
    label: CommentLabel;
    actor: Actor;
    /** The agent session that wrote the comment (D130). Null for a user. */
    session: string | null;
    createdAt: DateTime;
    /** Empty for the answers of a user. Null with `bodies=false`. */
    body: Markdown | null;
    /** With `bodies=false`: the size of the body and of each question with its detail and its answer. Else null. */
    chars: number | null;
    questions: Question[];
};

/** The result of I2 without `fields`: links and thread oldest first. Without `history`, the thread has no replaced entry. */
export type IssueDetail = {
    issue: Issue;
    links: IssueLink[];
    thread: IssueEntry[];
};

/** The result of every issue write: the state of the issue, without its text. */
export type IssueWriteResult = Pick<Issue, 'key' | 'status' | 'waitingFor' | 'approval' | 'claim' | 'planRevision' | 'allowedStatuses' | 'updatedAt'> & {
    /** The plan of `planRevision` has an approval. */
    planApproved: boolean;
    /** I3: the new comment. Else null. */
    entryId: Ulid | null;
};

/** The result of `get_issue`, and of I2 with `fields`: the state, and the parts that `fields` names. */
export type IssueSelection = {
    issue: Omit<IssueWriteResult, 'entryId'> &
        Pick<Issue, 'title' | 'category' | 'requester' | 'assignee'> & {
            /** The size of each section in characters. */
            sectionChars: Record<IssueSection, number>;
            /** The headings of `notes`. `level` 0 with an empty heading is the text before the first heading. */
            notesOutline?: { heading: string; level: number; chars: number }[];
        } & Partial<Pick<Issue, IssueSection | 'planApproval'>>;
    links?: IssueLink[];
    thread?: IssueEntry[];
};

/** The result of I9 (D126): the open issues of a project that have a dependency or wait for the user. `issue` waits for `blockedBy`. */
export type IssueGraph = {
    issues: IssueSummary[];
    links: { issue: IssueKey; blockedBy: IssueKey }[];
    /** The open issues of the project that are not in `issues`. */
    otherOpenIssues: number;
};

/** The result of I10 (D128). Without a cursor: `issues`. With one: `entries`, without the entries of the caller, and each entry without its text. */
export type IssueUpdatesPage = {
    cursor: number;
    hasMore: boolean;
    issues: IssueSummary[];
    entries: { issue: IssueSummary; entry: IssueEntry }[];
};

/** Why I12 reads no commit of a repository: `no_server_copy` for Pass-through and Browser only, `read_failed` when git failed on the clone, else the clone is not ready. */
export const ISSUE_COMMITS_UNAVAILABLE_REASONS = ['no_server_copy', 'cloning', 'clone_failed', 'removed', 'read_failed'] as const;
export type IssueCommitsUnavailableReason = (typeof ISSUE_COMMITS_UNAVAILABLE_REASONS)[number];

/** The result of I12 (D132): the commits of the branches whose message or branch name has the issue key, read at the call. */
export type IssueCommits = {
    /** At most 100 per repository, newest `committedAt` first. */
    items: {
        /** `Repository.name` */
        repository: string;
        sha: CommitSha;
        /** The first paragraph of the message on one line. Empty for an empty message. */
        subject: string;
        authorName: string;
        /** The author time that the commit records. Its author can set it. */
        authoredAt: DateTime;
        committedAt: DateTime;
        /** `authoredAt` is before the plan approval in force, or the issue has no plan approval (D167). */
        beforeApproval: boolean;
        onDefaultBranch: boolean;
        /** Null on the default branch. Else a branch that has the commit, a branch with the key in its name first. */
        branch: string | null;
        /** The commit on github.com. Null for a local repository. */
        htmlUrl: string | null;
    }[];
    /** In name order. */
    unavailable: { repository: string; reason: IssueCommitsUnavailableReason }[];
};
