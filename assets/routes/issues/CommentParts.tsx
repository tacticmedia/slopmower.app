import { ActionList, ActionMenu, Checkbox, FormControl, Label, type LabelProps, Link } from '@primer/react';
import { Link as RouterLink, useSearchParams } from 'react-router';
import type { Actor } from '../../api/types/actor';
import { COMMENT_LABELS, type CommentLabel } from '../../api/types/common';
import { labelFilter } from './issueData';

export const COMMENT_LABEL_TEXT: Record<CommentLabel, string> = {
    comment: 'Comment',
    decision: 'Decision',
    question: 'Question',
    answer: 'Answer',
    dismissal: 'Dismissal',
    finding: 'Finding',
    deviation: 'Deviation',
    scope_creep: 'Scope creep',
    review: 'Review',
    coordination: 'Coordination',
};

/** The texts of `CommentLabel` in docs/specs (D121). */
export const COMMENT_LABEL_MEANINGS: Record<CommentLabel, string> = {
    comment: 'A remark.',
    decision: 'A choice about the product or the design, with its reason.',
    question: 'Asks the user with its questions.',
    answer: 'The answers of a user to a question comment, which it replaces.',
    dismissal: 'The user does not answer a question comment, which it replaces.',
    finding: 'A fact that the user needs, with its source; research goes into notes.',
    deviation: 'The work differs from the plan.',
    scope_creep: 'Work that came up and was left out, or was added.',
    review: 'The findings of a reviewing agent.',
    coordination: 'An agreement between agents, for example the order of merges; the web UI hides it until the user shows it.',
};

/** A colour for the labels that a reader acts on. The others are gray. */
const VARIANTS: Record<CommentLabel, NonNullable<LabelProps['variant']>> = {
    comment: 'secondary',
    decision: 'done',
    question: 'severe',
    answer: 'success',
    dismissal: 'secondary',
    finding: 'secondary',
    deviation: 'attention',
    scope_creep: 'secondary',
    review: 'secondary',
    coordination: 'secondary',
};

const FILTER_OPTIONS: readonly (CommentLabel | null)[] = [null, ...COMMENT_LABELS];

/** After the name of the actor, with its own space. `comment` is the default and shows no badge. */
export function CommentLabelBadge({ label }: { label: CommentLabel | null }) {
    if (null === label || 'comment' === label) {
        return null;
    }

    return (
        <>
            {' '}
            <Label variant={VARIANTS[label]} data-testid="comment-label">
                {COMMENT_LABEL_TEXT[label]}
            </Label>
        </>
    );
}

/** Sets the URL search parameter `label`, which {@link labelFilter} reads. */
export function CommentLabelFilter() {
    const [searchParams, setSearchParams] = useSearchParams();
    const filter = labelFilter(searchParams);

    return (
        <ActionMenu>
            <ActionMenu.Button size="small">Label: {null === filter ? 'All' : COMMENT_LABEL_TEXT[filter]}</ActionMenu.Button>
            <ActionMenu.Overlay>
                <ActionList selectionVariant="single">
                    {FILTER_OPTIONS.map((label) => (
                        <ActionList.Item key={label ?? 'all'} selected={label === filter} onSelect={() => setSearchParams(null === label ? {} : { label })}>
                            {null === label ? 'All' : COMMENT_LABEL_TEXT[label]}
                        </ActionList.Item>
                    ))}
                </ActionList>
            </ActionMenu.Overlay>
        </ActionMenu>
    );
}

/** `coordination` comments stay hidden until the URL search parameter `coordination` is `shown`, or the label filter selects them (D168). */
export function showsCoordination(search: URLSearchParams): boolean {
    return 'shown' === search.get('coordination') || 'coordination' === labelFilter(search);
}

export function CoordinationSwitch() {
    const [searchParams, setSearchParams] = useSearchParams();

    if ('coordination' === labelFilter(searchParams)) {
        return null;
    }

    const show = (shown: boolean) =>
        setSearchParams((previous) => {
            const next = new URLSearchParams(previous);
            if (shown) {
                next.set('coordination', 'shown');
            } else {
                next.delete('coordination');
            }
            return next;
        });

    return (
        <FormControl>
            <Checkbox checked={showsCoordination(searchParams)} onChange={(event) => show(event.target.checked)} />
            <FormControl.Label>Show coordination</FormControl.Label>
        </FormControl>
    );
}

export function NoCommentWithLabel() {
    return (
        <>
            No comment has this label.{' '}
            <Link as={RouterLink} to={{ search: '' }}>
                Clear the filter
            </Link>
        </>
    );
}

export function ActorName({ actor }: { actor: Actor }) {
    return (
        <>
            <strong>{actor.name}</strong>
            {'agent' === actor.kind && (
                <>
                    {' '}
                    <Label variant="secondary">Agent</Label>
                </>
            )}
        </>
    );
}
