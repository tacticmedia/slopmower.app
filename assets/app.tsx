import '@primer/primitives/dist/css/functional/themes/light.css';
import '@primer/primitives/dist/css/functional/themes/dark.css';
// Motion, size, space, and typography tokens.
import '@primer/primitives/dist/css/primitives.css';
import '@primer/primitives/dist/css/functional/size/z-index.css';
import { BaseStyles } from '@primer/react';
import { ThemeProvider } from '@primer/react/next';
import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { RouterProvider } from 'react-router/dom';
import { createRouter } from './router';
import { loadSentry } from './sentry';

// No top-level await: the SDK chunk imports from this entry chunk, and with one the build splits the entry into many chunks.
loadSentry().then(() => {
    const container = document.getElementById('root');
    if (null === container) {
        throw new Error('The shell template has no #root element.');
    }
    const router = createRouter();
    createRoot(container).render(
        <StrictMode>
            <ThemeProvider colorMode="auto">
                <BaseStyles>
                    <RouterProvider router={router} />
                </BaseStyles>
            </ThemeProvider>
        </StrictMode>,
    );
});
