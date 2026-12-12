import { expect, test } from '@playwright/test';
import { expectNoAxeViolations, expectNoHorizontalScroll } from './a11y';

// Pagina's and Blog against the real API, as an editor (role redacteur, right "content"). Same user as the photo
// library: one login per viewport per spec, so both screens share one test to stay within the login limit of five per
// minute.
const email = process.env.AVANTA_E2E_EDITOR_EMAIL;
const password = process.env.AVANTA_E2E_EDITOR_PASSWORD;

test.skip(
  email === undefined || password === undefined,
  'AVANTA_E2E_EDITOR_EMAIL and AVANTA_E2E_EDITOR_PASSWORD are not set',
);

test('an editor publishes a page and a blog post with blocks and deletes them', async ({ page }, testInfo) => {
  await page.goto('/app/paginas');
  await page.getByLabel('E-mailadres').fill(email ?? '');
  await page.getByLabel('Wachtwoord').fill(password ?? '');
  await page.getByRole('button', { name: 'Inloggen' }).click();
  await expect(page.getByRole('heading', { name: "Pagina's", level: 1 })).toBeVisible();

  // Both viewports run at the same time against one database: each gets its own address.
  const slug = `proef-${testInfo.project.name.toLowerCase().replace(/[^a-z0-9]+/g, '-')}-${String(Date.now() % 100000)}`;
  await page.getByRole('button', { name: 'Nieuwe pagina' }).click();
  await page.getByRole('textbox', { name: 'Titel', exact: true }).fill('Proefpagina');
  await page.getByRole('textbox', { name: 'Adres', exact: true }).fill(slug);
  await page.getByRole('button', { name: 'Aanmaken' }).click();
  await expect(page.getByText('Pagina aangemaakt.')).toBeVisible();
  await expect(page).toHaveURL(/\/app\/paginas\/[0-9a-f-]{36}$/);

  await page.getByLabel('Soort blok').selectOption({ label: 'Kop met subtitel' });
  await page.getByRole('button', { name: 'Blok toevoegen' }).click();
  await page.getByRole('textbox', { name: 'Titel', exact: true }).last().fill('Welkom op de proefpagina');
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);
  await page.getByRole('button', { name: 'Publiceren' }).click();
  await expect(page.getByText('Pagina gepubliceerd.')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Offline halen' })).toBeVisible();

  await page.getByRole('tab', { name: /Versies/ }).click();
  await expect(page.getByText('Versie 1', { exact: true })).toBeVisible();
  await expectNoAxeViolations(page);

  await page.getByRole('button', { name: 'Verwijderen' }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Verwijderen' }).click();
  await expect(page.getByText('Pagina verwijderd.')).toBeVisible();
  await expect(page).toHaveURL(/\/app\/paginas$/);
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  // Blog: through the menu, so the session stays the same.
  await page.goto('/app/blog');
  await expect(page.getByRole('heading', { name: 'Blog', level: 1 })).toBeVisible();
  await page.getByRole('button', { name: 'Nieuw bericht' }).click();
  await page.getByRole('textbox', { name: 'Titel', exact: true }).fill('Proefbericht');
  await page.getByRole('textbox', { name: 'Adres', exact: true }).fill(`${slug}-blog`);
  await page.getByRole('button', { name: 'Aanmaken' }).click();
  await expect(page.getByText('Bericht aangemaakt.')).toBeVisible();
  await page.getByLabel('Soort blok').selectOption({ label: 'Kop met subtitel' });
  await page.getByRole('button', { name: 'Blok toevoegen' }).click();
  await page.getByRole('textbox', { name: 'Titel', exact: true }).last().fill('Terug van de proefreis');
  await page.getByRole('button', { name: 'Publiceren' }).click();
  await expect(page.getByText('Bericht gepubliceerd.')).toBeVisible();
  await page.getByRole('tab', { name: 'Kenmerken' }).click();
  await page.getByLabel('Uitgelicht bovenaan de blog').check();
  await page.getByRole('button', { name: 'Kenmerken opslaan' }).click();
  await expect(page.getByText('Kenmerken opgeslagen.')).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  await page.getByRole('button', { name: 'Verwijderen' }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Verwijderen' }).click();
  await expect(page.getByText('Bericht verwijderd.')).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);
});
