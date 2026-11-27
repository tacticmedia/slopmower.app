import { CheckIcon, CopyIcon } from '@primer/octicons-react';
import { Button, IconButton, VisuallyHidden } from '@primer/react';
import { useEffect, useState } from 'react';
import styles from './CopyButton.module.css';

type CopyState = 'idle' | 'copied' | 'failed';

const RESULT_DURATION_MS = 2000;

/** The result of the last copy, for {@link RESULT_DURATION_MS}. */
export function useCopy(): { state: CopyState; copy(text: string): void } {
    const [state, setState] = useState<CopyState>('idle');

    useEffect(() => {
        if ('idle' === state) {
            return;
        }
        const timer = setTimeout(() => setState('idle'), RESULT_DURATION_MS);

        return () => clearTimeout(timer);
    }, [state]);

    // navigator.clipboard is undefined outside a secure context. The promise chain turns that TypeError into a failure.
    const copy = (text: string): void => {
        Promise.resolve()
            .then(() => navigator.clipboard.writeText(text))
            .then(
                () => setState('copied'),
                () => setState('failed'),
            );
    };

    return { state, copy };
}

/** `iconOnly` shows the label as the tooltip of an icon button. */
export function CopyButton({ text, label, iconOnly = false }: { text: string; label: string; iconOnly?: boolean }) {
    const { state, copy } = useCopy();

    return (
        <span className={styles.copy}>
            {iconOnly ? (
                <IconButton size="small" icon={'copied' === state ? CheckIcon : CopyIcon} aria-label={label} onClick={() => copy(text)} />
            ) : (
                <Button size="small" leadingVisual={'copied' === state ? CheckIcon : CopyIcon} onClick={() => copy(text)}>
                    {{ idle: label, copied: 'Copied', failed: 'Copy failed' }[state]}
                </Button>
            )}
            {'failed' === state && <span className={styles.hint}>Select the text and copy it.</span>}
            <VisuallyHidden role="status">{'copied' === state ? 'Copied.' : ''}</VisuallyHidden>
        </span>
    );
}
