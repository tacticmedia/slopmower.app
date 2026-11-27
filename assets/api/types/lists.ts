import type { ApiToken } from './api-token';
import type { Commit } from './commit';
import type { CommitSha, Cursor, DateTime, ObjectSha, RepoPath, ReviewState, Ulid } from './common';
import type { Declaration } from './declaration';
import type { Draft } from './draft';
import type { IssueComment, IssueSummary } from './issue';
import type { Project } from './project';
import type { Repository } from './repository';
import type { RepositoryCandidate } from './repository-candidate';
import type { Request } from './request';
import type { RequestSummary } from './request-summary';
import type { Review } from './review';
import type { SearchHit } from './search-hit';
import type { Symbol } from './symbol';
import type { TreeEntry } from './tree-entry';

/** Null on the last page. */
export type NextCursor = Cursor | null;

export type RepositoryPage = {
    items: Repository[];
    nextCursor: NextCursor;
};

export type CandidateList = {
    /** At most 1,000 items. */
    items: RepositoryCandidate[];
    truncated: boolean;
    localEnabled: boolean;
    githubListedAt: DateTime | null;
    githubConfigureUrl: string | null;
};

export type ReviewPage = {
    repository: Repository;
    items: Review[];
    nextCursor: NextCursor;
};

/** R9: newest first, at most 50 items. */
export type CommitLog = {
    repositoryId: Ulid;
    /** The ref as given, or the name of the default branch for a query without a ref. */
    ref: string;
    items: Commit[];
};

export type RequestPage = {
    reviewId: Ulid;
    reviewState: ReviewState;
    total: number;
    items: RequestSummary[];
    nextCursor: NextCursor;
};

/** An item of {@link RequestThreadPage}. */
export type RequestThread = RequestSummary & Pick<Request, 'thread' | 'pullRequests' | 'allowedActions'>;

/** Q1 with `thread=true`. */
export type RequestThreadPage = Omit<RequestPage, 'items'> & {
    items: RequestThread[];
};

export type TreeListing = {
    reviewId: Ulid;
    commitSha: CommitSha;
    /** Empty for the root. */
    dir: string;
    recursive: boolean;
    items: TreeEntry[];
    nextCursor: NextCursor;
};

export type SymbolList = {
    reviewId: Ulid;
    path: RepoPath;
    blobSha: ObjectSha;
    language: string | null;
    parseError: boolean;
    items: Symbol[];
};

export type DeclarationList = {
    reviewId: Ulid;
    items: Declaration[];
};

export type SearchHitList = {
    reviewId: Ulid;
    /** True while the index of the review is not ready. */
    partial: boolean;
    items: SearchHit[];
};

export type DraftList = {
    reviewId: Ulid;
    items: Draft[];
};

export type TokenList = {
    items: ApiToken[];
};

export type ViewedFiles = {
    reviewId: Ulid;
    paths: RepoPath[];
};

export type MercureAuthorization = {
    hubUrl: string;
    /** Topic selectors in the subscriber JWT. */
    topics: string[];
    expiresAt: DateTime;
};

/** `list_projects`: in key order. */
export type ProjectPage = {
    items: Project[];
    nextCursor: NextCursor;
};

/** `list_issues`: in the order of `sort`, by default bugs first and then by rank (D137). */
export type IssuePage = {
    items: IssueSummary[];
    nextCursor: NextCursor;
};

/** `list_comments`: newest first. */
export type IssueCommentPage = {
    items: IssueComment[];
    nextCursor: NextCursor;
};

/** R11. Kept in memory only. */
export type CodeToken = {
    token: string;
    expiresAt: DateTime;
    owner: string;
    name: string;
};
