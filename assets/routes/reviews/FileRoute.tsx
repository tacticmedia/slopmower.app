import { CheckIcon, DownloadIcon } from '@primer/octicons-react';
import { Button, ButtonGroup, IconButton, SegmentedControl, Spinner } from '@primer/react';
import { lazy, type ReactNode, Suspense, useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useLoaderData, useLocation, useNavigate, useRouteLoaderData } from 'react-router';
import type { Actor } from '../../api/types/actor';
import type { Blame } from '../../api/types/blame';
import type { FileContent } from '../../api/types/file-content';
import type { Me } from '../../api/types/me';
import type { Symbol as CodeSymbol } from '../../api/types/symbol';
import { type CodeAnnotation, NO_ANNOTATIONS, stableAnnotations, threadsByLine } from '../../code/annotations';
import type { LineGeometry, NamePosition, Overflow } from '../../code/CodeFile';
import { type LineRange, lineRange, parseLineHash } from '../../code/lineHash';
import { anchorInput, bottomLine, type GestureRange } from '../../code/rangeSelection';
import { enclosingScopes, matchingSymbol, symbolKindLabel } from '../../code/symbolMatch';
import { CommentBox, type CommentText } from '../../comments/CommentBox';
import { CommentOnLinesForm } from '../../comments/CommentOnLinesForm';
import { type DraftLines, DraftLinesContext } from '../../comments/draftLines';
import { type DraftView, fileDraftViews } from '../../comments/draftView';
import { UnsentDraft } from '../../comments/Questions';
import { ThreadList } from '../../comments/ThreadList';
import { linesText } from '../../comments/threadView';
import { type Composer, storedComposerRange, storedComposers, useFileComments } from '../../comments/useFileComments';
import { CopyButton } from '../../layout/CopyButton';
import { usePreference } from '../../layout/usePreference';
import { BlameColumn } from '../../review/BlameColumn';
import { BlameLegend } from '../../review/BlameLegend';
import { FileHeader } from '../../review/FileHeader';
import { blameHref, fileHref } from '../../review/fileHref';
import { FilePlaceholder } from '../../review/FilePlaceholder';
import { GoToDeclaration } from '../../review/GoToDeclaration';
import { LineOptions } from '../../review/LineOptions';
import { RepositoryMarkdown } from '../../review/RepositoryMarkdown';
import { formatSize } from '../../layout/byteSize';
import { ScopeLines } from '../../review/ScopeLines';
import { SymbolsMenu } from '../../review/SymbolsMenu';
import { ViewedCheckbox } from '../../review/ViewedCheckbox';
import { useGoToDeclaration } from './declarationsData';
import type { FileView } from './fileData';
import styles from './FileRoute.module.css';
import type { ReviewData } from './reviewData';
import { useFileSymbols } from './symbolsData';
import { useLineSelection } from './useLineSelection';

// A separate chunk, so the code viewer library stays out of the shell bundle.
const CodeFile = lazy(() => import('../../code/CodeFile').then(({ CodeFile }) => ({ default: CodeFile })));

type Comments = ReturnType<typeof useFileComments>;
type LineSelection = ReturnType<typeof useLineSelection>;
type View = 'Preview' | 'Code' | 'Blame';

/** GitHub's address of the Code view of a Markdown file. */
const PLAIN_SEARCH = '?plain=1';

/**
 * Not keyed by path, so the worker pool in CodeFile stays up while files change.
 */
export function FileRoute() {
    const { content, text, threads, blame, directories } = useLoaderData<FileView>();
    const { caller } = loaded(useRouteLoaderData<Me>('root'), 'root');
    const { review, drafts, viewedPaths } = loaded(useRouteLoaderData<ReviewData>('review'), 'review');
    const fileDrafts = useMemo(() => fileDraftViews(drafts, content.path), [drafts, content.path]);
    const selection = useLineSelection(content.path, content.lineCount);
    // Browser only (D114): V7 gives no raw URL, and the server has no symbols.
    const browserOnly = null === content.rawUrl;
    const { symbols, failed: symbolsFailed } = useFileSymbols(review.id, content.path, null === text ? null : { language: content.language, text, inBrowser: browserOnly });
    // An exact symbol range anchors to the symbol.
    const symbolAt = useCallback((range: LineRange) => (null === symbols || browserOnly ? null : matchingSymbol(symbols, range)), [symbols, browserOnly]);
    const comments = useFileComments({ reviewId: review.id, path: content.path, threads, drafts: fileDrafts, select: selection.select, symbolAt });
    const commentable = 'open' === review.state;
    // The blame view keeps one row height, so it has no threads and no line wrap.
    const blameMode = null !== blame;
    const writable = commentable && !blameMode;
    const { search, hash } = useLocation();
    const navigate = useNavigate();
    const markdown = 'markdown' === content.language;
    const plain = '1' === new URLSearchParams(search).get('plain');
    const lineHash = null !== parseLineHash(hash);
    const preview = markdown && !blameMode && !plain && !lineHash;
    // A line hash opens Code, and `?plain=1` keeps Code when the selection clears.
    const codeWithoutPlain = markdown && !blameMode && !plain && lineHash;
    const fileThreads = useMemo(() => comments.threads.filter((thread) => null === thread.range), [comments.threads]);
    const filePendingDrafts = useMemo(() => comments.drafts.filter((draft) => null === draft.range), [comments.drafts]);
    // A live close keeps the composer state; the notice of the closed review shows its text.
    const fileComposer = commentable && null !== comments.composer && null === comments.composer.range ? comments.composer : null;
    const [wrap, setWrap] = usePreference('wrap');
    // V14 resolves names in PHP files only.
    const navigable = 'php' === content.language && null !== text && !browserOnly;
    const goTo = useGoToDeclaration(review.id, content.path);
    const { select } = selection;
    const { open } = comments;
    const commentOnLines = useCallback(
        (range: LineRange) => {
            select(range);
            open(range);
        },
        [select, open],
    );
    // The pending comment whose edit highlights its lines.
    const [draftHighlight, setDraftHighlight] = useState<{ key: string; range: LineRange } | null>(null);
    const highlightDraft = useCallback((key: string, range: LineRange | null) => setDraftHighlight((current) => (null === range ? (current?.key === key ? null : current) : { key, range })), []);
    const { lineCount, path } = content;
    const draftLines = useMemo<DraftLines | null>(() => {
        if (null === lineCount) {
            return null;
        }
        return { lineCount, anchor: (range) => anchorInput(path, range, symbolAt(range)?.fqn ?? null), highlight: highlightDraft };
    }, [lineCount, path, symbolAt, highlightDraft]);
    const commentOnSymbol = useCallback(
        (symbol: CodeSymbol) => {
            const range = lineRange(symbol.range.startLine, symbol.range.endLine);
            select(range);
            open(range, symbol);
        },
        [select, open],
    );

    // Once per file (D109).
    const restoredPath = useRef<string | null>(null);
    useEffect(() => {
        if (!writable || restoredPath.current === content.path) {
            return;
        }
        restoredPath.current = content.path;
        const range = storedComposerRange(review.id, content.path);
        if (null === range) {
            open(null);
        } else if (undefined !== range && null !== content.lineCount && range.end <= content.lineCount) {
            commentOnLines(range);
        }
    }, [writable, review.id, content.path, content.lineCount, open, commentOnLines]);

    useEffect(() => {
        if (codeWithoutPlain) {
            void navigate({ search: PLAIN_SEARCH, hash }, { replace: true, defaultShouldRevalidate: false });
        }
    }, [codeWithoutPlain, hash, navigate]);

    const lines = useMemo(() => (null === text ? [] : text.split('\n')), [text]);
    const viewHref = blameMode ? blameHref(review.id, content.path) : fileHref(review.id, content.path);
    const lineOptions = useCallback((range: LineRange) => <LineOptions range={range} lines={lines} viewHref={viewHref} />, [lines, viewHref]);
    // Kept per path, so the scopes of the previous file never show.
    const [scopes, setScopes] = useState<{ path: string; symbols: readonly CodeSymbol[] }>({ path: content.path, symbols: [] });
    // A ref, so FileRoute renders again only when the scopes change, not with each line that scrolls by.
    const topLine = useRef(1);
    const followTopLine = useCallback(
        (line: number) => {
            topLine.current = line;
            const next = null === symbols ? [] : enclosingScopes(symbols, line);
            setScopes((previous) => (previous.path === content.path && sameSymbols(previous.symbols, next) ? previous : { path: content.path, symbols: next }));
        },
        [symbols, content.path],
    );

    // The symbols can arrive after the scroll that set the top line.
    useEffect(() => followTopLine(topLine.current), [followTopLine]);
    const goToLine = useCallback((line: number) => select(lineRange(line, line)), [select]);

    return (
        <section className={styles.file} aria-label={content.path}>
            <FileHeader
                reviewId={review.id}
                repositoryName={review.repositoryName}
                path={content.path}
                planToApprove={threads.some((thread) => thread.proposalPending)}
                suggestion={threads.some((thread) => 'pending' === thread.suggestion)}
                summary={
                    <>
                        <ViewSwitch reviewId={review.id} path={content.path} view={blameMode ? 'Blame' : preview ? 'Preview' : 'Code'} markdown={markdown} canBlame={null !== text} />
                        <FileSummary content={content} text={text} />
                    </>
                }
                toolbarBelow={null === blame ? undefined : <BlameLegend contributorCount={blame.contributors.length} />}
                stuckBelow={preview ? undefined : <ScopeLines scopes={scopes.path === content.path ? scopes.symbols : []} lines={lines} onChoose={goToLine} />}
            >
                {navigable && <GoToDeclaration key={content.path} outcome={goTo.outcome} onSubmit={(name) => goTo.named(name, selection.selection?.start ?? topLine.current)} onChoose={(target) => void goTo.go(target)} onDismiss={goTo.dismiss} />}
                {null !== text && !blameMode && !preview && (
                    <Button size="small" aria-pressed={wrap} leadingVisual={wrap ? CheckIcon : undefined} onClick={() => setWrap(!wrap)}>
                        Wrap lines
                    </Button>
                )}
                {writable && !preview && null !== text && null !== content.lineCount && <CommentOnLinesForm lineCount={content.lineCount} onSubmit={commentOnLines} />}
                {writable && !preview && null !== text && !browserOnly && <SymbolsMenu symbols={symbols} failed={symbolsFailed} onChoose={commentOnSymbol} />}
                {writable && (
                    <Button size="small" onClick={() => open(null)}>
                        Comment on file
                    </Button>
                )}
                {/* The route stays mounted across files, so the key drops the result of another file. */}
                <ViewedCheckbox key={content.path} path={content.path} viewed={viewedPaths.includes(content.path)} disabled={!commentable} />
                <RawActions content={content} text={text} repositoryName={review.repositoryName} />
            </FileHeader>
            {blame?.ignoreRevsFile && (
                <p className={styles.ignoreRevs} data-testid="ignore-revs">
                    Ignoring revisions in <code>.git-blame-ignore-revs</code>.
                </p>
            )}
            {!commentable && !blameMode && <UnsentComposers key={content.path} reviewId={review.id} path={content.path} />}
            {!blameMode && (fileThreads.length > 0 || filePendingDrafts.length > 0 || null !== fileComposer) && (
                <div className={styles.fileThreads} data-testid="file-threads">
                    <ThreadList threads={fileThreads} caller={caller} drafts={filePendingDrafts} draftsEditable={commentable}>
                        {null !== fileComposer && <ComposerBox composer={fileComposer} onSubmit={comments.submit} onCancel={comments.cancel} />}
                    </ThreadList>
                </div>
            )}
            {null === text ? (
                <div className={styles.code}>
                    <FilePlaceholder content={content} />
                </div>
            ) : preview && null !== directories ? (
                <div className={`${styles.code} ${styles.preview}`} data-testid="markdown-preview">
                    <RepositoryMarkdown
                        markdown={text}
                        reviewId={review.id}
                        commitSha={content.commitSha}
                        dir={content.path.slice(0, Math.max(content.path.lastIndexOf('/'), 0))}
                        directories={directories}
                        gitHubRepositoryId={browserOnly ? review.repositoryId : null}
                    />
                </div>
            ) : (
                <DraftLinesContext value={draftLines}>
                    <Code
                        content={content}
                        text={text}
                        selection={selection}
                        comments={comments}
                        caller={caller}
                        onComment={writable ? open : null}
                        onNavigate={navigable ? goTo.atPosition : null}
                        overflow={wrap && !blameMode ? 'wrap' : 'scroll'}
                        onTopLineChange={followTopLine}
                        blame={blame}
                        highlight={draftHighlight?.range ?? null}
                        lineOptions={lineOptions}
                    />
                </DraftLinesContext>
            )}
        </section>
    );
}

/** As on GitHub: `2343 lines (2021 loc) · 79.1 KB`. */
function FileSummary({ content, text }: { content: FileContent; text: string | null }) {
    const linesOfCode = useMemo(() => (null === text ? 0 : text.split('\n').filter((line) => '' !== line.trim()).length), [text]);
    const size = formatSize(content.sizeBytes);

    return <span className={styles.fileSummary}>{null === text || null === content.lineCount ? size : `${content.lineCount} lines (${linesOfCode} loc) · ${size}`}</span>;
}

/** GitHub's "Preview | Code | Blame" of a Markdown file, else "Code | Blame". Code and Blame keep the line hash. */
function ViewSwitch({ reviewId, path, view, markdown, canBlame }: { reviewId: string; path: string; view: View; markdown: boolean; canBlame: boolean }) {
    const navigate = useNavigate();
    const { hash } = useLocation();
    const views: View[] = markdown ? ['Preview', 'Code', 'Blame'] : ['Code', 'Blame'];
    const hrefs: Record<View, string> = {
        Preview: fileHref(reviewId, path),
        Code: `${fileHref(reviewId, path)}${markdown ? PLAIN_SEARCH : ''}${hash}`,
        Blame: `${blameHref(reviewId, path)}${hash}`,
    };

    // A change of the search part would run the root and review loaders again.
    return (
        <SegmentedControl aria-label="File view" size="small" onChange={(index) => void navigate(hrefs[views[index] ?? view], { defaultShouldRevalidate: false })}>
            {views.map((name) => (
                <SegmentedControl.Button key={name} selected={name === view} disabled={'Blame' === name && !canBlame}>
                    {name}
                </SegmentedControl.Button>
            ))}
        </SegmentedControl>
    );
}

/** V8 serves the bytes as `text/plain` with a sandbox CSP, so "Raw" opens them in a tab. Browser only has no V8. */
function RawActions({ content, text, repositoryName }: { content: FileContent; text: string | null; repositoryName: string }) {
    const { rawUrl } = content;

    return (
        <ButtonGroup>
            {null === rawUrl ? (
                <Button as="a" size="small" href={`https://github.com/${repositoryName}/blob/${content.commitSha}/${content.path.split('/').map(encodeURIComponent).join('/')}`} target="_blank" rel="noreferrer">
                    View on GitHub
                </Button>
            ) : (
                <Button as="a" size="small" href={rawUrl} target="_blank" rel="noreferrer">
                    Raw
                </Button>
            )}
            {null !== text && <CopyButton text={text} label="Copy raw file" iconOnly />}
            {null !== rawUrl && <IconButton as="a" size="small" href={rawUrl} download={content.path.slice(content.path.lastIndexOf('/') + 1)} icon={DownloadIcon} aria-label="Download raw file" />}
        </ButtonGroup>
    );
}

type CodeProps = {
    content: FileContent;
    text: string;
    selection: LineSelection;
    comments: Comments;
    caller: Actor;
    /** Null on a closed review. */
    onComment: ((range: LineRange) => void) | null;
    /** Null for a file that is not PHP. */
    onNavigate: ((position: NamePosition) => void) | null;
    overflow: Overflow;
    onTopLineChange(line: number): void;
    /** Set in the blame view, which shows no threads. */
    blame: Blame | null;
    /** Shown instead of the selection. */
    highlight: LineRange | null;
    lineOptions(range: LineRange): ReactNode;
};

const draftLine = (draft: DraftView): number | null => (null === draft.range ? null : bottomLine(draft.range));

function Code({ content, text, selection, comments, caller, onComment, onNavigate, overflow, onTopLineChange, blame, highlight, lineOptions }: CodeProps) {
    const { threads, drafts, submit, cancel } = comments;
    const commentable = null !== onComment;
    const composer = commentable ? comments.composer : null;
    const composerLine = null !== composer && null !== composer.range ? bottomLine(composer.range) : null;
    const lines = useMemo(() => threadsByLine(threads, (thread) => (null === thread.range ? null : bottomLine(thread.range)), composerLine), [threads, composerLine]);
    const draftLines = useMemo(() => threadsByLine(drafts, draftLine, null), [drafts]);
    // Kept per path: a line keeps its annotation index while its file is shown.
    const [annotated, setAnnotated] = useState<{ path: string; annotations: readonly CodeAnnotation[] }>({ path: content.path, annotations: NO_ANNOTATIONS });
    const currentAnnotations = stableAnnotations(annotated.path === content.path ? annotated.annotations : NO_ANNOTATIONS, [...lines.keys(), ...draftLines.keys()]);

    if (annotated.path !== content.path || currentAnnotations !== annotated.annotations) {
        setAnnotated({ path: content.path, annotations: currentAnnotations });
    }

    const renderAnnotation = useCallback(
        (lineNumber: number) => {
            const line = lines.get(lineNumber);
            const lineDrafts = draftLines.get(lineNumber)?.threads;

            return undefined === line && undefined === lineDrafts ? null : (
                <ThreadList threads={line?.threads ?? []} caller={caller} drafts={lineDrafts} draftsEditable={commentable}>
                    {true === line?.composer && null !== composer && <ComposerBox composer={composer} onSubmit={submit} onCancel={cancel} />}
                </ThreadList>
            );
        },
        [lines, draftLines, caller, commentable, composer, submit, cancel],
    );
    const comment = useCallback((gesture: GestureRange) => onComment?.(lineRange(gesture.start, gesture.end)), [onComment]);
    const beside = useCallback((geometry: LineGeometry | null) => (null === blame ? null : <BlameColumn blame={blame} geometry={geometry} />), [blame]);

    return (
        <div className={styles.code} data-testid="code-view">
            <Suspense
                fallback={
                    <div className={styles.loading}>
                        <Spinner srText="Loading the code" />
                    </div>
                }
            >
                <CodeFile
                    path={content.path}
                    blobSha={content.blobSha}
                    contents={text}
                    selection={selection.selection}
                    highlight={highlight}
                    onSelectionChange={selection.change}
                    onSelectionCommit={selection.commit}
                    annotations={null === blame ? currentAnnotations : NO_ANNOTATIONS}
                    renderAnnotation={renderAnnotation}
                    onComment={null === onComment ? null : comment}
                    onNavigate={onNavigate}
                    overflow={overflow}
                    onTopLineChange={onTopLineChange}
                    beside={null === blame ? undefined : beside}
                    selectionActions={lineOptions}
                />
            </Suspense>
        </div>
    );
}

type ComposerBoxProps = {
    composer: Composer;
    onSubmit(text: CommentText): boolean;
    onCancel(): void;
};

function ComposerBox({ composer, onSubmit, onCancel }: ComposerBoxProps) {
    return (
        <CommentBox
            key={composer.key}
            label={composerLabel(composer)}
            labelVisible
            submitLabel="Add comment"
            draftKey={composer.draftKey}
            onSubmit={onSubmit}
            askForPlan={composer.requireApproval}
            initialType={composer.type}
            initialGroup={composer.group}
            titled
            onCancel={onCancel}
            initialTitle={composer.initialTitle}
            initialBody={composer.initialBody}
            error={composer.error}
            busy={false}
            focusOnMount
        />
    );
}

/** The comment boxes of the file whose text the tab keeps in a closed review, read once per file (D109). */
function UnsentComposers({ reviewId, path }: { reviewId: string; path: string }) {
    const [composers] = useState(() => storedComposers(reviewId, path));

    return (
        <div className={styles.unsent}>
            {composers.map(({ draftKey, range }) => (
                <UnsentDraft
                    key={draftKey}
                    title={`The review closed before you added this comment on ${null === range ? 'the file' : linesText(range).toLowerCase()}.`}
                    questions={null}
                    draftKey={draftKey}
                />
            ))}
        </div>
    );
}

function composerLabel({ range, symbol }: Composer): string {
    if (null !== symbol) {
        return `Comment on ${symbolKindLabel(symbol)} ${symbol.fqn}`;
    }

    if (null === range) {
        return 'Comment on file';
    }

    return range.start === range.end ? `Comment on line ${range.start}` : `Comment on lines ${range.start} to ${range.end}`;
}

function sameSymbols(first: readonly CodeSymbol[], second: readonly CodeSymbol[]): boolean {
    return first.length === second.length && first.every((symbol, index) => symbol === second[index]);
}

function loaded<T>(data: T | undefined, routeId: string): T {
    if (undefined === data) {
        throw new Error(`The file route renders below the ${routeId} route.`);
    }

    return data;
}
