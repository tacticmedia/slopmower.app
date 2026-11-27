import { Label, Link } from '@primer/react';
import { InlineMessage } from '@primer/react/experimental';
import { Link as RouterLink } from 'react-router';
import type { Ulid } from '../api/types/common';
import type { ProposalView } from '../comments/threadView';
import { DiffSection } from './DiffSection';
import styles from './Requests.module.css';
import { SplitDecisionButton } from './SplitDecisionButton';
import { useRequestCommand } from './useRequestCommand';

const STATE_LABELS: Record<ProposalView['state'], { text: string; variant: 'attention' | 'success' | 'danger' | 'secondary' }> = {
    pending: { text: 'Waiting for approval', variant: 'attention' },
    approved: { text: 'Approved', variant: 'success' },
    rejected: { text: 'Changes requested', variant: 'danger' },
    not_approved: { text: 'Not approved', variant: 'secondary' },
    superseded: { text: 'Superseded', variant: 'secondary' },
    withdrawn: { text: 'Withdrawn', variant: 'secondary' },
};

type Props = {
    proposal: ProposalView;
    /** Null until Q2 answers. */
    requestId: Ulid | null;
    /** On the request detail: the diff. Elsewhere a link to the request detail. */
    detail: boolean;
};

/**
 * The diff and the state of a `request.proposed` entry, below its plan. The decision is {@link ProposalDecision} in the reply box.
 */
export function ProposalEntry({ proposal, requestId, detail }: Props) {
    const { diff, state } = proposal;
    const label = STATE_LABELS[state];

    return (
        <div className={styles.proposal} data-testid="proposal" data-event-id={proposal.eventId}>
            {detail && null !== diff && <DiffSection label="Proposed diff" diff={diff} cacheKey={proposal.eventId} fileName={`${requestId ?? 'request'}-${proposal.seq}.diff`} />}
            <div className={styles.proposalFooter}>
                <Label variant={label.variant} data-testid="proposal-state">
                    {label.text}
                </Label>
                {!detail && null !== requestId && (
                    <Link as={RouterLink} to={`/requests/${requestId}`}>
                        Open the proposal
                    </Link>
                )}
            </div>
        </div>
    );
}

/**
 * "Approve" sends Q15 at once, without a pull request choice, so the choice of the review counts (D85). A reply asks
 * for changes (D110). It renders on the request detail only.
 */
export function ProposalDecision({ proposalEventId }: { proposalEventId: Ulid }) {
    const { busy, sent, error, send } = useRequestCommand<never>();

    return (
        <div className={styles.proposalDecision} data-testid="proposal-decision">
            <SplitDecisionButton
                label="Approve"
                onSend={(next) => send({ intent: 'approve_proposal', input: { proposalEventId }, next })}
                loading={'approve_proposal' === sent}
                disabled={busy}
            />
            {null !== error && (
                <InlineMessage variant="critical" role="alert" data-testid="action-error">
                    {error}
                </InlineMessage>
            )}
        </div>
    );
}
