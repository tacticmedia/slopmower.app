import type { VirtualizedFile } from '@pierre/diffs';
import { type ReactNode, type RefObject, useEffect, useRef } from 'react';
import styles from './StickyScrollbar.module.css';

/**
 * `unsafeCSS` of the view: the code has no scrollbar of its own. The measure probe of `@pierre/diffs` also has
 * `data-code` and keeps its scrollbar, because the library keeps its size for every view of the page.
 */
export const NO_CODE_SCROLLBAR_CSS = `
[data-code]:not([data-diffs-scrollbar-measure]) {
    scrollbar-width: none;
    padding-bottom: var(--diffs-gap-block, var(--diffs-gap-fallback));
}
[data-code]:not([data-diffs-scrollbar-measure])::-webkit-scrollbar {
    display: none;
}`;

export type ScrolledView = { node: HTMLElement; file: VirtualizedFile<undefined, undefined> };

type Props = {
    /** The view as its `onPostRender` reports it. */
    view: RefObject<ScrolledView | null>;
    /** This component sets it. Call it after each render of the view. */
    onViewRender: RefObject<() => void>;
    className: string | undefined;
    children: ReactNode;
};

/**
 * The horizontal scrollbar of the code, sticky at the window bottom. It and the code each follow the scroll of the
 * other. After each render of the view it takes the position of the code, which is 0 for a new code element.
 */
export function StickyScrollbar({ view, onViewRender, className, children }: Props) {
    const bar = useRef<HTMLDivElement>(null);
    const track = useRef<HTMLDivElement>(null);

    useEffect(() => {
        const proxy = bar.current;
        const content = track.current;
        if (null === proxy || null === content) {
            return;
        }
        let code: HTMLElement | null = null;
        // The position that one side moved the other to. The scroll event of that move is not a user scroll, and a
        // reply to it would undo a later step of a drag.
        let codeEcho = NaN;
        let proxyEcho = NaN;

        const followPosition = (): void => {
            const fromPx = proxy.scrollLeft;
            proxy.scrollLeft = code?.scrollLeft ?? 0;
            proxyEcho = proxy.scrollLeft === fromPx ? NaN : proxy.scrollLeft;
        };
        const followWidth = (): void => {
            const rangePx = null === code ? 0 : code.scrollWidth - code.clientWidth;
            proxy.hidden = rangePx <= 0;
            content.style.width = `calc(100% + ${rangePx}px)`;
            followPosition();
        };
        const proxyScrolled = (): void => {
            const echo = proxy.scrollLeft === proxyEcho;
            proxyEcho = NaN;
            if (echo || null === code || null === view.current) {
                return;
            }
            const fromPx = code.scrollLeft;
            view.current.file.setCodeScrollLeft(proxy.scrollLeft);
            codeEcho = code.scrollLeft === fromPx ? NaN : code.scrollLeft;
        };
        const codeScrolled = (): void => {
            const echo = code?.scrollLeft === codeEcho;
            codeEcho = NaN;
            if (!echo) {
                followPosition();
            }
        };
        const resized = new ResizeObserver(followWidth);
        const rendered = (): void => {
            const element = view.current?.node.shadowRoot?.querySelector('[data-code]');
            const next = element instanceof HTMLElement ? element : null;
            if (next !== code) {
                code?.removeEventListener('scroll', codeScrolled);
                resized.disconnect();
                next?.addEventListener('scroll', codeScrolled, { passive: true });
                if (null !== next) {
                    resized.observe(next);
                }
                code = next;
            }
            followWidth();
        };
        proxy.addEventListener('scroll', proxyScrolled, { passive: true });
        onViewRender.current = rendered;
        // The view renders in a layout effect, so its first render comes before this effect.
        rendered();

        return () => {
            onViewRender.current = () => undefined;
            proxy.removeEventListener('scroll', proxyScrolled);
            code?.removeEventListener('scroll', codeScrolled);
            resized.disconnect();
        };
    }, [view, onViewRender]);

    return (
        <div className={`${styles.view} ${className ?? ''}`}>
            {children}
            {/* A pointer control only: the code itself takes the keyboard scroll. */}
            <div ref={bar} className={styles.scrollbar} data-testid="code-scrollbar" hidden aria-hidden="true" tabIndex={-1}>
                <div ref={track} className={styles.track} />
            </div>
        </div>
    );
}
