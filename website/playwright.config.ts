import { defineConfig, devices } from '@playwright/test';

// The browser tests of the website (`make docs-test`): they run the built site (dist/) with
// `astro preview`. Run `make sandbox` and `npm run build` first.
export default defineConfig({
    testDir: 'tests',
    forbidOnly: !!process.env.CI,
    reporter: process.env.CI ? 'github' : 'list',
    use: { baseURL: 'http://localhost:4329', trace: 'retain-on-failure' },
    projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
    webServer: { command: 'npx astro preview --port 4329 --ignore-lock', url: 'http://localhost:4329', reuseExistingServer: !process.env.CI },
});
