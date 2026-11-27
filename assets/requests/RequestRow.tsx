import { CommentIcon, GitCommitIcon } from '@primer/octicons-react';
import { Checkbox, Link, RelativeTime } from '@primer/react';
import { Link as RouterLink } from 'react-router';
import type { RequestSummary } from '../api/types/request-summary';
import { AnchorLink } from './AnchorLink';
import { ClaimedBy } from './ClaimedBy';
import { GroupLink } from './GroupLink';
import { OutdatedLabel } from './OutdatedLabel';
import { PlanToApproveLabel } from './PlanToApproveLabel';
import { RequestTypeLabel } from './RequestTypeLabel';
import styles from './RequestRow.module.css';
import { StatusIcon } from './StatusIcon';
import { SuggestionLabel } from './SuggestionLabel';
import { WaitingForYouLabel } from './WaitingForYouLabel';

function plural(count: number, noun: string): string {
    return `${count} ${noun}${1 === count ? '' : 's'}`;
}

type Props = {
    request: RequestSummary;
    reviewOpen: boolean;
    /** The list has a checkbox column. */
    selectable?: boolean;
    /** Null leaves the place of the checkbox empty. */
    selection?: { selected: boolean; onSelect(selected: boolean): void } | null;
};

/** One request of the list, like an issue row of GitHub. In a closed review, no request waits for the user. */
export function RequestRow({ request, reviewOpen, selectable = false, selection = null }: Props) {
    const waiting = reviewOpen && 'user' === request.awaiting;

    return (
        <li className={styles.row} data-testid="request-row" data-request-id={request.id}>
            <span className={styles.icon}>
                {selectable && (
                    <span className={styles.select}>
                        {null !== selection && <Checkbox checked={selection.selected} onChange={(event) => selection.onSelect(event.target.checked)} aria-label={`Select ${request.summary}`} />}
                    </span>
                )}
                <StatusIcon status={request.status} />
            </span>
            <div className={styles.body}>
                <div className={styles.headline}>
                    <Link as={RouterLink} to={`/requests/${request.id}`} className={styles.title}>
                        {request.summary}
                    </Link>
                    <span className={styles.labels}>
                        <RequestTypeLabel type={request.type} />
                        <WaitingForYouLabel waiting={waiting} />
                        <PlanToApproveLabel pending={waiting && 'pending' === request.proposal?.state} />
                        <SuggestionLabel pending={'pending' === request.suggestion} />
                        <OutdatedLabel outdated={request.outdated} />
                    </span>
                </div>
                <div className={styles.meta}>
                    <span className={styles.metaItem}>
                        <AnchorLink reviewId={request.reviewId} anchor={request.anchor} />
                    </span>
                    {null !== request.group && (
                        <span className={styles.metaItem}>
                            group <GroupLink reviewId={request.reviewId} group={request.group} />
                        </span>
                    )}
                    <span className={styles.metaItem}>
                        opened <RelativeTime datetime={request.createdAt} /> by {request.author.name}
                    </span>
                    {'in_progress' === request.status && (
                        <span className={styles.metaItem}>
                            claimed by <ClaimedBy claimedBy={request.claimedBy} claimedAt={request.claimedAt} />
                        </span>
                    )}
                </div>
            </div>
            <div className={styles.aside}>
                {request.commentCount > 0 && (
                    <span className={styles.count} title={plural(request.commentCount, 'comment')}>
                        <CommentIcon aria-label="Comments" />
                        {request.commentCount}
                    </span>
                )}
                {request.commitCount > 0 && (
                    <span className={styles.count} title={plural(request.commitCount, 'linked commit')}>
                        <GitCommitIcon aria-label="Linked commits" />
                        {request.commitCount}
                    </span>
                )}
                <span>
                    updated <RelativeTime datetime={request.updatedAt} />
                </span>
            </div>
        </li>
    );
}
