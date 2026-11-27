import { CodeIcon, CommentDiscussionIcon } from '@primer/octicons-react';
import { Banner, Heading, Link, RelativeTime, UnderlineNav } from '@primer/react';
import { lazy, Suspense } from 'react';
import { Outlet, Link as RouterLink, useLoaderData, useMatch } from 'react-router';
import type { Review } from '../../api/types/review';
import { useDocumentTitle } from '../../layout/useDocumentTitle';
import { AgentPromptsOverlay } from '../../review/AgentPromptsOverlay';
import { SubmitFeedbackOverlay } from '../../review/SubmitFeedbackOverlay';
import { IndexProgress } from '../../review/IndexProgress';
import { QuickOpen } from '../../review/QuickOpen';
import { ReviewActionsMenu } from '../../review/ReviewActionsMenu';
import { shortSha } from '../../review/shortSha';
import styles from './ReviewLayout.module.css';
import type { ReviewData } from './reviewData';

// A separate chunk, so the notice of typed text stays out of the shell bundle.
const UnsentReviewText = lazy(() => import('../../review/UnsentReviewText').then(({ UnsentReviewText }) => ({ default: UnsentReviewText })));

function ClosedBanner({ review }: { review: Extract<Review, { state: 'closed' }> }) {
    return (
        <Banner
            className={styles.closed}
            variant="warning"
            title="This review is closed and read-only"
            data-testid="review-closed"
            description={
                <>
                    {review.closedBy.name} closed it <RelativeTime datetime={review.closedAt} />.
                    {null !== review.closeNote && <span className={styles.note}>{review.closeNote}</span>}
                </>
            }
        />
    );
}

function ReviewNavigation({ review }: { review: Review }) {
    const onRequests = null !== useMatch('/reviews/:reviewId/requests');

    return (
        <UnderlineNav aria-label="Review" variant="flush">
            <UnderlineNav.Item as={RouterLink} to={`/reviews/${review.id}`} leadingVisual={<CodeIcon />} aria-current={onRequests ? undefined : 'page'}>
                Code
            </UnderlineNav.Item>
            <UnderlineNav.Item
                as={RouterLink}
                to={`/reviews/${review.id}/requests`}
                leadingVisual={<CommentDiscussionIcon />}
                counter={review.counts.total}
                aria-current={onRequests ? 'page' : undefined}
            >
                Requests
            </UnderlineNav.Item>
        </UnderlineNav>
    );
}

export function ReviewLayout() {
    const { review, drafts } = useLoaderData<ReviewData>();
    // Every tab but Requests is the code browser.
    const codeBrowser = null === useMatch('/reviews/:reviewId/requests');
    useDocumentTitle(review.title);

    return (
        <div className={styles.page} data-code-browser={codeBrowser ? '' : undefined} data-full-width={codeBrowser ? '' : undefined}>
            <header className={styles.header}>
                <div className={styles.titleRow}>
                    <div className={styles.titleText}>
                        <Link as={RouterLink} to={`/repositories/${review.repositoryId}`} className={styles.repository}>
                            {review.repositoryName}
                        </Link>
                        <Heading as="h1">{review.title}</Heading>
                        <span className={styles.meta}>
                            <code>{review.ref}</code> at <code title={review.commitSha}>{shortSha(review.commitSha)}</code>, started by{' '}
                            {review.startedBy.name} <RelativeTime datetime={review.createdAt} />
                        </span>
                    </div>
                    <div className={styles.reviewActions}>
                        <QuickOpen reviewId={review.id} indexState={review.index.state} />
                        <AgentPromptsOverlay reviewId={review.id} />
                        {'open' === review.state && drafts.length > 0 && <SubmitFeedbackOverlay reviewId={review.id} draftCount={drafts.length} delivery={review.delivery} pullRequests={review.capabilities.pullRequests} />}
                        <ReviewActionsMenu review={review} draftCount={drafts.length} />
                    </div>
                </div>
                <IndexProgress index={review.index} />
                <ReviewNavigation review={review} />
            </header>
            {'closed' === review.state && (
                <>
                    <ClosedBanner review={review} />
                    <Suspense fallback={null}>
                        <UnsentReviewText key={review.id} reviewId={review.id} />
                    </Suspense>
                </>
            )}
            <Outlet />
        </div>
    );
}
