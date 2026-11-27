import { Dialog, DragHandle, Link, usePaneWidth } from '@primer/react';
import { type ReactNode, type RefObject, useRef, useState } from 'react';
import { Link as RouterLink, useLocation, useNavigate, useParams } from 'react-router';
import { RouteError } from '../../layout/RouteError';
import { IssueRoute } from './IssueRoute';
import styles from './IssuePanel.module.css';
import { openedFromPage } from './issuePanelLink';

const WIDTH_STORAGE_KEY = 'slopmower.issue-panel-width';
const MIN_WIDTH = 375;
/** The Dialog keeps this much of the window free. */
const WINDOW_MARGIN = 64;

const widthText = (width: number): string => `${width} pixels`;

/** The child route `issues/:issueKey` of the comments page, the graph, and the board (D152). */
export function IssuePanel() {
    return (
        <IssuePanelFrame>
            <IssueRoute />
        </IssuePanelFrame>
    );
}

/** A failed load shows in the panel and keeps the page behind it. */
export function IssuePanelError() {
    return (
        <IssuePanelFrame>
            <RouteError embedded />
        </IssuePanelFrame>
    );
}

/**
 * A modal Primer `Dialog` at the right, full screen below 768 px. Its left edge is the Primer `DragHandle` of a resizable
 * `PageLayout.Pane`, and `usePaneWidth` keeps the width in `localStorage`. A drag sets the width on the element, and its
 * end stores it, as `PageLayout` does.
 */
function IssuePanelFrame({ children }: { children: ReactNode }) {
    const { issueKey = '' } = useParams();
    const location = useLocation();
    const navigate = useNavigate();
    const panel = useRef<HTMLDivElement>(null);
    // The type of `DragHandle` has no null, and the component checks for it.
    const handle = useRef<HTMLDivElement>(null) as RefObject<HTMLDivElement>;
    const dragStart = useRef({ x: 0, width: 0 });
    // Once per open: a new default width resets the width.
    const [width] = useState(() => ({
        min: `${MIN_WIDTH}px` as const,
        default: `${Math.round((window.innerWidth * 2) / 3)}px` as const,
        max: `${Math.max(MIN_WIDTH, window.innerWidth - WINDOW_MARGIN)}px` as const,
    }));
    const { currentWidth, currentWidthRef, minPaneWidth, maxPaneWidth, saveWidth } = usePaneWidth({
        width,
        minWidth: MIN_WIDTH,
        resizable: true,
        widthStorageKey: WIDTH_STORAGE_KEY,
        paneRef: panel,
        handleRef: handle,
        formatValueText: widthText,
    });
    // A stored width can be wider than this window allows, so a resize starts from the width that shows.
    const shownWidth = (): number => panel.current?.getBoundingClientRect().width ?? currentWidth;
    const resize = (next: number): void => {
        currentWidthRef.current = Math.round(Math.min(maxPaneWidth, Math.max(minPaneWidth, next)));
        panel.current?.style.setProperty('--dialog-width', `${currentWidthRef.current}px`);
    };
    // The edge is at the left, so a pointer that moves to the left widens the panel. A key gives the change of the width.
    const drag = (value: number, isKeyboard: boolean): void => resize(isKeyboard ? shownWidth() + value : dragStart.current.width + dragStart.current.x - value);
    const close = (): void => {
        if (openedFromPage(location)) {
            void navigate(-1);
        } else {
            void navigate({ pathname: '..', search: location.search }, { replace: true });
        }
    };

    return (
        <Dialog
            ref={panel}
            position={{ narrow: 'fullscreen', regular: 'right' }}
            width={currentWidth}
            onClose={close}
            className={styles.panel}
            renderHeader={({ dialogLabelId }) => (
                <Dialog.Header className={styles.header}>
                    <span id={dialogLabelId} className={styles.title}>
                        <Link as={RouterLink} to={`/issues/${issueKey}`}>
                            {issueKey}
                        </Link>
                    </span>
                    <Dialog.CloseButton onClose={close} />
                    <div className={styles.edge}>
                        <DragHandle
                            handleRef={handle}
                            aria-label="Panel width"
                            aria-valuemin={minPaneWidth}
                            aria-valuemax={maxPaneWidth}
                            aria-valuenow={currentWidth}
                            formatValueText={widthText}
                            onDragStart={(x) => {
                                dragStart.current = { x, width: shownWidth() };
                            }}
                            onDrag={drag}
                            onDragEnd={() => saveWidth(currentWidthRef.current)}
                        />
                    </div>
                </Dialog.Header>
            )}
        >
            {children}
        </Dialog>
    );
}
