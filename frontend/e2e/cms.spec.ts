import { expect, test } from '@playwright/test';
import { expectNoAxeViolations, expectNoHorizontalScroll } from './a11y';

// Small CMS parts against the real API, as an editor (role redacteur, right "content"): FAQ with its categories,
// menus, list headers and blog terms in one login per viewport (the login limit allows five attempts per minute per
// address; media.spec.ts logs in as the same user).
const email = process.env.AVANTA_E2E_EDITOR_EMAIL;
const password = process.env.AVANTA_E2E_EDITOR_PASSWORD;

test.skip(
  email === undefined || password === undefined,
  'AVANTA_E2E_EDITOR_EMAIL and AVANTA_E2E_EDITOR_PASSWORD are not set',
);

test('an editor manages FAQ, menus, list headers and blog terms', async ({ page }, testInfo) => {
  await page.goto('/app/faq');
  await page.getByLabel('E-mailadres').fill(email ?? '');
  await page.getByLabel('Wachtwoord').fill(password ?? '');
  await page.getByRole('button', { name: 'Inloggen' }).click();
  await expect(page.getByRole('heading', { name: 'Veelgestelde vragen', level: 1 })).toBeVisible();

  // Both viewports run at the same time against one database: each uses names of its own.
  const tag = `${testInfo.project.name} ${String(Date.now() % 100000)}`;

  // FAQ: a category, a question with a formatted answer, then both deleted again.
  await page.getByRole('button', { name: 'Categorieën' }).click();
  await page.getByRole('button', { name: 'Nieuwe categorie' }).click();
  await page.getByRole('textbox', { name: 'Naam' }).fill(`Proef ${tag}`);
  await page.getByRole('button', { name: 'Opslaan' }).click();
  await expect(page.getByText('Categorie aangemaakt.')).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  await page.goto('/app/faq/nieuw');
  await page.getByRole('textbox', { name: 'Vraag' }).fill(`Proefvraag ${tag}?`);
  await page.getByRole('combobox', { name: 'Categorie' }).selectOption({ label: `Proef ${tag}` });
  const answer = page.getByRole('textbox', { name: 'Antwoord' });
  await answer.click();
  await answer.pressSequentially('Ja, dat kan.');
  await page.getByRole('button', { name: 'Vet' }).click();
  await page.getByRole('button', { name: 'Opslaan' }).click();
  await expect(page.getByText('Vraag aangemaakt.')).toBeVisible();
  await expect(page).toHaveURL(/\/app\/faq\/[0-9a-f-]{36}$/);
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);
  await page.getByRole('button', { name: 'Verwijderen' }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Verwijderen' }).click();
  await expect(page.getByText('Vraag verwijderd.')).toBeVisible();

  // Menus: the seeded main menu with its submenu.
  await page.goto('/app/menus');
  await expect(page.getByRole('heading', { name: "Menu's", level: 1 })).toBeVisible();
  await expect(page.getByText('Over Avanta').filter({ visible: true })).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  // List headers: open the FAQ header.
  await page.goto('/app/lijstpaginas/faq');
  await expect(page.getByRole('textbox', { name: 'Titel' })).toHaveValue(/.+/);
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  // Blog terms: a tag made and deleted again.
  await page.goto('/app/blog/categorieen-en-tags/nieuw');
  await page.getByRole('combobox', { name: 'Soort' }).selectOption('tag');
  await page.getByRole('textbox', { name: 'Naam' }).fill(`Proeftag ${tag}`);
  await page.getByRole('button', { name: 'Opslaan' }).click();
  await expect(page.getByText('Tag aangemaakt.')).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);
  await page.getByRole('button', { name: 'Verwijderen' }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Verwijderen' }).click();
  await expect(page.getByText('Verwijderd.')).toBeVisible();

  // Clean up the FAQ category.
  await page.goto('/app/faq/categorieen');
  await page.getByText(`Proef ${tag}`).filter({ visible: true }).click();
  await page.getByRole('button', { name: 'Verwijderen' }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Verwijderen' }).click();
  await expect(page.getByText('Categorie verwijderd.')).toBeVisible();
});
