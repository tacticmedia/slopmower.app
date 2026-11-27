import { cleanLastNewline, type FileContents, type LineAnnotation, type SelectedLineRange, VirtualizedFile, Virtualizer } from '@pierre/diffs';
import { File, type FileOptions, useVirtualizer, VirtualizerContext, WorkerPoolContextProvider } from '@pierre/diffs/react';
import { BaseStyles } from '@primer/react';
import { memo, type ReactNode, type RefObject, useCallback, useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import type { CodeAnnotation } from './annotations';
import { characterColumn } from './characterColumn';
import { type LineRange, lineRange } from './lineHash';
import type { GestureRange } from './rangeSelection';
import styles from './CodeFile.module.css';
import { centredScrollTop, dragScrollStepPx, isBelowHeader, stickyHeaderPx, USER_INPUT_EVENTS } from './scrollTarget';
import { NO_CODE_SCROLLBAR_CSS, StickyScrollbar } from './StickyScrollbar';
import { HIGHLIGHTER_OPTIONS, POOL_OPTIONS, THEME } from './workerPool';

export type Overflow = 'scroll' | 'wrap';

/** Where the rows of a view with one height per row sit, from the top of the code. */
export type LineGeometry = { firstLineTopPx: number; lineHeightPx: number };

/** A V14 position: `column` is 1-based, in Unicode characters of the line. */
export type NamePosition = { line: number; column: number };

export type CodeFileProps = {
    path: string;
    /** With `path`, the highlight cache key of the worker pool. */
    blobSha: string;
    contents: string;
    selection: LineRange | null;
    /** Shown instead of `selection`, without a scroll to it. */
    highlight?: LineRange | null;
    /** Every change, also during a drag. Feed it back into `selection`. */
    onSelectionChange(selection: LineRange | null): void;
    /** The selection after the pointer is released. */
    onSelectionCommit(selection: LineRange | null): void;
    /** One per line. Pass the same array while the lines stay the same, or the view renders the whole file again. */
    annotations: readonly CodeAnnotation[];
    renderAnnotation(lineNumber: number): ReactNode;
    /** The range of a click, a drag, Enter, or Space on the gutter "+". Null hides the "+". */
    onComment: ((range: GestureRange) => void) | null;
    /** Cmd-click, or Ctrl-click, on a token. Null turns code navigation off. */
    onNavigate: ((position: NamePosition) => void) | null;
    overflow: Overflow;
    /** The first line below the sticky header, after each scroll that changes it. */
    onTopLineChange?: (line: number) => void;
    /** A column at the left of the code, for example the blame. It needs rows of one height: no annotations, no wrap. */
    beside?: (geometry: LineGeometry | null) => ReactNode;
    /** Shown over the line number of the first line of `selection`, not while `highlight` shows. */
    selectionActions?: (selection: LineRange) => ReactNode;
};

type FileViewOptions = FileOptions<undefined, undefined>;

/**
 * The pool owns the theme while it works. This one applies when the view falls back to the main thread.
 */
const BASE_VIEW_OPTIONS = {
    theme: THEME,
    disableFileHeader: true,
    enableLineSelection: true,
    unsafeCSS: NO_CODE_SCROLLBAR_CSS,
} as const satisfies FileViewOptions;

/** The scroll to a line moves the window at most this often. */
const MAXIMUM_SCROLL_MOVES = 60;

/** How long the scroll to a line waits for the rows of the line. */
const MAXIMUM_SCROLL_WAIT_MS = 10000;

/**
 * The only wrapper around the `@pierre/diffs` file view. The code scrolls with the window (D55): the view renders
 * the rows near the viewport of the window. The worker pool and the virtualizer outlive file changes, the view does not.
 */
export const CodeFile = memo(function CodeFile(props: CodeFileProps) {
    const [virtualizer] = useState(() => new Virtualizer());

    useEffect(() => {
        virtualizer.setup(document);

        return () => virtualizer.cleanUp();
    }, [virtualizer]);

    return (
        <WorkerPoolContextProvider poolOptions={POOL_OPTIONS} highlighterOptions={HIGHLIGHTER_OPTIONS}>
            <VirtualizerContext.Provider value={virtualizer}>
                <FileView key={props.path} {...props} />
            </VirtualizerContext.Provider>
        </WorkerPoolContextProvider>
    );
});

type ScrollRequest = { range: LineRange; moves: number; startedAtMs: number; running: boolean };

type Pointer = { x: number; y: number; pointerId: number; pointerType: string };

type ScrollStep = 'done' | 'moved' | 'waiting';

const FileView = memo(function FileView({
    path,
    blobSha,
    contents,
    selection,
    highlight = null,
    onSelectionChange,
    onSelectionCommit,
    annotations,
    renderAnnotation,
    onComment,
    onNavigate,
    overflow,
    onTopLineChange,
    beside,
    selectionActions,
}: CodeFileProps) {
    const container = useRef<HTMLDivElement>(null);
    const rendered = useRef<{ node: HTMLElement; file: VirtualizedFile<undefined, undefined> } | null>(null);
    const pendingScroll = useRef<ScrollRequest | null>(null);
    // The last range that the view reported. A different `selection` comes from outside and is scrolled to.
    const reported = useRef<LineRange | null>(null);
    // Changing view options renders the whole file again, so the options read the latest handler.
    const commentHandler = useRef(onComment);
    const navigateHandler = useRef(onNavigate);
    const topLineHandler = useRef(onTopLineChange);
    const measureTopLine = useRef<() => void>(() => undefined);
    const followScrollbar = useRef<() => void>(() => undefined);
    const latestSelection = useRef(selection);
    const hoveredToken = useRef<HTMLElement | null>(null);
    const pressedPointer = useRef<Pointer | null>(null);
    const stopDragScroll = useRef<(() => void) | null>(null);
    const [geometry, setGeometry] = useState<LineGeometry | null>(null);
    const [selectionTopPx, setSelectionTopPx] = useState<number | null>(null);
    const commentable = null !== onComment;
    const navigable = null !== onNavigate;
    const virtualizer = useVirtualizer();

    useEffect(() => {
        commentHandler.current = onComment;
        navigateHandler.current = onNavigate;
        topLineHandler.current = onTopLineChange;
    }, [onComment, onNavigate, onTopLineChange]);

    const placeSelectionActions = useCallback((range: LineRange | null) => {
        const current = rendered.current;
        setSelectionTopPx(null === range || null === current ? null : lineTopPx(current.node, current.file, range.start));
    }, []);

    useLayoutEffect(() => {
        latestSelection.current = selection;
        placeSelectionActions(selection);
    }, [selection, placeSelectionActions]);

    // Wrapped lines and resized threads move the rows, also without a render of the view.
    useEffect(() => {
        const element = container.current;
        if (null === element) {
            return;
        }
        const resizes = new ResizeObserver(() => placeSelectionActions(latestSelection.current));
        resizes.observe(element);

        return () => resizes.disconnect();
    }, [placeSelectionActions]);

    useEffect(() => {
        let frame = 0;
        let reportedLine = 0;
        const measure = (): void => {
            frame = 0;
            const current = rendered.current;
            if (null === current) {
                return;
            }
            const belowHeader = stickyHeaderPx() - current.node.getBoundingClientRect().top;
            const line = belowHeader <= 0 ? 1 : current.file.getNumericScrollAnchor(belowHeader)?.lineNumber;
            if (undefined !== line && line !== reportedLine) {
                reportedLine = line;
                topLineHandler.current?.(line);
            }
        };
        const schedule = (): void => {
            frame ||= requestAnimationFrame(measure);
        };
        measureTopLine.current = schedule;
        window.addEventListener('scroll', schedule, { passive: true });

        return () => {
            measureTopLine.current = () => undefined;
            window.removeEventListener('scroll', schedule);
            cancelAnimationFrame(frame);
        };
    }, []);

    // The virtualizer reads the page height at its resize notifications and the file height after its renders. A scroll
    // in the frame that makes the file taller, as the focus of a new comment box does, would render no rows, and the
    // comment box would lose the focus.
    useEffect(() => {
        let pageHeightPx = document.documentElement.scrollHeight;
        const followPageHeight = (): void => {
            const heightPx = document.documentElement.scrollHeight;
            if (heightPx !== pageHeightPx) {
                pageHeightPx = heightPx;
                rendered.current?.file.reconcileHeights();
                virtualizer?.markDOMDirty();
            }
        };
        window.addEventListener('scroll', followPageHeight, { passive: true });

        return () => window.removeEventListener('scroll', followPageHeight);
    }, [virtualizer]);

    // The scroll to a line yields to the user. Capture, because the view stops the propagation of a press on the gutter "+".
    useEffect(() => {
        const yieldToUser = (): void => {
            pendingScroll.current = null;
        };
        for (const type of USER_INPUT_EVENTS) {
            window.addEventListener(type, yieldToUser, { capture: true, passive: true });
        }

        return () => {
            for (const type of USER_INPUT_EVENTS) {
                window.removeEventListener(type, yieldToUser, { capture: true });
            }
        };
    }, []);

    useEffect(() => {
        const element = container.current;

        return null === element ? undefined : keyboardGutterUtility(element, () => latestSelection.current, (range) => commentHandler.current?.(range));
    }, []);

    useEffect(() => (navigable ? underlineWhileModifierHeld(hoveredToken) : undefined), [navigable]);

    // Capture: the view handles the press inside its shadow root, after this.
    useEffect(() => {
        const element = container.current;
        if (null === element) {
            return;
        }
        const press = ({ clientX, clientY, pointerId, pointerType }: PointerEvent): void => {
            pressedPointer.current = { x: clientX, y: clientY, pointerId, pointerType };
        };
        element.addEventListener('pointerdown', press, { capture: true, passive: true });

        return () => {
            element.removeEventListener('pointerdown', press, { capture: true });
            stopDragScroll.current?.();
        };
    }, []);

    // The language follows the name, so equal bytes at another path need their own highlighting.
    const file = useMemo<FileContents>(() => ({ name: path, contents: cleanLastNewline(contents), cacheKey: `${blobSha}:${path}` }), [path, blobSha, contents]);
    const latestContents = useRef(file.contents);

    useEffect(() => {
        latestContents.current = file.contents;
    }, [file]);

    const lineAnnotations = useMemo<LineAnnotation<undefined>[]>(() => [...annotations], [annotations]);
    const shownLines = highlight ?? selection;
    const selectedLines = useMemo<SelectedLineRange | null>(() => (null === shownLines ? null : { start: shownLines.start, end: shownLines.end }), [shownLines]);
    const reportSelection = useCallback(
        (range: SelectedLineRange | null) => {
            reported.current = toLineRange(range);
            onSelectionChange(reported.current);
        },
        [onSelectionChange],
    );
    // Starts once the view has an instance, from `onPostRender` or from a new selection, then runs once per frame.
    const scrollWhenRendered = useCallback(() => {
        const request = pendingScroll.current;
        if (null === request || null === rendered.current || request.running) {
            return;
        }
        request.running = true;
        const step = (): void => {
            if (pendingScroll.current !== request || null === rendered.current) {
                return;
            }
            const result = scrollToRange(rendered.current.node, rendered.current.file, request.range);
            if ('moved' === result) {
                request.moves++;
            }
            if ('done' === result || request.moves >= MAXIMUM_SCROLL_MOVES || performance.now() - request.startedAtMs > MAXIMUM_SCROLL_WAIT_MS) {
                pendingScroll.current = null;

                return;
            }
            requestAnimationFrame(step);
        };
        step();
    }, []);
    const startDragScroll = useCallback(
        (range: SelectedLineRange | null) => {
            reportSelection(range);
            const pointer = pressedPointer.current;
            if (null === stopDragScroll.current && null !== pointer && 'touch' !== pointer.pointerType && null !== container.current) {
                stopDragScroll.current = scrollWhileSelecting(container.current, pointer, () => {
                    stopDragScroll.current = null;
                });
            }
        },
        [reportSelection],
    );
    const options = useMemo<FileViewOptions>(
        () => ({
            ...BASE_VIEW_OPTIONS,
            overflow,
            onLineSelectionStart: startDragScroll,
            onLineSelectionChange: reportSelection,
            // Not `onLineSelected`: the view also fires it when it applies the controlled selection, and a commit of
            // that would replace the hash during a navigation. The end of a gesture comes with the same range.
            onLineSelectionEnd: (range: SelectedLineRange | null) => {
                reportSelection(range);
                onSelectionCommit(toLineRange(range));
            },
            enableGutterUtility: commentable,
            onGutterUtilityClick: commentable ? ({ start, end }: SelectedLineRange) => commentHandler.current?.({ start, end }) : undefined,
            onPostRender: (node, instance, phase) => {
                rendered.current = 'unmount' !== phase && instance instanceof VirtualizedFile ? { node, file: instance } : null;
                const first = rendered.current?.file.getLinePosition(1);
                if (undefined !== first && first.height > 0) {
                    setGeometry((previous) => (previous?.firstLineTopPx === first.top && previous.lineHeightPx === first.height ? previous : { firstLineTopPx: first.top, lineHeightPx: first.height }));
                }
                scrollWhenRendered();
                measureTopLine.current();
                followScrollbar.current();
            },
            ...(navigable
                ? {
                      onTokenClick: (token, event) => {
                          if (isModifierHeld(event)) {
                              navigateHandler.current?.({ line: token.lineNumber, column: characterColumn(latestContents.current, token.lineNumber, token.lineCharStart) });
                          }
                      },
                      onTokenEnter: (token, event) => {
                          hoveredToken.current = token.tokenElement;
                          underline(token.tokenElement, isModifierHeld(event));
                      },
                      onTokenLeave: (token) => {
                          hoveredToken.current = null;
                          underline(token.tokenElement, false);
                      },
                  }
                : {}),
        }),
        [reportSelection, startDragScroll, onSelectionCommit, scrollWhenRendered, commentable, navigable, overflow],
    );
    // Without the wrapper, annotation content inherits the code font of the view.
    const renderSlot = useCallback((annotation: LineAnnotation<undefined>) => <BaseStyles>{renderAnnotation(annotation.lineNumber)}</BaseStyles>, [renderAnnotation]);

    // At the commit, not after the paint: by then the view can have reported a later range, and its own selection would be scrolled to.
    useLayoutEffect(() => {
        if (null !== selection && !isSameRange(selection, reported.current)) {
            pendingScroll.current = { range: selection, moves: 0, startedAtMs: performance.now(), running: false };
            scrollWhenRendered();
        }
    }, [selection, scrollWhenRendered]);

    return (
        <div ref={container} className={undefined === beside ? undefined : styles.withBeside}>
            {beside?.(geometry)}
            <StickyScrollbar view={rendered} onViewRender={followScrollbar} className={styles.file}>
                {/* Before the code: Tab reaches the actions of the first line before the "+" of the last line. */}
                {undefined !== selectionActions && null !== selection && null === highlight && null !== selectionTopPx && (
                    <div className={styles.selectionActions} style={{ top: selectionTopPx }}>
                        {selectionActions(selection)}
                    </div>
                )}
                <File file={file} lineAnnotations={lineAnnotations} selectedLines={selectedLines} options={options} renderAnnotation={renderSlot} />
            </StickyScrollbar>
        </div>
    );
});

/**
 * Centres the range below the sticky header. Before the rows exist, the position comes from the line heights that
 * the view knows; once they are rendered, from the rows themselves.
 */
function scrollToRange(node: HTMLElement, file: VirtualizedFile<undefined, undefined>, range: LineRange): ScrollStep {
    const headerPx = stickyHeaderPx();
    const first = node.shadowRoot?.querySelector(`[data-line="${range.start}"]`);
    const last = node.shadowRoot?.querySelector(`[data-line="${range.end}"]`);

    if (first instanceof HTMLElement && last instanceof HTMLElement) {
        const span = { top: first.getBoundingClientRect().top, bottom: last.getBoundingClientRect().bottom };
        if (isBelowHeader(span, headerPx, window.innerHeight)) {
            return 'done';
        }

        return scrollWindowTo(centredScrollTop({ top: span.top + window.scrollY, bottom: span.bottom + window.scrollY }, headerPx, window.innerHeight), true);
    }
    const start = file.getLinePosition(range.start);
    const end = file.getLinePosition(range.end);
    // A height of 0: the view does not know the lines yet.
    if (undefined === start || undefined === end || 0 === end.height) {
        return 'waiting';
    }
    const fileTop = node.getBoundingClientRect().top + window.scrollY;

    return scrollWindowTo(centredScrollTop({ top: fileTop + start.top, bottom: fileTop + end.top + end.height }, headerPx, window.innerHeight), first instanceof HTMLElement);
}

/**
 * From the top of the view. The line heights of the view lag behind its rows, so a rendered row gives the position.
 */
function lineTopPx(node: HTMLElement, file: VirtualizedFile<undefined, undefined>, line: number): number | null {
    const row = node.shadowRoot?.querySelector(`[data-line="${line}"]`);
    if (row instanceof HTMLElement) {
        return row.getBoundingClientRect().top - node.getBoundingClientRect().top;
    }
    const position = file.getLinePosition(line);

    return undefined === position || 0 === position.height ? null : position.top;
}

/**
 * A window that does not move is at `top` or at the end of the page. Once the first row of the range is rendered, that
 * ends the scroll, also of a range taller than the window. Before that row, the page can still grow.
 */
function scrollWindowTo(top: number, firstRowRendered: boolean): ScrollStep {
    const fromY = window.scrollY;
    window.scrollTo({ top, behavior: 'instant' });

    if (fromY !== window.scrollY) {
        return 'moved';
    }

    return firstRowRendered ? 'done' : 'waiting';
}

/**
 * The view extends a selection on `pointermove` only, at the row under the pointer, and never scrolls. Until the
 * release, each frame scrolls the window while the pointer is near the top or the bottom of the window and more code
 * lies beyond that edge, then sends a `pointermove` at the pointer, kept inside the code, so the selection follows.
 *
 * @returns The stop
 */
function scrollWhileSelecting(code: HTMLElement, pressed: Pointer, onStop: () => void): () => void {
    let pointer = pressed;
    let frame = 0;
    const move = (event: PointerEvent): void => {
        if (event.isTrusted && event.pointerId === pointer.pointerId) {
            pointer = { ...pointer, x: event.clientX, y: event.clientY };
        }
    };
    const step = (): void => {
        const area = code.getBoundingClientRect();
        const headerPx = stickyHeaderPx();
        const stepPx = dragScrollStepPx(pointer.y, headerPx, window.innerHeight);
        const fromY = window.scrollY;
        if ((stepPx < 0 && area.top < headerPx) || (stepPx > 0 && area.bottom > window.innerHeight)) {
            window.scrollBy({ top: stepPx, behavior: 'instant' });
        }
        const movedPx = window.scrollY - fromY;
        if (0 !== movedPx) {
            const clientX = Math.min(Math.max(pointer.x, area.left + 1), area.right - 1);
            const clientY = Math.min(Math.max(pointer.y, Math.max(headerPx, area.top - movedPx) + 1), Math.min(window.innerHeight, area.bottom - movedPx) - 1);
            document.dispatchEvent(new PointerEvent('pointermove', { pointerId: pointer.pointerId, pointerType: pointer.pointerType, clientX, clientY, bubbles: true, composed: true }));
        }
        frame = requestAnimationFrame(step);
    };
    const stop = (event?: PointerEvent): void => {
        if (undefined !== event && event.pointerId !== pointer.pointerId) {
            return;
        }
        cancelAnimationFrame(frame);
        window.removeEventListener('pointermove', move, { capture: true });
        window.removeEventListener('pointerup', stop, { capture: true });
        window.removeEventListener('pointercancel', stop, { capture: true });
        onStop();
    };
    window.addEventListener('pointermove', move, { capture: true, passive: true });
    window.addEventListener('pointerup', stop, { capture: true });
    window.addEventListener('pointercancel', stop, { capture: true });
    frame = requestAnimationFrame(step);

    return () => stop();
}

/**
 * Decision D31. The library starts a comment on `pointerdown` only and gives the "+" no name. The "+" sits on the
 * last line of a selection and then acts on the whole selection.
 *
 * @returns The cleanup
 */
function keyboardGutterUtility(container: HTMLElement, selection: () => LineRange | null, comment: (range: GestureRange) => void): () => void {
    const utility = (event: Event): { button: HTMLButtonElement; line: number; range: LineRange } | null => {
        const [button] = event.composedPath();
        const line = button instanceof HTMLButtonElement && button.hasAttribute('data-utility-button') ? Number(button.closest('[data-column-number]')?.getAttribute('data-column-number')) : NaN;

        if (!(button instanceof HTMLButtonElement) || !Number.isInteger(line)) {
            return null;
        }
        const selected = selection();

        return { button, line, range: null !== selected && selected.end === line ? selected : lineRange(line, line) };
    };
    const press = (event: KeyboardEvent): void => {
        const found = 'Enter' === event.key || ' ' === event.key ? utility(event) : null;

        if (null !== found) {
            event.preventDefault();
            comment(found.range);
        }
    };
    // A render after a scroll inserts the focused "+" into its row again, which drops the focus.
    let focused: { root: ShadowRoot; line: number } | null = null;
    const regainFocus = (records: MutationRecord[]): void => {
        const plus = focused?.root.querySelector(`[data-column-number="${focused.line}"] [data-utility-button]`);

        if (plus instanceof HTMLElement && document.body === document.activeElement && records.some((record) => [...record.addedNodes].some((node) => node.contains(plus)))) {
            plus.focus({ preventScroll: true });
        }
    };
    const insertions = new MutationObserver(regainFocus);
    const release = (): void => {
        focused = null;
        insertions.disconnect();
    };
    const focusIn = (event: FocusEvent): void => {
        const found = utility(event);
        const root = found?.button.getRootNode();

        if (null === found || !(root instanceof ShadowRoot)) {
            return;
        }
        found.button.setAttribute('aria-label', found.range.start === found.range.end ? `Comment on line ${found.range.start}` : `Comment on lines ${found.range.start} to ${found.range.end}`);
        focused = { root, line: found.line };
        insertions.observe(root, { childList: true, subtree: true });
    };
    const focusOut = (event: FocusEvent): void => {
        if (null === utility(event)) {
            return;
        }
        if (null !== event.relatedTarget) {
            release();

            return;
        }
        // A render that drops the focus inserts the "+" again in the same task. Its records reach the observer before
        // this microtask, or through takeRecords().
        queueMicrotask(() => {
            regainFocus(insertions.takeRecords());

            if (document.body === document.activeElement) {
                release();
            }
        });
    };
    container.addEventListener('focusin', focusIn);
    container.addEventListener('focusout', focusOut);
    container.addEventListener('keydown', press);

    return () => {
        container.removeEventListener('focusin', focusIn);
        container.removeEventListener('focusout', focusOut);
        container.removeEventListener('keydown', press);
        release();
    };
}

/**
 * Cmd on macOS. Ctrl elsewhere: a Ctrl-click on macOS opens the context menu and sends no click.
 */
function isModifierHeld(event: MouseEvent | KeyboardEvent): boolean {
    return event.metaKey || event.ctrlKey;
}

function underline(token: HTMLElement, on: boolean): void {
    token.style.textDecoration = on ? 'underline' : '';
    token.style.cursor = on ? 'pointer' : '';
}

/**
 * The view reports a token on pointer moves only, so a key press under a resting pointer needs its own listener.
 *
 * @returns The cleanup
 */
function underlineWhileModifierHeld(hovered: RefObject<HTMLElement | null>): () => void {
    const toggle = (event: KeyboardEvent): void => {
        if (null !== hovered.current) {
            underline(hovered.current, isModifierHeld(event));
        }
    };
    window.addEventListener('keydown', toggle);
    window.addEventListener('keyup', toggle);

    return () => {
        window.removeEventListener('keydown', toggle);
        window.removeEventListener('keyup', toggle);
    };
}

function toLineRange(range: SelectedLineRange | null): LineRange | null {
    return null === range ? null : lineRange(range.start, range.end);
}

function isSameRange(first: LineRange, second: LineRange | null): boolean {
    return null !== second && first.start === second.start && first.end === second.end;
}
