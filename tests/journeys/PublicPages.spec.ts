import { expect, serverPageTest as test } from './support/test';

const baseURL = `http://localhost:${process.env.HTTP_PORT ?? '8000'}`;

const PAGES = [
    { label: 'Sign-in', path: '/login' },
    { label: 'Documentation index', path: '/docs' },
    { label: 'Documentation page', path: '/docs/getting-started' },
    { label: 'Privacy policy', path: '/docs/privacy' },
    { label: 'Terms of service', path: '/docs/terms' },
    { label: 'Support', path: '/docs/support' },
];

/** The web debug toolbar of the `dev` environment, which production does not have. */
const HIDE_DEBUG_TOOLBAR = '.sf-toolbar { display: none !important; }';

test.use({ baseURL });

test.describe('PublicPages', () => {
    test('Sign-in, documentation, and legal pages', async ({ page, captureScreen }) => {
        const probe = await page.goto('/login').catch(() => null);
        const title = probe?.ok() ? await page.title() : '';
        expect(title, `No Slopmower page at ${baseURL}/login. Start the development stack with make up, or set HTTP_PORT.`).toContain('Slopmower');

        for (const { label, path } of PAGES) {
            const response = await page.goto(path);
            expect(response?.status(), `GET ${path}`).toBe(200);
            await page.addStyleTag({ content: HIDE_DEBUG_TOOLBAR });
            await captureScreen(label, page.locator('main'));
        }
    });
});
