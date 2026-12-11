import { defineConfig, devices } from '@playwright/test';

// End-to-end tests against the built SPA (vite preview, which proxies /api to Laravel) at 1440 and 375 px.
// CI starts Laravel and the preview itself (.github/workflows/e2e.yml); locally both are started here when
// AVANTA_E2E_BASE_URL is not set. AVANTA_CHROMIUM_PATH points to a preinstalled Chromium when there is one.
const baseURL = process.env.AVANTA_E2E_BASE_URL ?? 'http://127.0.0.1:4173';
const executablePath = process.env.AVANTA_CHROMIUM_PATH;
const launchOptions = executablePath === undefined ? {} : { executablePath };

export default defineConfig({
  testDir: 'e2e',
  outputDir: 'test-results',
  forbidOnly: process.env.CI !== undefined,
  retries: 0,
  reporter: process.env.CI === undefined ? 'list' : [['list'], ['html', { open: 'never' }]],
  use: { baseURL, trace: 'off', screenshot: 'only-on-failure', launchOptions },
  projects: [
    {
      name: 'desktop-1440',
      use: { ...devices['Desktop Chrome'], viewport: { width: 1440, height: 900 }, launchOptions },
    },
    { name: 'mobile-375', use: { ...devices['Desktop Chrome'], viewport: { width: 375, height: 812 }, launchOptions } },
  ],
  ...(process.env.AVANTA_E2E_BASE_URL === undefined
    ? {
        webServer: {
          // Bind to 127.0.0.1 explicitly: "localhost" may resolve to ::1 on the CI runner, and the URL check then waits forever.
          command: 'npm run build && npx vite preview --host 127.0.0.1 --port 4173 --strictPort',
          url: baseURL,
          reuseExistingServer: true,
          timeout: 180_000,
          stdout: 'pipe',
        },
      }
    : {}),
});
