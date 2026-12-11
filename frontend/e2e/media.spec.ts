import { fileURLToPath } from 'node:url';
import { expect, test } from '@playwright/test';
import { expectNoAxeViolations, expectNoHorizontalScroll } from './a11y';

// Fotobibliotheek against the real API, as an editor (role redacteur, right "media"). A user of its own: the login
// limit allows five attempts per minute per address, and the administrator already logs in for other specs.
// The upload goes through the queue; in CI the queue runs synchronously, so the photo is ready when the upload answers.
const email = process.env.AVANTA_E2E_EDITOR_EMAIL;
const password = process.env.AVANTA_E2E_EDITOR_PASSWORD;
const PHOTO = fileURLToPath(new URL('./fixtures/foto.jpg', import.meta.url));

test.skip(
  email === undefined || password === undefined,
  'AVANTA_E2E_EDITOR_EMAIL and AVANTA_E2E_EDITOR_PASSWORD are not set',
);

test('an editor uploads a photo, describes it and deletes it', async ({ page }, testInfo) => {
  // One login per viewport: the login limit allows five attempts per minute per address.
  await page.goto('/app/fotobibliotheek');
  await page.getByLabel('E-mailadres').fill(email ?? '');
  await page.getByLabel('Wachtwoord').fill(password ?? '');
  await page.getByRole('button', { name: 'Inloggen' }).click();

  await expect(page.getByRole('heading', { name: 'Fotobibliotheek', level: 1 })).toBeVisible();
  await page.getByLabel("Foto's toevoegen").setInputFiles(PHOTO);
  await expect(page.getByText('Foto toegevoegd; hij wordt verwerkt.')).toBeVisible();

  // Both viewports run at the same time against one database: each gives its photo its own title.
  const title = `Proeffoto ${testInfo.project.name} ${String(Date.now() % 100000)}`;
  // A single new photo opens in the side panel.
  await expect(page).toHaveURL(/\/app\/fotobibliotheek\/[0-9a-f-]{36}$/);
  await page.getByLabel('Titel', { exact: true }).fill(title);
  await page.getByLabel('Beschrijving (alt-tekst)').fill('Gekleurde banen');
  await page.getByRole('button', { name: 'Opslaan' }).click();
  await expect(page.getByText('Foto opgeslagen.')).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  await page.getByRole('button', { name: 'Verwijderen' }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Verwijderen' }).click();
  await expect(page.getByText('Foto verwijderd.')).toBeVisible();
  await expect(page).toHaveURL(/\/app\/fotobibliotheek$/);
  await page.getByRole('searchbox').fill(title);
  await expect(page.getByText("Geen foto's gevonden")).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);
});
