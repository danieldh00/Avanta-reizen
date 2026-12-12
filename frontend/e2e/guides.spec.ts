import { expect, test } from '@playwright/test';
import { expectNoAxeViolations, expectNoHorizontalScroll } from './a11y';

// Reisleiders and Reizen against the real API, as office staff (role kantoor, right "reizen"). This spec shares the
// office user with trip-categories.spec; two specs with one login per viewport stay within the limit of five per
// minute, so Reizen runs here after Reisleiders on the same login instead of in a spec of its own.
const email = process.env.AVANTA_E2E_OFFICE_EMAIL;
const password = process.env.AVANTA_E2E_OFFICE_PASSWORD;

test.skip(
  email === undefined || password === undefined,
  'AVANTA_E2E_OFFICE_EMAIL and AVANTA_E2E_OFFICE_PASSWORD are not set',
);

test('office staff manage a guide, then a trip with a copy for a new departure', async ({ page }, testInfo) => {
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

  // Reizen on the same login.
  await page.goto('/app/reizen');
  await expect(page.getByRole('heading', { name: 'Reizen', level: 1 })).toBeVisible();
  const title = `Proefreis ${testInfo.project.name} ${String(Date.now() % 100000)}`;
  await page.getByRole('button', { name: 'Nieuwe reis' }).click();
  await page.getByRole('textbox', { name: 'Titel' }).fill(title);
  await page.locator('#trip-form').getByLabel('Vertrekdatum').fill('2031-07-10');
  await page.getByRole('button', { name: 'Opslaan' }).click();
  await expect(page.getByText('Reis aangemaakt.')).toBeVisible();
  await expect(page).toHaveURL(/\/app\/reizen\/[0-9a-f-]{36}$/);

  await page.getByRole('textbox', { name: 'Duur' }).fill('15 dagen');
  await page.getByRole('textbox', { name: 'Prijs', exact: true }).fill('1.895,00');
  await page.getByRole('button', { name: 'Opslaan' }).click();
  await expect(page.getByText('Reis opgeslagen.')).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  await page.getByRole('button', { name: 'Kopiëren' }).click();
  await page.getByRole('dialog').getByLabel('Nieuwe vertrekdatum').fill('2032-07-08');
  await page.getByRole('dialog').getByRole('button', { name: 'Kopiëren' }).click();
  await expect(page.getByText('Reis gekopieerd. De kopie staat offline.')).toBeVisible();
  await expect(page.locator('.side-panel__subtitle')).toContainText('-2032/');

  await page.getByRole('button', { name: 'Verwijderen' }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Verwijderen' }).click();
  await expect(page.getByText('Reis verwijderd.')).toBeVisible();
  await expect(page).toHaveURL(/\/app\/reizen$/);

  await page.getByRole('searchbox', { name: 'Zoek op titel of reiscode' }).fill(title);
  await page.getByText(title, { exact: true }).filter({ visible: true }).click();
  await page.getByRole('button', { name: 'Verwijderen' }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Verwijderen' }).click();
  await expect(page).toHaveURL(/\/app\/reizen$/);
  await expect(page.getByText('Geen reizen gevonden')).toBeVisible();
});
