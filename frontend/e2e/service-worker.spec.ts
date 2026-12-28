import { expect, test } from '@playwright/test';

// The service worker in a real browser (public/sw.js): without a network a page that was opened before still starts,
// from a stored shell with the security headers of the server.
test('a page opened before starts without a network, with the security headers', async ({ page, context }) => {
  await page.goto('/wachtwoord-vergeten');
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
  await page.waitForFunction(async () => {
    const shell = await caches.match('/__avanta-shell');
    const paths = await caches.match('/__avanta-spa-paths');
    return shell !== undefined && ((await paths?.text()) ?? '').includes('/wachtwoord-vergeten');
  });
  // The code of the screen itself is kept from the second visit on.
  await page.reload();
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible();

  await context.setOffline(true);
  const response = await page.reload();
  expect(response?.fromServiceWorker()).toBe(true);
  expect(response?.headers()['content-security-policy']).toContain("default-src 'self'");
  expect(response?.headers()['x-frame-options']).toBe('DENY');
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
});

test('an unknown address says that the page does not exist', async ({ page }) => {
  await page.goto('/bestaat-niet/12');
  await expect(page.getByRole('heading', { name: 'Deze pagina bestaat niet' })).toBeVisible();
});
