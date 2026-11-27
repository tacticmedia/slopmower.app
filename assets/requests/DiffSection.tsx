import { DownloadIcon } from '@primer/octicons-react';
import { Button, Spinner } from '@primer/react';
import { lazy, Suspense } from 'react';
import { usePreference } from '../layout/usePreference';
import styles from './Requests.module.css';

// A separate chunk, so the diff library loads with the first diff.
const ProposalDiff = lazy(() => import('../code/CommitDiff').then(({ ProposalDiff }) => ({ default: ProposalDiff })));

type Props = {
    /** The accessible name of the section. */
    label: string;
    diff: string;
    cacheKey: string;
    fileName: string;
};

/** A diff of an agent with "Download .diff", on the request detail. */
export function DiffSection({ label, diff, cacheKey, fileName }: Props) {
    const [wrap] = usePreference('wrap');

    return (
        <section className={styles.proposalDiff} aria-label={label}>
            <Button size="small" leadingVisual={DownloadIcon} onClick={() => download(diff, fileName)} className={styles.download}>
                Download .diff
            </Button>
            <Suspense
                fallback={
                    <p className={styles.muted}>
                        <Spinner size="small" srText={null} /> Loading the diff
                    </p>
                }
            >
                <ProposalDiff diff={diff} cacheKey={cacheKey} overflow={wrap ? 'wrap' : 'scroll'} />
            </Suspense>
        </section>
    );
}

function download(diff: string, fileName: string): void {
    const url = URL.createObjectURL(new Blob([diff], { type: 'text/x-diff' }));
    const link = document.createElement('a');
    link.href = url;
    link.download = fileName;
    link.click();
    // After the click hands the URL to the download.
    setTimeout(() => URL.revokeObjectURL(url));
}
