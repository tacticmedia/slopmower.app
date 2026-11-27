import { CheckIcon, KebabHorizontalIcon } from '@primer/octicons-react';
import { ActionList, ActionMenu, IconButton, VisuallyHidden } from '@primer/react';
import { formatLineHash, type LineRange } from '../code/lineHash';
import { useCopy } from '../layout/CopyButton';
import styles from './LineOptions.module.css';

type Props = {
    range: LineRange;
    lines: readonly string[];
    /** The path of this view of the file, without the line hash. */
    viewHref: string;
};

/** GitHub's "Line N options" on a selected range. */
export function LineOptions({ range, lines, viewHref }: Props) {
    const { state, copy } = useCopy();

    return (
        <span className={styles.options}>
            <ActionMenu>
                <ActionMenu.Anchor>
                    <IconButton size="small" variant="invisible" className={styles.button} icon={'copied' === state ? CheckIcon : KebabHorizontalIcon} aria-label={`Line ${range.start} options`} />
                </ActionMenu.Anchor>
                <ActionMenu.Overlay>
                    <ActionList>
                        <ActionList.Item onSelect={() => copy(lines.slice(range.start - 1, range.end).join('\n'))}>Copy lines</ActionList.Item>
                        <ActionList.Item onSelect={() => copy(`${window.location.origin}${viewHref}${formatLineHash(range)}`)}>Copy permalink</ActionList.Item>
                    </ActionList>
                </ActionMenu.Overlay>
            </ActionMenu>
            {'failed' === state && <span className={styles.hint}>Copy failed</span>}
            <VisuallyHidden role="status">{{ idle: '', copied: 'Copied.', failed: 'Copy failed.' }[state]}</VisuallyHidden>
        </span>
    );
}
