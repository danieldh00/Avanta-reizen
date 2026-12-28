import { expect, test } from '@playwright/test';
import { expectNoAxeViolations, expectNoHorizontalScroll } from './a11y';

// Pagina's and Blog against the real API, with the right "content". The login limit is five per minute per address and
// the editor (role redacteur) already logs in twice per viewport for the photo library and the CMS screens, so desktop
// logs in as the editor and mobile as office staff (role kantoor, also right "content"; there two logins per viewport
// for trips and travel types): each address stays at five logins. Both screens share one test for the same reason.
const accounts = {
  editor: { email: process.env.AVANTA_E2E_EDITOR_EMAIL, password: process.env.AVANTA_E2E_EDITOR_PASSWORD },
  office: { email: process.env.AVANTA_E2E_OFFICE_EMAIL, password: process.env.AVANTA_E2E_OFFICE_PASSWORD },
};

test('an editor publishes a page and a blog post with blocks and deletes them', async ({ page }, testInfo) => {
  const { email, password } = testInfo.project.name.startsWith('mobile') ? accounts.office : accounts.editor;
  test.skip(email === undefined || password === undefined, 'e2e account for this viewport is not set');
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

  // Formatted text: a table and a link without https://, and the spaces of the editor work under the CSP.
  await page.getByLabel('Soort blok').selectOption({ label: 'Tekst' });
  await page.getByRole('button', { name: 'Blok toevoegen' }).click();
  const text = page.getByRole('textbox', { name: 'Tekst', exact: true });
  await expect(text).toHaveCSS('white-space-collapse', 'break-spaces');
  await text.pressSequentially('Meer op de site');
  await text.press('ControlOrMeta+Shift+ArrowLeft');
  await page.getByRole('button', { name: 'Link', exact: true }).click();
  await page.getByLabel('Adres van de link').fill('www.example.com');
  await page.getByRole('button', { name: 'Toepassen' }).click();
  await expect(text.getByRole('link')).toHaveAttribute('href', 'https://www.example.com');
  await text.press('ControlOrMeta+End');
  await text.press('Enter');
  await page.getByRole('button', { name: 'Tabel', exact: true }).click();
  await expect(text.getByRole('columnheader')).toHaveCount(3);
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);
  // The preview saves the concept and opens the address of the public site (not part of this run) in a new tab.
  const opened = page.waitForEvent('popup');
  await page.getByRole('button', { name: 'Voorbeeld', exact: true }).click();
  const preview = await opened;
  await expect(preview).toHaveURL(/\/voorbeeld\/[A-Za-z0-9]{43}\/$/);
  await preview.close();
  await expect(page.getByText('Het concept staat nog niet op de site.')).toBeVisible();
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

  // Doorverwijzingen: same session; an own address per viewport.
  await page.goto('/app/doorverwijzingen');
  await expect(page.getByRole('heading', { name: 'Doorverwijzingen', level: 1 })).toBeVisible();
  await page.getByRole('button', { name: 'Nieuwe doorverwijzing' }).click();
  await page.getByRole('textbox', { name: 'Oud adres' }).fill(`/${slug}-oud/`);
  await page.getByRole('textbox', { name: 'Nieuw adres' }).fill('/blog/');
  await page.getByRole('button', { name: 'Opslaan' }).click();
  await expect(page.getByText('Doorverwijzing aangemaakt.')).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);
  await page.getByRole('button', { name: 'Verwijderen' }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Verwijderen' }).click();
  await expect(page.getByText('Doorverwijzing verwijderd.')).toBeVisible();
  await page.getByRole('button', { name: /^Niet gevonden/ }).click();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);
});
