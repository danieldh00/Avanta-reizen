import { expect, test } from '@playwright/test';
import { expectNoAxeViolations, expectNoHorizontalScroll } from './a11y';

// Reistypes en landen against the real API, as office staff (role kantoor, right "reizen"). A user of its own: the
// login limit allows five attempts per minute per address, and other specs already log in as the other users.
const email = process.env.AVANTA_E2E_OFFICE_EMAIL;
const password = process.env.AVANTA_E2E_OFFICE_PASSWORD;

test.skip(
  email === undefined || password === undefined,
  'AVANTA_E2E_OFFICE_EMAIL and AVANTA_E2E_OFFICE_PASSWORD are not set',
);

test('office staff create a travel type, find a country and delete the type again', async ({ page }, testInfo) => {
  // One login per viewport: the login limit allows five attempts per minute per address.
  await page.goto('/app/reistypes-en-landen');
  await page.getByLabel('E-mailadres').fill(email ?? '');
  await page.getByLabel('Wachtwoord').fill(password ?? '');
  await page.getByRole('button', { name: 'Inloggen' }).click();
  await expect(page.getByRole('heading', { name: 'Reistypes en landen', level: 1 })).toBeVisible();

  // Both viewports run at the same time against one database: each makes a type with its own name.
  const name = `Proefreis ${testInfo.project.name} ${String(Date.now() % 100000)}`;
  await page.getByRole('button', { name: 'Nieuwe categorie' }).click();
  await page.getByRole('textbox', { name: 'Naam', exact: true }).fill(name);
  await page.getByRole('combobox', { name: 'Soort' }).selectOption('type');
  await page.getByRole('combobox', { name: 'Icoon' }).selectOption('kamperen');
  await page.getByRole('button', { name: 'Opslaan' }).click();
  await expect(page.getByText('Categorie aangemaakt.')).toBeVisible();
  await expect(page).toHaveURL(/\/app\/reistypes-en-landen\/[0-9a-f-]{36}$/);
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  await page.getByRole('button', { name: 'Verwijderen' }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Verwijderen' }).click();
  await expect(page.getByText('Categorie verwijderd.')).toBeVisible();
  await expect(page).toHaveURL(/\/app\/reistypes-en-landen$/);

  // All countries of the world are there from the start.
  await page.getByRole('button', { name: /^Landen/ }).click();
  await page.getByRole('searchbox').fill('jordan');
  await expect(page.getByText('/jordanie/').filter({ visible: true })).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);
});
