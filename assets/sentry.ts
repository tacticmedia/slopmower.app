import { createBrowserRouter } from 'react-router';

let sdk: typeof import('./sentrySdk') | null = null;

/** D86. Call it before {@link routerFactory}: `wrapCreateBrowserRouter()` needs the initialized client. */
export async function loadSentry(): Promise<void> {
    if (!document.body.dataset.sentryDsn) {
        return;
    }
    try {
        sdk = await import('./sentrySdk');
    } catch (error) {
        console.error('The Sentry SDK did not load.', error);
    }
}

export function captureException(error: unknown): void {
    sdk?.captureException(error);
}

export function routerFactory(): typeof createBrowserRouter {
    return null === sdk ? createBrowserRouter : sdk.wrapCreateBrowserRouter(createBrowserRouter);
}
