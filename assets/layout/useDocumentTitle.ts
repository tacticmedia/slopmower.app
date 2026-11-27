import { useEffect } from 'react';

const APP_NAME = 'Slopmower';

/** @param title null leaves the title to a child route, for example the issue panel over a project page */
export function useDocumentTitle(title: string | null): void {
    useEffect(() => {
        if (null === title) {
            return;
        }
        document.title = `${title} · ${APP_NAME}`;

        return () => {
            document.title = APP_NAME;
        };
    }, [title]);
}
