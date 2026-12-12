import { expect, test } from '@playwright/test';
import { expectNoAxeViolations, expectNoHorizontalScroll } from './a11y';

// Aanmeldingen against the real API, as office (role kantoor, also used by persons.spec.ts: together four logins per
// minute, under the limit of five). The made-up bookings come from `php artisan bookings:demo`. Read-only: both
// viewports run at the same time against one database, so the entry form is opened but not sent.
const email = process.env.AVANTA_E2E_PERSONS_EMAIL;
const password = process.env.AVANTA_E2E_PERSONS_PASSWORD;

test.skip(
  email === undefined || password === undefined,
  'AVANTA_E2E_PERSONS_EMAIL and AVANTA_E2E_PERSONS_PASSWORD are not set',
);

test('office opens a booking, filters on a status and opens the entry form', async ({ page }) => {
  await page.goto('/app/aanmeldingen');
  await page.getByLabel('E-mailadres').fill(email ?? '');
  await page.getByLabel('Wachtwoord').fill(password ?? '');
  await page.getByRole('button', { name: 'Inloggen' }).click();

  await expect(page.getByRole('heading', { name: 'Aanmeldingen', level: 1 })).toBeVisible();
  await expect(page.getByText('Henk Testboeking').filter({ visible: true }).first()).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  await page.getByText('Henk Testboeking').filter({ visible: true }).first().click();
  await expect(page).toHaveURL(/\/app\/aanmeldingen\/[0-9a-f-]{36}$/);
  await expect(page.getByText('Testreis Noorwegen').filter({ visible: true }).first()).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  await page.goto('/app/aanmeldingen');
  await page
    .getByRole('group', { name: 'Status' })
    .getByRole('button', { name: /Bevestigd/ })
    .click();
  await expect(page.getByText('Marieke Testboeking').filter({ visible: true })).toHaveCount(0);
  await page.getByRole('searchbox').fill('geen-aanmelding-met-deze-naam');
  await expect(page.getByText('Geen aanmeldingen gevonden').filter({ visible: true }).first()).toBeVisible();

  await page.getByRole('button', { name: 'Aanmelding invoeren' }).click();
  await expect(page).toHaveURL(/\/app\/aanmeldingen\/nieuw$/);
  await expect(page.getByRole('combobox', { name: /Vertrek/ })).toContainText('Testreis Schotland');
  await expect(page.getByRole('button', { name: 'Aanmelding opslaan' })).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  // Deelnemerslijsten in the same session (a third login would pass the limit of five per minute).
  await page.goto('/app/deelnemerslijsten');
  await expect(page.getByRole('heading', { name: 'Deelnemerslijsten', level: 1 })).toBeVisible();
  await expect(page.getByText('Testreis Noorwegen').filter({ visible: true }).first()).toBeVisible();
  await expect(page.getByRole('link', { name: 'Download (.xlsx)' }).filter({ visible: true }).first()).toHaveAttribute(
    'href',
    /^\/api\/deelnemerslijsten\/[0-9a-f-]{36}\.xlsx$/,
  );
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  // Overview and search in the same session as well.
  await page.goto('/app');
  await expect(page.getByRole('heading', { name: 'Te doen' })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Komende vertrekken' })).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  await page.goto('/app/zoeken?q=Testboeking');
  await expect(page.getByRole('heading', { name: 'Aanmeldingen', level: 2 })).toBeVisible();
  await expect(page.getByText('Henk Testboeking').filter({ visible: true }).first()).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  // Infobrief: the empty list and the form of a new draft.
  await page.goto('/app/infobrief');
  await expect(page.getByRole('heading', { name: 'Infobrief', level: 1 })).toBeVisible();
  await expectNoAxeViolations(page);
  await page.getByRole('button', { name: 'Nieuwe infobrief' }).click();
  await expect(page.getByRole('heading', { name: 'Nieuwe infobrief', level: 2 })).toBeVisible();
  await expect(page.getByRole('combobox', { name: /Reis/ })).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);
});
