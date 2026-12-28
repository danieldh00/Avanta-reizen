import { expect, test } from '@playwright/test';
import { expectNoAxeViolations, expectNoHorizontalScroll } from './a11y';

// The traveller account under /account against the real API. No login needed: private screens send a visitor to the
// login screen, and a wrong login shows its message. (A full flow needs a confirmed account; the API tests cover it.)

test('a private screen sends a visitor to the login screen', async ({ page }) => {
  await page.goto('/account/reizen');
  await expect(page).toHaveURL(/\/account\/inloggen\?terug=(%2F|\/)account(%2F|\/)reizen$/);
  await expect(page.getByRole('heading', { name: 'Inloggen' })).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);
});

test('a wrong login shows a message under the e-mail address', async ({ page }) => {
  await page.goto('/account/inloggen');
  await page.getByLabel('E-mailadres').fill('niemand@example.com');
  await page.getByLabel('Wachtwoord').fill('not-the-password-123');
  await page.getByRole('button', { name: 'Inloggen' }).click();
  await expect(page.getByLabel('E-mailadres')).toHaveAttribute('aria-invalid', 'true');
  await expectNoAxeViolations(page);
});

test('the register and forgot-password screens fit the screen', async ({ page }) => {
  await page.goto('/account/registreren');
  await expect(page.getByRole('heading', { name: 'Account maken' })).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);
  await page.goto('/account/wachtwoord-vergeten');
  await expect(page.getByRole('heading', { name: 'Wachtwoord vergeten' })).toBeVisible();
  await expectNoAxeViolations(page);
});

test('a confirm link without token explains the problem', async ({ page }) => {
  await page.goto('/account/bevestigen');
  await expect(page.getByText('Deze link is niet volledig')).toBeVisible();
});
