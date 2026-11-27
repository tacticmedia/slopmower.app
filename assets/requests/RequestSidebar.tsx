import { ActionList, ActionMenu, Button, Link, TextInput } from '@primer/react';
import { InlineMessage } from '@primer/react/experimental';
import { type FormEvent, type KeyboardEvent, type ReactNode, useId, useState } from 'react';
import { Link as RouterLink } from 'react-router';
import { type KnownRequestType, REQUEST_TYPES } from '../api/types/common';
import type { Request as ReviewRequest } from '../api/types/request';
import { GROUP_MAX_CHARACTERS } from '../comments/CommentBox';
import { HelpLink } from '../layout/HelpLink';
import { HELP } from '../layout/helpLinks';
import { AnchorLink } from './AnchorLink';
import { ClaimedBy } from './ClaimedBy';
import { GroupLink } from './GroupLink';
import { LocationInfo } from './LocationInfo';
import { OutdatedLabel } from './OutdatedLabel';
import { PullRequestStateLabel } from './PullRequestStateLabel';
import { REQUEST_TYPE_NAMES } from './RequestTypeLabel';
import shared from './Requests.module.css';
import styles from './RequestSidebar.module.css';
import { planState } from './requestStage';
import { CHANGES_TAB } from './requestTabs';
import { useEditButton } from './TitleEditor';
import { useRequestCommand } from './useRequestCommand';

/**
 * The metadata of the request detail, at the right of the conversation like the sidebar of a GitHub issue.
 */
export function RequestSidebar({ request, className }: { request: ReviewRequest; className: string | undefined }) {
    const { anchor } = request;

    return (
        <aside className={`${styles.sidebar} ${className}`} aria-label="Request details" data-testid="request-sidebar">
            <Section title="Assignee">
                {'in_progress' === request.status ? <ClaimedBy claimedBy={request.claimedBy} claimedAt={request.claimedAt} /> : <span className={shared.muted}>No one</span>}
            </Section>
            <PlanSection request={request} />
            <TypeSection request={request} />
            <GroupSection request={request} />
            <Section title="Location">
                <AnchorLink reviewId={request.reviewId} anchor={anchor} />
                {null !== anchor && null !== anchor.symbol && (
                    <code className={shared.location} data-testid="anchor-symbol">
                        {anchor.symbol.fqn}
                    </code>
                )}
                {null !== anchor && <LocationInfo location={request.location} showPath={false} />}
                <OutdatedLabel outdated={request.outdated} />
            </Section>
            <Section title="Development">
                <Development request={request} />
            </Section>
            {null !== request.suggestion && <Section title="Suggested by">{request.author.name}</Section>}
        </aside>
    );
}

function Section({ title, children }: { title: string; children: ReactNode }) {
    const headingId = useId();

    return (
        <section className={styles.section} aria-labelledby={headingId}>
            <h2 id={headingId} className={styles.heading}>
                {title}
            </h2>
            {children}
        </section>
    );
}

function PlanSection({ request }: { request: ReviewRequest }) {
    const { busy, sent, error, send } = useRequestCommand<never>();
    const { requireApproval } = request;

    return (
        <Section title="Plan">
            <span>
                <span data-testid="plan-state">{planState(request)}</span> <HelpLink href={HELP.planFirst} />
            </span>
            {request.allowedActions.includes('set_plan_requirement') && (
                <Button size="small" onClick={() => send({ intent: 'set_plan_requirement', input: { requireApproval: !requireApproval } })} loading={'set_plan_requirement' === sent} disabled={busy}>
                    {requireApproval ? "Don't ask for a plan" : 'Ask for a plan first'}
                </Button>
            )}
            {null !== error && (
                <InlineMessage variant="critical" role="alert" data-testid="action-error">
                    {error}
                </InlineMessage>
            )}
        </Section>
    );
}

const TYPE_MEANINGS: Record<KnownRequestType, string> = {
    change: 'The agent changes the code.',
    question: 'The agent answers in the conversation and changes no code.',
    rule: 'The agent adds the rule to AGENTS.md and follows it from then on.',
};

/** Q24 with the chosen type. The current type sends nothing. */
function TypeSection({ request }: { request: ReviewRequest }) {
    const { busy, error, send } = useRequestCommand<never>();
    const name = REQUEST_TYPE_NAMES[request.type as KnownRequestType] ?? request.type;

    return (
        <Section title="Type">
            {request.allowedActions.includes('set_type') ? (
                <ActionMenu>
                    <ActionMenu.Button size="small" loading={busy} aria-label={`Type: ${name}`} data-testid="request-type-menu">
                        {name}
                    </ActionMenu.Button>
                    <ActionMenu.Overlay width="medium">
                        <ActionList selectionVariant="single">
                            {REQUEST_TYPES.map((type) => (
                                <ActionList.Item key={type} selected={type === request.type} onSelect={() => type !== request.type && send({ intent: 'set_type', input: { type } })}>
                                    {REQUEST_TYPE_NAMES[type]}
                                    <ActionList.Description variant="block">{TYPE_MEANINGS[type]}</ActionList.Description>
                                </ActionList.Item>
                            ))}
                        </ActionList>
                    </ActionMenu.Overlay>
                </ActionMenu>
            ) : (
                <span>{name}</span>
            )}
            {null !== error && (
                <InlineMessage variant="critical" role="alert">
                    {error}
                </InlineMessage>
            )}
        </Section>
    );
}

/** Q25. An empty field removes the group, and an unchanged group closes the editor without a write. */
function GroupSection({ request }: { request: ReviewRequest }) {
    const { busy, error, dialog, send, openDialog, closeDialog } = useRequestCommand<'group'>();
    const editing = 'group' === dialog;
    const editButton = useEditButton(editing);
    const [text, setText] = useState('');
    const save = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        const group = '' === text.trim() ? null : text.trim();
        if (busy) {
            return;
        }
        if (group === request.group) {
            closeDialog();
        } else {
            send({ intent: 'set_group', input: { group } });
        }
    };
    const pressKey = (event: KeyboardEvent<HTMLFormElement>): void => {
        if ('Escape' === event.key && !busy) {
            event.preventDefault();
            closeDialog();
        }
    };

    return (
        <Section title="Group">
            {editing ? (
                <form className={styles.groupEditor} onSubmit={save} onKeyDown={pressKey}>
                    <TextInput aria-label="Group" value={text} onChange={(event) => setText(event.target.value)} maxLength={GROUP_MAX_CHARACTERS} placeholder="None" block readOnly={busy} autoFocus />
                    <div className={styles.buttons}>
                        <Button type="submit" size="small" variant="primary" loading={busy}>
                            Save
                        </Button>
                        <Button size="small" onClick={closeDialog} disabled={busy}>
                            Cancel
                        </Button>
                    </div>
                </form>
            ) : (
                <>
                    {null === request.group ? <span className={shared.muted}>None</span> : <GroupLink reviewId={request.reviewId} group={request.group} />}
                    {request.allowedActions.includes('set_group') && (
                        <Button
                            ref={editButton}
                            size="small"
                            aria-label="Edit group"
                            onClick={(event) => {
                                setText(request.group ?? '');
                                openDialog('group', event);
                            }}
                        >
                            Edit
                        </Button>
                    )}
                </>
            )}
            {null !== error && (
                <InlineMessage variant="critical" role="alert">
                    {error}
                </InlineMessage>
            )}
        </Section>
    );
}

function Development({ request }: { request: ReviewRequest }) {
    const { pullRequests, commitCount } = request;

    if (0 === pullRequests.length && 0 === commitCount) {
        return <span className={shared.muted}>None yet</span>;
    }

    return (
        <>
            {pullRequests.length > 0 && (
                <ul aria-label="Pull requests" className={styles.list} data-testid="pull-request-list">
                    {pullRequests.map(({ url, state, title }) => (
                        <li key={url} className={styles.pullRequest}>
                            <PullRequestStateLabel state={state} />
                            <Link href={url} target="_blank" rel="noreferrer">
                                {url}
                            </Link>
                            {null !== title && <span className={shared.muted}>{title}</span>}
                        </li>
                    ))}
                </ul>
            )}
            {commitCount > 0 && (
                <Link as={RouterLink} to={`/requests/${request.id}?tab=${CHANGES_TAB}`} data-testid="linked-commits">
                    {commitCount} linked {1 === commitCount ? 'commit' : 'commits'}
                </Link>
            )}
        </>
    );
}
