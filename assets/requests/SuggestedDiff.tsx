import { Link } from '@primer/react';
import { Link as RouterLink } from 'react-router';
import type { Ulid } from '../api/types/common';
import { DiffSection } from './DiffSection';
import styles from './Requests.module.css';

type Props = {
    diff: string;
    /** The event ID of the `request.opened` entry. */
    eventId: Ulid;
    /** Null until Q2 answers. */
    requestId: Ulid | null;
    /** On the request detail: the diff. Elsewhere a link to the request detail. */
    detail: boolean;
};

/** The diff that an agent attached to its suggestion, below the text of the suggestion. */
export function SuggestedDiff({ diff, eventId, requestId, detail }: Props) {
    if (detail) {
        return <DiffSection label="Suggested diff" diff={diff} cacheKey={eventId} fileName={`${requestId ?? 'request'}-suggested.diff`} />;
    }

    return (
        null !== requestId && (
            <div className={styles.proposalFooter}>
                <Link as={RouterLink} to={`/requests/${requestId}`}>
                    Open the suggested diff
                </Link>
            </div>
        )
    );
}
