// @ts-check
/**
 * Gedeelde bescherming voor openbare formulieren (aanmelden, contact): controle op herkomst, een limiet per bezoeker,
 * een honeypot-veld en een ondertekend tijdstempel dat te snel of te laat insturen tegenhoudt.
 */
const crypto = require('node:crypto');
const { html } = require('../site/html');
const { clientKey, createRateLimiter } = require('./rate-limit');

/** Minimale invultijd: sneller is vrijwel zeker een bot. */
const MIN_FILL_MS = 3000;

/** Maximale leeftijd van een formuliertoken. */
const MAX_FILL_MS = 3 * 60 * 60 * 1000;

/** Melding als het token ongeldig, verlopen of te snel is: de bezoeker kan het formulier gewoon opnieuw versturen. */
const TOKEN_MESSAGE = 'Het formulier is verlopen of te snel verstuurd. Controleer je gegevens en verstuur het opnieuw.';

/**
 * Of een verzoek van een andere site komt, volgens `Sec-Fetch-Site` of `Origin`. Ontbreken beide (oude browser,
 * script), dan telt het niet als andere site; formulieren hebben daarnaast hun eigen token.
 *
 * `Origin: null` stuurt een browser onder meer bij een formulier op een pagina met `Referrer-Policy: no-referrer`.
 * Dat telt alleen als eigen site wanneer de browser zelf `Sec-Fetch-Site: same-origin` meldt; die kop kan een
 * andere site niet vervalsen. Zonder die kop blijft `Origin: null` een verzoek van een andere site.
 * @param {any} req Express-verzoek.
 * @returns {boolean} Waar als het verzoek van een andere site komt.
 */
function isCrossSite(req) {
  const site = req.get('sec-fetch-site');
  const origin = req.get('origin');
  if (site && !['same-origin', 'none'].includes(site)) return true;
  if (!origin) return false;
  if (origin === 'null') return site !== 'same-origin';
  return origin !== `${req.protocol}://${req.get('host')}`;
}

/**
 * Maakt de bescherming voor één formulier.
 * @param {{purpose: string, formKey: Buffer, limit: number, attemptLimit?: number, windowMs: number, limitMessage: string, now?: () => number}} options
 *   Doel (scheidt de tokens per formulier), sleutel voor het token, limiet per venster, tekst bij 429 en (voor tests) de klok.
 *   Met `attemptLimit` telt `limit` alleen geldige inzendingen (de route vraagt `allowSubmission` na de veldcontrole) en is
 *   `attemptLimit` de hogere grens voor alle pogingen, ook afgekeurde; zonder telt `limit` elke poging.
 * @returns {{signToken: Function, checkToken: Function, hiddenFields: Function, isBot: Function, tokenProblem: Function, allowSubmission: (visitor: {ip?: string}) => boolean, limitMessage: string, retryAfterSeconds: string, protect: import('express').RequestHandler}} De bescherming.
 */
function createFormGuard(options) {
  const now = options.now || Date.now;
  const attempts = createRateLimiter({ limit: options.attemptLimit ?? options.limit, windowMs: options.windowMs, now });
  const submissions = createRateLimiter({ limit: options.limit, windowMs: options.windowMs, now });
  const retryAfterSeconds = String(Math.ceil(options.windowMs / 1000));

  /**
   * Maakt een ondertekend token met het tijdstip waarop het formulier is getoond.
   * @param {number} issuedAt Tijdstip in ms.
   * @returns {string} Token.
   */
  const signToken = (issuedAt) => `${issuedAt}.${crypto.createHmac('sha256', options.formKey).update(`${options.purpose}:${issuedAt}`).digest('base64url')}`;

  /**
   * Controleert het formuliertoken: echt, niet te snel ingevuld en niet te oud.
   * @param {string} token Token uit het formulier.
   * @returns {boolean} Waar als het token geldig is.
   */
  const checkToken = (token) => {
    const [issued] = String(token || '').split('.');
    const issuedAt = Number(issued);
    if (!Number.isSafeInteger(issuedAt)) return false;
    const expected = Buffer.from(signToken(issuedAt));
    const given = Buffer.from(String(token));
    if (expected.length !== given.length || !crypto.timingSafeEqual(expected, given)) return false;
    const age = now() - issuedAt;
    return age >= MIN_FILL_MS && age <= MAX_FILL_MS;
  };

  /**
   * De verborgen velden voor in het formulier: het token en de honeypot.
   * @returns {any} HTML.
   */
  const hiddenFields = () => html`<input type="hidden" name="token" value="${signToken(now())}">
        <div class="honeypot" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>`;

  /**
   * Of de honeypot is ingevuld. Alleen dan wordt een inzending stil genegeerd (met de gewone bedanktmelding);
   * een mens ziet dat verborgen veld niet.
   * @param {any} body Ingezonden velden.
   * @returns {boolean} Waar als de inzending van een bot komt.
   */
  const isBot = (body) => Boolean(body.website);

  /**
   * Controleert het token van een inzending en geeft bij een probleem een melding voor de bezoeker. Een ongeldig,
   * verlopen of te snel token kan ook een mens overkomen (formulier lang open laten staan, automatisch invullen):
   * dan toont de route het formulier opnieuw (422) met de ingevulde waarden en een nieuw token.
   * @param {any} body Ingezonden velden.
   * @returns {string} Lege tekst als het token geldig is, anders de melding.
   */
  const tokenProblem = (body) => (checkToken(body.token) ? '' : TOKEN_MESSAGE);

  /**
   * Telt een geldige inzending. Zit de bezoeker aan de limiet, dan toont de route het formulier opnieuw (429) met de
   * ingevulde waarden en `limitMessage`: iemand die een heel gezin aanmeldt raakt zo niets kwijt.
   * @param {{ip?: string}} visitor Express-verzoek, of alleen het adres van de bezoeker.
   * @returns {boolean} Waar als de inzending door mag.
   */
  const allowSubmission = (visitor) => submissions.hit(clientKey(visitor));

  /**
   * Express-middleware: weigert verzoeken van een andere site (403) en bezoekers boven de limiet van pogingen (429).
   * @param {any} req Express-verzoek.
   * @param {any} res Express-antwoord.
   * @param {Function} next Volgende stap.
   * @returns {void}
   */
  const protect = (req, res, next) => {
    if (isCrossSite(req)) return res.status(403).type('text').send('Verzoek geweigerd.');
    if (!attempts.hit(clientKey(req))) {
      return res.status(429).set('Retry-After', retryAfterSeconds).type('text').send(options.limitMessage);
    }
    return next();
  };

  return { signToken, checkToken, hiddenFields, isBot, tokenProblem, allowSubmission, limitMessage: options.limitMessage, retryAfterSeconds, protect };
}

module.exports = { createFormGuard, isCrossSite, MIN_FILL_MS, MAX_FILL_MS };
