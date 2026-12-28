import { expect, test } from '@playwright/test';
import { expectNoAxeViolations, expectNoHorizontalScroll } from './a11y';

// Gebruikers as an administrator (second e2e user, role beheerder): the list, inviting a user and the panel.
// One login per viewport (login limit); the invited address differs per viewport. The same session then checks the
// Auditlog, so that screen needs no login of its own.
const email = process.env.AVANTA_E2E_ADMIN_EMAIL;
const password = process.env.AVANTA_E2E_ADMIN_PASSWORD;

test.skip(
  email === undefined || password === undefined,
  'AVANTA_E2E_ADMIN_EMAIL and AVANTA_E2E_ADMIN_PASSWORD are not set',
);

test('an administrator invites a user from Gebruikers', async ({ page }, testInfo) => {
  await page.goto('/app/gebruikers');
  await page.getByLabel('E-mailadres').fill(email ?? '');
  await page.getByLabel('Wachtwoord').fill(password ?? '');
  await page.getByRole('button', { name: 'Inloggen' }).click();

  await expect(page.getByRole('heading', { name: 'Gebruikers', level: 1 })).toBeVisible();
  // The list is a table from 720px and cards below; only one of them is visible.
  await expect(page.getByText('E2E Kantoor').locator('visible=true').first()).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  await page.getByRole('button', { name: 'Gebruiker uitnodigen' }).click();
  await expect(page).toHaveURL(/\/app\/gebruikers\/nieuw$/);
  await page.getByRole('textbox', { name: 'Naam', exact: true }).fill('Nieuwe Collega');
  await page
    .getByRole('textbox', { name: 'E-mailadres', exact: true })
    .fill(`collega-${testInfo.project.name}@example.com`);
  await page.getByRole('combobox', { name: 'Rol', exact: true }).selectOption('redacteur');
  await page.getByRole('button', { name: 'Uitnodigen', exact: true }).click();

  // The e2e stack has no mail server: the user is created and the screen says that no invitation went out.
  await expect(page.getByText('Er is geen uitnodiging verstuurd: stel eerst de mailserver in')).toBeVisible();
  await expect(page).toHaveURL(/\/app\/gebruikers\/[0-9a-f-]{36}$/);
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  await page.goto('/app/auditlog');
  await expect(page.getByRole('heading', { name: 'Auditlog', level: 1 })).toBeVisible();
  await page.getByRole('searchbox', { name: 'Zoek op actie of record' }).fill('user.invited');
  const invited = page.getByText('Gebruiker uitgenodigd').locator('visible=true').first();
  await expect(invited).toBeVisible();
  await expect(page.getByRole('link', { name: 'Excel (.xlsx)' })).toHaveAttribute(
    'href',
    /^\/api\/auditlog\.xlsx\?zoek=user\.invited$/,
  );
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  // A half-typed date does not filter, and clearing the filters really empties the field (only a browser can tell).
  const toggle = page.getByRole('button', { name: /^Filters/ });
  if (await toggle.isVisible()) await toggle.click(); // Closed on a narrow screen, always open on a wide one.
  const from = page.getByLabel('Van', { exact: true });
  const halfTyped = () => from.evaluate((input: HTMLInputElement) => input.validity.badInput);
  await from.pressSequentially('12');
  expect(await halfTyped()).toBe(true);
  await page.getByRole('button', { name: 'Alles tonen' }).click();
  expect(await halfTyped()).toBe(false);
  await page.getByRole('searchbox', { name: 'Zoek op actie of record' }).fill('user.invited');
  await expect(page.getByRole('link', { name: 'Excel (.xlsx)' })).toHaveAttribute('href', /zoek=user\.invited$/);

  await invited.click();
  await expect(page.getByRole('heading', { name: 'Gebruiker uitgenodigd', level: 2 })).toBeVisible();
  await expect(page.getByText('E2E Beheer').locator('visible=true').first()).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);
});
