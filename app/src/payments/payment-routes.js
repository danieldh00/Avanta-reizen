// @ts-check
/**
 * Betalingen van één aanmelding in het CRM (`/app/betalingen/<aanmelding>/`, recht `betalingen`): de verwachte
 * bedragen, de ontvangen betalingen, het saldo en de vervaldatums (berekend in `payments/payments.js`). Kantoor registreert
 * een betaling (bank, iDEAL, contant of een correctie), voegt een korting, annuleringskosten of een ander bedrag toe en
 * haalt een bedrag weg (gemarkeerd, blijft zichtbaar). Betalingen worden nooit gewijzigd of verwijderd. Na een betaling
 * of een gewijzigd bedrag schuift de aanmelding automatisch door naar aanbetaald of betaald (alleen vanaf bevestigd, met een regel in de historie).
 * Elke wijziging komt in het auditlog, zonder bedragen of namen. De reisleider heeft geen recht `betalingen`.
 */
const express = require('express');
const { routePath } = require('../route-path');
const { html, raw } = require('../site/html');
const { formatDate } = require('../site/format');
const { schemaFromFields, parseForm, firstMessage } = require('../shared/form-schema');
const { roleHasGlobalRight } = require('../crm/rights');
const { renderCrmPage, renderAlert, formatDateTime } = require('../crm/layout');
const { STATUSES } = require('../booking/crm-routes');
const payments = require('./payments');
const { createRateLimiter } = require('../security/rate-limit');
const { reminderKind, KIND_LABELS } = require('./payment-reminders');
const { ONLINE_STATES } = require('./online-payments');
const { allowedKey } = require('../shared/text');

/** Hoogstens zoveel herinneringen met de hand per medewerker per tien minuten. */
const REMINDER_LIMIT = 30;

/** Meldingen bij een herinnering die niet is verstuurd. */
const REMINDER_ERRORS = {
  'geen-mailserver': [503, 'Er is geen mailserver ingesteld (Beheer > E-mail > Mailserver); de herinnering is niet verstuurd.'],
  'geen-adres': [422, 'Van deze aanmelding is geen e-mailadres (meer) bekend.'],
  geannuleerd: [422, 'Deze aanmelding is geannuleerd; een herinnering is niet nodig.'],
  'niets-open': [422, 'Er staat niets open; een herinnering is niet nodig.'],
  'te-snel': [409, 'Er is net al een herinnering voor deze termijn verstuurd. Probeer het over tien minuten opnieuw als dat nodig is.'],
};

/** Acties voor het auditlog (zie `ACTION_LABELS` in `crm/users.js`). */
const PAYMENT_ACTION_LABELS = {
  'betaling.geregistreerd': 'Betaling geregistreerd bij een aanmelding',
  'betaling.bedrag': 'Bedrag toegevoegd aan een aanmelding',
  'betaling.bedrag-weg': 'Bedrag weggehaald bij een aanmelding',
  'betaling.herinnering': 'Betaalherinnering verstuurd aan de reiziger',
};

/** Kolommen van de aanmelding die deze pagina nodig heeft (geen bijzondere gegevens). */
const BOOKING_COLUMNS = `id, reference, trip_title, trip_code, departure_date, status, created_at, first_names, call_name, last_name,
  payment_choice, deposit_cents, person_id`;

/**
 * Kenmerk van de stand van de regels, om een dubbel of verouderd formulier te herkennen (dubbelklik, twee tabbladen).
 * @param {{charges: any[], payments: any[]}} lines Regels.
 * @returns {string} Kenmerk.
 */
function linesVersion(lines) {
  const maxId = (rows) => rows.reduce((max, row) => Math.max(max, row.id), 0);
  return `${maxId(lines.payments)}.${maxId(lines.charges)}.${lines.charges.length}`;
}

/** Hoogste lengte van de invoer van een bedrag (ook wat bij een fout terug in het formulier komt). */
const AMOUNT_MAX_LENGTH = 20;

/**
 * Of een bedrag is ingevuld als een geldig bedrag dat niet nul is.
 * @param {string} value Schone invoer.
 * @returns {boolean} Waar als het klopt.
 */
const isAmount = (value) => {
  const cents = payments.parseAmount(value);
  return cents !== null && cents !== 0;
};

/**
 * Velden van het formulier van een betaling (Zod via `shared/form-schema.js`), in de volgorde waarin de meldingen
 * tellen: het scherm toont de eerste.
 * @param {string} today Vandaag (jjjj-mm-dd); een ontvangstdatum ligt niet in de toekomst.
 */
const paymentFields = (today) => /** @type {const} */ ([
  { name: 'wijze', required: true, options: Object.keys(payments.PAYMENT_METHODS).map((value) => ({ value })), messages: { required: 'Kies hoe er is betaald.', invalid: 'Kies hoe er is betaald.' } },
  { name: 'bedrag', required: true, max: AMOUNT_MAX_LENGTH, check: isAmount, messages: { required: 'Vul een bedrag in, bijvoorbeeld 250,00.', max: 'Vul een bedrag in, bijvoorbeeld 250,00.', invalid: 'Vul een bedrag in, bijvoorbeeld 250,00.' } },
  { name: 'toelichting', max: payments.NOTE_MAX },
  {
    name: 'datum', type: 'date', required: true, check: (/** @type {string} */ value) => value >= '2000-01-01' && value <= today,
    messages: { required: 'Vul de datum van ontvangst in (niet in de toekomst).', invalid: 'Vul de datum van ontvangst in (niet in de toekomst).' },
  },
]);

/**
 * Het schema van een betaling: de regels per veld, plus een negatief bedrag alleen als correctie en een correctie
 * altijd met toelichting.
 * @param {ReturnType<typeof paymentFields>} fields Velden.
 */
const paymentSchema = (fields) => schemaFromFields(fields).superRefine((values, issues) => {
  const cents = payments.parseAmount(values.bedrag) || 0;
  if (cents < 0 && values.wijze !== 'correctie') issues.addIssue({ code: 'custom', path: ['bedrag'], message: 'Een negatief bedrag (terugbetaling of vergissing) kan alleen als correctie.' });
  if (values.wijze === 'correctie' && !values.toelichting) issues.addIssue({ code: 'custom', path: ['toelichting'], message: 'Vul bij een correctie een toelichting in.' });
});

/**
 * Controleert het formulier van een betaling met het Zod-schema.
 * @param {Record<string, unknown>} body Formulier.
 * @param {string} today Vandaag (jjjj-mm-dd).
 * @returns {{values: {method: string, amountCents: (number|null), receivedOn: string, note: string, amountText: string}, error: string}}
 *   Waarden en de eerste foutmelding (leeg als alles klopt).
 */
function validatePayment(body, today) {
  const fields = paymentFields(today);
  const { values: form, errors } = parseForm(paymentSchema(fields), fields, body);
  const values = {
    method: errors.wijze ? '' : form.wijze,
    amountCents: payments.parseAmount(form.bedrag),
    receivedOn: form.datum,
    note: form.toelichting,
    amountText: form.bedrag.slice(0, AMOUNT_MAX_LENGTH),
  };
  return { values, error: firstMessage(errors, fields) };
}

/** Velden van het formulier van een bedrag dat kantoor toevoegt, in de volgorde waarin de meldingen tellen. */
const CHARGE_FIELDS = /** @type {const} */ ([
  { name: 'soort', required: true, options: payments.MANUAL_CHARGE_KINDS.map((value) => ({ value })), messages: { required: 'Kies het soort bedrag.', invalid: 'Kies het soort bedrag.' } },
  { name: 'bedrag', required: true, max: AMOUNT_MAX_LENGTH, check: isAmount, messages: { required: 'Vul een bedrag in, bijvoorbeeld 50,00.', max: 'Vul een bedrag in, bijvoorbeeld 50,00.', invalid: 'Vul een bedrag in, bijvoorbeeld 50,00.' } },
  { name: 'omschrijving', max: payments.DESCRIPTION_MAX },
]);

/** Het schema van een bedrag: zonder minteken (behalve *overig*), en *overig* altijd met omschrijving. */
const CHARGE_SCHEMA = schemaFromFields(CHARGE_FIELDS).superRefine((values, issues) => {
  const cents = payments.parseAmount(values.bedrag) || 0;
  if (values.soort !== 'overig' && cents < 0) issues.addIssue({ code: 'custom', path: ['bedrag'], message: 'Vul het bedrag zonder minteken in; een korting gaat er vanzelf af.' });
  if (values.soort === 'overig' && !values.omschrijving) issues.addIssue({ code: 'custom', path: ['omschrijving'], message: 'Vul een omschrijving in.' });
});

/**
 * Controleert het formulier van een bedrag dat kantoor toevoegt, met het Zod-schema `CHARGE_SCHEMA`.
 * @param {Record<string, unknown>} body Formulier.
 * @returns {{values: {kind: string, description: string, amountText: string, amountCents: (number|null)}, error: string}}
 *   Waarden (korting als negatief bedrag) en de eerste foutmelding.
 */
function validateCharge(body) {
  const { values: form, errors } = parseForm(CHARGE_SCHEMA, CHARGE_FIELDS, body);
  const error = firstMessage(errors, CHARGE_FIELDS);
  const amount = payments.parseAmount(form.bedrag);
  const kind = errors.soort ? '' : form.soort;
  const amountCents = error || amount === null ? null : (kind === 'korting' ? -amount : amount);
  return { values: { kind, description: form.omschrijving, amountText: form.bedrag.slice(0, AMOUNT_MAX_LENGTH), amountCents }, error };
}

/**
 * Het blok *Stand*: betaalstatus, totaal, betaald, openstaand, aanbetaling en restant, met een waarschuwing als de
 * status van de aanmelding niet bij de betalingen past.
 * @param {any} booking Aanmelding.
 * @param {any} summary Uitkomst van `payments.summarize`.
 * @returns {any} HTML.
 */
function renderPaymentStatus(booking, summary) {
  const due = [
    ['Betaalstatus', html`<span class="crm-status crm-status--${summary.state}">${payments.PAYMENT_STATES[summary.state]}</span>${summary.overdue ? html` <span class="crm-badge">${summary.overdue} te laat</span>` : ''}`],
    ['Totaal', payments.formatAmount(summary.totalCents)],
    ['Betaald', payments.formatAmount(summary.paidCents)],
    ['Openstaand', payments.formatAmount(summary.balanceCents)],
    ['Aanbetaling', html`${payments.formatAmount(summary.depositRequiredCents)} uiterlijk ${formatDate(summary.depositDueOn)}${summary.depositOpenCents ? ` (nog ${payments.formatAmount(summary.depositOpenCents)})` : ' (voldaan)'}`],
    ['Restant uiterlijk', summary.balanceDueOn ? formatDate(summary.balanceDueOn) : 'geen vertrekdatum'],
  ];
  return html`<h2>Stand</h2>
            <dl class="crm-facts">${due.map(([label, value]) => html`<dt>${label}</dt><dd>${value}</dd>`)}</dl>
            ${payments.statusMismatch(booking.status, summary.state) ? html`<p class="form-alert" role="status">${payments.statusMismatch(booking.status, summary.state)} Pas de status zo nodig aan bij de aanmelding.</p>` : ''}
            ${booking.status === 'nieuw' && summary.paidCents > 0 ? html`<p class="field__help">Deze aanmelding is nog niet bevestigd; na het bevestigen schuift de status mee met de betalingen.</p>` : ''}`;
}

/**
 * Het blok *Aanmelding*: deelnemer, reis, vertrek, status en gekozen betaling.
 * @param {any} booking Aanmelding.
 * @returns {any} HTML.
 */
function renderBookingFacts(booking) {
  const facts = [
    ['Deelnemer', `${booking.last_name}, ${booking.call_name || booking.first_names}`],
    ['Reis', `${booking.trip_title}${booking.trip_code ? ` (${booking.trip_code})` : ''}`],
    ['Vertrek', formatDate(booking.departure_date) || '–'],
    ['Status aanmelding', STATUSES[booking.status] || booking.status],
    ['Gekozen betaling', booking.payment_choice === 'totaal' ? 'Totaalbedrag' : 'Aanbetaling'],
  ];
  return html`<h2>Aanmelding</h2>
            <dl class="crm-facts">${facts.map(([label, value]) => html`<dt>${label}</dt><dd>${value}</dd>`)}</dl>`;
}

/**
 * De tabel *Bedragen* met een knop Weghalen per regel, en de weggehaalde bedragen eronder.
 * @param {any} booking Aanmelding.
 * @param {{charges: any[], removedCharges: any[]}} lines Regels uit `payments.loadLines`.
 * @param {any} summary Uitkomst van `payments.summarize`.
 * @param {any} hidden Verborgen velden (CSRF-token en stand) voor elk formulier.
 * @returns {any} HTML.
 */
function renderCharges(booking, lines, summary, hidden) {
  return html`<h2>Bedragen</h2>
        <div class="crm-table-wrap" tabindex="0" role="region" aria-label="Bedragen"><table class="crm-table">
          <thead><tr><th scope="col">Soort</th><th scope="col">Omschrijving</th><th scope="col">Bedrag</th><th scope="col">Toegevoegd</th><th scope="col"><span class="visually-hidden">Actie</span></th></tr></thead>
          <tbody>${lines.charges.map((line) => html`<tr>
            <td>${payments.CHARGE_KINDS[line.kind] || line.kind}</td>
            <td>${line.description || '–'}</td>
            <td>${payments.formatAmount(line.amount_cents)}</td>
            <td>${formatDateTime(line.created_at)}${line.user_name ? ` · ${line.user_name}` : ' · bij aanmelden'}</td>
            <td><form method="post" action="/app/betalingen/${booking.id}/bedragen/${line.id}/weg/">${hidden}<button class="btn btn--small btn--outline" type="submit">Weghalen</button></form></td>
          </tr>`)}</tbody>
          <tfoot><tr><th scope="row" colspan="2">Totaal</th><td>${payments.formatAmount(summary.totalCents)}</td><td colspan="2"></td></tr></tfoot>
        </table></div>
        ${lines.removedCharges.length ? html`<details class="crm-removed"><summary>Weggehaalde bedragen (${lines.removedCharges.length})</summary>
          <ul>${lines.removedCharges.map((line) => html`<li>${payments.CHARGE_KINDS[line.kind] || line.kind}${line.description ? ` (${line.description})` : ''}: ${payments.formatAmount(line.amount_cents)}, weggehaald ${formatDateTime(line.removed_at)}${line.removed_by_name ? ` door ${line.removed_by_name}` : ''}</li>`)}</ul>
        </details>` : ''}`;
}

/**
 * De tabel *Ontvangen betalingen*.
 * @param {{payments: any[]}} lines Regels uit `payments.loadLines`.
 * @returns {any} HTML.
 */
function renderReceivedPayments(lines) {
  return html`<h2>Ontvangen betalingen</h2>
        ${lines.payments.length ? html`<div class="crm-table-wrap" tabindex="0" role="region" aria-label="Ontvangen betalingen"><table class="crm-table">
          <thead><tr><th scope="col">Ontvangen op</th><th scope="col">Bedrag</th><th scope="col">Wijze</th><th scope="col">Toelichting</th><th scope="col">Geregistreerd</th></tr></thead>
          <tbody>${lines.payments.map((line) => html`<tr>
            <td>${formatDate(line.received_on)}</td>
            <td>${payments.formatAmount(line.amount_cents)}</td>
            <td>${payments.PAYMENT_METHODS[line.method] || line.method}</td>
            <td>${line.note || '–'}</td>
            <td>${formatDateTime(line.created_at)}${line.user_name ? ` · ${line.user_name}` : ''}</td>
          </tr>`)}</tbody>
        </table></div>` : html`<p>Nog geen betalingen ontvangen.</p>`}`;
}

/**
 * Het blok *Herinneringen*: de knop om er een te sturen (als er iets openstaat) en de verstuurde herinneringen.
 * @param {any} booking Aanmelding.
 * @param {any} summary Uitkomst van `payments.summarize`.
 * @param {any[]} sentReminders Verstuurde herinneringen.
 * @param {any} hidden Verborgen velden voor het formulier.
 * @returns {any} HTML.
 */
function renderReminders(booking, summary, sentReminders, hidden) {
  return html`<h2>Herinneringen</h2>
          ${reminderKind(summary) && booking.status !== 'geannuleerd' ? html`<form method="post" action="/app/betalingen/${booking.id}/herinnering/">${hidden}
            <p>Stuur de reiziger een mail met het openstaande bedrag voor de ${KIND_LABELS[reminderKind(summary)]}, de vervaldatum en de betaalinstructie.</p>
            <p><button class="btn btn--small btn--outline" type="submit">Herinnering sturen</button></p>
          </form>` : ''}
          ${sentReminders.length ? html`<ul class="crm-reminders">${sentReminders.map((line) => html`<li>${formatDateTime(line.created_at)}: ${KIND_LABELS[line.kind] || line.kind},
            ${line.trigger === 'automatisch' ? 'automatisch' : `door ${line.user_name || 'onbekend'}`}, ${line.sent ? 'verstuurd' : html`<strong>niet verstuurd</strong> (${line.error})`}</li>`)}</ul>`
    : html`<p>Nog geen herinneringen verstuurd.</p>`}`;
}

/**
 * Het blok *Online betalen*: de persoonlijke betaallink en de gestarte online betalingen.
 * @param {string} payLink Betaallink, of leeg.
 * @param {any[]} onlineLines Online betalingen.
 * @returns {any} HTML.
 */
function renderOnlinePayments(payLink, onlineLines) {
  return html`<h2>Online betalen</h2>
          ${payLink ? html`<p>Persoonlijke betaallink (staat ook in de herinnering): <a href="${payLink}" rel="noreferrer">${payLink}</a></p>` : ''}
          ${onlineLines.length ? html`<ul class="crm-reminders">${onlineLines.map((line) => html`<li>${formatDateTime(line.created_at)}: ${KIND_LABELS[line.kind] || line.kind}
            ${payments.formatAmount(line.amount_cents)}, ${ONLINE_STATES[line.status] || line.status}${line.paid_at ? ` op ${formatDateTime(line.paid_at)}` : ''}</li>`)}</ul>` : html`<p>Nog geen online betalingen gestart.</p>`}`;
}

/**
 * De formulieren *Betaling registreren* en *Bedrag toevoegen*.
 * @param {any} booking Aanmelding.
 * @param {{payment: any, charge: any, day: string, hidden: any}} form Ingevulde waarden, de datum van
 *   vandaag (hoogste ontvangstdatum) en de verborgen velden.
 * @returns {any} HTML.
 */
function renderPaymentForms(booking, { payment, charge, day, hidden }) {
  return html`<div class="crm-columns">
          <section>
            <h2>Betaling registreren</h2>
            <form class="form crm-narrow" method="post" action="/app/betalingen/${booking.id}/betaling/">${hidden}
              <div class="field"><span class="field__label"><label for="veld-bedrag">Bedrag (€)</label></span>
                <input id="veld-bedrag" name="bedrag" inputmode="decimal" maxlength="20" required value="${payment.amountText}"></div>
              <div class="field"><span class="field__label"><label for="veld-wijze">Wijze</label></span>
                <select id="veld-wijze" name="wijze">${Object.entries(payments.PAYMENT_METHODS).map(([key, label]) => html`<option value="${key}"${key === payment.method ? raw(' selected') : ''}>${label}</option>`)}</select></div>
              <div class="field"><span class="field__label"><label for="veld-datum">Ontvangen op</label></span>
                <input id="veld-datum" name="datum" type="date" max="${day}" required value="${payment.receivedOn}"></div>
              <div class="field"><span class="field__label"><label for="veld-toelichting">Toelichting (verplicht bij een correctie)</label></span>
                <input id="veld-toelichting" name="toelichting" maxlength="${payments.NOTE_MAX}" value="${payment.note}"></div>
              <p class="field__help">Een betaling is niet te wijzigen of te verwijderen. Een vergissing of terugbetaling registreer je als correctie, met een minteken.</p>
              <div><button class="btn" type="submit">Betaling registreren</button></div>
            </form>
          </section>
          <section>
            <h2>Bedrag toevoegen</h2>
            <form class="form crm-narrow" method="post" action="/app/betalingen/${booking.id}/bedragen/">${hidden}
              <div class="field"><span class="field__label"><label for="veld-soort">Soort</label></span>
                <select id="veld-soort" name="soort">${payments.MANUAL_CHARGE_KINDS.map((kind) => html`<option value="${kind}"${kind === charge.kind ? raw(' selected') : ''}>${payments.CHARGE_KINDS[kind]}</option>`)}</select></div>
              <div class="field"><span class="field__label"><label for="veld-bedrag-regel">Bedrag (€)</label></span>
                <input id="veld-bedrag-regel" name="bedrag" inputmode="decimal" maxlength="20" required value="${charge.amountText}"></div>
              <div class="field"><span class="field__label"><label for="veld-omschrijving">Omschrijving (verplicht bij overig)</label></span>
                <input id="veld-omschrijving" name="omschrijving" maxlength="${payments.DESCRIPTION_MAX}" value="${charge.description}"></div>
              <p class="field__help">Een korting gaat van het totaal af. Bij overig mag het bedrag ook negatief zijn.</p>
              <div><button class="btn btn--outline" type="submit">Bedrag toevoegen</button></div>
            </form>
          </section>
        </div>`;
}

/**
 * Maakt de routes voor de betalingen van een aanmelding.
 * @param {{db: AvantaDb, auth: any, settings: any, reminders?: any, onlinePayments?: any, now?: () => number}} options
 *   Database, sessie- en rechtenlaag, instellingen (termijnen), de betaalherinneringen, online betalen en de klok (tests).
 * @returns {express.Router} Router.
 */
function createPaymentRoutes(options) {
  const { db, auth, settings, reminders, onlinePayments } = options;
  // Herinneringen met de hand: hoogstens zoveel per medewerker per tien minuten (geen massamail vanuit één sessie).
  const reminderLimiter = createRateLimiter({ limit: REMINDER_LIMIT, windowMs: 10 * 60 * 1000, now: options.now });
  const now = options.now || Date.now;
  const router = express.Router();
  const guard = auth.requireGlobalRight('betalingen');
  const today = () => payments.localDay(now());

  /**
   * Zoekt een aanmelding op id.
   * @param {AvantaDbClient} client Database of transactie-client.
   * @param {(string|number)} id Id uit de URL (alleen cijfers).
   * @param {{lock?: boolean}} [mode] De rij vergrendelen (alle wijzigingen van één aanmelding gaan na elkaar).
   * @returns {Promise<(any|null)>} Aanmelding, of null.
   */
  const findBooking = async (client, id, mode = {}) => {
    const [booking] = await client.query(`SELECT ${BOOKING_COLUMNS} FROM bookings WHERE id = $1${mode.lock ? ' FOR UPDATE' : ''}`, [Number(id)]);
    return booking || null;
  };

  /**
   * 404-pagina binnen het CRM.
   * @param {any} req Express-verzoek.
   * @param {any} res Express-antwoord.
   * @returns {void}
   */
  const notFound = (req, res) => res.status(404).send(renderCrmPage({
    title: 'Niet gevonden', user: req.user, csrf: req.session.csrf, path: '/app/betalingen/', body: html`<p>Deze aanmelding bestaat niet.</p>`,
  }));

  /**
   * De betaalpagina van een aanmelding.
   * @param {any} req Express-verzoek.
   * @param {any} booking Aanmelding.
   * @param {{error?: string, notice?: string, payment?: any, charge?: any}} [state] Melding, fout en ingevulde formulieren.
   * @returns {Promise<string>} HTML-pagina.
   */
  const renderPage = async (req, booking, state = {}) => {
    const [lines, sentReminders, onlineLines] = await Promise.all([
      payments.loadLines(db, booking.id),
      reminders ? reminders.list(booking.id) : [],
      onlinePayments ? onlinePayments.list(booking.id) : [],
    ]);
    const payLink = onlinePayments ? onlinePayments.linkFor(booking.id) : '';
    const day = today();
    const summary = payments.summarize({ booking, ...lines, terms: payments.termsFrom(settings), today: day });
    const hidden = html`<input type="hidden" name="_csrf" value="${req.session.csrf}"><input type="hidden" name="stand" value="${linesVersion(lines)}">`;
    const payment = state.payment || { method: 'bank', receivedOn: day, amountText: '', note: '' };
    const charge = state.charge || { kind: 'korting', amountText: '', description: '' };
    const canSeeBooking = roleHasGlobalRight(req.user.role, 'aanmeldingen');
    return renderCrmPage({
      title: `Betalingen ${booking.reference}`,
      user: req.user,
      csrf: req.session.csrf,
      path: '/app/betalingen/',
      body: html`<p>${canSeeBooking ? html`<a href="/app/aanmeldingen/${booking.id}/">Naar de aanmelding</a>` : ''}</p>
        ${state.notice ? html`<p class="notice" role="status">${state.notice}</p>` : ''}
        ${renderAlert(state.error)}
        <div class="crm-columns">
          <section>${renderPaymentStatus(booking, summary)}</section>
          <section>${renderBookingFacts(booking)}</section>
        </div>
        ${renderCharges(booking, lines, summary, hidden)}
        ${renderReceivedPayments(lines)}
        ${reminders ? renderReminders(booking, summary, sentReminders, hidden) : ''}
        ${payLink || onlineLines.length ? renderOnlinePayments(payLink, onlineLines) : ''}
        ${renderPaymentForms(booking, { payment, charge, day, hidden })}`,
    });
  };

  /**
   * Schuift de aanmelding mee met de betaalstand na een wijziging (alleen vooruit, vanaf bevestigd), met een regel in
   * de historie en het auditlog. Leest de regels opnieuw binnen de transactie.
   * @param {any} req Express-verzoek.
   * @param {AvantaDbClient} client Transactie-client (aanmelding vergrendeld).
   * @param {any} booking Aanmelding zoals vergrendeld gelezen.
   * @param {string} note Toelichting in de historie.
   * @returns {Promise<(string|null)>} De nieuwe status, of null als hij blijft.
   */
  const advanceStatus = async (req, client, booking, note) => {
    const summary = payments.summarize({ booking, ...(await payments.loadLines(client, booking.id)), terms: payments.termsFrom(settings), today: today() });
    const to = payments.nextBookingStatus(booking.status, summary.state);
    if (!to) return null;
    await client.query('UPDATE bookings SET status = $2, status_changed_at = now() WHERE id = $1', [booking.id, to]);
    await client.query('INSERT INTO booking_events (booking_id, from_status, to_status, user_id, note) VALUES ($1, $2, $3, $4, $5)', [booking.id, booking.status, to, req.user.id, note]);
    await auth.audit(req, { userId: req.user.id, action: 'aanmelding.status', entity: 'bookings', entityId: booking.id }, client);
    return to;
  };

  /**
   * Voert een wijziging uit onder slot van de aanmelding, met de controle op een verouderd formulier.
   * @param {any} req Express-verzoek.
   * @param {(client: any, booking: any, lines: any) => Promise<(any|undefined)>} change De wijziging;
   *   geeft eventueel `{status}` terug voor een uitkomst anders dan ok.
   * @returns {Promise<{status: string, booking?: any, newStatus?: string}>} Uitkomst (met de velden die `change`
   *   teruggeeft, zoals `newStatus`).
   */
  const withBooking = (req, change) => db.transaction(async (client) => {
    const booking = await findBooking(client, req.params.id, { lock: true });
    if (!booking) return { status: 'weg' };
    const lines = await payments.loadLines(client, booking.id);
    if (String(req.body.stand || '') !== linesVersion(lines)) return { status: 'verouderd', booking };
    const outcome = await change(client, booking, lines);
    return { status: 'ok', booking, ...outcome };
  });

  /**
   * Antwoord bij een uitkomst die geen succes is.
   * @param {any} req Express-verzoek.
   * @param {any} res Express-antwoord.
   * @param {{status: string, booking?: any}} outcome Uitkomst.
   * @param {any} [state] Ingevulde formulieren.
   * @returns {Promise<(any|null)>} Het verstuurde antwoord, of null bij succes.
   */
  const failure = async (req, res, outcome, state = {}) => {
    if (outcome.status === 'weg') return notFound(req, res);
    if (outcome.status === 'regel-weg') {
      return res.status(404).send(await renderPage(req, outcome.booking, { error: 'Dit bedrag hoort niet bij deze aanmelding of is al weggehaald.' }));
    }
    if (outcome.status === 'verouderd') {
      return res.status(409).send(await renderPage(req, outcome.booking, { ...state, error: 'De betalingen van deze aanmelding zijn intussen gewijzigd (of het formulier is twee keer verstuurd). Controleer de stand en probeer het zo nodig opnieuw.' }));
    }
    return null;
  };

  router.get(routePath('/betalingen/:id(\\d{1,9})/'), guard, async (req, res, next) => {
    try {
      const booking = await findBooking(db, req.params.id);
      if (!booking) return notFound(req, res);
      const notices = { betaling: 'De betaling is geregistreerd.', bedrag: 'Het bedrag is toegevoegd.', weg: 'Het bedrag is weggehaald.', herinnering: 'De herinnering is verstuurd.' };
      let notice = notices[req.query.opgeslagen] || '';
      const status = allowedKey(STATUSES, req.query.status, '');
      if (notice && status) notice += ` De aanmelding staat nu op ${STATUSES[status].toLowerCase()}.`;
      return res.send(await renderPage(req, booking, { notice }));
    } catch (error) {
      return next(error);
    }
  });

  router.post(routePath('/betalingen/:id(\\d{1,9})/betaling/'), guard, auth.checkCsrf, async (req, res, next) => {
    try {
      const { values, error } = validatePayment(req.body, today());
      if (error) {
        const booking = await findBooking(db, req.params.id);
        if (!booking) return notFound(req, res);
        return res.status(422).send(await renderPage(req, booking, { error, payment: values }));
      }
      const outcome = await withBooking(req, async (client, booking) => {
        await client.query(
          'INSERT INTO payments (booking_id, amount_cents, method, received_on, note, created_by) VALUES ($1, $2, $3, $4, $5, $6) RETURNING id',
          [booking.id, values.amountCents, values.method, values.receivedOn, values.note, req.user.id],
        );
        await auth.audit(req, { userId: req.user.id, action: 'betaling.geregistreerd', entity: 'bookings', entityId: booking.id }, client);
        return { newStatus: await advanceStatus(req, client, booking, `Automatisch na een betaling van ${payments.formatAmount(values.amountCents)}.`) };
      });
      const sent = await failure(req, res, outcome, { payment: values });
      if (sent) return sent;
      return res.redirect(303, `/app/betalingen/${outcome.booking.id}/?opgeslagen=betaling${outcome.newStatus ? `&status=${outcome.newStatus}` : ''}`);
    } catch (error) {
      return next(error);
    }
  });

  router.post(routePath('/betalingen/:id(\\d{1,9})/bedragen/'), guard, auth.checkCsrf, async (req, res, next) => {
    try {
      const { values, error } = validateCharge(req.body);
      if (error) {
        const booking = await findBooking(db, req.params.id);
        if (!booking) return notFound(req, res);
        return res.status(422).send(await renderPage(req, booking, { error, charge: values }));
      }
      const outcome = await withBooking(req, async (client, booking) => {
        await client.query(
          'INSERT INTO booking_charges (booking_id, kind, description, amount_cents, created_by) VALUES ($1, $2, $3, $4, $5)',
          [booking.id, values.kind, values.description, values.amountCents, req.user.id],
        );
        await auth.audit(req, { userId: req.user.id, action: 'betaling.bedrag', entity: 'bookings', entityId: booking.id }, client);
        return { newStatus: await advanceStatus(req, client, booking, 'Automatisch na een gewijzigd bedrag.') };
      });
      const sent = await failure(req, res, outcome, { charge: values });
      if (sent) return sent;
      return res.redirect(303, `/app/betalingen/${outcome.booking.id}/?opgeslagen=bedrag${outcome.newStatus ? `&status=${outcome.newStatus}` : ''}`);
    } catch (error) {
      return next(error);
    }
  });

  router.post(routePath('/betalingen/:id(\\d{1,9})/bedragen/:chargeId(\\d{1,9})/weg/'), guard, auth.checkCsrf, async (req, res, next) => {
    try {
      const outcome = await withBooking(req, async (client, booking) => {
        // Alleen een regel van deze aanmelding; een id van een andere aanmelding geeft 404.
        // Weghalen = markeren: de regel blijft zichtbaar onder "Weggehaalde bedragen" en telt niet meer mee.
        const removed = await client.query(
          'UPDATE booking_charges SET removed_at = now(), removed_by = $3 WHERE id = $1 AND booking_id = $2 AND removed_at IS NULL RETURNING id',
          [Number(req.params.chargeId), booking.id, req.user.id],
        );
        if (!removed.length) return { status: 'regel-weg' };
        await auth.audit(req, { userId: req.user.id, action: 'betaling.bedrag-weg', entity: 'bookings', entityId: booking.id }, client);
        return { newStatus: await advanceStatus(req, client, booking, 'Automatisch na een weggehaald bedrag.') };
      });
      const sent = await failure(req, res, outcome);
      if (sent) return sent;
      return res.redirect(303, `/app/betalingen/${outcome.booking.id}/?opgeslagen=weg${outcome.newStatus ? `&status=${outcome.newStatus}` : ''}`);
    } catch (error) {
      return next(error);
    }
  });

  router.post(routePath('/betalingen/:id(\\d{1,9})/herinnering/'), guard, auth.checkCsrf, async (req, res, next) => {
    try {
      const booking = await findBooking(db, req.params.id);
      if (!booking || !reminders) return notFound(req, res);
      if (!reminderLimiter.hit(`gebruiker:${req.user.id}`)) {
        return res.status(429).send(await renderPage(req, booking, { error: `Je hebt het maximum van ${REMINDER_LIMIT} herinneringen per tien minuten bereikt. Probeer het straks opnieuw.` }));
      }
      const outcome = await reminders.send({ bookingId: booking.id, trigger: 'handmatig', userId: req.user.id });
      if (outcome.status === 'weg') return notFound(req, res);
      // Ook een mislukte poging staat in het auditlog: er is geprobeerd persoonsgegevens te versturen.
      if (outcome.status === 'ok' || outcome.status === 'mislukt') {
        await auth.audit(req, { userId: req.user.id, action: 'betaling.herinnering', entity: 'bookings', entityId: booking.id });
      }
      if (outcome.status === 'mislukt') return res.status(502).send(await renderPage(req, booking, { error: `De herinnering is niet verstuurd. ${outcome.error}` }));
      if (REMINDER_ERRORS[outcome.status]) {
        const [code, message] = REMINDER_ERRORS[outcome.status];
        return res.status(code).send(await renderPage(req, booking, { error: message }));
      }
      return res.redirect(303, `/app/betalingen/${booking.id}/?opgeslagen=herinnering`);
    } catch (error) {
      return next(error);
    }
  });

  return router;
}

module.exports = { createPaymentRoutes, validatePayment, validateCharge, PAYMENT_ACTION_LABELS, REMINDER_LIMIT };
