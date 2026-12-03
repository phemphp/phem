import { expect, type Page, test } from '@playwright/test';

// The sandbox of the docs (src/sandbox/): the quickstart example runs PHP in the browser, and the
// events of the iframe go to it through the service worker.
test.describe.configure({ timeout: 120_000 });

async function run(page: Page): Promise<void> {
    await page.goto('/quickstart/');
    const sandbox = page.locator('.ph-sandbox[data-example="quickstart-counter"]');
    await expect(sandbox.getByRole('tab')).toHaveText(['Counter.phem', 'HomePage.phem', 'Document.phem']);

    await sandbox.getByRole('button', { name: 'Run the example' }).click();
    const app = sandbox.frameLocator('iframe');
    await expect(app.getByRole('heading', { name: 'Hello, World!' })).toBeVisible({ timeout: 60_000 });

    // Each counter has its own state, and the server renders each click.
    const [first, second] = [app.getByRole('button').nth(0), app.getByRole('button').nth(1)];
    await first.click();
    await expect(first).toHaveText('Clicked 1 times');
    await first.click();
    await expect(first).toHaveText('Clicked 2 times');
    await expect(second).toHaveText('Clicked 0 times');

    // The iframe takes the height of the short page: less than its first height (200px).
    await expect.poll(async () => (await sandbox.locator('iframe').boundingBox())?.height).toBeLessThan(200);
}

test('runs the example of the quickstart', async ({ page }) => {
    await run(page);
});

test('runs the example in two tabs of the docs', async ({ context }) => {
    // Each page owns its iframes: the service worker sends a request to the page that owns it.
    const other = await context.newPage();
    await other.goto('/quickstart/');

    await run(await context.newPage());
    await run(other);
});

test('serves only the assets of the sandbox', async ({ page }) => {
    await run(page);
    const frame = page.frames().find((candidate) => candidate.url().includes('/sandbox/run/'))!;

    // The service worker answers in the iframe: an asset path that leaves the assets is not found.
    // The URL parser removes the ".." segments before the request, so these paths keep them out.
    const paths = ['assets///example.com/x.js', 'assets//sandbox/sw.js', 'assets/%5C%5Cexample.com/x.js', 'assets/..%5C..%5Cx'];
    const statuses = await frame.evaluate(async (paths) => Promise.all(paths.map(async (path) => (await fetch(new URL(path, location.href))).status)), paths);
    expect(statuses).toEqual([404, 404, 404, 404]);
});

test('switches the tabs of the files with the keyboard', async ({ page }) => {
    await page.goto('/quickstart/');
    const tabs = page.locator('.ph-sandbox').getByRole('tab');

    await tabs.first().focus();
    await page.keyboard.press('ArrowRight');
    await expect(tabs.nth(1)).toBeFocused();
    await expect(tabs.nth(1)).toHaveAttribute('aria-selected', 'true');
    await expect(page.locator('.ph-sandbox figure:not([hidden])')).toContainText("#[Page('/')]");
});
