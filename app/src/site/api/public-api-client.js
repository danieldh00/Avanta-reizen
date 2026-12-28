// @ts-check
/**
 * Client voor de publieke lees-API van de Laravel-backend (`/api/public`, 2.A8/2.A9). De publieke site is
 * server-gerenderd in deze Node-app, maar haalt al haar inhoud hier vandaan.
 *
 * - Elk verzoek draagt het gedeelde site-token (`X-Avanta-Site-Token`) en het adres van de bezoeker
 *   (`X-Avanta-Visitor-Ip`, uit de context van het verzoek), zodat de limiet van de API per bezoeker telt.
 * - Antwoorden blijven kort in het geheugen (standaard 30 seconden, de API zelf bewaart 60 seconden); daarna krijgt een
 *   bezoeker het bewaarde antwoord nog tot 2 minuten meteen terwijl een nieuw op de achtergrond komt. Gelijke
 *   verzoeken die tegelijk lopen delen één aanroep. "Niet gevonden" en vrije invoer (zoekterm) worden niet bewaard,
 *   zodat het geheugen niet groeit met wat een bezoeker intikt.
 * - Een 404 is `null`. Elke andere fout (geen verbinding, tijdsoverschrijding, 5xx, 429) is een `PublicApiError`
 *   zonder gegevens van de API-kant; de foutpagina van de site toont alleen een foutcode.
 */
const { currentContext } = require('../../system/request-context');

/** Hoe lang een antwoord uit het geheugen komt (ms). */
const DEFAULT_TTL_MS = 30 * 1000;

/** Hoe lang een verzoek maximaal duurt (ms). */
const DEFAULT_TIMEOUT_MS = 5 * 1000;

/** Hoe lang het versturen van een formulier maximaal duurt (ms): de API controleert de captcha en zet de mail klaar, en een afgebroken verzoek zou een aanmelding toch laten slagen terwijl de bezoeker een fout ziet. */
const SUBMIT_TIMEOUT_MS = 20 * 1000;

/** Tot zo lang (ms) na het ophalen krijgt een bezoeker het bewaarde antwoord meteen, ook als het al verlopen is; op de achtergrond komt een nieuw. */
const REFRESH_WINDOW_MS = 2 * 60 * 1000;

/** Valt de API weg, dan tonen we een bewaard antwoord tot zo lang (ms) na het ophalen. */
const STALE_MS = 10 * 60 * 1000;

/** Meer antwoorden bewaren we niet; bij overschrijding gaat de oudste eruit. */
const MAX_CACHED = 500;

/** Fout van de publieke API: geen verbinding, een tijdsoverschrijding of een onverwachte status. */
class PublicApiError extends Error {
  /**
   * @param {string} message Melding (zonder gegevens van de API).
   * @param {number} [status] HTTP-status, of 0 zonder antwoord.
   */
  constructor(message, status = 0) {
    super(message);
    this.name = 'PublicApiError';
    this.status = status;
  }
}

/**
 * Bouwt een querystring uit de gevulde waarden (lege waarden vallen weg), op vaste volgorde voor de cachesleutel.
 * @param {Record<string, any>} [query] Parameters.
 * @returns {string} Querystring met `?`, of leeg.
 */
function queryString(query = {}) {
  const parts = Object.keys(query).sort()
    .filter((key) => query[key] !== undefined && query[key] !== null && query[key] !== '' && query[key] !== false)
    .map((key) => `${encodeURIComponent(key)}=${encodeURIComponent(query[key] === true ? '1' : String(query[key]))}`);
  return parts.length ? `?${parts.join('&')}` : '';
}

/**
 * Maakt de client.
 * @param {{baseUrl: string, token?: string, fetch?: Function, ttlMs?: number, timeoutMs?: number, submitTimeoutMs?: number, now?: () => number}} options
 *   `baseUrl` is het adres van `/api/public` (bijv. `http://web:8080/api/public`), `token` het site-token.
 * @returns {{get: (path: string, query?: Record<string, any>, flags?: {cache?: boolean}) => Promise<any>, post: (path: string, body: any) => Promise<any>, submit: (path: string, body: any) => Promise<{status: number, json: any}>, clear: () => void}} Client.
 */
function createPublicApiClient(options) {
  const baseUrl = options.baseUrl.replace(/\/+$/, '');
  const doFetch = options.fetch || fetch;
  const ttlMs = options.ttlMs ?? DEFAULT_TTL_MS;
  const timeoutMs = options.timeoutMs ?? DEFAULT_TIMEOUT_MS;
  const submitTimeoutMs = options.submitTimeoutMs ?? SUBMIT_TIMEOUT_MS;
  const now = options.now || Date.now;
  /** @type {Map<string, {at: number, value: any}>} */
  const cache = new Map();
  /** @type {Map<string, Promise<any>>} */
  const loading = new Map();

  /**
   * De kopteksten van een verzoek: het token en het adres van de bezoeker.
   * @returns {Record<string, string>} Koppen.
   */
  const headers = () => {
    /** @type {Record<string, string>} */
    const result = { Accept: 'application/json' };
    if (options.token) {
      result['X-Avanta-Site-Token'] = options.token;
      const visitor = String(currentContext().visitorIp || '').replace(/^::ffff:/, '');
      if (visitor) result['X-Avanta-Visitor-Ip'] = visitor;
    }
    return result;
  };

  /**
   * Eén aanroep naar de API.
   * @param {string} method GET of POST.
   * @param {string} url Volledig adres.
   * @param {any} [body] JSON-inhoud (POST).
   * @param {boolean} [keepAnswers] Geef ook een antwoord met een foutstatus (4xx, 5xx) terug in plaats van een fout te
   *   gooien: voor formulieren, waar de melding van de API naar de bezoeker moet.
   * @returns {Promise<{status: number, json: any}>} Status en inhoud.
   */
  const request = async (method, url, body, keepAnswers = false) => {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), keepAnswers ? submitTimeoutMs : timeoutMs);
    try {
      const response = await doFetch(url, {
        method,
        headers: { ...headers(), ...(body === undefined ? {} : { 'Content-Type': 'application/json' }) },
        body: body === undefined ? undefined : JSON.stringify(body),
        signal: controller.signal,
        redirect: 'error',
      });
      if (keepAnswers) return { status: response.status, json: await response.json().catch(() => null) };
      if (response.status === 404) return { status: 404, json: null };
      if (response.status === 204) return { status: 204, json: null };
      if (!response.ok) throw new PublicApiError(`De publieke API gaf status ${response.status}.`, response.status);
      return { status: response.status, json: await response.json() };
    } catch (caught) {
      if (caught instanceof PublicApiError) throw caught;
      throw new PublicApiError('De publieke API is niet bereikbaar.');
    } finally {
      clearTimeout(timer);
    }
  };

  /**
   * Haalt een antwoord op: uit het geheugen, of van de API.
   * @param {string} path Pad onder `/api/public` (begint met /).
   * @param {Record<string, any>} [query] Parameters.
   * @param {{cache?: boolean}} [flags] `cache: false` voor vrije invoer (niet bewaren, niet delen).
   * @returns {Promise<any>} De inhoud, of null bij 404.
   */
  const get = async (path, query = {}, flags = {}) => {
    const url = `${baseUrl}${path}${queryString(query)}`;
    if (flags.cache === false) return (await request('GET', url)).json;
    const hit = cache.get(url);
    if (hit) {
      const age = now() - hit.at;
      if (age < ttlMs) return hit.value;
      // Iets verlopen: meteen het bewaarde antwoord, en op de achtergrond een nieuw. Zo wacht een bezoeker zelden op de API.
      if (age < REFRESH_WINDOW_MS) {
        refresh(url, hit).catch(() => {});
        return hit.value;
      }
    }
    return refresh(url, hit);
  };

  /**
   * Haalt een antwoord van de API (gedeeld met gelijke aanroepen die al lopen) en bewaart het. Valt de API weg, dan blijft
   * een recent bewaard antwoord bruikbaar.
   * @param {string} url Volledig adres.
   * @param {{at: number, value: any}|undefined} hit Wat er al bewaard is.
   * @returns {Promise<any>} De inhoud, of null bij 404.
   */
  const refresh = (url, hit) => {
    if (!loading.has(url)) {
      const pending = request('GET', url).then(({ json }) => {
        // Een "niet gevonden" bewaren we niet: het adres is vrije invoer van de bezoeker.
        if (json !== null) {
          if (cache.size >= MAX_CACHED) cache.delete(/** @type {string} */ (cache.keys().next().value));
          cache.set(url, { at: now(), value: json });
        } else {
          cache.delete(url);
        }
        return json;
      }).catch((error) => {
        // De API valt weg: een recent bewaard antwoord is beter dan een foutpagina.
        if (hit && now() - hit.at < STALE_MS) return hit.value;
        throw error;
      }).finally(() => loading.delete(url));
      loading.set(url, pending);
    }
    return /** @type {Promise<any>} */ (loading.get(url));
  };

  /**
   * Stuurt een JSON-bericht (treffertelling van een doorverwijzing, controle van een beheerder).
   * @param {string} path Pad onder `/api/public`.
   * @param {any} body Inhoud.
   * @returns {Promise<any>} De inhoud van het antwoord, of null (404 of zonder inhoud).
   */
  const post = async (path, body) => (await request('POST', `${baseUrl}${path}`, body)).json;

  /**
   * Stuurt een formulier naar de API en geeft het antwoord terug, ook bij een afwijzing (422, 409, 429, 503): de
   * melding van de API is voor de bezoeker. Alleen een API die niet bereikbaar is geeft een `PublicApiError`.
   * @param {string} path Pad onder `/api/public` (begint met /).
   * @param {any} body Velden van het formulier.
   * @returns {Promise<{status: number, json: any}>} Status en inhoud (of null zonder inhoud).
   */
  const submit = (path, body) => request('POST', `${baseUrl}${path}`, body, true);

  return { get, post, submit, clear: () => cache.clear() };
}

module.exports = { createPublicApiClient, PublicApiError, queryString };
