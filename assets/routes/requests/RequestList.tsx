import { Checkbox, Link } from '@primer/react';
import { useMemo, useState } from 'react';
import { Link as RouterLink, useLoaderData, useRouteLoaderData } from 'react-router';
import type { Ulid } from '../../api/types/common';
import type { Draft } from '../../api/types/draft';
import type { RequestPage } from '../../api/types/lists';
import { DraftBox } from '../../comments/DraftBox';
import type { DraftView } from '../../comments/draftView';
import { HelpLink } from '../../layout/HelpLink';
import { HELP } from '../../layout/helpLinks';
import { anchorHref, anchorLocation } from '../../requests/anchorLocation';
import { RequestListHeader } from '../../requests/RequestListHeader';
import { RequestRow } from '../../requests/RequestRow';
import shared from '../../requests/Requests.module.css';
import { SuggestionBulkActions } from '../../requests/SuggestionBulkActions';
import type { ReviewData } from '../reviews/reviewData';
import styles from './RequestList.module.css';

/**
 * Every pending draft of the caller. A reply names its request by its summary.
 */
function pendingDraftViews(reviewId: string, drafts: readonly Draft[]): DraftView[] {
    return drafts.map((draft) => {
        const view = { key: draft.id, draftId: draft.id, title: draft.title, body: draft.body, requireApproval: 'reply' === draft.kind ? null : draft.requireApproval, type: draft.type, group: draft.group };

        if ('reply' === draft.kind) {
            return { ...view, range: null, label: `Reply to ${draft.requestSummary}`, href: `/requests/${encodeURIComponent(draft.requestId)}` };
        }

        if (null === draft.anchor) {
            return { ...view, range: null, label: 'General', href: null };
        }

        const { range } = draft.anchor;

        return { ...view, range: null === range ? null : { start: range.startLine, end: range.endLine }, label: anchorLocation(draft.anchor), href: anchorHref(reviewId, draft.anchor) };
    });
}

export function RequestList() {
    const { reviewId, items } = useLoaderData<RequestPage>();
    const reviewData = useRouteLoaderData<ReviewData>('review');
    const drafts = reviewData?.drafts;
    const pendingDrafts = useMemo(() => pendingDraftViews(reviewId, drafts ?? []), [reviewId, drafts]);
    const [selected, setSelected] = useState<ReadonlySet<Ulid>>(() => new Set());

    if (undefined === reviewData) {
        throw new Error('The request list renders below the review route.');
    }

    const commentable = 'open' === reviewData.review.state;
    const decidable = commentable ? items.filter((request) => 'pending' === request.suggestion).map((request) => request.id) : [];
    // A selected suggestion that a load no longer lists as pending drops out.
    const selectedIds = decidable.filter((id) => selected.has(id));
    const select = (id: Ulid, on: boolean): void =>
        setSelected((current) => {
            const next = new Set(current);
            if (on) {
                next.add(id);
            } else {
                next.delete(id);
            }

            return next;
        });

    return (
        <section className={styles.page}>
            {pendingDrafts.length > 0 && (
                <section className={shared.section} aria-labelledby="pending-drafts" data-testid="pending-drafts">
                    <h2 id="pending-drafts" className={shared.sectionTitle}>
                        Pending drafts
                    </h2>
                    {pendingDrafts.map((draft) => (
                        <DraftBox key={draft.key} draft={draft} editable={commentable} />
                    ))}
                </section>
            )}
            <div className={styles.box}>
                <RequestListHeader
                    byAwaiting={reviewData.review.counts.byAwaiting}
                    commentable={commentable}
                    selectAll={
                        decidable.length > 0 && (
                            <Checkbox
                                checked={selectedIds.length === decidable.length}
                                indeterminate={selectedIds.length > 0 && selectedIds.length < decidable.length}
                                onChange={(event) => setSelected(new Set(event.target.checked ? decidable : []))}
                                aria-label="Select all suggestions"
                            />
                        )
                    }
                    selecting={selectedIds.length > 0}
                    bulkActions={<SuggestionBulkActions reviewId={reviewId} requestIds={selectedIds} />}
                />
                {0 === reviewData.review.counts.total ? (
                    <p className={styles.empty} data-testid="request-list-empty">
                        No requests yet. <HelpLink href={HELP.comment} />
                    </p>
                ) : 0 === items.length ? (
                    <p className={styles.empty} data-testid="request-list-empty">
                        No request matches these filters.{' '}
                        <Link as={RouterLink} to={{ search: '' }}>
                            Clear the filters
                        </Link>{' '}
                        <HelpLink href={HELP.comment} />
                    </p>
                ) : (
                    <ul className={styles.list} aria-label="Requests" data-testid="request-list">
                        {items.map((request) => (
                            <RequestRow
                                key={request.id}
                                request={request}
                                reviewOpen={commentable}
                                selectable={decidable.length > 0}
                                selection={decidable.includes(request.id) ? { selected: selected.has(request.id), onSelect: (on) => select(request.id, on) } : null}
                            />
                        ))}
                    </ul>
                )}
            </div>
        </section>
    );
}
