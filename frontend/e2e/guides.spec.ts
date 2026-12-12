import { expect, test } from '@playwright/test';
import { expectNoAxeViolations, expectNoHorizontalScroll } from './a11y';

// Reisleiders against the real API, as office staff (role kantoor, right "reizen"). This spec shares the office user
// with trip-categories.spec; two specs with one login per viewport stay within the limit of five per minute.
const email = process.env.AVANTA_E2E_OFFICE_EMAIL;
const password = process.env.AVANTA_E2E_OFFICE_PASSWORD;

test.skip(
  email === undefined || password === undefined,
  'AVANTA_E2E_OFFICE_EMAIL and AVANTA_E2E_OFFICE_PASSWORD are not set',
);

test('office staff create a guide, fill in the profile and delete the guide again', async ({ page }, testInfo) => {
  await page.goto('/app/reisleiders');
  await page.getByLabel('E-mailadres').fill(email ?? '');
  await page.getByLabel('Wachtwoord').fill(password ?? '');
  await page.getByRole('button', { name: 'Inloggen' }).click();
  await expect(page.getByRole('heading', { name: 'Reisleiders', level: 1 })).toBeVisible();

  // Both viewports run at the same time against one database: each makes a guide with its own name.
  const name = `Proef ${testInfo.project.name} ${String(Date.now() % 100000)}`;
  await page.getByRole('button', { name: 'Nieuwe reisleider' }).click();
  await page.getByRole('textbox', { name: 'Voornaam' }).fill(name);
  await page.getByRole('button', { name: 'Opslaan' }).click();
  await expect(page.getByText('Reisleider aangemaakt.')).toBeVisible();
  await expect(page).toHaveURL(/\/app\/reisleiders\/[0-9a-f-]{36}$/);

  await page.getByRole('textbox', { name: 'Woonplaats' }).fill('Zwolle');
  await page.getByRole('textbox', { name: 'Reisleider sinds' }).fill('2015');
  await page.getByRole('button', { name: 'Opslaan' }).click();
  await expect(page.getByText('Reisleider opgeslagen.')).toBeVisible();
  await expect(page.getByRole('region', { name: 'Galerij' })).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  await page.getByRole('button', { name: 'Verwijderen' }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Verwijderen' }).click();
  await expect(page.getByText('Reisleider verwijderd.')).toBeVisible();
  await expect(page).toHaveURL(/\/app\/reisleiders$/);
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);
});
