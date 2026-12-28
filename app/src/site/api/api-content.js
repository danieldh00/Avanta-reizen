// @ts-check
/**
 * De inhoud van de publieke website uit de Laravel-API (`/api/public`), in dezelfde vorm als `site/content.js` uit de
 * eigen database: dezelfde methoden en dezelfde velden, zodat routes en weergave niet veranderen. Alleen de herkomst
 * en de naamgeving verschillen (de API geeft foto's als object met versies, datums als tekst, de reisleider van een
 * reis als `guide`); die vertaling staat hier en in `api-photos.js`.
 */
const { photoUrl, galleryOf, resolveBlocks } = require('./api-photos');
const { PublicApiError } = require('./public-api-client');

/** Meer berichten per aanroep staat de API niet toe. */
const API_PAGE_MAX = 50;

/** Meer reizen per aanroep geeft de API niet. */
const API_TRIPS_MAX = 200;

/** Meer slugs per selectie staat de API niet toe. */
const API_SELECTION_MAX = 50;

/**
 * Een reiskaart (lijst, homepage, reisleiderpagina) uit de API in de vorm van de weergave.
 * @param {any} card Kaart uit de API.
 * @returns {any} Reis met `card_image_url`.
 */
function tripCard(card) {
  return { ...card, card_image_url: photoUrl(card.image) };
}

/**
 * Een reisleider uit de API in de vorm van de weergave (lijst en detail).
 * @param {any} guide Reisleider uit de API.
 * @returns {any} Reisleider met `photo_url` (portret), `image_url` (tweede foto) en `legacy_id`.
 */
function guideRow(guide) {
  return {
    ...guide,
    legacy_id: guide.legacy_post ?? null,
    photo_url: photoUrl(guide.portrait),
    image_url: photoUrl(guide.image),
    gallery: galleryOf(guide.gallery),
  };
}

/**
 * Een bericht in een lijst uit de API in de vorm van de weergave.
 * @param {any} teaser Samenvatting van een bericht uit de API.
 * @returns {any} Bericht met `summary`, `excerpt`, `image_url` en `published_at`.
 */
function postTeaser(teaser) {
  return {
    slug: teaser.slug,
    title: teaser.title,
    summary: teaser.summary,
    excerpt: teaser.summary,
    image_url: photoUrl(teaser.image),
    published_at: teaser.post_date || null,
  };
}

/**
 * Een blogbericht uit de API in de vorm van de weergave, met blokken waarin de foto's al zijn ingevuld.
 * @param {any} post Bericht uit de API.
 * @returns {any} Bericht.
 */
function postRow(post) {
  return {
    slug: post.slug,
    title: post.title,
    intro: post.intro,
    excerpt: post.excerpt,
    blocks: resolveBlocks(post.blocks, post.photos),
    body_html: '',
    managed_in_crm: true,
    image_url: photoUrl(post.image) || null,
    published_at: post.post_date || null,
    seo_title: post.seo_title,
    seo_description: post.seo_description,
    terms: post.terms || [],
  };
}

/**
 * Een pagina uit de API in de vorm van de weergave, met blokken waarin de foto's al zijn ingevuld.
 * @param {any} page Pagina uit de API.
 * @returns {any} Pagina.
 */
function pageRow(page) {
  return {
    path: page.path,
    title: page.title,
    pretitle: page.pretitle,
    intro: page.intro,
    blocks: resolveBlocks(page.blocks, page.photos),
    body_html: '',
    managed_in_crm: true,
    image_url: photoUrl(page.image) || null,
    seo_title: page.seo_title,
    seo_description: page.seo_description,
  };
}

/**
 * Maakt de inhoud van de site uit de publieke API.
 * @param {{get: (path: string, query?: Record<string, any>, flags?: {cache?: boolean}) => Promise<any>}} client Client van de API.
 * @returns {any} Dezelfde methoden als `createContent` in `site/content.js`.
 */
function createApiContent(client) {
  /**
   * Haalt inhoud op een adres dat een bezoeker intikte. Een adres dat de API afkeurt (422: hoofdletters, een underscore,
   * een accent, te lang) bestaat niet: null, zodat de site nog naar een doorverwijzing zoekt en anders een 404 geeft.
   * @param {string} path Pad onder `/api/public`.
   * @param {Record<string, any>} [query] Parameters.
   * @returns {Promise<any>} De inhoud, of null.
   */
  const getTyped = async (path, query) => {
    try {
      return await client.get(path, query);
    } catch (error) {
      if (error instanceof PublicApiError && error.status === 422) return null;
      throw error;
    }
  };

  const content = {
    /**
     * Toekomstige reizen, op vertrekdatum, optioneel gefilterd.
     * @param {{destination?: string, type?: string, departure?: string, search?: string, limit?: number, onlyAvailable?: boolean, before?: string, newFirst?: boolean}} [filter] Filters.
     * @returns {Promise<any[]>} Reizen.
     */
    async upcomingTrips(filter = {}) {
      const answer = await client.get('/reizen', {
        bestemming: filter.destination,
        type: filter.type,
        vertrek: filter.departure,
        voor: filter.before,
        zoek: filter.search,
        beschikbaar: filter.onlyAvailable,
        nieuw_eerst: filter.newFirst,
        limiet: filter.limit ? Math.min(filter.limit, API_TRIPS_MAX) : undefined,
      }, { cache: !filter.search });
      return (answer ? answer.items : []).map(tripCard);
    },

    /**
     * Alle vertrekdata van toekomstige reizen (voor de zoeker).
     * @returns {Promise<string[]>} Datums (jjjj-mm-dd).
     */
    async departureDates() {
      const answer = await client.get('/reizen/kenmerken');
      return answer ? answer.departure_dates : [];
    },

    /**
     * Aantal nieuwe reizen die nog niet vertrokken zijn.
     * @returns {Promise<number>} Aantal.
     */
    async newTripCount() {
      const answer = await client.get('/reizen/kenmerken');
      return answer ? answer.new_count : 0;
    },

    /**
     * Eén reis met reisleider (`guides`) en categorieën.
     * @param {string} slug Slug van de reis.
     * @returns {Promise<(any|null)>} De reis of null.
     */
    async tripBySlug(slug) {
      const trip = await client.get(`/reizen/${encodeURIComponent(slug)}`);
      if (!trip) return null;
      return {
        ...tripCard(trip),
        legacy_id: trip.legacy_post ?? null,
        hero_image_url: photoUrl(trip.hero),
        gallery: galleryOf(trip.gallery),
        guides: trip.guide ? [{ slug: trip.guide.slug, name: trip.guide.name, photo_url: photoUrl(trip.guide.portrait) }] : [],
        categories: trip.categories || [],
      };
    },

    /**
     * Reis op het oude WordPress-id.
     * @param {number} legacyId Oud id.
     * @returns {Promise<(any|null)>} De reis of null.
     */
    async tripByLegacyId(legacyId) {
      const found = await client.get(`/reizen/oud/${encodeURIComponent(String(legacyId))}`);
      return found ? content.tripBySlug(found.slug) : null;
    },

    /**
     * Categorieën van een soort met het aantal toekomstige reizen.
     * @param {string} kind 'bestemming', 'type' of 'overig'.
     * @returns {Promise<any[]>} Categorieën.
     */
    async categories(kind) {
      const answer = await client.get('/reistypes', { soort: kind });
      return (answer ? answer.items : []).map((/** @type {any} */ item) => ({ ...item, image_url: photoUrl(item.image) || null }));
    },

    /**
     * Eén categorie.
     * @param {string} slug Slug.
     * @returns {Promise<(any|null)>} Categorie of null.
     */
    async categoryBySlug(slug) {
      const category = await client.get(`/reistypes/${encodeURIComponent(slug)}`);
      return category ? { ...category, image_url: photoUrl(category.image) || null } : null;
    },

    /**
     * Alle reisleiders die online staan.
     * @returns {Promise<any[]>} Reisleiders.
     */
    async guides() {
      const answer = await client.get('/reisleiders');
      return (answer ? answer.items : []).map(guideRow);
    },

    /**
     * Eén reisleider op slug of oud id, met toekomstige reizen.
     * @param {string} reference Slug of oud id.
     * @returns {Promise<(any|null)>} Reisleider of null.
     */
    async guideByReference(reference) {
      const guide = await client.get(`/reisleiders/${encodeURIComponent(reference)}`);
      if (!guide) return null;
      return { ...guideRow(guide), trips: (guide.trips || []).map(tripCard) };
    },

    /**
     * Blogberichten, nieuwste eerst, per pagina. De API geeft hoogstens 50 berichten per aanroep; een grotere pagina
     * wordt uit meer aanroepen opgebouwd (ze komen uit het geheugen als ze kort geleden zijn gevraagd).
     * @param {{page?: number, perPage?: number}} [paging] Pagina en aantal.
     * @returns {Promise<{posts: any[], total: number}>} Berichten en totaal.
     */
    async posts(paging = {}) {
      const perPage = paging.perPage || 12;
      const start = Math.max(0, (paging.page || 1) - 1) * perPage;
      const firstApiPage = Math.floor(start / API_PAGE_MAX) + 1;
      const lastApiPage = Math.floor((start + perPage - 1) / API_PAGE_MAX) + 1;
      /** @type {any[]} */
      const items = [];
      let total = 0;
      for (let apiPage = firstApiPage; apiPage <= lastApiPage; apiPage += 1) {
        const answer = await client.get('/blog', { pagina: apiPage, aantal: API_PAGE_MAX });
        total = answer ? answer.total : 0;
        items.push(...(answer ? answer.items : []));
        if (!answer || apiPage >= answer.pages) break;
      }
      const offset = start - (firstApiPage - 1) * API_PAGE_MAX;
      return { posts: items.slice(offset, offset + perPage).map(postTeaser), total };
    },

    /**
     * Berichten op slug, in de volgorde van de lijst (onbekende slugs vallen weg).
     * @param {string[]} slugs Slugs.
     * @returns {Promise<any[]>} Berichten.
     */
    async postsBySlugs(slugs) {
      const wanted = [...new Set(slugs)].slice(0, 500);
      /** @type {any[]} */
      const posts = [];
      for (let from = 0; from < wanted.length; from += API_SELECTION_MAX) {
        const answer = await client.get('/blog/selectie', { slugs: wanted.slice(from, from + API_SELECTION_MAX).join(',') });
        posts.push(...(answer ? answer.items : []).map(postTeaser));
      }
      return posts;
    },

    /**
     * Eén blogbericht, met blokken waarin de foto's al zijn ingevuld.
     * @param {string} slug Slug.
     * @returns {Promise<(any|null)>} Bericht of null.
     */
    async postBySlug(slug) {
      const post = await getTyped(`/blog/bericht/${encodeURIComponent(slug)}`);
      if (!post) return null;
      return postRow(post);
    },

    /**
     * De tags boven het blog en het uitgelichte bericht.
     * @returns {Promise<{tags: {slug: string, name: string}[], featuredSlug: string}>} Tags en slug van het uitgelichte bericht.
     */
    async blogHighlights() {
      const answer = await client.get('/blog/kenmerken');
      return { tags: answer ? answer.tags : [], featuredSlug: answer ? answer.featured_slug : '' };
    },

    /**
     * Een categorie of tag van het blog op slug.
     * @param {('categorie'|'tag')} kind Soort.
     * @param {string} slug Slug.
     * @returns {Promise<(any|null)>} Rij (`id` is `soort/slug`, voor `postsOfTerm`) of null.
     */
    async postTerm(kind, slug) {
      const term = await client.get(`/blog/term/${encodeURIComponent(kind)}/${encodeURIComponent(slug)}`);
      return term ? { id: `${kind}/${slug}`, slug: term.slug, name: term.name, intro: term.intro, image_url: photoUrl(term.image) || null } : null;
    },

    /**
     * De zichtbare berichten van een categorie of tag, nieuwste eerst.
     * @param {string} termId `soort/slug` uit `postTerm`.
     * @returns {Promise<any[]>} Berichten.
     */
    async postsOfTerm(termId) {
      const [kind, slug] = String(termId).split('/');
      const term = await client.get(`/blog/term/${encodeURIComponent(kind)}/${encodeURIComponent(slug)}`);
      return term ? term.items.map(postTeaser) : [];
    },

    /**
     * Eén pagina op pad, met blokken waarin de foto's al zijn ingevuld.
     * @param {string} path Pad met slash aan het eind.
     * @returns {Promise<(any|null)>} Pagina of null.
     */
    async pageByPath(path) {
      const page = await getTyped('/paginas', { pad: path });
      if (!page) return null;
      return pageRow(page);
    },

    /**
     * Het voorbeeld van een concept achter een tijdelijk adres uit het CRM; nooit uit het geheugen.
     * @param {string} token Token uit het adres.
     * @returns {Promise<({kind: 'page'|'post', concept: boolean, editPath: string, item: any}|null)>} Pagina of bericht, of null als het adres verlopen is.
     */
    async preview(token) {
      const answer = await client.get(`/voorbeeld/${encodeURIComponent(token)}`, {}, { cache: false });
      if (!answer) return null;
      const isPage = answer.kind === 'page';
      return { kind: isPage ? 'page' : 'post', concept: answer.concept === true, editPath: String(answer.edit_path), item: isPage ? pageRow(answer.content) : postRow(answer.content) };
    },

    /**
     * Alle FAQ's, op categorie.
     * @returns {Promise<any[]>} Vragen.
     */
    async faqs() {
      const answer = await client.get('/faq');
      return (answer ? answer.categories : []).flatMap((/** @type {any} */ category) => category.questions.map((/** @type {any} */ item) => ({
        slug: item.slug, question: item.question, answer_html: item.answer_html, category: category.name,
      })));
    },

    /**
     * Alle openbare adressen voor de sitemap.
     * @returns {Promise<{trips: any[], categories: any[], guides: any[], posts: any[], pages: any[], postTerms: any[]}>} Rijen per soort.
     */
    async sitemapEntries() {
      const answer = await client.get('/sitemap');
      const slugs = (/** @type {string[]} */ list) => list.map((slug) => ({ slug }));
      if (!answer) return { trips: [], categories: [], guides: [], posts: [], pages: [], postTerms: [] };
      return {
        trips: slugs(answer.trips),
        categories: slugs(answer.categories),
        guides: slugs(answer.guides),
        posts: answer.posts.map((/** @type {any} */ post) => ({ slug: post.slug, published_at: post.post_date })),
        pages: answer.pages.map((/** @type {string} */ path) => ({ path })),
        postTerms: answer.post_terms,
      };
    },

    /**
     * Zoekt in reizen, blog en pagina's.
     * @param {string} term Zoekterm.
     * @returns {Promise<{trips: any[], posts: any[], pages: any[]}>} Resultaten.
     */
    async search(term) {
      const answer = await client.get('/zoeken', { q: term }, { cache: false });
      if (!answer) return { trips: [], posts: [], pages: [] };
      return { trips: answer.trips.map(tripCard), posts: answer.posts.map(postTeaser), pages: answer.pages };
    },
  };
  return content;
}

module.exports = { createApiContent, tripCard, guideRow, postTeaser };
