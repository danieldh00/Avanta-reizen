import { expect, test } from '@playwright/test';
import { expectNoAxeViolations, expectNoHorizontalScroll } from './a11y';

// Aanmeldingen against the real API, as office (role kantoor, also used by persons.spec.ts: together four logins per
// minute, under the limit of five). Read-only: both viewports run at the same time against one database. There are
// no demo bookings yet, so this checks the list screen, its filters and the empty state.
const email = process.env.AVANTA_E2E_PERSONS_EMAIL;
const password = process.env.AVANTA_E2E_PERSONS_PASSWORD;

test.skip(
  email === undefined || password === undefined,
  'AVANTA_E2E_PERSONS_EMAIL and AVANTA_E2E_PERSONS_PASSWORD are not set',
);

test('office opens the bookings and filters on a status', async ({ page }) => {
  await page.goto('/app/aanmeldingen');
  await page.getByLabel('E-mailadres').fill(email ?? '');
  await page.getByLabel('Wachtwoord').fill(password ?? '');
  await page.getByRole('button', { name: 'Inloggen' }).click();

  await expect(page.getByRole('heading', { name: 'Aanmeldingen', level: 1 })).toBeVisible();
  await expect(page.getByRole('group', { name: 'Status' }).getByRole('button', { name: /Geannuleerd/ })).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  await page.getByRole('searchbox').fill('geen-aanmelding-met-deze-naam');
  await expect(page.getByText('Geen aanmeldingen gevonden').filter({ visible: true }).first()).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);
});
