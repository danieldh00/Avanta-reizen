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

test('logging in returns to the CRM shell, logging out ends the session', async ({ page }) => {
  // One login per viewport for the whole flow: the login limit allows five attempts per minute per address.
  await page.goto('/app');
  await expect(page).toHaveURL(/\/inloggen\?terug=(%2F|\/)app$/);
  await page.getByLabel('E-mailadres').fill(email ?? '');
  await page.getByLabel('Wachtwoord').fill(password ?? '');
  await page.getByLabel('Ingelogd blijven').check();
  await page.getByRole('button', { name: 'Inloggen' }).click();

  // CRM shell: the user has no role, so the menu holds only the overview.
  await expect(page).toHaveURL(/\/app$/);
  await expect(page.getByRole('heading', { name: 'Overzicht' })).toBeVisible();
  await expect(page.getByText('Welkom, E2E Kantoor.')).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  // Mijn account in the same session: details, password and logging out everywhere.
  await page.goto('/app/account');
  await expect(page.getByRole('heading', { name: 'Mijn account', level: 1 })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Wachtwoord wijzigen' })).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  // Two-factor setup up to the QR code, then cancel: an unconfirmed secret does not change the next login.
  await expect(page.getByRole('heading', { name: 'Tweestapsverificatie' })).toBeVisible();
  await page.getByRole('button', { name: 'Tweestapsverificatie aanzetten' }).click();
  const twoFactor = page.getByRole('region', { name: 'Tweestapsverificatie' });
  await twoFactor.getByLabel('Wachtwoord').fill(password ?? '');
  await twoFactor.getByRole('button', { name: 'Doorgaan' }).click();
  await expect(page.getByRole('img', { name: 'QR-code voor de authenticator-app' })).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);
  await twoFactor.getByRole('button', { name: 'Annuleren' }).click();
  await expect(page.getByRole('button', { name: 'Tweestapsverificatie aanzetten' })).toBeVisible();

  await page.goto('/');
  await expect(page.getByText('Ingelogd als E2E Kantoor.')).toBeVisible();
  await page.getByRole('button', { name: 'Uitloggen' }).click();
  await expect(page).toHaveURL(/\/inloggen$/);
  await page.goto('/');
  await expect(page.getByRole('link', { name: 'Inloggen' })).toBeVisible();
});

test('forgotten password gives the same answer for every address', async ({ page }, testInfo) => {
  await page.goto('/inloggen');
  await page.getByRole('link', { name: 'Wachtwoord vergeten?' }).click();
  await expect(page).toHaveURL(/\/wachtwoord-vergeten$/);
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  await page.getByLabel('E-mailadres').fill(`onbekend-${testInfo.project.name}@example.com`);
  await page.getByRole('button', { name: 'Link versturen' }).click();
  await expect(page.getByText('Als dit adres bij ons bekend is')).toBeVisible();
  await expectNoAxeViolations(page);
});
