import { Heading, Link, RelativeTime } from '@primer/react';
import { Link as RouterLink, useLoaderData, useOutlet, useSearchParams } from 'react-router';
import { MarkdownBody } from '../../comments/MarkdownBody';
import { QuestionList } from '../../comments/Questions';
import { useDocumentTitle } from '../../layout/useDocumentTitle';
import headerStyles from '../../requests/RequestListHeader.module.css';
import rowStyles from '../../requests/RequestRow.module.css';
import listStyles from '../requests/RequestList.module.css';
import { ActorName, CommentLabelBadge, CommentLabelFilter, CoordinationSwitch, NoCommentWithLabel, showsCoordination } from './CommentParts';
import { BugLabel } from './IssueStatusLabel';
import styles from './Issues.module.css';
import { labelFilter, type ProjectCommentsData } from './issueData';
import { useIssuePanelLink } from './issuePanelLink';

/** The comments of one project across its issues, newest first. The label filter is the URL search parameter `label` of I5. */
export function ProjectCommentsRoute() {
    const { project, comments: loaded } = useLoaderData<ProjectCommentsData>();
    const [searchParams] = useSearchParams();
    const filter = labelFilter(searchParams);
    const comments = showsCoordination(searchParams) ? loaded : loaded.filter(({ label }) => 'coordination' !== label);
    const panelLink = useIssuePanelLink();
    const panel = useOutlet();
    useDocumentTitle(null === panel ? `Comments of ${project.name}` : null);

    return (
        <div className={styles.page}>
            <header className={styles.header}>
                <Link as={RouterLink} to={`/projects/${project.key}`} className={styles.back}>
                    Issues of {project.name}
                </Link>
                <Heading as="h1">Comments of {project.name}</Heading>
            </header>
            <div className={listStyles.box}>
                <div className={headerStyles.header} data-testid="comment-filters">
                    <span className={styles.count}>
                        {comments.length} {1 === comments.length ? 'comment' : 'comments'}
                    </span>
                    <div className={headerStyles.tools}>
                        <CoordinationSwitch />
                        <CommentLabelFilter />
                    </div>
                </div>
                {0 === comments.length ? (
                    <p className={listStyles.empty} data-testid="comment-list-empty">
                        {null !== filter ? <NoCommentWithLabel /> : 0 === loaded.length ? 'No comments yet.' : 'Each comment is coordination.'}
                    </p>
                ) : (
                    <ul className={listStyles.list} aria-label="Comments" data-testid="comment-list">
                        {comments.map((comment) => (
                            <li key={comment.id} className={`${rowStyles.row} ${styles.row}`} data-testid="comment-row">
                                <div className={rowStyles.body}>
                                    <div className={rowStyles.headline}>
                                        <Link as={RouterLink} {...panelLink(comment.issue.key)} className={rowStyles.title}>
                                            {comment.issue.title}
                                        </Link>
                                        <span className={rowStyles.labels}>
                                            <BugLabel category={comment.issue.category} />
                                            <CommentLabelBadge label={comment.label} />
                                        </span>
                                    </div>
                                    <div className={rowStyles.meta}>
                                        <span className={rowStyles.metaItem}>{comment.issue.key}</span>
                                        <span className={rowStyles.metaItem}>
                                            <ActorName actor={comment.actor} />
                                        </span>
                                    </div>
                                    {null !== comment.body && '' !== comment.body && <MarkdownBody markdown={comment.body} />}
                                    {comment.questions.length > 0 && <QuestionList questions={comment.questions} />}
                                </div>
                                <div className={`${rowStyles.aside} ${styles.commentTime}`}>
                                    <RelativeTime datetime={comment.createdAt} />
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
            {panel}
        </div>
    );
}
