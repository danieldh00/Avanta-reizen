/**
 * Tests voor de formulieren van de publieke site op de Laravel-API (`site/api/api-forms.js`, contact en aanmelden): de
 * omzetting van de velden en van het antwoord van de API, en de hele route met een nagebootste API: gelukt (bedankt), een
 * afwijzing met fouten per veld, een melding van de API (captcha, volgeboekt) en een API die niet bereikbaar is.
 * De routetest draait in een eigen schema en wordt overgeslagen zonder TEST_DATABASE_URL.
 */
const test = require('node:test');
const assert = require('node:assert/strict');
const { createApiForms, outcomeOf, UNREACHABLE } = require('../src/site/api/api-forms');
const { PublicApiError } = require('../src/site/api/public-api-client');

const DATABASE_URL = process.env.TEST_DATABASE_URL;
const SCHEMA = 'site_forms_api_test';
const BASE = 'http://api.test/api/public';
const TRIP_ID = '0198b3c0-1111-7000-8000-000000000001';

test('outcomeOf: gelukt, fouten per veld (eerste melding), een losse melding en een antwoord zonder inhoud', () => {
  assert.deepEqual(outcomeOf({ status: 202, json: { message: 'Ontvangen.' } }), { ok: true, status: 202, message: '', errors: {}, formErrors: {} });
  const rejected = outcomeOf({ status: 422, json: { message: 'The given data was invalid.', errors: { email: ['Ongeldig e-mailadres.', 'Tweede'], consent: 'Ga akkoord.' } } });
  assert.equal(rejected.ok, false);
  assert.deepEqual(rejected.formErrors, { email: 'Ongeldig e-mailadres.', consent: 'Ga akkoord.' }, 'bij veldfouten geen losse melding bovenaan');
  const captcha = outcomeOf({ status: 503, json: { code: 'captcha_unavailable', message: 'De controle is niet bereikbaar.' } });
  assert.deepEqual(captcha.formErrors, { _form: 'De controle is niet bereikbaar.' });
  assert.equal(captcha.status, 503);
  assert.equal(outcomeOf({ status: 500, json: null }).message, UNREACHABLE);
  assert.equal(outcomeOf({ status: 500, json: { message: 'Server Error' } }).message, UNREACHABLE, 'nooit een technische melding');
});

test('contact en aanmelden: velden omgezet voor de API (ja/nee, vinkjes en de reis)', async () => {
  const sent = [];
  const forms = createApiForms({ submit: async (path, body) => { sent.push({ path, body }); return { status: 202, json: {} }; } });
  await forms.contact({ name: 'Anna', phone: '', email: 'anna@example.nl', subject: 'Vraag', message: 'Hoi', consent: 'ja' }, { id: TRIP_ID }, 'tok');
  await forms.contact({ name: 'Anna', phone: '', email: 'anna@example.nl', subject: '', message: 'Hoi' }, null);
  await forms.booking({ gender: 'vrouw', first_names: 'Anna', earlier_trip: 'ja', credit_card: 'nee', driver_interest: 'nee', driver_before: 'nee', consent_religion: 'ja', consent_health: '', consent: 'ja' }, { id: TRIP_ID });
  assert.equal(sent[0].path, '/contact');
  assert.deepEqual(sent[0].body, { name: 'Anna', phone: '', email: 'anna@example.nl', subject: 'Vraag', message: 'Hoi', consent: true, trip_id: TRIP_ID, captcha_token: 'tok' });
  assert.equal(sent[1].body.trip_id, null);
  assert.equal(sent[1].body.captcha_token, null);
  assert.equal(sent[2].path, '/aanmelden');
  const booking = sent[2].body;
  assert.equal(booking.trip_id, TRIP_ID);
  assert.deepEqual([booking.earlier_trip, booking.credit_card, booking.driver_interest, booking.driver_before], [true, false, false, false]);
  assert.deepEqual([booking.consent_religion, booking.consent_health, booking.consent], [true, false, true]);
  assert.equal(booking.guardian_name, null, 'een veld dat niet is ingevuld gaat als null');
});

test('een API die niet bereikbaar is geeft een melding voor de bezoeker, een onverwachte fout niet', async () => {
  const down = createApiForms({ submit: async () => { throw new PublicApiError('weg'); } });
  const outcome = await down.contact({ name: 'A', email: 'a@example.nl', message: 'x' }, null);
  assert.deepEqual([outcome.ok, outcome.status, outcome.message], [false, 503, UNREACHABLE]);
  const broken = createApiForms({ submit: async () => { throw new TypeError('bug'); } });
  await assert.rejects(() => broken.contact({}, null), TypeError);
});

test('de site op de API: contactformulier en aanmeldformulier gaan naar de API', { skip: !DATABASE_URL && 'TEST_DATABASE_URL ontbreekt' }, async (testContext) => {
  const { createDatabase } = require('../src/database/db');
  const { createApp } = require('../src/server');
  const admin = createDatabase(DATABASE_URL);
  await admin.query(`DROP SCHEMA IF EXISTS ${SCHEMA} CASCADE`);
  await admin.query(`CREATE SCHEMA ${SCHEMA}`);
  await admin.close();
  const parsedUrl = new URL(DATABASE_URL);
  parsedUrl.searchParams.set('options', `-c search_path=${SCHEMA}`);
  const db = createDatabase(parsedUrl.toString());
  await db.migrate();

  const trip = { id: TRIP_ID, slug: 'namibie', title: 'Namibië vanuit de API', departure_date: '2999-01-03', destinations: ['Namibië'], image: null, price_cents: 184900, fully_booked: false, trip_code: 'API-1', duration_label: '20 dagen', hero: null, gallery: [], guide: null, categories: [] };
  const posts = [];
  let postAnswer = { status: 202, json: { message: 'Ontvangen.' } };
  let down = false;
  const fetchApi = async (url, init = {}) => {
    const path = String(url).replace(BASE, '');
    if (init.method === 'POST') {
      if (down) throw new Error('connect ECONNREFUSED');
      posts.push({ path, body: JSON.parse(init.body), headers: init.headers });
      return { status: postAnswer.status, ok: postAnswer.status < 400, json: async () => postAnswer.json };
    }
    const answers = { '/reizen/namibie': trip, '/site': { site_url: 'https://api.example.org', site_name: 'Naam', home_title: 'H', default_description: 'D', seo_indexing: false, captcha_site_key: '6L'.concat('a'.repeat(38)) }, '/menus': { main: [], footer: [] } };
    return answers[path] ? { status: 200, ok: true, json: async () => answers[path] } : { status: 404, ok: false, json: async () => null };
  };
  let clock = Date.now();
  const app = createApp({ db, masterKey: Buffer.alloc(32, 5), now: () => clock, publicApi: { baseUrl: BASE, token: 'site-token', fetch: fetchApi } });
  const server = app.listen(0);
  const base = `http://127.0.0.1:${server.address().port}`;
  testContext.after(async () => {
    server.close();
    await db.close();
    const cleaner = createDatabase(DATABASE_URL);
    await cleaner.query(`DROP SCHEMA IF EXISTS ${SCHEMA} CASCADE`);
    await cleaner.close();
  });
  const get = async (path, init = {}) => {
    const response = await fetch(base + path, { redirect: 'manual', ...init });
    return { status: response.status, text: await response.text(), headers: response.headers };
  };
  const post = (path, form) => get(path, {
    method: 'POST', headers: { 'content-type': 'application/x-www-form-urlencoded', 'sec-fetch-site': 'same-origin' }, body: form.toString(),
  });
  /** Haalt een formulier op en geeft de verborgen velden (token) met een tijdstip dat de wachttijd voorbij is. */
  const formFields = async (path) => {
    const page = await get(path);
    assert.equal(page.status, 200, path);
    const token = /name="token" value="([^"]+)"/.exec(page.text)[1];
    clock += 5000;
    return { token, page };
  };
  const contactFields = async () => {
    const { token, page } = await formFields('/contact/?reis=namibie');
    return { page, form: new URLSearchParams({ reis: 'namibie', token, website: '', name: 'Test Persoon', phone: '', email: 'Test@Example.nl', subject: '', message: 'Hallo', consent: 'ja' }) };
  };

  await testContext.test('contact: gelukt, het bericht gaat naar de API en niet naar de eigen database', async () => {
    const { page, form } = await contactFields();
    assert.match(page.text, /data-site-key="6La+"/, 'de sitesleutel van de captcha komt uit de API');
    form.set('captchaToken', 'google-token');
    const result = await post('/contact/', form);
    assert.equal(result.status, 303);
    assert.equal(result.headers.get('location'), '/contact/?verzonden=1');
    assert.equal(posts.length, 1);
    assert.equal(posts[0].path, '/contact');
    assert.equal(posts[0].headers['X-Avanta-Site-Token'], 'site-token');
    assert.deepEqual(posts[0].body, { name: 'Test Persoon', phone: '', email: 'Test@Example.nl', subject: '', message: 'Hallo', consent: true, trip_id: TRIP_ID, captcha_token: 'google-token' });
    assert.equal((await db.query('SELECT COUNT(*)::int AS total FROM contact_messages'))[0].total, 0);
  });

  await testContext.test('contact: een afwijzing met veldfout, een melding van de API en een API die wegvalt', async () => {
    postAnswer = { status: 422, json: { message: 'Invalid', errors: { email: ['Dit e-mailadres klopt niet.'] } } };
    let { form } = await contactFields();
    let result = await post('/contact/', form);
    assert.equal(result.status, 422);
    assert.match(result.text, /Dit e-mailadres klopt niet\./);
    assert.match(result.text, /value="Test Persoon"/, 'de ingevulde waarden blijven staan');

    postAnswer = { status: 503, json: { code: 'captcha_unavailable', message: 'De controle is niet bereikbaar.' } };
    ({ form } = await contactFields());
    result = await post('/contact/', form);
    assert.equal(result.status, 503);
    assert.match(result.text, /De controle is niet bereikbaar\./);

    down = true;
    ({ form } = await contactFields());
    result = await post('/contact/', form);
    assert.equal(result.status, 503);
    assert.match(result.text, new RegExp(UNREACHABLE));
    down = false;
    postAnswer = { status: 202, json: {} };
  });

  const bookingForm = async () => {
    const { token } = await formFields('/aanmelden/?reis=namibie');
    return new URLSearchParams({
      id: '', reis: 'namibie', token, website: '', gender: 'vrouw', first_names: 'Anna Maria', call_name: 'Anna', last_name: 'Jansen',
      birth_date: '1999-05-04', mobile: '0612345678', email: 'anna@example.nl', email_confirm: 'anna@example.nl', street: 'Kerkstraat 9',
      postal_code: '4331 AB', city: 'Middelburg', occupation: 'Verpleegkundige', nationality: 'Nederlandse', document_type: 'paspoort',
      earlier_trip: 'ja', credit_card: 'nee', driver_interest: 'nee', driver_before: 'nee', payment_choice: 'aanbetaling', consent: 'ja',
    });
  };

  await testContext.test('aanmelden: gelukt, de aanmelding gaat met echte waarden naar de API en niet naar de eigen database', async () => {
    posts.length = 0;
    const result = await post('/aanmelden/', await bookingForm());
    assert.equal(result.status, 303);
    assert.equal(result.headers.get('location'), '/bedankt-voor-je-aanmelding/');
    assert.equal(posts[0].path, '/aanmelden');
    assert.equal(posts[0].body.trip_id, TRIP_ID);
    assert.equal(posts[0].body.earlier_trip, true);
    assert.equal(posts[0].body.credit_card, false);
    assert.equal(posts[0].body.email_confirm, 'anna@example.nl');
    assert.equal((await db.query('SELECT COUNT(*)::int AS total FROM bookings'))[0].total, 0);
  });

  await testContext.test('aanmelden: volgeboekt (409) is een melding, een veldfout toont het formulier en een weggevallen API een melding', async () => {
    postAnswer = { status: 409, json: { message: 'Deze reis is volgeboekt.' } };
    let result = await post('/aanmelden/', await bookingForm());
    assert.equal(result.status, 409);
    assert.match(result.text, /Deze reis is volgeboekt\./);

    postAnswer = { status: 422, json: { message: 'Invalid', errors: { postal_code: ['Vul een geldige postcode in.'] } } };
    result = await post('/aanmelden/', await bookingForm());
    assert.equal(result.status, 422);
    assert.match(result.text, /Vul een geldige postcode in\./);
    assert.match(result.text, /value="Kerkstraat 9"/);

    down = true;
    result = await post('/aanmelden/', await bookingForm());
    assert.equal(result.status, 503);
    assert.match(result.text, new RegExp(UNREACHABLE));
    down = false;
  });
});

test('het versturen van een formulier krijgt meer tijd dan een leesverzoek', async () => {
  const { createPublicApiClient } = require('../src/site/api/public-api-client');
  const slowFetch = (/** @type {string} */ _url, /** @type {any} */ init) => new Promise((resolve, reject) => {
    init.signal.addEventListener('abort', () => reject(new Error('afgebroken')));
    setTimeout(() => resolve({ status: 202, ok: true, json: async () => ({}) }), 60);
  });
  const client = createPublicApiClient({ baseUrl: BASE, token: 't', fetch: slowFetch, timeoutMs: 20, submitTimeoutMs: 500 });
  assert.equal((await client.submit('/contact', {})).status, 202, 'het formulier wacht op de trage API');
  await assert.rejects(client.get('/reizen'), 'een leesverzoek breekt na de korte timeout af');
});
