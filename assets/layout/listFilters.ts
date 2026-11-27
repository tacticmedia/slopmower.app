import { type DataRouter, NavigationType, redirect, replace } from 'react-router';

const KEY_PREFIX = 'slopmower.filters:';

/** Null until `router.tsx` sets it, which counts as the first load. */
let router: DataRouter | null = null;

export function setListFiltersRouter(appRouter: DataRouter): void {
    router = appRouter;
}

/**
 * The first statement of the loader of a list (D151). It stores the search of the URL in `localStorage` under the path
 * of the list route, and a URL of the list without a search gets the stored one. The URL of a child route keeps its
 * path, so `listPath` names the key.
 *
 * @throws Response the redirect to the stored search
 */
export function rememberListFilters(request: Request, listPath: string): void {
    const url = new URL(request.url);
    const key = KEY_PREFIX + listPath;

    if ('' !== url.search) {
        writeFilters(key, url.search);

        return;
    }

    // A clear on the page, or Back to the list before a filter.
    const shown = router?.state.location;
    if (shown?.pathname === url.pathname && '' !== shown.search) {
        removeFilters(key);

        return;
    }

    // A revalidation, after a write or a live update, keeps the list as it shows.
    if (router?.state.initialized && 'idle' === router.state.navigation.state) {
        return;
    }

    // The request has no hash. A link to one timeline entry shows the entry, which a filter can hide. A first load has no navigation.
    const navigation = router?.state.navigation;
    if ('' !== (navigation?.location ?? window.location).hash) {
        return;
    }

    const stored = readFilters(key);
    if (null !== stored && stored.startsWith('?') && stored.length > 1) {
        // A push has no history entry yet. Back and a first load show the list address already.
        throw NavigationType.Push === navigation?.historyAction ? redirect(url.pathname + stored) : replace(url.pathname + stored);
    }
}

/** At sign-out, so the next person in this browser does not see them. */
export function forgetListFilters(): void {
    try {
        for (const key of Object.keys(localStorage).filter((stored) => stored.startsWith(KEY_PREFIX))) {
            localStorage.removeItem(key);
        }
    } catch {}
}

function readFilters(key: string): string | null {
    try {
        return localStorage.getItem(key);
    } catch {
        return null;
    }
}

function writeFilters(key: string, search: string): void {
    try {
        localStorage.setItem(key, search);
    } catch {}
}

function removeFilters(key: string): void {
    try {
        localStorage.removeItem(key);
    } catch {}
}
