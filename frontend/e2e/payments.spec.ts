import { expect, test } from '@playwright/test';
import { expectNoAxeViolations, expectNoHorizontalScroll } from './a11y';

// Betalingen against the real API, as accounting (role boekhouding, own user: the login limit allows five attempts per
// minute per address). The made-up bookings come from `php artisan bookings:demo`. Read-only: both viewports run at the
// same time against one database, so the forms are shown but not sent.
const email = process.env.AVANTA_E2E_PAYMENTS_EMAIL;
const password = process.env.AVANTA_E2E_PAYMENTS_PASSWORD;

test.skip(
  email === undefined || password === undefined,
  'AVANTA_E2E_PAYMENTS_EMAIL and AVANTA_E2E_PAYMENTS_PASSWORD are not set',
);

test('accounting sees who has to pay and opens the payments of a booking', async ({ page }) => {
  await page.goto('/app/betalingen');
  await page.getByLabel('E-mailadres').fill(email ?? '');
  await page.getByLabel('Wachtwoord').fill(password ?? '');
  await page.getByRole('button', { name: 'Inloggen' }).click();

  await expect(page.getByRole('heading', { name: 'Betalingen', level: 1 })).toBeVisible();
  await expect(page.getByText('Marieke Testboeking').filter({ visible: true }).first()).toBeVisible();
  await expect(page.getByRole('link', { name: /Excel/ })).toHaveAttribute('href', /overzicht\.xlsx\?weergave=open/);
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  await page.getByText('Marieke Testboeking').filter({ visible: true }).first().click();
  await expect(page).toHaveURL(/\/app\/betalingen\/[0-9a-f-]{36}$/);
  await expect(page.getByRole('heading', { name: 'Ontvangen betalingen' })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Betaling registreren' })).toBeVisible();
  await expect(page.getByText('Nog geen betalingen ontvangen.')).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  await page.goto('/app/betalingen');
  await page
    .getByRole('group', { name: 'Weergave' })
    .getByRole('button', { name: 'Alle aanmeldingen' })
    .click();
  await expect(page.getByText('Sanne Testboeking').filter({ visible: true }).first()).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);
});
