import type { Page } from '@playwright/test';
import { CODE_HOST, lineNumber, location, openFile, selectedLines, waitForHighlighting } from './support/codeView';
import { FakeReview } from './support/fakeReview';
import { LARGE_FILE } from './support/files';
import { expect, test } from './support/test';

const CPU_SLOWDOWN = 4;
const SLOW_CLIENT_TIMEOUT_MS = 30_000;

type HeldDrag = { x: number; rowPx: number; viewportPx: number };

type ScrollAtPress = { scrollYAtPress: number };

test.describe('DragSelection', () => {
    test('A drag held at the bottom edge of the window scrolls the page and selects lines past the first screen', async ({ page, api }) => {
        await openFile(page, new FakeReview(api), LARGE_FILE);
        await waitForHighlighting(page, 3);

        await dragPastFirstScreen(page);
    });

    test('A drag held at the bottom edge of the window keeps scrolling and selecting on a slow client', async ({ page, api }) => {
        test.setTimeout(90_000);
        await openFile(page, new FakeReview(api), LARGE_FILE);
        await waitForHighlighting(page, 3);
        await slowDownCpu(page);

        await dragPastFirstScreen(page, SLOW_CLIENT_TIMEOUT_MS);
    });

    test('A new drag right after a release keeps its own range and the window on a slow client', async ({ page, api }) => {
        test.setTimeout(90_000);
        await openFile(page, new FakeReview(api), LARGE_FILE);
        await waitForHighlighting(page, 3);
        await slowDownCpu(page);
        const { x, rowPx, viewportPx } = await holdPastFirstScreen(page, SLOW_CLIENT_TIMEOUT_MS);
        // Out of the drag-scroll bands. The range from line 3 is taller than the window, so a scroll to it moves the window.
        const y = viewportPx / 2;
        await page.mouse.move(x, y, { steps: 5 });
        const pressLine = await lineNumberAt(page, x, y);
        await page.evaluate(() => {
            window.addEventListener('pointerdown', () => ((window as unknown as ScrollAtPress).scrollYAtPress = window.scrollY), { capture: true, once: true });
        });

        await page.mouse.up();
        await page.mouse.down();
        await page.mouse.move(x, y + 2 * rowPx, { steps: 4 });

        await expect.poll(() => selectedLines(page)).toHaveLength(3);
        await page.mouse.up();
        await expect.poll(() => location(page)).toMatch(new RegExp(`#L${pressLine}-L${pressLine + 2}$`));
        expect(await page.evaluate(() => window.scrollY - (window as unknown as ScrollAtPress).scrollYAtPress)).toBe(0);
    });
});

async function slowDownCpu(page: Page): Promise<void> {
    const cdp = await page.context().newCDPSession(page);
    await cdp.send('Emulation.setCPUThrottlingRate', { rate: CPU_SLOWDOWN });
}

/** Presses line 3, holds the pointer at the bottom edge until the page is two screens down, and releases. */
async function dragPastFirstScreen(page: Page, scrollTimeoutMs?: number): Promise<void> {
    const { viewportPx } = await holdPastFirstScreen(page, scrollTimeoutMs);
    await page.mouse.up();

    const [, end] = /#L3-L(\d+)$/.exec(location(page)) ?? [];
    expect(Number(end)).toBeGreaterThan(viewportPx / 10);
}

/** Presses line 3 and holds the pointer at the bottom edge until the page is two screens down. */
async function holdPastFirstScreen(page: Page, scrollTimeoutMs?: number): Promise<HeldDrag> {
    const start = await lineNumber(page, 3).boundingBox();
    const viewport = page.viewportSize();
    if (null === start || null === viewport) {
        throw new Error('The line and the viewport have a size.');
    }
    const x = start.x + start.width / 2;

    await page.mouse.move(x, start.y + start.height / 2);
    await page.mouse.down();
    await page.mouse.move(x, viewport.height - 5, { steps: 5 });
    await expect.poll(() => page.evaluate(() => window.scrollY), { timeout: scrollTimeoutMs }).toBeGreaterThan(viewport.height * 2);

    return { x, rowPx: start.height, viewportPx: viewport.height };
}

/** The line of the number cell at the point. A press on the "+" of the cell would start a comment, not a selection. */
async function lineNumberAt(page: Page, x: number, y: number): Promise<number> {
    const hit = await page.evaluate(
        ({ host, pointX, pointY }) => {
            const element = document.querySelector(host)?.shadowRoot?.elementFromPoint(pointX, pointY);

            return { line: element?.closest('[data-column-number]')?.getAttribute('data-column-number'), onPlus: null !== (element?.closest('[data-utility-button], [data-gutter-utility-slot]') ?? null) };
        },
        { host: CODE_HOST, pointX: x, pointY: y },
    );
    expect(hit.onPlus).toBe(false);

    return Number(hit.line);
}
