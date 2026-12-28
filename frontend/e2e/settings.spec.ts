import { expect, test } from '@playwright/test';
import { expectNoAxeViolations, expectNoHorizontalScroll } from './a11y';

// Beheer > Instellingen against the real API, with a user that has the right "systeem". CI creates that user and
// passes its address and password (.github/workflows/e2e.yml); without them the test is skipped.
const email = process.env.AVANTA_E2E_ADMIN_EMAIL;
const password = process.env.AVANTA_E2E_ADMIN_PASSWORD;

test.skip(
  email === undefined || password === undefined,
  'AVANTA_E2E_ADMIN_EMAIL and AVANTA_E2E_ADMIN_PASSWORD are not set',
);

test('an administrator changes a setting and sees it saved', async ({ page }, testInfo) => {
  // One login per viewport: the login limit allows five attempts per minute per address.
  await page.goto('/app/beheer/instellingen');
  await page.getByLabel('E-mailadres').fill(email ?? '');
  await page.getByLabel('Wachtwoord').fill(password ?? '');
  await page.getByRole('button', { name: 'Inloggen' }).click();

  await expect(page).toHaveURL(/\/app\/beheer\/instellingen\/organisatie\/contact$/);
  await expect(page.getByRole('heading', { name: 'Organisatie: Contact en organisatie' })).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  // Both viewports run at the same time against one database: each changes its own field.
  const label = testInfo.project.name.startsWith('mobile') ? 'Straat en huisnummer' : 'Plaats';
  const value = `Proef ${String(Date.now() % 100000)}`;
  await page.getByLabel(label).fill(value);
  await page.getByRole('button', { name: 'Opslaan' }).click();
  await expect(page.getByText('Instellingen opgeslagen.')).toBeVisible();

  await page.getByRole('link', { name: 'Weblog' }).click();
  await expect(page.getByRole('heading', { name: 'Organisatie: Weblog' })).toBeVisible();
  await page.getByRole('link', { name: 'Contact en organisatie' }).click();
  await expect(page.getByLabel(label)).toHaveValue(value);

  await page.getByLabel('Postcode').fill('geen postcode');
  await page.getByRole('button', { name: 'Opslaan' }).click();
  await expect(page.getByText('Controleer de gemarkeerde velden.')).toBeVisible();
  await expect(page.getByLabel('Postcode')).toHaveAttribute('aria-invalid', 'true');
  await expect(page.getByText('Vul een Nederlandse postcode in, bijvoorbeeld 4331 AB.')).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  // The captcha section shows its status below the form (same login: the login limit is five per minute).
  // The rejected postcode is still in the form, so leaving the section asks first.
  await page.getByRole('link', { name: 'Captcha op formulieren' }).click();
  const unsaved = page.getByRole('dialog', { name: 'Wijzigingen niet opgeslagen' });
  await expect(unsaved).toBeVisible();
  await expectNoAxeViolations(page);
  await unsaved.getByRole('button', { name: 'Niet opslaan' }).click();
  await expect(page.getByRole('heading', { name: 'Toegang en beveiliging: Captcha op formulieren' })).toBeVisible();
  await expect(page.getByText('De captcha is niet actief')).toBeVisible();
  await expect(page.getByText('Nog niets gecontroleerd')).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  // Only the question is checked; cancelling keeps search engines out.
  await page.getByRole('link', { name: 'Zoekmachines' }).click();
  await page.getByLabel('Zoekmachines mogen de site opnemen (indexeren)').check();
  await page.getByRole('button', { name: 'Opslaan' }).click();
  const dialog = page.getByRole('dialog', { name: 'Bevestig met je wachtwoord' });
  await expect(dialog).toBeVisible();
  await expectNoAxeViolations(page);
  await dialog.getByRole('button', { name: 'Annuleren' }).click();
  await expect(dialog).toBeHidden();

  // Beheer > Livegang-controle with the same login: a fresh installation still has open steps.
  await page.goto('/app/beheer/livegang');
  await expect(page.getByRole('heading', { name: 'Livegang-controle', level: 1 })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Toegang en beveiliging' })).toBeVisible();
  await expect(page.getByText(/stappen? open voor de livegang/)).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  // Beheer > Servertaken with the same login: the command and the list (nothing changed here).
  await page.goto('/app/beheer/servertaken');
  await expect(page.getByRole('heading', { name: 'Het vaste commando' })).toBeVisible();
  await expect(page.getByText('TASKS_REF=')).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  // Same login: E-mail > Mailserver with the test mail, then Beheer > Wachtrij. Without a mail server the test mail
  // says what to fill in; nothing is sent.
  await page.goto('/app/beheer/instellingen/e-mail/mailserver');
  await expect(page.getByRole('heading', { name: 'E-mail: Mailserver' })).toBeVisible();
  await page.getByRole('button', { name: 'Testmail versturen' }).click();
  await expect(
    page.getByText('Vul eerst de mailserver en het e-mailadres van de afzender in en sla ze op.'),
  ).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  await page.goto('/app/beheer/wachtrij');
  await expect(page.getByRole('heading', { name: 'Wachtrij' })).toBeVisible();
  await expect(page.getByText(/wachtend · \d+ mislukt/)).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  // Bewaartermijnen: the preview and the last rounds under the form (a round by hand is not run here: it would also
  // clean up for the other viewport).
  await page.goto('/app/beheer/instellingen/bewaartermijnen/avg');
  await expect(page.getByRole('heading', { name: 'Bewaartermijnen: AVG en bewaartermijnen' })).toBeVisible();
  await expect(page.getByText('Een ronde ruimt nu op:')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Nu opschonen' })).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  // Systeem: a round of the monitoring by hand, then the log book (both read-only apart from the round).
  await page.goto('/app/beheer/systeem');
  await expect(page.getByRole('heading', { name: 'Systeem', exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Nu controleren' }).click();
  await expect(page.getByText(/^Laatste controle/)).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Controles' })).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  await page.goto('/app/beheer/logboek');
  await expect(page.getByRole('heading', { name: 'Logboek' })).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);

  await page.goto('/app/beheer/instellingen/systeem/bewaking');
  await expect(page.getByRole('heading', { name: 'Systeem: Bewaking' })).toBeVisible();
  await expectNoAxeViolations(page);
  await expectNoHorizontalScroll(page);
});
