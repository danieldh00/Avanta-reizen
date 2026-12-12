import { expect, test } from '@playwright/test';
import { expectNoAxeViolations, expectNoHorizontalScroll } from './a11y';

// Deelnemers against the real API, as office (role kantoor: deelnemers, identity and health data, no religion).
// The made-up participants come from `php artisan persons:demo`. Read-only, because both viewports run at the same
// time against one database. A user of its own: the login limit allows five attempts per minute per address.
const email = process.env.AVANTA_E2E_PERSONS_EMAIL;
const password = process.env.AVANTA_E2E_PERSONS_PASSWORD;

test.skip(
  email === undefined || password === undefined,
  'AVANTA_E2E_PERSONS_EMAIL and AVANTA_E2E_PERSONS_PASSWORD are not set',
);

test('office searches a participant and opens a shielded block', async ({ page }) => {
  await page.goto('/app/deelnemers');
  await page.getByLabel('E-mailadres').fill(email ?? '');
  await page.getByLabel('Wachtwoord').fill(password ?? '');
  await page.getByRole('button', { name: 'Inloggen' }).click();

  await expect(page.getByRole('heading', { name: 'Deelnemers', level: 1 })).toBeVisible();
  await page.getByRole('searchbox').fill('testdeelnemer');
  await expect(page.getByText('Anne Testdeelnemer').filter({ visible: true }).first()).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  await page.getByText('Anne Testdeelnemer').filter({ visible: true }).first().click();
  await expect(page).toHaveURL(/\/app\/deelnemers\/[0-9a-f-]{36}$/);
  await expect(page.getByRole('textbox', { name: 'Woonplaats' })).toHaveValue('Zwolle');
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  await page.getByRole('tab', { name: /Bijzondere gegevens/ }).click();
  const identity = page.getByRole('region', { name: 'Identiteit en paspoort' });
  await expect(identity.getByText('Afgeschermd; inzien wordt vastgelegd')).toBeVisible();
  await expect(page.getByText('3 feb 2001')).toHaveCount(0);
  await identity.getByRole('button', { name: 'Toon' }).click();
  await expect(identity.getByText('3 feb 2001')).toBeVisible();
  // Office has no right to see the church.
  await expect(page.getByRole('region', { name: 'Kerkgenootschap' }).getByRole('button', { name: 'Toon' })).toHaveCount(
    0,
  );
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  // Tab AVG: the inspection export and the erase form (not submitted: read-only test).
  await page.getByRole('tab', { name: 'AVG' }).click();
  await expect(page.getByRole('link', { name: 'Gegevens exporteren (.xlsx)' })).toHaveAttribute(
    'href',
    /\/api\/deelnemers\/[0-9a-f-]{36}\/inzage\.xlsx$/,
  );
  await expect(page.getByRole('textbox', { name: 'Typ WISSEN ter bevestiging' })).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);
});
