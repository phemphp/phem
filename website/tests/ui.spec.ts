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
    const state = page.locator('.ui-example', { has: page.getByRole('heading', { name: 'State', exact: true }) });

    await state.getByRole('tab', { name: 'Code' }).click();
    await expect(state.getByRole('tab', { name: 'Code' })).toHaveAttribute('aria-selected', 'true');
    await expect(state.locator('.ui-demo__preview')).toBeHidden();
    await expect(state.locator('.ui-demo__code')).toContainText('function DialogStateDemo(): Node');
    await expect(state.locator('.ui-demo__code')).toContainText('use function Phem\\Ui\\{DialogClose, DialogPopup, DialogTitle, DialogTrigger};');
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
