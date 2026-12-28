/**
 * Tests voor de publieke site op de Laravel-API (`site/api/`): de client (token, bezoekersadres, geheugen, fouten), de
 * foto's (versies, `srcset`), de inhoud in dezelfde vorm als `content.js`, de menu's, koppen, instellingen en
 * doorverwijzingen, en de hele site met een nagebootste API (zonder database voor de onderdelen, met voor de site).
 */
const test = require('node:test');
const assert = require('node:assert/strict');
const { createPublicApiClient, PublicApiError, queryString } = require('../src/site/api/public-api-client');
const { sitePhoto, photoUrl, galleryOf, resolveBlocks } = require('../src/site/api/api-photos');
const { createApiContent } = require('../src/site/api/api-content');
const { clarityAllowedOn, analyticsAllowedOn } = require('../src/site/analytics');
const { createPublicSource, menuShape, tokenFromEnv, publicSourceFromEnv } = require('../src/site/api/public-source');
const { imageAttributes, sizedImageUrl } = require('../src/media/formats');
const { runWithContext } = require('../src/system/request-context');
const { siteSettingsOf } = require('../src/site/site-settings');
const { toString } = require('../src/site/html');

const BASE = 'http://api.test/api/public';

/**
 * Een foto zoals de API hem geeft.
 * @param {string} id Naam voor de adressen.
 * @returns {object} Foto.
 */
function photo(id) {
  return { alt: `Foto ${id}`, caption: '', width: 1600, height: 900, variants: { 400: `/api-media/ab/${id}-400.webp`, 800: `/api-media/ab/${id}-800.webp`, 1600: `/api-media/ab/${id}-1600.webp` } };
}

/**
 * Een nagebootste API: antwoorden per pad en query, met een teller van de aanroepen.
 * @param {Record<string, any>} answers Antwoord (of `Error`, of statuscode) per `pad?query`.
 * @returns {{fetch: Function, calls: Array<{url: string, method: string, headers: Record<string, string>, body?: string}>}} Fetch en aanroepen.
 */
function fakeApi(answers) {
  const calls = [];
  const fetch = async (url, init = {}) => {
    const path = String(url).replace(BASE, '');
    calls.push({ url: path, method: init.method, headers: init.headers, body: init.body });
    const answer = answers[path];
    if (answer instanceof Error) throw answer;
    if (typeof answer === 'number') return { status: answer, ok: answer < 400, json: async () => null };
    if (answer === undefined) return { status: 404, ok: false, json: async () => ({ message: 'Niet gevonden.' }) };
    return { status: 200, ok: true, json: async () => answer };
  };
  return { fetch, calls };
}

test('client: token, bezoekersadres en vaste volgorde van de querystring', async () => {
  const api = fakeApi({ '/reizen?type=kamperen&zoek=a%20b': { items: [] } });
  const client = createPublicApiClient({ baseUrl: `${BASE}/`, token: 'geheim', fetch: api.fetch });
  await runWithContext({ visitorIp: '::ffff:203.0.113.9' }, () => client.get('/reizen', { zoek: 'a b', type: 'kamperen', leeg: '', nee: false }));
  assert.equal(api.calls[0].url, '/reizen?type=kamperen&zoek=a%20b');
  assert.equal(api.calls[0].headers['X-Avanta-Site-Token'], 'geheim');
  assert.equal(api.calls[0].headers['X-Avanta-Visitor-Ip'], '203.0.113.9');
  assert.equal(queryString({ b: true, a: 1 }), '?a=1&b=1');
  assert.equal(queryString({}), '');
  // Zonder token geen bezoekersadres: de API zou het toch negeren.
  const bare = fakeApi({ '/x': {} });
  await createPublicApiClient({ baseUrl: BASE, fetch: bare.fetch }).get('/x');
  assert.equal(bare.calls[0].headers['X-Avanta-Visitor-Ip'], undefined);
});

test('client: antwoord uit het geheugen, gedeelde aanroepen, 404 en vrije invoer worden niet bewaard', async () => {
  const api = fakeApi({ '/faq': { categories: [] }, '/zoeken?q=berg': { trips: [] } });
  let time = 0;
  const client = createPublicApiClient({ baseUrl: BASE, fetch: api.fetch, ttlMs: 1000, now: () => time });
  await Promise.all([client.get('/faq'), client.get('/faq')]);
  await client.get('/faq');
  assert.equal(api.calls.length, 1, 'één aanroep voor drie vragen');
  time = 1500;
  await client.get('/faq');
  assert.equal(api.calls.length, 2, 'na de bewaartijd opnieuw');
  assert.equal(await client.get('/paginas', { pad: '/bestaat-niet/' }), null);
  await client.get('/paginas', { pad: '/bestaat-niet/' });
  assert.equal(api.calls.filter((call) => call.url.startsWith('/paginas')).length, 2, 'een 404 wordt niet bewaard');
  await client.get('/zoeken', { q: 'berg' }, { cache: false });
  await client.get('/zoeken', { q: 'berg' }, { cache: false });
  assert.equal(api.calls.filter((call) => call.url.startsWith('/zoeken')).length, 2, 'vrije invoer wordt niet bewaard');
});

test('client: fouten zonder gegevens van de API, en een bewaard antwoord als de API wegvalt', async () => {
  const down = createPublicApiClient({ baseUrl: BASE, fetch: fakeApi({ '/site': new Error('connect ECONNREFUSED 10.1.2.3:9000') }).fetch });
  await assert.rejects(() => down.get('/site'), (error) => error instanceof PublicApiError && !/10\.1\.2\.3/.test(error.message));
  const broken = createPublicApiClient({ baseUrl: BASE, fetch: fakeApi({ '/site': 500 }).fetch });
  await assert.rejects(() => broken.get('/site'), (error) => error instanceof PublicApiError && error.status === 500);
  const limited = createPublicApiClient({ baseUrl: BASE, fetch: fakeApi({ '/site': 429 }).fetch });
  await assert.rejects(() => limited.get('/site'), (error) => error.status === 429);

  let answer = { site_name: 'Avanta' };
  let fails = false;
  let time = 0;
  const client = createPublicApiClient({
    baseUrl: BASE, ttlMs: 1000, now: () => time,
    fetch: async () => {
      if (fails) throw new Error('weg');
      return { status: 200, ok: true, json: async () => answer };
    },
  });
  assert.deepEqual(await client.get('/site'), { site_name: 'Avanta' });
  fails = true;
  time = 5000;
  assert.deepEqual(await client.get('/site'), { site_name: 'Avanta' }, 'recent bewaard antwoord blijft bruikbaar');
  time = 20 * 60 * 1000;
  await assert.rejects(() => client.get('/site'), PublicApiError, 'een te oud antwoord niet');
  answer = null;
});

test('client: iets verlopen antwoord komt meteen terug terwijl op de achtergrond een nieuw wordt gehaald', async () => {
  let version = 1;
  let time = 0;
  const client = createPublicApiClient({
    baseUrl: BASE, ttlMs: 1000, now: () => time,
    fetch: async () => ({ status: 200, ok: true, json: async () => ({ version }) }),
  });
  assert.deepEqual(await client.get('/site'), { version: 1 });
  version = 2;
  time = 1500;
  assert.deepEqual(await client.get('/site'), { version: 1 }, 'verlopen: het bewaarde antwoord, zonder te wachten');
  await new Promise((resolve) => { setImmediate(resolve); });
  time = 1600;
  assert.deepEqual(await client.get('/site'), { version: 2 }, 'daarna het nieuwe');
  version = 3;
  time = 10 * 60 * 1000;
  assert.deepEqual(await client.get('/site'), { version: 3 }, 'te oud voor het bewaarde antwoord: wachten op een nieuw');
});

test('client: een doorverwijzing van de API wordt niet gevolgd', async () => {
  let init;
  const client = createPublicApiClient({ baseUrl: BASE, fetch: async (_url, options) => { init = options; return { status: 200, ok: true, json: async () => ({}) }; } });
  await client.get('/site');
  assert.equal(init.redirect, 'error');
  assert.ok(init.signal, 'met tijdslimiet');
});

test('foto: grootste versie als adres, srcset uit de versies, onbruikbare foto valt weg', () => {
  const resolved = sitePhoto(photo('aaa'));
  assert.equal(resolved.url, '/api-media/ab/aaa-1600.webp');
  assert.equal(resolved.alt, 'Foto aaa');
  assert.equal(resolved.width, 1600);
  const attributes = toString(imageAttributes(resolved.url, '100vw', 800));
  assert.match(attributes, /src="\/api-media\/ab\/aaa-800\.webp"/);
  assert.match(attributes, /srcset="\/api-media\/ab\/aaa-400\.webp 400w, \/api-media\/ab\/aaa-800\.webp 800w, \/api-media\/ab\/aaa-1600\.webp 1600w"/);
  assert.equal(sizedImageUrl(resolved.url, 1000), '/api-media/ab/aaa-1600.webp');
  assert.equal(sitePhoto(null), null);
  assert.equal(sitePhoto({ alt: 'x', variants: {} }), null);
  assert.equal(photoUrl(undefined), '');
  assert.deepEqual(galleryOf([photo('g1'), null, { variants: [] }]), [{ url: '/api-media/ab/g1-1600.webp', alt: 'Foto g1' }]);
  assert.deepEqual(galleryOf(null), []);
});

test('blokken: foto-id\'s worden foto\'s, ook in herhaalvelden; ontbrekende foto\'s vallen weg', () => {
  const photos = { 'id-1': photo('b1'), 'id-2': photo('b2') };
  const blocks = [
    { id: 'b1', type: 'afbeelding', data: { foto: 'id-1', bijschrift: 'Mooi' }, style: {} },
    { id: 'b2', type: 'galerij', data: { fotos: ['id-1', 'weg', 'id-2'], titel: 'T' }, style: {} },
    { id: 'b3', type: 'home-slider', data: { dia: [{ foto: 'id-2', titel: 'Dia' }, { foto: 'weg' }] }, style: {} },
  ];
  const [single, gallery, slider] = resolveBlocks(blocks, photos);
  assert.equal(single.data.foto.url, '/api-media/ab/b1-1600.webp');
  assert.equal(single.data.foto.mediaId, 'id-1');
  assert.equal(single.data.bijschrift, 'Mooi');
  assert.deepEqual(gallery.data.fotos.map((item) => item.alt), ['Foto b1', 'Foto b2']);
  const [paired] = resolveBlocks([{ id: 'b4', type: 'slider', data: { fotos: ['weg', 'id-2'], dias: [{ titel: 'Een' }, { titel: 'Twee' }] }, style: {} }], photos);
  assert.deepEqual(paired.data.fotos.map((item) => item && item.alt), [null, 'Foto b2'], 'de foto blijft bij zijn dia');
  assert.equal(slider.data.dia[0].foto.alt, 'Foto b2');
  assert.equal(slider.data.dia[1].foto, null);
  assert.equal(blocks[0].data.foto, 'id-1', 'het origineel blijft ongewijzigd');
  assert.deepEqual(resolveBlocks(undefined, undefined), []);
});

/** Antwoorden van de nagebootste API voor de inhoud. */
const ANSWERS = {
  '/reizen?beschikbaar=1&limiet=6': {
    items: [{ slug: 'namibie', title: 'Namibië', departure_date: '2027-01-03', destinations: ['Namibië'], image: photo('nam'), price_cents: 184900, fully_booked: false }],
  },
  '/reizen/kenmerken': { departure_dates: ['2027-01-03'], new_count: 2 },
  '/reizen/namibie': {
    slug: 'namibie', title: 'Namibië', departure_date: '2027-01-03', image: photo('nam'), hero: photo('hero'), legacy_post: 293, body_html: '<p>Tekst</p>',
    gallery: [photo('g1')], guide: { slug: 'martijn', name: 'Martijn', portrait: photo('mar') }, categories: [{ slug: 'kamperen', name: 'Kamperen', kind: 'type', icon: '' }],
  },
  '/reizen/oud/293': { slug: 'namibie' },
  '/reistypes?soort=type': { items: [{ slug: 'kamperen', name: 'Kamperen', icon: '', show_on_home: true, image: photo('kam'), trip_count: 3 }] },
  '/reistypes/albanie': { slug: 'albanie', name: 'Albanië', kind: 'bestemming', icon: '', intro: 'Ruig', body_html: '', image: null },
  '/reisleiders': { items: [{ slug: 'martijn', legacy_post: 7, name: 'Martijn', surname: 'Visser', portrait: photo('mar'), image: photo('mar2'), intro: 'Hoi' }] },
  '/reisleiders/martijn': {
    slug: 'martijn', name: 'Martijn', portrait: photo('mar'), image: null, body_html: '<p>Over</p>', gallery: [photo('mg')],
    trips: [{ slug: 'namibie', title: 'Namibië', departure_date: '2027-01-03', image: null }],
  },
  '/blog?aantal=50&pagina=1': { items: [{ slug: 'een', title: 'Een', summary: 'S', post_date: '2026-11-02T20:19:44+01:00', image: photo('p1') }], total: 1, page: 1, pages: 1 },
  '/blog/bericht/een': {
    slug: 'een', title: 'Een', intro: 'I', excerpt: 'E', post_date: '2026-11-02T20:19:44+01:00', seo_title: '', seo_description: '', terms: [],
    blocks: [{ id: 'b1', type: 'afbeelding', data: { foto: 'p1' }, style: {} }], image: photo('p1'), photos: { p1: photo('p1') },
  },
  '/blog/kenmerken': { tags: [{ slug: 'reis', name: 'Reis' }], featured_slug: 'een' },
  '/blog/selectie?slugs=een%2Ctwee': { items: [{ slug: 'een', title: 'Een', summary: 'S', post_date: null, image: null }] },
  '/blog/term/tag/reis': { kind: 'tag', slug: 'reis', name: 'Reis', intro: 'Intro', image: null, items: [{ slug: 'een', title: 'Een', summary: 'S', post_date: null, image: null }] },
  '/paginas?pad=%2Fcontact%2F': { path: '/contact/', homepage: false, title: 'Contact', pretitle: 'Bel', intro: 'Intro', seo_title: 'ST', seo_description: 'SD', blocks: [], image: photo('c'), photos: {} },
  '/faq': { categories: [{ name: 'Algemeen', questions: [{ slug: 'a', question: 'Paspoort?', answer_html: '<p>Ja</p>' }] }, { name: 'Geld', questions: [{ slug: 'b', question: 'Prijs?', answer_html: '<p>Zie</p>' }] }] },
  '/sitemap': { trips: ['namibie'], categories: ['kamperen'], guides: ['martijn'], posts: [{ slug: 'een', post_date: '2026-11-02T20:19:44+01:00' }], pages: ['/contact/'], post_terms: [{ kind: 'tag', slug: 'reis' }] },
  '/zoeken?q=nam': { trips: [{ slug: 'namibie', title: 'Namibië', image: photo('nam'), departure_date: '2027-01-03' }], posts: [], pages: [{ path: '/contact/', title: 'Contact', intro: '' }] },
};

test('inhoud: reizen, reistypes en reisleiders in de vorm van content.js', async () => {
  const client = createPublicApiClient({ baseUrl: BASE, fetch: fakeApi(ANSWERS).fetch });
  const content = createApiContent(client);
  const [trip] = await content.upcomingTrips({ onlyAvailable: true, limit: 6 });
  assert.equal(trip.card_image_url, '/api-media/ab/nam-1600.webp');
  assert.equal(trip.departure_date, '2027-01-03');
  assert.deepEqual(await content.departureDates(), ['2027-01-03']);
  assert.equal(await content.newTripCount(), 2);
  const full = await content.tripBySlug('namibie');
  assert.equal(full.hero_image_url, '/api-media/ab/hero-1600.webp');
  assert.equal(full.legacy_id, 293);
  assert.deepEqual(full.guides, [{ slug: 'martijn', name: 'Martijn', photo_url: '/api-media/ab/mar-1600.webp' }]);
  assert.deepEqual(full.gallery, [{ url: '/api-media/ab/g1-1600.webp', alt: 'Foto g1' }]);
  assert.equal(full.categories[0].kind, 'type');
  assert.equal(await content.tripBySlug('onbekend'), null);
  assert.equal((await content.tripByLegacyId(293)).slug, 'namibie');
  assert.equal(await content.tripByLegacyId(1), null);
  const [type] = await content.categories('type');
  assert.equal(type.trip_count, 3);
  assert.equal(type.image_url, '/api-media/ab/kam-1600.webp');
  assert.equal((await content.categoryBySlug('albanie')).image_url, null);
  const [guide] = await content.guides();
  assert.equal(guide.photo_url, '/api-media/ab/mar-1600.webp');
  assert.equal(guide.image_url, '/api-media/ab/mar2-1600.webp');
  assert.equal(guide.legacy_id, 7);
  const detail = await content.guideByReference('martijn');
  assert.equal(detail.gallery.length, 1);
  assert.equal(detail.trips[0].slug, 'namibie');
  assert.equal(await content.guideByReference('niemand'), null);
});

test('inhoud: een grote reislijst vraagt hoogstens 200 reizen en een filter gaat mee', async () => {
  const api = fakeApi({});
  const content = createApiContent(createPublicApiClient({ baseUrl: BASE, fetch: api.fetch }));
  assert.deepEqual(await content.upcomingTrips({ limit: 5000, destination: 'albanie', type: 'kamperen', departure: '2027-01-03', before: '2027-02-01', newFirst: true, search: 'x y' }), []);
  assert.equal(api.calls[0].url, '/reizen?bestemming=albanie&limiet=200&nieuw_eerst=1&type=kamperen&vertrek=2027-01-03&voor=2027-02-01&zoek=x%20y');
});

test('inhoud: blog, pagina\'s, FAQ, sitemap en zoeken', async () => {
  const content = createApiContent(createPublicApiClient({ baseUrl: BASE, fetch: fakeApi(ANSWERS).fetch }));
  const { posts, total } = await content.posts({ perPage: 500 });
  assert.equal(total, 1);
  assert.deepEqual([posts[0].slug, posts[0].summary, posts[0].excerpt, posts[0].image_url, posts[0].published_at], ['een', 'S', 'S', '/api-media/ab/p1-1600.webp', '2026-11-02T20:19:44+01:00']);
  assert.deepEqual((await content.postsBySlugs(['een', 'twee', 'een'])).map((post) => post.slug), ['een']);
  const post = await content.postBySlug('een');
  assert.equal(post.managed_in_crm, true);
  assert.equal(post.blocks[0].data.foto.url, '/api-media/ab/p1-1600.webp');
  assert.equal(post.image_url, '/api-media/ab/p1-1600.webp');
  assert.equal(await content.postBySlug('weg'), null);
  assert.deepEqual(await content.blogHighlights(), { tags: [{ slug: 'reis', name: 'Reis' }], featuredSlug: 'een' });
  const term = await content.postTerm('tag', 'reis');
  assert.equal(term.name, 'Reis');
  assert.deepEqual((await content.postsOfTerm(term.id)).map((item) => item.slug), ['een']);
  assert.equal(await content.postTerm('categorie', 'weg'), null);
  assert.deepEqual(await content.postsOfTerm('categorie/weg'), []);
  const page = await content.pageByPath('/contact/');
  assert.equal(page.managed_in_crm, true);
  assert.equal(page.image_url, '/api-media/ab/c-1600.webp');
  assert.equal(page.seo_title, 'ST');
  assert.equal(await content.pageByPath('/weg/'), null);
  assert.deepEqual((await content.faqs()).map((faq) => [faq.slug, faq.category]), [['a', 'Algemeen'], ['b', 'Geld']]);
  const map = await content.sitemapEntries();
  assert.deepEqual([map.trips, map.pages, map.postTerms], [[{ slug: 'namibie' }], [{ path: '/contact/' }], [{ kind: 'tag', slug: 'reis' }]]);
  assert.equal(map.posts[0].published_at, '2026-11-02T20:19:44+01:00');
  const found = await content.search('nam');
  assert.equal(found.trips[0].card_image_url, '/api-media/ab/nam-1600.webp');
  assert.equal(found.pages[0].path, '/contact/');
  assert.deepEqual(await content.search('zzz'), { trips: [], posts: [], pages: [] });
});

test('inhoud: een blog met meer dan 50 berichten wordt uit meer aanroepen opgebouwd', async () => {
  const item = (index) => ({ slug: `b${index}`, title: `B${index}`, summary: '', post_date: null, image: null });
  const api = fakeApi({
    '/blog?aantal=50&pagina=1': { items: Array.from({ length: 50 }, (_, index) => item(index)), total: 120, page: 1, pages: 3 },
    '/blog?aantal=50&pagina=2': { items: Array.from({ length: 50 }, (_, index) => item(50 + index)), total: 120, page: 2, pages: 3 },
    '/blog?aantal=50&pagina=3': { items: Array.from({ length: 20 }, (_, index) => item(100 + index)), total: 120, page: 3, pages: 3 },
  });
  const content = createApiContent(createPublicApiClient({ baseUrl: BASE, fetch: api.fetch }));
  const all = await content.posts({ perPage: 500 });
  assert.equal(all.posts.length, 120);
  assert.equal(all.total, 120);
  const second = await content.posts({ page: 2, perPage: 60 });
  assert.deepEqual([second.posts[0].slug, second.posts.length], ['b60', 60]);
});

test('bron: menu\'s, koppen, instellingen en doorverwijzingen', async () => {
  const api = fakeApi({
    '/menus': { main: [{ label: 'Reizen', href: '/reis/', children: [{ label: 'Kamperen', href: '/k/' }] }, { label: 'Blog', href: '/blog/', children: [] }], footer: [{ label: 'Privacy', href: '/privacy/' }] },
    '/lijstkoppen': { blog: { key: 'blog', pretitle: 'Verhalen', title: 'Blog', introduction: 'Lees', image: photo('kop') } },
    '/site': { site_url: 'https://www.avantareizen.nl/', site_name: 'Avanta Reizen', home_title: 'Home', default_description: 'D', social_image: '', org_postal_code: '1234ab', seo_indexing: true, contact_email: 'info@example.com', blog_archive_url: '', analytics_enabled: false, dev_banner_enabled: true, dev_banner_text: 'In ontwikkeling' },
    '/doorverwijzing?pad=%2Foud%2F': { to_url: '/nieuw/', status: 301 },
    '/doorverwijzing/treffer': 204,
    '/doorverwijzing?pad=%2Fkwaad%2F': { to_url: '//evil.example/', status: 301 },
  });
  const source = createPublicSource({ client: createPublicApiClient({ baseUrl: BASE, token: 't', fetch: api.fetch }) });
  assert.equal(source.menus.current(), null, 'voor het laden: geen menu');
  await source.menus.ready();
  assert.deepEqual(source.menus.current(), {
    hoofd: [{ label: 'Reizen', href: '/reis/', children: [{ label: 'Kamperen', href: '/k/' }] }, { label: 'Blog', href: '/blog/' }],
    voet: [{ label: 'Privacy', href: '/privacy/' }],
  });
  assert.deepEqual(menuShape({}), { hoofd: [], voet: [] });
  assert.equal(source.listHeaders.get('reis').title, 'Ons reisaanbod', 'standaard voor het laden');
  await source.listHeaders.load();
  assert.deepEqual(source.listHeaders.get('blog'), { pretitle: 'Verhalen', title: 'Blog', introduction: 'Lees', image: '/api-media/ab/kop-1600.webp' });
  assert.equal(source.listHeaders.get('faq').title, 'Veelgestelde vragen', 'zonder eigen kop de standaard');
  const site = siteSettingsOf(await source.siteSettings());
  assert.equal(site.siteUrl, 'https://www.avantareizen.nl');
  assert.equal(site.siteName, 'Avanta Reizen');
  assert.equal(site.indexable, true);
  assert.equal(site.organisation.postalCode, '1234 AB');
  assert.equal(site.devBanner, 'In ontwikkeling');
  assert.deepEqual(await source.redirectFor('/oud/'), { status: 301, to: '/nieuw/' });
  assert.equal(await source.redirectFor('/onbekend/'), null);
  const callsAfterMiss = api.calls.length;
  assert.equal(await source.redirectFor('/onbekend/'), null);
  assert.equal(api.calls.length, callsAfterMiss, 'een pad zonder doorverwijzing wordt kort onthouden');
  assert.equal(await source.redirectFor('/kwaad/'), null, 'een doel buiten de regels wordt niet gevolgd');
  assert.equal(await source.redirectFor('//evil.example/'), null, 'geen geldig pad: geen aanroep');
  const hit = api.calls.find((call) => call.url === '/doorverwijzing/treffer');
  assert.equal(hit.method, 'POST');
  assert.equal(hit.body, JSON.stringify({ pad: '/oud/' }));
  assert.equal(hit.headers['X-Avanta-Site-Token'], 't');
});

test('bron: de omgeving bepaalt of de site de API gebruikt', () => {
  assert.equal(publicSourceFromEnv({}, {}), null);
  assert.ok(publicSourceFromEnv({}, { PUBLIC_API_URL: BASE, AVANTA_SITE_TOKEN: ' abc ' }));
  assert.equal(tokenFromEnv({ AVANTA_SITE_TOKEN: ' abc ' }), 'abc');
  assert.equal(tokenFromEnv({}), '');
  const file = require('node:path').join(require('node:os').tmpdir(), `site-token-${process.pid}`);
  require('node:fs').writeFileSync(file, 'uitbestand\n');
  assert.equal(tokenFromEnv({ AVANTA_SITE_TOKEN_FILE: file }), 'uitbestand');
  require('node:fs').rmSync(file);
});

test('bron: valt de API weg nadat de menu\'s zijn geladen, dan blijven ze staan; zonder eerste keer een fout', async () => {
  let up = true;
  let time = 0;
  const fetch = async () => {
    if (!up) throw new Error('weg');
    return { status: 200, ok: true, json: async () => ({ main: [{ label: 'A', href: '/a/' }], footer: [] }) };
  };
  const source = createPublicSource({ client: createPublicApiClient({ baseUrl: BASE, fetch, ttlMs: 1 }), now: () => time });
  up = false;
  await assert.rejects(() => source.menus.ready(), PublicApiError);
  up = true;
  await assert.rejects(() => source.menus.ready(), PublicApiError, 'vlak na een fout geen nieuwe poging');
  time = 15_000;
  await source.menus.ready();
  up = false;
  time = 60_000;
  await source.menus.ready();
  assert.equal(source.menus.current().hoofd[0].label, 'A');
});

const DATABASE_URL = process.env.TEST_DATABASE_URL;
const SCHEMA = 'site_api_test';

test('de hele site op de API: pagina\'s, menu, doorverwijzing, 404 en een foutpagina als de API wegvalt', { skip: !DATABASE_URL && 'TEST_DATABASE_URL ontbreekt' }, async (testContext) => {
  const { createDatabase } = require('../src/database/db');
  const { createApp } = require('../src/server');
  // Eigen schema: andere testbestanden draaien tegelijk op dezelfde database.
  const admin = createDatabase(DATABASE_URL);
  await admin.query(`DROP SCHEMA IF EXISTS ${SCHEMA} CASCADE`);
  await admin.query(`CREATE SCHEMA ${SCHEMA}`);
  await admin.close();
  const parsedUrl = new URL(DATABASE_URL);
  parsedUrl.searchParams.set('options', `-c search_path=${SCHEMA}`);
  const db = createDatabase(parsedUrl.toString());
  await db.migrate();

  const trip = { slug: 'namibie', title: 'Namibië vanuit de API', departure_date: '2999-01-03', destinations: ['Namibië'], image: photo('nam'), price_cents: 184900, fully_booked: false, trip_code: 'API-1', duration_label: '20 dagen' };
  const calls = [];
  let down = false;
  let redirectsDown = false;
  const recorded = [];
  const answers = {
    ...ANSWERS,
    '/menus': { main: [{ label: 'Menu uit API', href: '/reis/', children: [] }], footer: [{ label: 'Voet uit API', href: '/faq/' }] },
    '/site': { site_url: 'https://api.example.org', site_name: 'Naam uit API', home_title: 'Home', default_description: 'D', seo_indexing: false },
    '/lijstkoppen': { reis: { key: 'reis', pretitle: 'Voor', title: 'Reisaanbod uit API', introduction: '', image: null } },
    '/doorverwijzing?pad=%2Foud%2F': { to_url: '/reis/', status: 301 },
    '/doorverwijzing?pad=%2Ftag%2Foude-tag%2F': { to_url: '/tag/reis/', status: 301 },
    '/paginas?pad=%2Fafgekeurd_adres%2F': 422,
    '/paginas?pad=%2FOver-Ons%2F': 422,
    '/paginas?pad=%2Fover-ons%2F': { ...ANSWERS['/paginas?pad=%2Fcontact%2F'], path: '/over-ons/', title: 'Over ons' },
    '/doorverwijzing/treffer': 204,
    '/reizen/kenmerken': { departure_dates: ['2999-01-03'], new_count: 0 },
    '/blog/kenmerken': { tags: [], featured_slug: '' },
    '/blog?aantal=5&pagina=1': { items: [], total: 0, page: 1, pages: 1 },
  };
  const fetchApi = async (url, init = {}) => {
    const path = String(url).replace(BASE, '');
    calls.push({ path, headers: init.headers });
    if (path === '/niet-gevonden') recorded.push(JSON.parse(init.body));
    if (redirectsDown && path.startsWith('/doorverwijzing')) return { status: 429, ok: false, json: async () => null };
    if (down) throw new Error('connect ECONNREFUSED http://api.test:9000');
    let answer = answers[path];
    if (answer === undefined && (path === '/reizen' || path.startsWith('/reizen?'))) answer = { items: [trip] };
    if (answer === undefined && path.startsWith('/reistypes?')) answer = { items: [] };
    if (answer === undefined) return { status: 404, ok: false, json: async () => null };
    if (typeof answer === 'number') return { status: answer, ok: answer < 400, json: async () => null };
    return { status: 200, ok: true, json: async () => answer };
  };
  const app = createApp({ db, masterKey: Buffer.alloc(32, 3), publicApi: { baseUrl: BASE, token: 'site-token', fetch: fetchApi } });
  const server = app.listen(0);
  const base = `http://127.0.0.1:${server.address().port}`;
  testContext.after(async () => {
    server.close();
    await db.close();
    const cleaner = createDatabase(DATABASE_URL);
    await cleaner.query(`DROP SCHEMA IF EXISTS ${SCHEMA} CASCADE`);
    await cleaner.close();
  });
  const get = async (path) => {
    const response = await fetch(base + path, { redirect: 'manual' });
    return { status: response.status, text: await response.text(), headers: response.headers };
  };

  await testContext.test('pagina\'s komen uit de API, niet uit de database', async () => {
    const checks = [
      ['/reis/', 'Namibië vanuit de API'], ['/reis/namibie/', 'Namibië'], ['/reis-categorie/albanie/', 'Albanië'], ['/reisleider/', 'Martijn'],
      ['/reisleider/martijn/', 'Over'], ['/blog/', 'Verhalen|Weblog'], ['/een/', 'Een'], ['/faq/', 'Paspoort\\?'], ['/contact/', 'Contact'],
      ['/zoeken/?s=nam', 'Namibië'], ['/tag/reis/', 'Reis'],
    ];
    for (const [path, expected] of checks) {
      const response = await get(path);
      assert.equal(response.status, 200, path);
      assert.match(response.text, new RegExp(expected), path);
    }
    const list = (await get('/reis/')).text;
    assert.match(list, /Reisaanbod uit API/, 'kop uit de API');
    assert.match(list, /Menu uit API/, 'menu uit de API');
    assert.match(list, /Voet uit API/);
    assert.match(list, /Naam uit API/, 'instellingen uit de API');
    assert.match(list, /srcset="[^"]*\/api-media\/ab\/nam-400\.webp 400w/, 'responsieve foto\'s uit de versies');
    const sitemap = await get('/sitemap.xml');
    assert.equal(sitemap.status, 200);
    assert.match(sitemap.text, /api\.example\.org\/reis\/namibie\//);
  });

  await testContext.test('elk verzoek aan de API draagt het site-token en het adres van de bezoeker', async () => {
    assert.ok(calls.length > 0);
    assert.ok(calls.every((call) => call.headers['X-Avanta-Site-Token'] === 'site-token'));
    assert.ok(calls.some((call) => /^(127\.0\.0\.1|::1)$/.test(call.headers['X-Avanta-Visitor-Ip'] || '')));
  });

  await testContext.test('een oud adres gaat via de API door, een onbekend adres is een 404, het CRM raakt de API niet', async () => {
    const moved = await get('/oud/');
    assert.equal(moved.status, 301);
    assert.equal(moved.headers.get('location'), '/reis/');
    assert.equal((await get('/bestaat-niet/')).status, 404);
    const before = calls.length;
    assert.equal((await get('/app/bestaat-niet/')).status, 404);
    assert.equal((await get('/app/inloggen/')).status, 200);
    assert.equal(calls.length, before, 'geen aanroepen voor het CRM');
  });

  await testContext.test('het voorbeeld van een concept: met balk, nooit bewaard, geïndexeerd of gemeten', async () => {
    const text = (html) => [{ id: 'b0123456789a', type: 'tekst', data: { html }, style: {} }];
    const id = '0190a000-0000-7000-8000-000000000001';
    const page = { ...ANSWERS['/paginas?pad=%2Fcontact%2F'], path: '/over-ons/', title: 'Over ons (nieuw)', blocks: text('<p>Concepttekst</p>') };
    const post = { slug: 'terug', title: 'Terug', intro: '', excerpt: '', post_date: null, seo_title: '', seo_description: '', terms: [], image: null, photos: {}, blocks: text('<p>Berichttekst</p>') };
    const [pageToken, homeToken, postToken, goneToken] = ['a', 'b', 'c', 'd'].map((letter) => letter.repeat(43));
    answers[`/voorbeeld/${pageToken}`] = { kind: 'page', concept: true, edit_path: `/app/paginas/${id}`, content: page };
    answers[`/voorbeeld/${homeToken}`] = { kind: 'page', concept: false, edit_path: 'https://evil.example/', content: { ...page, path: '/' } };
    answers[`/voorbeeld/${postToken}`] = { kind: 'post', concept: true, edit_path: `/app/blog/${id}`, content: post };

    const shown = await get(`/voorbeeld/${pageToken}/`);
    assert.equal(shown.status, 200);
    assert.match(shown.text, /Voorbeeld van het concept, niet zichtbaar voor bezoekers/);
    assert.match(shown.text, new RegExp(`href="/app/paginas/${id}"`));
    assert.match(shown.text, /Concepttekst/);
    assert.equal(shown.headers.get('cache-control'), 'no-store');
    assert.equal(shown.headers.get('referrer-policy'), 'no-referrer');
    assert.match(shown.headers.get('x-robots-tag'), /noindex/);
    answers[`/voorbeeld/${pageToken}`].content = { ...page, blocks: text('<p>Net opgeslagen</p>') };
    assert.match((await get(`/voorbeeld/${pageToken}/`)).text, /Net opgeslagen/, 'niet uit het geheugen');

    const home = await get(`/voorbeeld/${homeToken}/`);
    assert.match(home.text, /Voorbeeld van de opgeslagen pagina/);
    assert.match(home.text, /<body class="home"/);
    assert.doesNotMatch(home.text, /evil\.example/, 'alleen een adres van het CRM zelf');
    assert.match((await get(`/voorbeeld/${postToken}/`)).text, /<article class="content-main">[\s\S]*Berichttekst/);

    recorded.length = 0;
    const gone = await get(`/voorbeeld/${goneToken}/`);
    assert.equal(gone.status, 404);
    assert.match(gone.text, /Dit voorbeeld is verlopen/);
    assert.deepEqual(recorded, [], 'een verlopen adres telt niet mee in de 404-lijst');
    assert.equal(clarityAllowedOn(`/voorbeeld/${pageToken}/`) || analyticsAllowedOn(`/voorbeeld/${pageToken}/`), false);
  });

  await testContext.test('een onbekend adres telt in het nieuwe CRM, zonder ruis van scanners', async () => {
    recorded.length = 0;
    await get('/telt-mee/?mail=a@example.nl');
    await get('/wp-login.php');
    assert.deepEqual(recorded, [{ pad: '/telt-mee/' }]);
    assert.equal((await db.query('SELECT COUNT(*)::int AS total FROM not_found_log'))[0].total, 0);
  });

  await testContext.test('hoofdletters en een onbruikbaar adres: doorsturen of een 404, nooit een storing', async () => {
    const upper = await get('/Over-Ons/?reis=x');
    assert.deepEqual([upper.status, upper.headers.get('location')], [301, '/over-ons/?reis=x']);
    const post = await get('/EEN/');
    assert.deepEqual([post.status, post.headers.get('location')], [301, '/een/']);
    assert.equal((await get('/Weg/')).status, 404);
    assert.equal((await get('/afgekeurd_adres/')).status, 404);
  });

  await testContext.test('een hernoemde blogterm volgt de doorverwijzing, een onbekende gaat tijdelijk naar het blog', async () => {
    const renamed = await get('/tag/oude-tag/');
    assert.deepEqual([renamed.status, renamed.headers.get('location')], [301, '/tag/reis/']);
    const unknown = await get('/tag/weg/');
    assert.deepEqual([unknown.status, unknown.headers.get('location')], [302, '/blog/']);
  });

  await testContext.test('een limiet of storing bij het zoeken naar een doorverwijzing laat een onbekend adres een 404', async () => {
    redirectsDown = true;
    assert.equal((await get('/nog-zo-een-onbekend-pad/')).status, 404);
    redirectsDown = false;
  });

  await testContext.test('valt de API weg, dan een nette foutpagina (503) zonder gegevens van de API', async () => {
    down = true;
    // Een pad dat nog niet in het geheugen staat; het bewaarde antwoord van een minuut geleden zou anders gebruikt worden.
    const response = await get('/reis/?vertrek=2998-01-01');
    assert.equal(response.status, 503);
    assert.match(response.text, /kunnen de inhoud van deze pagina nu niet laden/);
    assert.match(response.text, /foutcode/);
    assert.doesNotMatch(response.text, /ECONNREFUSED|api\.test|9000/);
    assert.equal(response.headers.get('cache-control'), 'no-store');
    assert.equal(response.headers.get('retry-after'), '60');
    down = false;
  });
});

test('API weg bij de start: bestanden, het CRM en robots.txt werken, een pagina is een 503 zonder te wachten', { skip: !DATABASE_URL && 'TEST_DATABASE_URL ontbreekt' }, async (testContext) => {
  const { createDatabase } = require('../src/database/db');
  const { createApp } = require('../src/server');
  const schema = 'site_api_down_test';
  const admin = createDatabase(DATABASE_URL);
  await admin.query(`DROP SCHEMA IF EXISTS ${schema} CASCADE`);
  await admin.query(`CREATE SCHEMA ${schema}`);
  const parsedUrl = new URL(DATABASE_URL);
  parsedUrl.searchParams.set('options', `-c search_path=${schema}`);
  const db = createDatabase(parsedUrl.toString());
  await db.migrate();
  let calls = 0;
  let up = false;
  const fetchApi = async (url) => {
    calls += 1;
    if (!up) throw new Error('weg');
    return { status: 200, ok: true, json: async () => (String(url).endsWith('/site') ? { site_url: 'https://api.example.org', site_name: 'Naam', seo_indexing: true } : {}) };
  };
  const server = createApp({ db, masterKey: Buffer.alloc(32, 3), indexable: true, publicApi: { baseUrl: BASE, token: 't', fetch: fetchApi } }).listen(0);
  testContext.after(async () => {
    server.close();
    await db.close();
    await admin.query(`DROP SCHEMA IF EXISTS ${schema} CASCADE`);
    await admin.close();
  });
  const get = (path) => fetch(`http://127.0.0.1:${server.address().port}${path}`, { redirect: 'manual' });
  const style = await get('/css/site.css');
  assert.equal(style.status, 200);
  assert.equal(style.headers.get('x-robots-tag'), 'noindex, nofollow', 'zonder instellingen nooit indexeerbaar');
  // Zonder gebruikers gaat het CRM naar de installatie; het punt is dat het antwoordt.
  assert.ok((await get('/app/inloggen/')).status < 400);
  assert.equal(calls, 0, 'bestanden en het CRM vragen de API niets');
  const robots = await get('/robots.txt');
  assert.equal(robots.status, 200);
  assert.match(await robots.text(), /Disallow: \/\n/);
  assert.equal((await get('/.well-known/security.txt')).status, 200);
  assert.equal((await get('/faq/')).status, 503);
  const before = calls;
  assert.equal((await get('/faq/')).status, 503);
  assert.equal(calls, before, 'vlak na een fout geen nieuwe poging per verzoek');
  up = true;
});

test('statische bestanden volgen de laatst bekende instelling voor indexeren', async () => {
  const { createSiteContext, kindOfPath } = require('../src/site/site-context');
  assert.deepEqual(['/css/a.css', '/MEDIA/x.jpg', '/css', '/app', '/APP/x', '/apparaat/', '/robots.txt', '/'].map((path) => kindOfPath(path, ['css', 'media'])), ['file', 'file', 'page', 'crm', 'crm', 'page', 'fixed', 'page']);
  const values = { get: (/** @type {string} */ key) => (key === 'seoIndexing' ? true : '') };
  const publicSite = { knownSiteSettings: () => values, menus: { current: () => null }, captchaSiteKey: () => '' };
  const middleware = createSiteContext({ settings: { ready: async () => {} }, listHeaders: {}, menus: {}, captcha: {}, appLog: {}, publicSite, fileFolders: ['css'], baseCsp: '', hstsValue: () => '' });
  const removed = [];
  const res = { locals: {}, removeHeader: (/** @type {string} */ name) => removed.push(name), set: () => {}, get: () => '' };
  await new Promise((resolve) => { middleware(/** @type {any} */ ({ path: '/css/a.css', secure: false }), /** @type {any} */ (res), resolve); });
  assert.deepEqual(removed, ['X-Robots-Tag']);
});
