// @ts-check
/**
 * De publieke site op de Laravel-API: één bron voor alles wat een bezoeker ziet. Bundelt de inhoud
 * (`api-content.js`), de menu's, de koppen van de lijstpagina's, de site-instellingen en de doorverwijzingen, elk in
 * dezelfde vorm als de eigen database-varianten (`cms/menus.js`, `cms/list-headers.js`, `site/site-settings.js`,
 * `site/redirects.js`), zodat `server.js` en de routes alleen kiezen welke bron ze gebruiken.
 *
 * Aan met `PUBLIC_API_URL` (bijv. `http://web:8080/api/public`) en het site-token (`AVANTA_SITE_TOKEN` of
 * `AVANTA_SITE_TOKEN_FILE`); zonder `PUBLIC_API_URL` leest de site uit de eigen database.
 */
const fs = require('node:fs');
const { createPublicApiClient, PublicApiError } = require('./public-api-client');
const { createApiContent } = require('./api-content');
const { createApiForms } = require('./api-forms');
const { photoUrl } = require('./api-photos');
const { sizedImageUrl } = require('../../media/formats');
const { DEFAULT_LIST_HEADERS } = require('../../cms/list-headers');
const { normalizePath, redirectTarget } = require('../redirects');

/** Hoe lang menu's, koppen en instellingen uit het geheugen komen (ms); de API bewaart ze zelf een minuut. */
const PARTS_TTL_MS = 30 * 1000;
/** Zo lang (ms) na een mislukte poging vragen we een gedeeld onderdeel niet opnieuw: een API die hangt houdt dan niet elk verzoek op. */
const PARTS_RETRY_MS = 15 * 1000;
/** Hoe lang "geen doorverwijzing" voor een pad wordt onthouden, en hoeveel paden hooguit. */
const MISS_TTL_MS = 30 * 1000;
const MAX_MISSES = 1000;

/** Breedte van de kopfoto van een lijstpagina, gelijk aan de oude opslag. */
const LIST_HEADER_IMAGE_WIDTH = 1600;

/**
 * Leest het site-token uit de omgeving: direct, of uit het bestand (geheim van Docker).
 * @param {NodeJS.ProcessEnv} env Omgeving.
 * @returns {string} Token, of leeg.
 */
function tokenFromEnv(env) {
  if (env.AVANTA_SITE_TOKEN) return env.AVANTA_SITE_TOKEN.trim();
  if (env.AVANTA_SITE_TOKEN_FILE) return fs.readFileSync(env.AVANTA_SITE_TOKEN_FILE, 'utf8').trim();
  return '';
}

/**
 * Het menu van de API (`main`/`footer`) in de vorm van de layout (`hoofd`/`voet`, `children` alleen als er zijn).
 * @param {{main?: any[], footer?: any[]}} menus Menu's uit de API.
 * @returns {{hoofd: any[], voet: any[]}} Menu's.
 */
function menuShape(menus) {
  return {
    hoofd: (menus.main || []).map((item) => ({ label: item.label, href: item.href, ...(item.children && item.children.length ? { children: item.children } : {}) })),
    voet: (menus.footer || []).map((item) => ({ label: item.label, href: item.href })),
  };
}

/**
 * Waarden van de API als `settings.get(sleutel)` met de sleutels van Beheer (camelCase).
 * @param {Record<string, any>} values Instellingen uit `/site`.
 * @returns {{get: (key: string) => any}} Instellingen.
 */
function settingsOf(values) {
  return { get: (key) => values[key.replace(/[A-Z]/g, (letter) => `_${letter.toLowerCase()}`)] ?? '' };
}

/**
 * Maakt de bron uit een client van de API.
 * @param {{client: ReturnType<typeof createPublicApiClient>, now?: () => number}} options Client van de API.
 * @returns {{isActiveAdmin: (email: string) => Promise<boolean>, content: any, menus: {ready: () => Promise<void>, current: () => any}, listHeaders: {load: () => Promise<void>, get: (key: string) => any}, ready: () => Promise<void>, siteSettings: () => Promise<{get: (key: string) => any}>, knownSiteSettings: () => ({get: (key: string) => any}|null), recordNotFound: (visit: {path: string, referrerHost: string}) => void, redirectFor: (path: string) => Promise<({status: number, to: string}|null)>, forms: ReturnType<typeof createApiForms>, captchaSiteKey: () => string}} De bron.
 */
function createPublicSource(options) {
  const { client } = options;
  const now = options.now || Date.now;

  /**
   * Een gedeeld onderdeel dat hooguit `PARTS_TTL_MS` oud is; bij een fout van de API blijft de vorige waarde staan
   * en volgt pas na `PARTS_RETRY_MS` een nieuwe poging. Verzoeken die tegelijk komen delen één aanroep.
   * @template T
   * @param {() => Promise<T>} load Haalt het onderdeel op.
   * @returns {{ready: () => Promise<void>, value: () => (T|null)}} Beheerder van het onderdeel.
   */
  const shared = (load) => {
    /** @type {{at: number, value: T}|null} */
    let stored = null;
    /** @type {{at: number, error: unknown}|null} */
    let failed = null;
    /** @type {Promise<void>|null} */
    let loading = null;
    const attempt = async () => {
      try {
        stored = { at: now(), value: await load() };
        failed = null;
      } catch (error) {
        failed = { at: now(), error };
      } finally {
        loading = null;
      }
    };
    return {
      ready: async () => {
        if (stored && now() - stored.at < PARTS_TTL_MS) return;
        if (!failed || now() - failed.at >= PARTS_RETRY_MS) {
          loading = loading || attempt();
          await loading;
        }
        if (!stored && failed) throw failed.error;
      },
      value: () => (stored ? stored.value : null),
    };
  };

  /** @type {Map<string, number>} Paden zonder doorverwijzing met het tijdstip waarop de uitkomst verloopt. */
  const misses = new Map();

  const menuPart = shared(async () => menuShape(await client.get('/menus') || {}));
  const headerPart = shared(async () => await client.get('/lijstkoppen') || {});
  const sitePart = shared(async () => await client.get('/site') || {});

  const menus = { ready: menuPart.ready, current: () => menuPart.value() };

  const listHeaders = {
    load: headerPart.ready,
    /**
     * De kop van één lijstpagina (synchroon, uit het geheugen); de standaardtekst zolang er geen eigen kop is.
     * @param {string} key Sleutel (reis, reisleider, blog, faq, aanmelden).
     * @returns {{pretitle: string, title: string, introduction: string, image: string}} Kop.
     */
    get(key) {
      const own = (headerPart.value() || {})[key];
      if (!own) return { ...DEFAULT_LIST_HEADERS[/** @type {keyof typeof DEFAULT_LIST_HEADERS} */ (key)] };
      const image = photoUrl(own.image);
      return { pretitle: own.pretitle, title: own.title, introduction: own.introduction, image: image ? sizedImageUrl(image, LIST_HEADER_IMAGE_WIDTH) : '' };
    },
  };

  /**
   * De instellingen van de API als `settings.get(sleutel)` met de sleutels van Beheer (camelCase), zodat
   * `siteSettingsOf` ze kan lezen: `siteUrl` is `site_url` in de API.
   * @returns {Promise<{get: (key: string) => any}>} Instellingen.
   */
  const siteSettings = async () => {
    await sitePart.ready();
    return settingsOf(sitePart.value() || {});
  };

  /**
   * De laatst geladen instellingen, zonder de API te vragen: voor bestanden en andere antwoorden die niet op de API
   * mogen wachten.
   * @returns {({get: (key: string) => any}|null)} Instellingen, of null als ze nog nooit geladen zijn.
   */
  const knownSiteSettings = () => {
    const values = sitePart.value();
    return values ? settingsOf(values) : null;
  };

  /**
   * Laadt alles wat elke pagina nodig heeft (instellingen, koppen, menu's) tegelijk.
   * @returns {Promise<void>}
   */
  const ready = async () => {
    await Promise.all([sitePart.ready(), headerPart.ready(), menuPart.ready()]);
  };

  /**
   * Telt een niet-gevonden adres in de lijst van het nieuwe CRM, zonder het antwoord op te houden.
   * @param {{path: string, referrerHost: string}} visit Pad en host van de verwijzende site (`notFoundEntryOf`).
   * @returns {void}
   */
  const recordNotFound = (visit) => {
    client.post('/niet-gevonden', { pad: visit.path, ...(visit.referrerHost ? { herkomst: `https://${visit.referrerHost}/` } : {}) }).catch(() => {});
  };

  /**
   * Waar een oud adres heen leidt volgens de API. Probeert het pad ook zonder slash aan het eind. Telt een gebruik
   * (alleen met het site-token), zonder het antwoord op te houden.
   * @param {string} path Pad van het verzoek.
   * @returns {Promise<({status: number, to: string}|null)>} Doel, of null als er geen doorverwijzing is.
   */
  const redirectFor = async (path) => {
    const normalized = normalizePath(path);
    if (!normalized) return null;
    // Een pad zonder doorverwijzing korte tijd onthouden: dat scheelt alleen bij herhaalde verzoeken voor hetzelfde pad;
    // willekeurige paden raken de API nog steeds (de limiet per bezoeker staat op de webserver).
    const missUntil = misses.get(normalized);
    if (missUntil !== undefined && missUntil > now()) return null;
    const candidates = normalized.length > 1 && normalized.endsWith('/') ? [normalized, normalized.slice(0, -1)] : [normalized];
    for (const candidate of candidates) {
      const found = await client.get('/doorverwijzing', { pad: candidate });
      // Het doel is al in de API gecontroleerd; hier nog eens, zodat een verkeerd adres nooit een open doorverwijzing wordt.
      const target = found ? redirectTarget(String(found.to_url || '')) : null;
      if (target && target.url) {
        client.post('/doorverwijzing/treffer', { pad: candidate }).catch(() => {});
        return { status: found.status === 302 ? 302 : 301, to: target.url };
      }
    }
    if (misses.size >= MAX_MISSES) misses.delete(misses.keys().next().value);
    misses.set(normalized, now() + MISS_TTL_MS);
    return null;
  };

  /**
   * De sitesleutel van de captcha, zoals de API hem geeft bij de site-instellingen (leeg als de captcha niet in gebruik
   * is). Synchroon uit het laatst geladen antwoord: `siteSettings` laadt het bij elk verzoek vooraf.
   * @returns {string} Sitesleutel, of leeg.
   */
  const captchaSiteKey = () => {
    const key = (sitePart.value() || {}).captcha_site_key;
    return typeof key === 'string' ? key : '';
  };

  /**
   * Of iemand in het nieuwe CRM een actieve beheerder is (`crm/new-stack-access.js`). Het adres gaat in de inhoud van
   * het verzoek, nooit in de URL.
   * @param {string} email E-mailadres.
   * @returns {Promise<boolean>} Waar als het nieuwe CRM dat bevestigt.
   */
  const isActiveAdmin = async (email) => {
    const answer = await client.post('/beheerder-actief', { email });
    if (!answer || typeof answer.active !== 'boolean') throw new PublicApiError('De controle van de beheerder gaf geen bruikbaar antwoord.');
    return answer.active;
  };

  return { isActiveAdmin, content: createApiContent(client), menus, listHeaders, ready, siteSettings, knownSiteSettings, recordNotFound, redirectFor, forms: createApiForms(client), captchaSiteKey };
}

/**
 * Maakt de bron uit de omgeving, of null zonder `PUBLIC_API_URL` (dan leest de site uit de eigen database).
 * @param {{publicApi?: {baseUrl: string, token?: string, fetch?: Function}}} [options] Eigen instellingen (tests).
 * @param {NodeJS.ProcessEnv} [env] Omgeving.
 * @returns {ReturnType<typeof createPublicSource>|null} De bron.
 */
function publicSourceFromEnv(options = {}, env = process.env) {
  const baseUrl = options.publicApi ? options.publicApi.baseUrl : env.PUBLIC_API_URL;
  if (!baseUrl) return null;
  const token = options.publicApi && options.publicApi.token !== undefined ? options.publicApi.token : tokenFromEnv(env);
  return createPublicSource({ client: createPublicApiClient({ baseUrl, token, fetch: options.publicApi && options.publicApi.fetch }) });
}

module.exports = { createPublicSource, publicSourceFromEnv, menuShape, tokenFromEnv };
