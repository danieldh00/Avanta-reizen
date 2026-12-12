import { expect, test } from '@playwright/test';
import { expectNoAxeViolations, expectNoHorizontalScroll } from './a11y';

// Berichten against the real API, as office (role kantoor, own user: the login limit allows five attempts per minute
// per address). The made-up messages come from `php artisan contact:demo`. Read-only: both viewports run at the same
// time against one database, so the handle form is shown but not sent.
const email = process.env.AVANTA_E2E_MESSAGES_EMAIL;
const password = process.env.AVANTA_E2E_MESSAGES_PASSWORD;

test.skip(
  email === undefined || password === undefined,
  'AVANTA_E2E_MESSAGES_EMAIL and AVANTA_E2E_MESSAGES_PASSWORD are not set',
);

test('office reads a new message and sees the handled ones', async ({ page }) => {
  await page.goto('/app/berichten');
  await page.getByLabel('E-mailadres').fill(email ?? '');
  await page.getByLabel('Wachtwoord').fill(password ?? '');
  await page.getByRole('button', { name: 'Inloggen' }).click();

  await expect(page.getByRole('heading', { name: 'Berichten', level: 1 })).toBeVisible();
  await expect(page.getByText('Tessa Testbericht').filter({ visible: true }).first()).toBeVisible();
  await expect(page.getByText('Ruben Testbericht').filter({ visible: true })).toHaveCount(0);
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  await page.getByText('Tessa Testbericht').filter({ visible: true }).first().click();
  await expect(page).toHaveURL(/\/app\/berichten\/[0-9a-f-]{36}$/);
  await expect(page.getByText('Hoeveel deelnemers gaan er gemiddeld mee?')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Afhandelen' })).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  await page.goto('/app/berichten');
  await page
    .getByRole('group', { name: 'Status' })
    .getByRole('button', { name: /Afgehandeld/ })
    .click();
  await expect(page.getByText('Ruben Testbericht').filter({ visible: true }).first()).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);
});
