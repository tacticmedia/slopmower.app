import type { Anchor } from './anchor';
import type { DateTime, Markdown, RequestType, Ulid } from './common';

export const DRAFT_KINDS = ['new_request', 'reply'] as const;
export type DraftKind = (typeof DRAFT_KINDS)[number];

type KindFields =
    | { kind: 'new_request'; anchor: Anchor | null; requestId: null; requestSummary: null; title: string | null }
    /** `requestSummary` is `RequestSummary.summary` of the request. */
    | { kind: 'reply'; anchor: null; requestId: Ulid; requestSummary: string; title: null };

export type Draft = {
    id: Ulid;
    reviewId: Ulid;
    body: Markdown;
    /** Always false for a reply. */
    requireApproval: boolean;
    /** Always change for a reply. */
    type: RequestType;
    /** Always null for a reply. */
    group: string | null;
    createdAt: DateTime;
    updatedAt: DateTime;
} & KindFields;
