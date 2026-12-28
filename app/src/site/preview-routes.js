// @ts-check
/**
 * Het voorbeeld van een concept op de publieke site (`/voorbeeld/<token>/`): de pagina of het blogbericht zoals het
 * eruitziet na publiceren, met een balk erboven. Het nieuwe CRM maakt het adres (een half uur geldig) en de API geeft
 * het concept alleen bij een geldig token; deze site heeft geen CRM-sessie. Nooit bewaren, nooit indexeren, nooit meten
 * (`analytics.js`), en een verlopen adres telt niet mee in de 404-lijst.
 */
const { html } = require('./html');
const { renderPage, renderPageHeader } = require('./layout');
const { renderPageArticle } = require('../cms/page-render');

/** Het adres: een token van 43 letters en cijfers, zoals de API het maakt. */
const PREVIEW_PATH = /^\/voorbeeld\/([A-Za-z0-9]{43})\/$/;

/** Alleen adressen van het CRM zelf mogen achter "Terug naar bewerken" staan. */
const EDIT_PATH = /^\/app\/(paginas|blog)\/[0-9a-f-]{36}$/;

/**
 * De kop boven de inhoud van het voorbeeld, gelijk aan die van de gepubliceerde pagina of het bericht.
 * @param {{kind: ('page'|'post'), item: any}} preview Het voorbeeld.
 * @returns {any} HTML, of leeg op de homepage.
 */
function previewHeader({ kind, item }) {
  if (kind === 'page') return item.path === '/' ? '' : renderPageHeader({ title: item.title, pretitle: item.pretitle, imageUrl: item.image_url });
  const date = item.published_at ? new Date(item.published_at) : new Date();
  return renderPageHeader({ title: item.title, date, imageUrl: item.image_url, backLink: '/blog/', single: true });
}

/**
 * De inhoud van het voorbeeld in dezelfde omhulling als op de site.
 * @param {{kind: ('page'|'post'), item: any}} preview Het voorbeeld.
 * @param {any} body Weergave van de blokken.
 * @returns {any} HTML.
 */
function previewBody({ kind, item }, body) {
  if (kind === 'post') return html`<article class="content-main">${body}</article>`;
  return item.path === '/' ? body : html`<div class="content-main">${body}</div>`;
}

/**
 * De balk boven het voorbeeld.
 * @param {{kind: ('page'|'post'), concept: boolean, editPath: string}} preview Het voorbeeld.
 * @returns {any} HTML.
 */
function previewBar({ kind, concept, editPath }) {
  const saved = kind === 'page' ? 'de opgeslagen pagina' : 'het opgeslagen bericht';
  const back = EDIT_PATH.test(editPath) ? html` <a href="${editPath}">Terug naar bewerken</a>` : '';
  return html`<div class="cms-preview-bar" role="status">Voorbeeld van ${concept ? 'het concept' : saved}, niet zichtbaar voor bezoekers.${back}</div>`;
}

/**
 * Zet de route van het voorbeeld op de router van de site. Alleen met de inhoud uit de API: zonder die bron heeft het
 * oude CRM zijn eigen voorbeeld achter de inlog.
 * @param {import('express').Router} router Router van de site.
 * @param {{content: any, asyncRoute: Function, allowVideos: (res: any) => void}} options Inhoud van de site en hulpfuncties van de router.
 * @returns {void}
 */
function addPreviewRoute(router, { content, asyncRoute, allowVideos }) {
  if (!content.preview) return;
  router.get(PREVIEW_PATH, asyncRoute(async (/** @type {any} */ req, /** @type {any} */ res) => {
    res.set({ 'X-Robots-Tag': 'noindex, nofollow', 'Cache-Control': 'no-store', 'Referrer-Policy': 'no-referrer' });
    const preview = await content.preview(req.params[0]);
    if (!preview) {
      const title = 'Dit voorbeeld is verlopen';
      return res.status(404).type('html').send(renderPage({
        title, path: '/voorbeeld/', site: res.locals.site, header: renderPageHeader({ title }),
        body: html`<div class="container section"><p>Een voorbeeld werkt een half uur. Klik in het CRM opnieuw op Voorbeeld.</p></div>`,
      }));
    }
    const isHomepage = preview.kind === 'page' && preview.item.path === '/';
    const article = await renderPageArticle(preview.item, content, isHomepage ? { featuredSlug: (await content.blogHighlights()).featuredSlug } : undefined);
    if (article.hasVideo) allowVideos(res);
    return res.type('html').send(renderPage({
      title: `Voorbeeld: ${preview.item.title}`,
      path: preview.kind === 'post' ? '/blog/' : preview.item.path,
      indexable: false,
      site: res.locals.site,
      bodyClass: isHomepage ? 'home' : '',
      header: html`${previewBar(preview)}${previewHeader(preview)}`,
      body: previewBody(preview, article.body),
    }));
  }));
}

module.exports = { addPreviewRoute };
