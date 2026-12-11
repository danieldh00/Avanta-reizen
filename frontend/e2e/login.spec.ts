import { expect, test } from '@playwright/test';
import { expectNoAxeViolations, expectNoHorizontalScroll } from './a11y';

// Logging in through the SPA against the real API. CI creates the user and passes its address and password
// (.github/workflows/e2e.yml); locally the test is skipped unless both are set.
const email = process.env.AVANTA_E2E_EMAIL;
const password = process.env.AVANTA_E2E_PASSWORD;

test.skip(
  process.env.CI === undefined && (email === undefined || password === undefined),
  'AVANTA_E2E_EMAIL and AVANTA_E2E_PASSWORD are not set',
);

test('wrong credentials show a message under the e-mail address', async ({ page }) => {
  await page.goto('/inloggen');
  await page.getByLabel('E-mailadres').fill(email ?? '');
  await page.getByLabel('Wachtwoord').fill('not-the-password');
  await page.getByRole('button', { name: 'Inloggen' }).click();

  await expect(page.getByText('Het e-mailadres of het wachtwoord klopt niet.')).toBeVisible();
  await expect(page.getByLabel('E-mailadres')).toHaveAttribute('aria-invalid', 'true');
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);
});

test('logging in returns to the start page, logging out ends the session', async ({ page }) => {
  await page.goto('/inloggen?terug=/');
  await page.getByLabel('E-mailadres').fill(email ?? '');
  await page.getByLabel('Wachtwoord').fill(password ?? '');
  await page.getByLabel('Ingelogd blijven').check();
  await page.getByRole('button', { name: 'Inloggen' }).click();

  await expect(page).toHaveURL(/\/$/);
  await expect(page.getByText('Ingelogd als E2E Kantoor.')).toBeVisible();
  await expectNoAxeViolations(page);

  await page.getByRole('button', { name: 'Uitloggen' }).click();
  await expect(page).toHaveURL(/\/inloggen$/);
  await page.goto('/');
  await expect(page.getByRole('link', { name: 'Inloggen' })).toBeVisible();
});
