// @ts-check
/**
 * De site-instellingen per verzoek (`res.locals.site`), met de menu's, de noindex-kop, HSTS-preload en de CSP voor de
 * statistieken en de captcha.
 *
 * Komt de inhoud uit de API (`PUBLIC_API_URL`), dan wacht alleen wat haar nodig heeft op de API: pagina's van de site.
 * Statische bestanden, foto's en het CRM blijven werken als de API weg is; robots.txt en security.txt vallen terug op de
 * instellingen van Beheer.
 */
const { siteSettingsOf } = require('./site-settings');
const { cspWith, clarityAllowedOn, analyticsAllowedOn } = require('./analytics');
const { cspWith: captchaCspWith, isFormPath } = require('../security/captcha');
const { describeError } = require('../system/app-log');

/** Adressen die altijd een antwoord geven, ook zonder API. */
const ALWAYS_ANSWERED = ['/robots.txt', '/.well-known/security.txt'];

/**
 * Wat voor adres het is. Express routeert hoofdletterongevoelig, dus ook `/APP/…` is het CRM.
 * @param {string} path Pad van het verzoek.
 * @param {string[]} fileFolders Mappen met bestanden (`css`, `js`, `media`, …).
 * @returns {'crm'|'file'|'fixed'|'page'} CRM, bestand, vast antwoord of pagina van de site.
 */
function kindOfPath(path, fileFolders) {
  const lowerPath = path.toLowerCase();
  const [, firstSegment = '', rest] = lowerPath.split('/');
  if (firstSegment === 'app') return 'crm';
  if (rest !== undefined && fileFolders.includes(firstSegment)) return 'file';
  return ALWAYS_ANSWERED.includes(lowerPath) ? 'fixed' : 'page';
}

/**
 * De instellingen van Beheer als vangnet zolang de API niets geeft: nooit indexeerbaar en zonder statistieken.
 * @param {any} settings Instellingen van Beheer.
 * @returns {any} Site-instellingen.
 */
function fallbackSite(settings) {
  return { ...siteSettingsOf(settings), indexable: false, analytics: { measurementId: '', clarityId: '' } };
}

/**
 * Maakt de middleware.
 * @param {{settings: any, listHeaders: any, menus: any, captcha: any, appLog: any, publicSite: any, fileFolders: string[],
 *   baseCsp: string, hstsValue: (req: any, settings: any) => string}} options Instellingen, koppen en menu's uit de eigen
 *   database, de captcha, het logboek, de API-bron (null: de site leest uit de eigen database), de mappen met bestanden,
 *   de standaard-CSP en de HSTS-kop.
 * @returns {import('express').RequestHandler} Express-middleware.
 */
function createSiteContext(options) {
  const { settings, listHeaders, menus, captcha, appLog, publicSite, fileFolders, baseCsp } = options;

  /**
   * Menu's uit de eigen database; lukt dat niet, dan toont de site het vaste menu.
   * @returns {Promise<any>} Menu's.
   */
  const ownMenus = async () => {
    try {
      await menus.ready();
    } catch (error) {
      appLog.error('menu', `Menu's laden mislukt (${describeError(error).message}); de site toont het vaste menu.`);
    }
    return menus.current();
  };

  /**
   * De site-instellingen en menu's uit de bron die bij het adres hoort.
   * @param {'crm'|'file'|'fixed'|'page'} kind Soort adres.
   * @returns {Promise<any>} Site-instellingen met `menus`.
   */
  const siteFor = async (kind) => {
    if (!publicSite || kind === 'crm') {
      await listHeaders.load();
      return { ...siteSettingsOf(settings), menus: await ownMenus() };
    }
    if (kind === 'page') await publicSite.ready();
    // Het laden mag hier mislukken: het antwoord hangt er niet van af.
    if (kind === 'fixed') await publicSite.siteSettings().catch(() => {});
    const known = publicSite.knownSiteSettings();
    return { ...(known ? siteSettingsOf(known) : fallbackSite(settings)), menus: publicSite.menus.current() };
  };

  /**
   * Zet de statistieken op de publieke site aan, waar dat mag en met een actieve ID. Het CRM houdt de standaardpolicy.
   * @param {any} req Express-verzoek.
   * @param {any} res Express-antwoord.
   * @returns {void}
   */
  const allowStatistics = (req, res) => {
    const { analytics } = res.locals.site;
    if (!clarityAllowedOn(req.path)) analytics.clarityId = '';
    if (!analyticsAllowedOn(req.path)) analytics.measurementId = '';
    if (analytics.measurementId || analytics.clarityId) res.set('Content-Security-Policy', cspWith(baseCsp, analytics.measurementId, analytics.clarityId));
  };

  return async (req, res, next) => {
    try {
      await settings.ready();
      const kind = kindOfPath(req.path, fileFolders);
      const inCrm = kind === 'crm';
      res.locals.site = await siteFor(kind);
      // HSTS-preload pas hier, met de geladen waarden uit Beheer (zie `hstsValue`).
      if (req.secure) res.set('Strict-Transport-Security', options.hstsValue(req, settings));
      if (res.locals.site.indexable && !inCrm) res.removeHeader('X-Robots-Tag');
      allowStatistics(req, res);
      // Captcha: alleen op de formulierpagina's laadt de layout het script en krijgt de CSP de Google-adressen.
      // Met de API-bron komt de sitesleutel uit de API (Beheer van de nieuwe stack), anders uit de eigen instellingen.
      const siteKey = () => (publicSite ? publicSite.captchaSiteKey() : captcha.siteKey());
      res.locals.site.captchaSiteKey = !inCrm && isFormPath(req.path) ? siteKey() : '';
      if (res.locals.site.captchaSiteKey) res.set('Content-Security-Policy', captchaCspWith(res.get('Content-Security-Policy')));
      return next();
    } catch (error) {
      // Geen antwoord van de API: de foutpagina tekent met de instellingen van Beheer (nooit zonder `site`).
      res.locals.site = fallbackSite(settings);
      return next(error);
    }
  };
}

module.exports = { createSiteContext, kindOfPath };
