import { expect, test } from '@playwright/test';

// The Components pages (src/pages/ui/[slug].astro): each example of a Base UI family in a static
// preview, with its code. The previews work with the phem controllers only: no PHP runs.
test('shows the examples of a family with a working preview', async ({ page }) => {
    await page.goto('/ui/dialog/');
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Dialog');
    await expect(page.locator('.ph-lead')).toHaveText('A popup that opens on top of the entire page.');
    await expect(page.getByRole('heading', { level: 3, name: 'Close confirmation' })).toBeVisible();

    // The dialog of the hero example opens in its preview.
    const hero = page.locator('.ui-demo').first();
    const preview = hero.frameLocator('iframe');
    await preview.getByRole('button', { name: 'View notifications' }).click();
    await expect(preview.getByRole('dialog', { name: 'Notifications' })).toBeVisible();
    await preview.getByRole('button', { name: 'Close' }).click();
    await expect(preview.getByRole('dialog', { name: 'Notifications' })).toBeHidden();
});

test('shows the code of an example in its Code tab', async ({ page }) => {
    await page.goto('/ui/dialog/');
    const state = page.getByRole('region', { name: 'State', exact: true });

    await state.getByRole('tab', { name: 'Code' }).click();
    await expect(state.getByRole('tab', { name: 'Code' })).toHaveAttribute('aria-selected', 'true');
    await expect(state.locator('.ui-demo__preview')).toBeHidden();
    await expect(state.locator('.ui-demo__code')).toContainText('function DialogStateDemo(): Node');
    await expect(state.locator('.ui-demo__code')).toContainText('use function Phem\\Ui\\{DialogClose, DialogPopup, DialogTitle, DialogTrigger};');
});

test('does not scroll the tabs of an example', async ({ page }) => {
    await page.goto('/ui/button/');
    const tabs = page.locator('.ui-demo__tabs').first();

    // The wheel over the tabs scrolls the page, not the tabs.
    await tabs.hover();
    await page.mouse.wheel(0, 100);
    await expect.poll(() => page.evaluate(() => window.scrollY)).toBeGreaterThan(0);
    expect(await tabs.evaluate((list) => list.scrollTop)).toBe(0);
});

test('follows the theme of the site', async ({ page }) => {
    await page.goto('/ui/button/');
    const html = page.locator('.ui-demo').first().frameLocator('iframe').locator('html');

    await page.evaluate(() => document.documentElement.setAttribute('data-theme', 'dark'));
    await expect(html).toHaveAttribute('data-theme', 'dark');
    await page.evaluate(() => document.documentElement.setAttribute('data-theme', 'light'));
    await expect(html).toHaveAttribute('data-theme', 'light');
});

test('lists the families in the Components navigation', async ({ page }) => {
    await page.goto('/ui/');
    const nav = page.getByRole('navigation', { name: 'Components' }).first();

    await expect(page.getByRole('navigation', { name: 'Main' }).getByRole('link', { name: 'Components' })).toHaveAttribute('aria-current', 'page');
    await expect(nav.getByRole('link', { name: 'Alert Dialog' })).toHaveAttribute('href', '/ui/alert-dialog/');
    await nav.getByRole('link', { name: 'OTP Field' }).click();
    await expect(page).toHaveURL('/ui/otp-field/');
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('OTP Field');
});

test('runs an example that sends events with PHP in the browser', async ({ page }) => {
    test.setTimeout(120_000);
    await page.goto('/ui/autocomplete/');
    const example = page.getByRole('region', { name: 'Async search', exact: true });
    const frame = example.locator('iframe');

    // The static page has no PHP to answer its events: it is inert until the run.
    await expect(frame).toHaveAttribute('inert', '');
    await example.getByRole('button', { name: 'Run the example' }).click();
    await expect(frame).not.toHaveAttribute('inert');
    await expect(frame).toHaveAttribute('src', /\/sandbox\/run\/[^/]+\/ui\/ui\/autocomplete-async$/);

    // The handler of the input searches the movies in PHP.
    const app = example.frameLocator('iframe');
    await app.getByRole('combobox', { name: 'Search movies by name or year' }).fill('Pulp', { timeout: 60_000 });
    await expect(app.getByRole('option', { name: /Pulp Fiction/ })).toBeVisible({ timeout: 30_000 });
    await expect(example.getByRole('button', { name: 'Reset' })).toBeVisible();
});

test('shows the static preview of the examples with no events', async ({ page }) => {
    await page.goto('/ui/autocomplete/');
    const hero = page.locator('.ui-demo').first();

    await expect(hero.getByRole('button', { name: 'Run the example' })).toHaveCount(0);
    await expect(hero.locator('iframe')).not.toHaveAttribute('inert');
});

test('keeps the examples in the order of their file', async ({ page }) => {
    // ButtonLoadingDemo is a class: it comes after the function ButtonAnotherTagDemo.
    await page.goto('/ui/button/');
    await expect(page.locator('.ui-example h3 > span')).toHaveText(['Rendering as another tag', 'Loading states']);
});

test('opens a preview on its own', async ({ page }) => {
    // With no parent page, the preview keeps its theme: the theme script does not loop.
    await page.goto('/sandbox/build/ui/dialog-state.html');
    await expect(page.getByRole('button', { name: 'Open' })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.dataset.theme)).toBeUndefined();
});

test('links a recipe to the components that it combines', async ({ page }) => {
    // The date picker has no component of its own: it is a Popover with a Calendar.
    await page.goto('/ui/date-picker/');
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Date Picker');
    await expect(page.getByText('Import the components of the family:')).toHaveCount(0);

    const links = page.locator('h2#api-reference ~ ul').first().getByRole('link');
    await expect(links).toHaveText(['Popover', 'Calendar']);
    await links.last().click();
    await expect(page).toHaveURL('/ui/calendar/#api-reference');
});

test('picks a date in the preview of the date picker, with no PHP', async ({ page }) => {
    await page.goto('/ui/date-picker/');

    // Only one example sends events: PHP reads its text.
    await expect(page.getByRole('button', { name: 'Run the example' })).toHaveCount(1);
    await expect(page.getByRole('region', { name: 'Natural language', exact: true }).getByRole('button', { name: 'Run the example' })).toBeVisible();

    const hero = page.locator('.ui-demo').first().frameLocator('iframe');
    await hero.getByRole('button', { name: 'Pick a date' }).click();
    await hero.getByRole('button', { name: 'Next month' }).click();
    const day = hero.locator('[data-slot="calendar-day"]:not([data-outside]) button').nth(14);
    // `Friday, January 15, 2027` is the name of the day, and the trigger shows it with no weekday.
    const date = (await day.getAttribute('aria-label'))!.replace(/^\w+, /, '');
    await day.click();
    await expect(hero.locator('[data-slot="popover-trigger"]')).toHaveText(date);
});

test('finds the Components pages in the search', async ({ request }) => {
    const { pages, sections } = await (await request.get('/search.json')).json();

    expect(pages).toContainEqual({ title: 'Combobox', path: 'Components › Combobox', href: '/ui/combobox/' });
    expect(sections).toContainEqual({ title: 'Async search', path: 'Autocomplete › Async search', href: '/ui/autocomplete/#async-search' });
});

test('runs an example with #[MapForm]: the Serializer and the Validator are in the sandbox', async ({ page }) => {
    test.setTimeout(120_000);
    await page.goto('/ui/form/');
    const example = page.getByRole('region', { name: 'Validate with #[MapForm]', exact: true });

    await example.getByRole('button', { name: 'Run the example' }).click();
    await expect(example.locator('iframe')).not.toHaveAttribute('inert', '', { timeout: 60_000 });

    const app = example.frameLocator('iframe');
    await app.getByRole('textbox', { name: 'Name' }).fill('Ada');
    await app.getByRole('textbox', { name: 'Age' }).fill('36');
    await app.getByRole('button', { name: 'Submit' }).click();
    await expect(app.getByText('Saved Ada, 36', { exact: true })).toBeVisible({ timeout: 30_000 });
});

test('keeps the links of an example in its preview', async ({ page }) => {
    await page.goto('/ui/navigation-menu/');
    const frame = page.locator('.ui-demo').first().locator('iframe');
    const url = await frame.getAttribute('src');
    const preview = page.locator('.ui-demo').first().frameLocator('iframe');

    // The link goes to a page of base-ui.com that the website does not have: the click does nothing.
    const link = preview.locator('a[href^="/"]').first();
    await link.dispatchEvent('click');
    // A navigation would start after the click: give it the time to show.
    await page.waitForTimeout(500);
    await expect(preview.locator('a[href^="/"]').first()).toBeAttached();
    expect(await page.evaluate(() => document.querySelector<HTMLIFrameElement>('.ui-demo iframe')!.contentWindow!.location.pathname)).toBe(url);
});

test('opens a dialog of a preview over the whole page', async ({ page }) => {
    await page.goto('/ui/dialog/');
    const frame = page.locator('.ui-demo').first().locator('iframe');
    const preview = page.locator('.ui-demo').first().frameLocator('iframe');
    const box = (await frame.boundingBox())!;

    // While the dialog is open, the iframe covers the window, and the trigger stays at its place.
    await preview.getByRole('button', { name: 'View notifications' }).click();
    await expect(preview.getByRole('dialog', { name: 'Notifications' })).toBeVisible();
    await expect(frame).toHaveClass(/ui-demo__frame--overlay/);
    expect(await frame.boundingBox()).toMatchObject({ x: 0, y: 0, width: page.viewportSize()!.width, height: page.viewportSize()!.height });
    const trigger = (await preview.getByRole('button', { name: 'View notifications' }).boundingBox())!;
    expect(trigger.y).toBeGreaterThan(box.y);
    expect(trigger.y + trigger.height).toBeLessThan(box.y + box.height);

    // The close puts the iframe back in its box.
    await preview.getByRole('button', { name: 'Close' }).click();
    await expect(frame).not.toHaveClass(/ui-demo__frame--overlay/);
    expect((await frame.boundingBox())!.y).toBeCloseTo(box.y, 0);
});

test('opens a menu of a preview over the whole page', async ({ page }) => {
    await page.goto('/ui/menu/');
    const frame = page.locator('.ui-demo').first().locator('iframe');
    const preview = page.locator('.ui-demo').first().frameLocator('iframe');
    const box = (await frame.boundingBox())!;

    await preview.getByRole('button', { name: 'Song' }).click();
    const menu = preview.getByRole('menu');
    await expect(menu).toBeVisible();

    // The iframe covers the window: the box does not clip the menu.
    await expect(frame).toHaveClass(/ui-demo__frame--overlay/);
    expect(await frame.boundingBox()).toMatchObject({ x: 0, y: 0, width: page.viewportSize()!.width, height: page.viewportSize()!.height });

    // A click on the page outside the menu closes it.
    await page.mouse.click(5, box.y + 10);
    await expect(menu).toHaveCount(0);
    await expect(frame).not.toHaveClass(/ui-demo__frame--overlay/);
});

test('opens a navigation menu of a preview over the whole page', async ({ page }) => {
    await page.goto('/ui/navigation-menu/');
    const frame = page.locator('.ui-demo').first().locator('iframe');
    const preview = page.locator('.ui-demo').first().frameLocator('iframe');
    const box = (await frame.boundingBox())!;

    await preview.getByRole('button', { name: 'Overview' }).click();
    const popup = preview.locator('[data-slot="navigation-menu-popup"]');
    await expect(popup).toBeVisible();

    // The iframe covers the window: the box does not clip the popup.
    await expect(frame).toHaveClass(/ui-demo__frame--overlay/);
    expect(await frame.boundingBox()).toMatchObject({ x: 0, y: 0, width: page.viewportSize()!.width, height: page.viewportSize()!.height });

    // A click on the page outside the menu closes it.
    await page.mouse.click(5, box.y + 10);
    await expect(popup).toBeHidden();
    await expect(frame).not.toHaveClass(/ui-demo__frame--overlay/);
});

test('opens a context menu of a preview at the point of the first right click', async ({ page }) => {
    await page.goto('/ui/context-menu/');
    const frame = page.locator('.ui-demo').first().locator('iframe');
    const preview = page.locator('.ui-demo').first().frameLocator('iframe');
    const area = (await preview.getByText('Right click here').boundingBox())!;
    const x = area.x + area.width / 2;
    const y = area.y + area.height / 2;

    // The cover of the window does not move the point: the menu opens at the pointer.
    await page.mouse.click(x, y, { button: 'right' });
    const menu = preview.getByRole('menu');
    await expect(menu).toBeVisible();
    await expect(frame).toHaveClass(/ui-demo__frame--overlay/);
    const box = (await menu.boundingBox())!;
    expect(Math.abs(box.x - x)).toBeLessThan(10);
    expect(Math.abs(box.y - y)).toBeLessThan(10);

    // A right click outside the area does not cover the window.
    await page.keyboard.press('Escape');
    await expect(frame).not.toHaveClass(/ui-demo__frame--overlay/);
    await page.mouse.click(5, 5, { button: 'right' });
    await expect(frame).not.toHaveClass(/ui-demo__frame--overlay/);
});

test('shows a toast of a preview in the corner of the window, and keeps the page usable', async ({ page }) => {
    test.setTimeout(120_000);
    await page.goto('/ui/toast/');
    const hero = page.locator('.ui-demo').first();
    const frame = hero.locator('iframe');

    await hero.getByRole('button', { name: 'Run the example' }).click();
    await expect(frame).not.toHaveAttribute('inert', '', { timeout: 60_000 });

    // The iframe covers the window: the toast is in the corner of the window, not of the box.
    const app = hero.frameLocator('iframe');
    await app.getByRole('button', { name: 'Create toast' }).click({ timeout: 60_000 });
    const toast = app.locator('[data-phem-toast]');
    await expect(toast).toBeVisible({ timeout: 30_000 });
    await expect(frame).toHaveClass(/ui-demo__frame--overlay/);

    // The toast slides in from below the window: wait for its place before the measure.
    await expect(toast).not.toHaveAttribute('data-starting-style');
    await toast.evaluate((el) => Promise.allSettled(el.getAnimations().map((animation) => animation.finished)));
    const viewport = page.viewportSize()!;
    const box = (await toast.boundingBox())!;
    expect(box.x + box.width).toBeGreaterThan(viewport.width - 100);
    expect(box.y + box.height).toBeGreaterThan(viewport.height - 100);

    // The iframe takes the pointer only in the box and on the toast: a press out of them (a tap
    // too) goes to the page, and the iframe stays under the header.
    await expect(frame).toHaveClass(/ui-demo__frame--passive/);
    const hit = (x: number, y: number) => page.evaluate(([x, y]) => document.elementFromPoint(x, y)?.tagName, [x, y]);
    expect(await hit(5, viewport.height / 2)).not.toBe('IFRAME');
    expect(await hit(box.x + box.width / 2, box.y + box.height / 2)).toBe('IFRAME');

    // The pointer leaves the toast, so its time goes on. The end of the last toast puts the iframe
    // back in its box.
    await page.mouse.move(5, 5);
    await expect(toast).toHaveCount(0, { timeout: 15_000 });
    await expect(frame).not.toHaveClass(/ui-demo__frame--overlay/);
});

test('links each heading of a Components page to itself', async ({ page }) => {
    await page.goto('/ui/dialog/');

    await expect(page.locator('#examples .ph-anchor')).toHaveAttribute('href', '#examples');
    await expect(page.locator('#close-confirmation .ph-anchor')).toHaveAttribute('href', '#close-confirmation');
    await expect(page.locator('#api-reference .ph-anchor')).toHaveAttribute('href', '#api-reference');
    await expect(page.getByRole('region', { name: 'Close confirmation', exact: true })).toBeAttached();
});

test('keeps the guide of the Base UI components out of the docs navigation', async ({ page }) => {
    await page.goto('/introduction/');
    await expect(page.getByRole('navigation', { name: 'Documentation' }).getByRole('link', { name: 'Base UI Components' })).toHaveCount(0);

    // The guide stays in the Components navigation, as its overview.
    await page.goto('/ui/');
    await expect(page.getByRole('navigation', { name: 'Components' }).getByRole('link', { name: 'Overview' })).toBeVisible();
});

test('locks the scroll of the page while a popup of a preview is open', async ({ page }) => {
    await page.goto('/ui/autocomplete/');
    const preview = page.locator('.ui-demo').first().frameLocator('iframe');
    const input = preview.getByRole('combobox', { name: 'Search tags' });

    await input.click();
    await input.pressSequentially('f');
    const list = preview.getByRole('listbox');
    await expect(list).toBeVisible();
    const before = (await list.boundingBox())!;

    // The wheel does not move the page: the popup stays next to its input.
    await page.mouse.move(page.viewportSize()!.width / 2, page.viewportSize()!.height - 50);
    await page.mouse.wheel(0, 300);
    await page.waitForTimeout(200);
    expect(await page.evaluate(() => window.scrollY)).toBe(0);
    expect((await list.boundingBox())!.y).toBeCloseTo(before.y, 0);

    // The close gives the scroll back.
    await input.press('Escape');
    await expect(list).toBeHidden();
    await page.mouse.wheel(0, 300);
    await expect.poll(() => page.evaluate(() => window.scrollY)).toBeGreaterThan(0);
});

test('keeps the scroll of the page while a popup that the pointer opened is open', async ({ page }) => {
    await page.goto('/ui/tooltip/');
    const frame = page.locator('.ui-demo').first().locator('iframe');
    const preview = page.locator('.ui-demo').first().frameLocator('iframe');

    // A tooltip opens on hover: the page still scrolls, and the tooltip goes with its trigger.
    await preview.getByRole('button', { name: 'Bold' }).hover();
    await expect(preview.locator('[data-slot="tooltip-popup"]:popover-open')).toBeVisible();
    await expect(frame).toHaveClass(/ui-demo__frame--overlay/);
    expect(await page.evaluate(() => document.documentElement.style.overflow)).toBe('');
    await page.mouse.wheel(0, 300);
    await expect.poll(() => page.evaluate(() => window.scrollY)).toBeGreaterThan(0);
});

test('gives the scroll back when the page of an open preview goes', async ({ page }) => {
    await page.goto('/ui/autocomplete/');
    const frame = page.locator('.ui-demo').first().locator('iframe');
    const preview = page.locator('.ui-demo').first().frameLocator('iframe');
    const input = preview.getByRole('combobox', { name: 'Search tags' });

    await input.click();
    await input.pressSequentially('f');
    await expect(preview.getByRole('listbox')).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.style.overflow)).toBe('hidden');

    // A reload of the preview has no `toggle` event: the page gets its scroll and its box again.
    await frame.evaluate((iframe: HTMLIFrameElement) => iframe.contentWindow!.location.reload());
    await expect(frame).not.toHaveClass(/ui-demo__frame--overlay/);
    expect(await page.evaluate(() => document.documentElement.style.overflow)).toBe('');
});

test('runs the promise example of the toasts on its own page', async ({ page }) => {
    test.setTimeout(120_000);
    await page.goto('/ui/toast/');
    const example = page.getByRole('region', { name: 'Promise', exact: true });

    await example.getByRole('button', { name: 'Run the example' }).click();
    await expect(example.locator('iframe')).not.toHaveAttribute('inert', '', { timeout: 60_000 });

    // The loading toast of the click becomes the toast of the answer, in the viewport of the example.
    const app = example.frameLocator('iframe');
    await app.getByRole('button', { name: 'Run promise' }).click({ timeout: 60_000 });
    await expect(app.getByText('Loading data…')).toBeVisible();
    await expect(app.getByText(/^(Success: operation completed|Error: operation failed)$/)).toBeVisible({ timeout: 30_000 });
});
