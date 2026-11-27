import type { Page } from '@playwright/test';
import { openFile } from './support/codeView';
import { FakeReview } from './support/fakeReview';
import { codeViewFiles, SMALL_FILE, SMALL_FILE_TEXT } from './support/files';
import { expect, test } from './support/test';

const TOOLBAR = '[data-testid="file-toolbar"]';

const BIG_FILE = 'src/Big.php';

function noSidewaysScroll(page: Page): Promise<boolean> {
    return page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
}

test.describe('FileToolbar', () => {
    test('The toolbar shows the line count and the size, and Raw and Download read the file through V8', async ({ page, api }) => {
        const review = new FakeReview(api);
        const raw = `/api/v1/reviews/${review.id}/raw?path=${encodeURIComponent(SMALL_FILE)}`;

        await openFile(page, review, SMALL_FILE);

        // Lines 2, 4, and 6 are blank.
        await expect(page.locator(TOOLBAR)).toContainText(`13 lines (10 loc) · ${SMALL_FILE_TEXT.length} Bytes`);
        await expect(page.locator(TOOLBAR).getByRole('link', { name: 'Raw', exact: true })).toHaveAttribute('href', raw);
        await expect(page.locator(TOOLBAR).getByRole('link', { name: 'Raw', exact: true })).toHaveAttribute('target', '_blank');
        const download = page.locator(TOOLBAR).getByRole('link', { name: 'Download raw file' });
        await expect(download).toHaveAttribute('href', raw);
        await expect(download).toHaveAttribute('download', 'InvoiceTotals.php');
    });

    test('Copy raw file puts the text of the file on the clipboard', async ({ page, api }) => {
        await page.context().grantPermissions(['clipboard-read', 'clipboard-write']);
        await openFile(page, new FakeReview(api), SMALL_FILE);

        await page.locator(TOOLBAR).getByRole('button', { name: 'Copy raw file' }).click();

        await expect(page.getByRole('status').filter({ hasText: 'Copied.' })).toHaveCount(1);
        expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(SMALL_FILE_TEXT);
    });

    test('At 320 px and 390 px the toolbar of a long file and of a Markdown preview does not make the page scroll sideways, also when it sticks', async ({ page, api }) => {
        const bigText = Array.from({ length: 12000 }, (_, index) => `// line ${index + 1}`).join('\n');
        const review = new FakeReview(api, { files: { ...codeViewFiles(), [BIG_FILE]: bigText } });

        for (const width of [320, 390]) {
            await page.setViewportSize({ width, height: 844 });
            for (const [path, summary] of [[BIG_FILE, '12000 lines (12000 loc)'], ['README.md', '1 lines (1 loc)']] as const) {
                await openFile(page, review, path);
                await expect(page.locator(TOOLBAR)).toContainText(summary);

                await expect.poll(() => noSidewaysScroll(page), `No sideways scroll for ${path} at ${width} px.`).toBe(true);
            }
        }

        await page.setViewportSize({ width: 320, height: 844 });
        await openFile(page, review, BIG_FILE);
        // A scroll right after the load can be reset, so it repeats until the header sticks.
        await expect
            .poll(async () => {
                await page.evaluate(() => window.scrollTo(0, 2500));

                return page.getByTestId('stuck-header').isVisible();
            })
            .toBe(true);
        expect(await noSidewaysScroll(page), 'No sideways scroll with the stuck toolbar at 320 px.').toBe(true);
    });

    test('Copy path follows the breadcrumbs of the file', async ({ page, api }) => {
        await openFile(page, new FakeReview(api), SMALL_FILE);
        const breadcrumbs = page.locator('[data-testid="file-header"] nav[aria-label="Breadcrumbs"]').first();

        const next = breadcrumbs.locator('xpath=following-sibling::*[1]');

        await expect(next.getByRole('button', { name: 'Copy path' })).toBeVisible();
    });
});
