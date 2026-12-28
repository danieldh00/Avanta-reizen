// @ts-check
/**
 * Beperkt het CRM van deze app zodra de nieuwe stack draait (`PUBLIC_API_URL`, `site/api/`). De schermen en de
 * gebruikers staan dan in het nieuwe CRM; deze app houdt een eigen kopie van de gebruikerslijst, dus wie daar is
 * geblokkeerd zou hier nog binnenkomen. Daarom:
 * - alleen inloggen en Beheer (updates, back-ups) blijven bereikbaar, met hoofdletters in het adres net zo goed;
 * - alleen een beheerder komt erin, en alleen als het nieuwe CRM hem nu ook als actieve beheerder kent.
 *
 * Is er een storing (geen antwoord of een 5xx), dan geldt het laatste antwoord; is er geen, dan mag de beheerder erin
 * (met een regel in het logboek), want juist dan zijn updates en back-ups nodig. Weigert de API de vraag (4xx, zoals een
 * verkeerd site-token), dan blijft Beheer dicht: anders zou de controle ongemerkt nooit werken.
 */
const { html } = require('../site/html');
const { renderCrmPage } = require('./layout');

/** Wat van dit CRM bereikbaar blijft (het pad zelf en alles eronder), in kleine letters en zonder `/app`. */
const OPEN_PATHS = ['/inloggen', '/uitloggen', '/tweestaps', '/wachtwoord', '/installatie', '/beheer'];

/** Zo lang (ms) geldt een antwoord van het nieuwe CRM: een blokkade werkt hier dus binnen een minuut. */
const ANSWER_TTL_MS = 60 * 1000;

/**
 * Of een pad onder `/app` bereikbaar blijft. Vergelijkt zonder hoofdletters, zoals Express zijn routes zoekt.
 * @param {string} path Pad zonder `/app`.
 * @returns {boolean} Waar als het pad open blijft.
 */
function isOpenPath(path) {
  const lowerPath = path.toLowerCase();
  return OPEN_PATHS.some((open) => lowerPath === open || lowerPath.startsWith(`${open}/`));
}

/**
 * Maakt de controle of een e-mailadres in het nieuwe CRM een actieve beheerder is.
 * @param {{isActiveAdmin: (email: string) => Promise<boolean>, appLog?: any, now?: () => number}} options De vraag aan de
 *   API (`site/api/public-source.js`), het logboek en (voor tests) de klok.
 * @returns {(email: string) => Promise<boolean>} Of de gebruiker erin mag.
 */
function createAdminCheck(options) {
  const now = options.now || Date.now;
  /** @type {Map<string, {at: number, allowed: boolean}>} */
  const answers = new Map();
  return async (email) => {
    const key = email.toLowerCase();
    const known = answers.get(key);
    if (known && now() - known.at < ANSWER_TTL_MS) return known.allowed;
    let allowed;
    try {
      allowed = await options.isActiveAdmin(key);
    } catch (error) {
      const status = /** @type {any} */ (error).status || 0;
      // Te veel verzoeken: dat kan een bezoeker zelf uitlokken, dus geen toegang en ook niets bewaren.
      if (status === 429) return false;
      const refused = status >= 400 && status < 500;
      allowed = refused ? false : (known ? known.allowed : true);
      if (refused && options.appLog) {
        options.appLog.error('toegang', `Het nieuwe CRM weigert de controle van de beheerder (status ${status}); Beheer blijft dicht. Controleer het site-token van beide apps.`);
      } else if (options.appLog) options.appLog.warn('toegang', `Controle van de beheerder bij het nieuwe CRM mislukt (status ${status}); ${known ? 'het laatste antwoord geldt' : 'toegang gegeven zonder controle'}.`);
    }
    answers.set(key, { at: now(), allowed });
    return allowed;
  };
}

/**
 * Middleware: een pad dat naar het nieuwe CRM is verhuisd geeft hier 404. Vóór het lezen van formulieren en de sessie.
 * @param {any} req Express-verzoek.
 * @param {any} res Express-antwoord.
 * @param {Function} next Volgende stap.
 * @returns {void}
 */
function movedPathsClosed(req, res, next) {
  if (isOpenPath(req.path)) return next();
  return res.status(404).send(renderCrmPage({
    title: 'Niet gevonden',
    body: html`<p>Dit scherm staat in het nieuwe CRM. Ga naar het <a href="/app/">overzicht</a>.</p>`,
  }));
}

/**
 * Middleware-fabriek (na `auth.loadSession`): een sessie van wie hier niet meer hoort te zijn wordt beëindigd (403).
 * @param {any} auth Sessies (`crm/auth.js`).
 * @param {(email: string) => Promise<boolean>} isAllowed De controle bij het nieuwe CRM (`createAdminCheck`).
 * @returns {import('express').RequestHandler} Express-middleware.
 */
function activeAdminsOnly(auth, isAllowed) {
  return async (/** @type {any} */ req, res, next) => {
    try {
      const account = req.user || req.pending;
      if (!account || (account.role === 'beheerder' && await isAllowed(account.email))) return next();
      await auth.audit(req, { userId: account.id, action: 'inloggen.geweigerd', entity: 'users', entityId: account.id });
      await auth.endSession(req, res);
      return res.status(403).send(renderCrmPage({
        title: 'Geen toegang',
        body: html`<p>Dit deel is alleen voor actieve beheerders. Je bent hier uitgelogd. Ga naar het <a href="/app/">CRM</a>.</p>`,
      }));
    } catch (error) {
      return next(error);
    }
  };
}

module.exports = { createAdminCheck, activeAdminsOnly, movedPathsClosed, isOpenPath, ANSWER_TTL_MS };
