import type { Locator, Page } from '@playwright/test';
import { lineNumber, openFile, waitForHighlighting } from '../ui/support/codeView';
import { FakeReview } from '../ui/support/fakeReview';
import { SMALL_FILE } from '../ui/support/files';
import { json } from '../ui/support/mockApi';
import { expect, test } from './support/test';

/** `spotlightPadding` of the tour options in assets/tour/ReviewTour.tsx. */
const SPOTLIGHT_PADDING_PX = 4;

test.describe('ReviewTour', () => {
    test('A new reviewer meets the tour of the code browser, then the tour of a file, and finds it again in the Help menu', async ({ page, api, captureScreen }) => {
        api.me = { ...api.me, preferences: { completedTours: [] } };
        api.on('GET', '/api/v1/tokens', () => json('lists.schema.json#/$defs/TokenList', { items: [] }));
        const review = new FakeReview(api);

        await page.goto(`/reviews/${review.id}`);
        await followSpotlight(page, page.getByTestId('file-tree'), () => captureScreen('Tour, code browser', page.getByRole('dialog', { name: 'File tree' })));

        await page.keyboard.press('Escape');
        await openFile(page, review, SMALL_FILE);
        await waitForHighlighting(page, 13);
        // The file opens at its top, so the first step explains line 1.
        await followSpotlight(page, lineNumber(page, 1), () => captureScreen('Tour, file', page.getByRole('dialog', { name: 'Comment on code' })));

        await page.keyboard.press('Escape');
        await page.getByRole('button', { name: 'Help' }).click();
        await captureScreen('Help menu on a review', page.getByRole('menu'));
    });
});

/**
 * qa-capture resizes the page and takes the screenshot at once, but Joyride moves the spotlight 100 ms after a resize.
 * During `capture`, each resize waits until the spotlight is around `target`.
 */
async function followSpotlight(page: Page, target: Locator, capture: () => Promise<void>): Promise<void> {
    const setViewportSize = page.setViewportSize;
    let resizes = 0;
    page.setViewportSize = async (size) => {
        await setViewportSize.call(page, size);
        resizes += 1;
        await expect.poll(() => spotlightAround(target)).toBe(true);
    };
    try {
        await capture();
    } finally {
        page.setViewportSize = setViewportSize;
    }
    expect(resizes, 'qa-capture resizes through page.setViewportSize').toBeGreaterThan(0);
}

/** The cutout path of the Joyride overlay matches the box of `target` plus the spotlight padding. */
function spotlightAround(target: Locator): Promise<boolean> {
    return target.evaluate((element, paddingPx) => {
        const cutout = document.querySelectorAll<SVGPathElement>('.react-joyride__spotlight path')[1];
        const svg = cutout?.ownerSVGElement ?? null;
        if (undefined === cutout || null === svg) {
            return false;
        }
        const origin = svg.getBoundingClientRect();
        const box = cutout.getBBox();
        const want = element.getBoundingClientRect();
        const near = (actual: number, expected: number): boolean => Math.abs(actual - expected) <= 1;

        return (
            near(origin.left + box.x, want.left - paddingPx) &&
            near(origin.top + box.y, want.top - paddingPx) &&
            near(box.width, want.width + 2 * paddingPx) &&
            near(box.height, want.height + 2 * paddingPx)
        );
    }, SPOTLIGHT_PADDING_PX);
}
