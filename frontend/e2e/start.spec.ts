import { expect, test } from '@playwright/test';
import { expectNoAxeViolations, expectNoHorizontalScroll } from './a11y';

test('start page shows the API version, is accessible and fits the screen', async ({ page }) => {
  await page.goto('/');

  await expect(page.getByRole('heading', { level: 1, name: 'Avanta Reizen' })).toBeVisible();
  await expect(page.getByText(/Versie API: (?!…)/)).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);
});

test('login screen is public and accessible', async ({ page }) => {
  await page.goto('/inloggen');

  await expect(page.getByRole('heading', { level: 1, name: 'Inloggen' })).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);
});
