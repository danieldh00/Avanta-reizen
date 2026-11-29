// @ts-check
/**
 * Gedeelde schermlogica voor inhoud met een concept en versies in het CRM: pagina's (`cms/page-routes.js`) en
 * blogberichten (`cms/post-routes.js`). Hier staat wat voor beide gelijk is: de 404 binnen het CRM, audit en context
 * van een wijziging, de verborgen velden (CSRF-token en versie van het concept), het afhandelen van een uitkomst
 * (`finish`) en de routes bewerkscherm, publiceren, concept weggooien, versie terugzetten, offline/online en
 * verwijderen. Het eigen bestand levert de teksten, de opslag (`cms/drafts.js`) en het bewerkscherm.
 */
const { routePath } = require('../route-path');
const { html } = require('../site/html');
const { renderCrmPage } = require('../crm/layout');

/** Meldingen bij een uitkomst die voor elke soort inhoud gelijk is: `[statuscode, tekst]`. */
const OUTCOME_MESSAGES = {
  'geen-concept': [409, 'Er is geen concept (meer); misschien is het al gepubliceerd of weggegooid.'],
  'foto-weg': [409, 'Een foto in het concept bestaat niet meer in de fotobibliotheek. Kies een andere foto en publiceer opnieuw.'],
  'blok-weg': [404, 'Dit blok bestaat niet (meer) in het concept.'],
  'versie-weg': [404, 'Deze versie bestaat niet.'],
};

/**
 * Maakt de gedeelde functies en routes van één scherm.
 * @param {{base: string, route: string, entity: string, actionPrefix: string, auth: any, guard: any, store: any,
 *   notices: Record<string, string>, renderEditor: (req: any, item: any, state?: any) => Promise<string>,
 *   texts: {notFound: any, stale: string, neverPublished: string, confirmDelete: string, removeRefusals: Record<string, string>},
 *   publishNotice?: (outcome: any) => number, afterRemove?: () => Promise<void>}} config
 *   `base` is het adres van het scherm (`/app/paginas/`), `route` het pad in de router (`/paginas/`), `entity` de tabel
 *   voor de audit, `actionPrefix` het begin van de auditacties (`pagina` → `pagina.concept`); `store` uit
 *   `cms/pages.js` of `cms/posts.js`; `notices` de meldingen per nummer (`?opgeslagen=<n>`); `texts` de eigen teksten;
 *   `publishNotice` kiest de melding na publiceren (standaard 2); `afterRemove` loopt na een geslaagde verwijdering.
 * @returns {any} `notFound`, `auditFor`, `contextFor`, `hidden`, `loadOr404`, `finish` en `addRoutes(router)`.
 */
function createDraftScreen(config) {
  const { base, route, auth, guard, store, texts, actionPrefix } = config;
  /** Pad van één item in de router. */
  const itemRoute = `${route}:id(\\d{1,9})/`;

  /**
   * 404-pagina binnen het CRM.
   * @param {any} req Express-verzoek.
   * @param {any} res Express-antwoord.
   * @returns {void}
   */
  const notFound = (req, res) => {
    res.status(404).send(renderCrmPage({ title: 'Niet gevonden', user: req.user, csrf: req.session.csrf, path: base, body: texts.notFound }));
  };

  /**
   * Audit voor een actie op het item uit de URL.
   * @param {any} req Express-verzoek.
   * @param {string} action Actie.
   * @returns {Function} `(client) => Promise`.
   */
  const auditFor = (req, action) => (client) => auth.audit(req, { userId: req.user.id, action, entity: config.entity, entityId: req.params.id }, client);

  /**
   * Context voor een wijziging.
   * @param {any} req Express-verzoek.
   * @param {string} [action] Actie in de auditlog (standaard een wijziging van het concept).
   * @returns {{userId: number, audit: Function}} Context.
   */
  const contextFor = (req, action = `${actionPrefix}.concept`) => ({ userId: req.user.id, audit: auditFor(req, action) });

  /**
   * Verborgen velden van elk formulier op het bewerkscherm.
   * @param {any} req Express-verzoek.
   * @param {any} item Pagina of bericht.
   * @returns {any} HTML.
   */
  const hidden = (req, item) => html`<input type="hidden" name="_csrf" value="${req.session.csrf}"><input type="hidden" name="versie" value="${item.draft_version}">`;

  /**
   * Haalt het item uit de URL op, of stuurt een 404.
   * @param {any} req Express-verzoek.
   * @param {any} res Express-antwoord.
   * @returns {Promise<(any|null)>} Item, of null als de 404 al verstuurd is.
   */
  const loadOr404 = async (req, res) => {
    const item = await store.get(req.params.id);
    if (!item) notFound(req, res);
    return item;
  };

  /**
   * Verwerkt de uitkomst van een wijziging: doorsturen bij succes, anders het scherm met de melding.
   * @param {any} req Express-verzoek.
   * @param {any} res Express-antwoord.
   * @param {any} outcome Uitkomst van de opslag.
   * @param {{notice: number, anchor?: string, block?: string, onError?: (item: any) => Promise<string>}} next Melding,
   *   anker en geopend blok bij succes; eigen scherm bij een fout (standaard het bewerkscherm met de melding).
   * @returns {Promise<void>}
   */
  const finish = async (req, res, outcome, next) => {
    if (outcome.status === 'weg') return notFound(req, res);
    if (outcome.status === 'ok') {
      const query = new URLSearchParams({ opgeslagen: String(next.notice), ...(next.block ? { blok: next.block } : {}) });
      return res.redirect(303, `${base}${Number(req.params.id)}/?${query}${next.anchor ? `#${next.anchor}` : ''}`);
    }
    const item = await loadOr404(req, res);
    if (!item) return undefined;
    if (outcome.errors && next.onError) return res.status(422).send(await next.onError(item));
    const known = outcome.status === 'verouderd' ? [409, texts.stale] : OUTCOME_MESSAGES[outcome.status];
    const [status, message] = known || [422, outcome.message || 'Controleer de velden.'];
    return res.status(status).send(await config.renderEditor(req, item, { error: message }));
  };

  /**
   * Weigert een actie met een melding op het bewerkscherm.
   * @param {any} req Express-verzoek.
   * @param {any} res Express-antwoord.
   * @param {string} message Melding.
   * @returns {Promise<void>}
   */
  const refuse = (req, res, message) => finish(req, res, { status: 'fout', message }, { notice: 1 });

  /**
   * Registreert een POST op een item die de opslag aanroept en de uitkomst afhandelt.
   * @param {any} router Express-router.
   * @param {string} path Pad na het item (`publiceren/`).
   * @param {(req: any) => Promise<any>} action Roept de opslag aan.
   * @param {(outcome: any) => {notice: number, anchor?: string}} next Melding en anker bij succes.
   * @returns {void}
   */
  const postAction = (router, path, action, next) => {
    router.post(routePath(`${itemRoute}${path}`), guard, auth.checkCsrf, async (req, res, forward) => {
      try {
        const outcome = await action(req);
        return await finish(req, res, outcome, next(outcome));
      } catch (error) {
        return forward(error);
      }
    });
  };

  /**
   * Voegt de gedeelde routes toe: bewerkscherm, publiceren, concept weggooien, versie terugzetten, offline/online en
   * verwijderen.
   * @param {any} router Express-router.
   * @returns {void}
   */
  const addRoutes = (router) => {
    router.get(routePath(itemRoute), guard, async (req, res, next) => {
      try {
        const item = await loadOr404(req, res);
        if (!item) return undefined;
        return res.send(await config.renderEditor(req, item, { notice: config.notices[req.query.opgeslagen] || '' }));
      } catch (error) {
        return next(error);
      }
    });

    postAction(router, 'publiceren/', (req) => store.publish(req.params.id, req.body.versie, contextFor(req, `${actionPrefix}.gepubliceerd`)),
      (outcome) => ({ notice: config.publishNotice ? config.publishNotice(outcome) : 2 }));
    postAction(router, 'concept-weggooien/', (req) => store.discardDraft(req.params.id, req.body.versie, contextFor(req, `${actionPrefix}.concept-weg`)),
      () => ({ notice: 3 }));
    postAction(router, 'versies/:version(\\d{1,9})/terugzetten/',
      (req) => store.restoreRevision(req.params.id, req.params.version, req.body.versie, contextFor(req, `${actionPrefix}.versie-terug`)),
      () => ({ notice: 4, anchor: 'blokken' }));

    router.post(routePath(`${itemRoute}online/`), guard, auth.checkCsrf, async (req, res, next) => {
      try {
        const online = req.body.stand === 'online';
        if (!online && req.body.stand !== 'offline') return await refuse(req, res, 'Onbekende actie.');
        const outcome = await store.setOnline(req.params.id, online, contextFor(req, `${actionPrefix}.${online ? 'online' : 'offline'}`));
        if (outcome.status === 'nooit-gepubliceerd') return await refuse(req, res, texts.neverPublished);
        return await finish(req, res, outcome, { notice: online ? 10 : 9, anchor: 'adres' });
      } catch (error) {
        return next(error);
      }
    });

    router.post(routePath(`${itemRoute}verwijderen/`), guard, auth.checkCsrf, async (req, res, next) => {
      try {
        if (req.body.zeker !== 'ja') return await refuse(req, res, texts.confirmDelete);
        const outcome = await store.remove(req.params.id, { audit: auditFor(req, `${actionPrefix}.verwijderd`) });
        if (texts.removeRefusals[outcome.status]) return await refuse(req, res, texts.removeRefusals[outcome.status]);
        if (outcome.status === 'weg') return notFound(req, res);
        if (config.afterRemove) await config.afterRemove();
        return res.redirect(303, `${base}?melding=1`);
      } catch (error) {
        return next(error);
      }
    });
  };

  return { notFound, auditFor, contextFor, hidden, loadOr404, finish, addRoutes };
}

module.exports = { createDraftScreen };
