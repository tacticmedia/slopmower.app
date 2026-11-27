import { type LinkProps, type Location, useLocation } from 'react-router';

type IssuePanelState = { issuePanel: true };

/**
 * The props of a link of a project page that opens an issue in the issue panel over the page (D152). The `href` is the
 * issue page, so a modified click and "Open in new tab" open the issue page. The panel keeps the search of the page.
 */
export function useIssuePanelLink(): (issueKey: string) => Pick<LinkProps, 'to' | 'mask' | 'state'> {
    const { search } = useLocation();

    return (issueKey) => ({ to: { pathname: `issues/${issueKey}`, search }, mask: `/issues/${issueKey}`, state: { issuePanel: true } satisfies IssuePanelState });
}

/** Whether a click on the page behind opened the panel, so the history entry before the panel is that page. */
export function openedFromPage({ state }: Location): boolean {
    return (state as Partial<IssuePanelState> | null)?.issuePanel === true;
}
