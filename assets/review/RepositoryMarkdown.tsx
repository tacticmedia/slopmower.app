import { Spinner } from '@primer/react';
import { type ComponentProps, lazy, Suspense, useCallback, useMemo } from 'react';
import { GitHubImage } from './GitHubImage';
import { readmeUrl } from './readmeUrl';

const MarkdownBody = lazy(() => import('../comments/MarkdownBody').then(({ MarkdownBody }) => ({ default: MarkdownBody })));

type Props = {
    markdown: string;
    reviewId: string;
    commitSha: string;
    /** The directory of the Markdown file, `""` for the root. */
    dir: string;
    /** The directories in `dir`, by path. */
    directories: ReadonlySet<string>;
    /** Browser only (D114): the images come from this GitHub repository. */
    gitHubRepositoryId: string | null;
};

/** A Markdown file of the review commit, rendered as GitHub renders a README, with {@link readmeUrl} for its URLs. */
export function RepositoryMarkdown({ markdown, reviewId, commitSha, dir, directories, gitHubRepositoryId }: Props) {
    const resolveUrl = useCallback(
        (url: string, attribute: 'href' | 'src') => readmeUrl(url, attribute, { reviewId, dir, directories, imagesFromGitHub: null !== gitHubRepositoryId }),
        [reviewId, dir, directories, gitHubRepositoryId],
    );
    const image = useMemo(
        () => (null === gitHubRepositoryId ? undefined : (props: ComponentProps<'img'>) => <GitHubImage {...props} repositoryId={gitHubRepositoryId} commitSha={commitSha} />),
        [gitHubRepositoryId, commitSha],
    );

    return (
        <Suspense fallback={<Spinner srText="Loading the Markdown" />}>
            <MarkdownBody markdown={markdown} resolveUrl={resolveUrl} readme image={image} />
        </Suspense>
    );
}
