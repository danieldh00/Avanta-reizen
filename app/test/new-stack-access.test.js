/**
 * Tests voor het CRM van deze app naast de nieuwe stack (`crm/new-stack-access.js`): alleen inloggen en Beheer open,
 * ook met hoofdletters, en alleen voor wie in het nieuwe CRM een actieve beheerder is. Met een nagebootste API en een
 * eigen schema.
 */
const test = require('node:test');
const assert = require('node:assert/strict');
const { createAdminCheck, isOpenPath, ANSWER_TTL_MS } = require('../src/crm/new-stack-access');

const DATABASE_URL = process.env.TEST_DATABASE_URL;
const SCHEMA = 'nieuwe_stack_test';
const API = 'http://api.test/api/public';
const SETUP_CODE = 'ABCDE-FGHJK-LMNPQ-RSTUV';
const PASSWORD = 'correct paard batterij';

test('paden: alleen inloggen en Beheer, zonder verschil in hoofdletters', () => {
  for (const path of ['/inloggen/', '/inloggen/code/', '/Beheer/back-ups/', '/beheer', '/tweestaps/', '/uitloggen/', '/wachtwoord/', '/installatie/']) assert.equal(isOpenPath(path), true, path);
  for (const path of ['/', '/Deelnemers/', '/deelnemers/', '/infobrieven/', '/deelnemerslijsten/3/', '/gebruikers/', '/beheerder/', '/export/beheer/', '//beheer/']) assert.equal(isOpenPath(path), false, path);
});

test('controle: antwoord een minuut bewaard, bij een storing het laatste antwoord, zonder antwoord toegang met een logregel', async () => {
  let time = 0;
  /** @type {any} */
  let answer = false;
  let calls = 0;
  const warnings = [];
  const errors = [];
  const check = createAdminCheck({
    isActiveAdmin: async () => { calls += 1; if (answer instanceof Error) throw answer; return answer; },
    appLog: { warn: (_source, message) => warnings.push(message), error: (_source, message) => errors.push(message) },
    now: () => time,
  });
  assert.equal(await check('A@example.nl'), false);
  answer = true;
  assert.equal(await check('a@example.nl'), false, 'binnen een minuut het bewaarde antwoord');
  assert.equal(calls, 1);
  time += ANSWER_TTL_MS;
  assert.equal(await check('a@example.nl'), true);

  answer = false;
  time += ANSWER_TTL_MS;
  assert.equal(await check('a@example.nl'), false);
  answer = new Error('weg');
  time += ANSWER_TTL_MS;
  assert.equal(await check('a@example.nl'), false, 'geblokkeerd blijft geblokkeerd bij een storing');
  assert.equal(await check('b@example.nl'), true, 'nooit een antwoord gehad: toegang');
  assert.equal(warnings.length, 2);
  assert.ok(warnings.every((message) => !message.includes('example.nl')), 'geen adres in het logboek');

  answer = Object.assign(new Error('druk'), { status: 429 });
  assert.equal(await check('c@example.nl'), false, 'een limiet die een bezoeker kan uitlokken geeft geen toegang');
  answer = Object.assign(new Error('token'), { status: 403 });
  assert.equal(await check('d@example.nl'), false, 'een weigering is geen storing');
  assert.equal(errors.length, 1);
  assert.match(errors[0], /site-token/);
});

test('CRM naast de nieuwe stack', { skip: !DATABASE_URL && 'TEST_DATABASE_URL ontbreekt' }, async (testContext) => {
  const { createDatabase } = require('../src/database/db');
  const { createApp } = require('../src/server');
  const { COOKIE_NAME } = require('../src/crm/auth');
  const admin = createDatabase(DATABASE_URL);
  await admin.query(`DROP SCHEMA IF EXISTS ${SCHEMA} CASCADE`);
  await admin.query(`CREATE SCHEMA ${SCHEMA}`);
  await admin.close();
  const url = new URL(/** @type {string} */ (DATABASE_URL));
  url.searchParams.set('options', `-c search_path=${SCHEMA}`);
  const db = createDatabase(url.toString());
  await db.migrate();

  let active = true;
  const asked = [];
  const fetchApi = async (address, init = {}) => {
    if (String(address) !== `${API}/beheerder-actief`) return { status: 404, ok: false, json: async () => null };
    asked.push({ body: JSON.parse(init.body), token: init.headers['X-Avanta-Site-Token'] });
    return { status: 200, ok: true, json: async () => ({ active }) };
  };
  let clock = Date.now();
  const app = createApp({ db, masterKey: Buffer.alloc(32, 9), setupCode: SETUP_CODE, now: () => clock, publicApi: { baseUrl: API, token: 'site-token', fetch: fetchApi } });
  const server = app.listen(0);
  const base = `http://127.0.0.1:${server.address().port}`;
  testContext.after(async () => {
    server.close();
    await db.query(`DROP SCHEMA IF EXISTS ${SCHEMA} CASCADE`);
    await db.close();
  });
  const request = async (path, init = {}) => {
    const response = await fetch(base + path, {
      method: init.form ? 'POST' : 'GET',
      headers: { ...(init.cookie ? { cookie: `${COOKIE_NAME}=${init.cookie}` } : {}), ...(init.form ? { 'content-type': 'application/x-www-form-urlencoded' } : {}) },
      body: init.form ? new URLSearchParams(init.form).toString() : undefined,
      redirect: 'manual',
    });
    const cookie = (response.headers.getSetCookie().find((value) => value.startsWith(`${COOKIE_NAME}=`)) || '').split(';')[0].split('=')[1] || '';
    return { status: response.status, text: await response.text(), cookie, location: response.headers.get('location') };
  };
  const login = (email) => request('/app/inloggen/', { form: { email, password: PASSWORD } });

  const setup = await request('/app/installatie/', { form: { code: SETUP_CODE, name: 'Beheer', email: 'beheer@example.nl', password: PASSWORD, password2: PASSWORD } });
  assert.equal(setup.location, '/app/beheer/');
  await db.query("INSERT INTO users (email, name, role, password_hash) SELECT 'kantoor@example.nl', 'Kantoor', 'kantoor', password_hash FROM users");

  await testContext.test('een actieve beheerder komt in Beheer; elk verhuisd scherm geeft 404', async () => {
    const session = await login('beheer@example.nl');
    assert.equal(session.location, '/app/beheer/');
    assert.equal((await request('/app/beheer/', { cookie: session.cookie })).status, 200);
    for (const path of ['/app/Deelnemers/', '/app/Betalingen/', '/app/infobrieven/', '/APP/gebruikers/', '/app/Aanmeldingen/export.xlsx']) {
      assert.equal((await request(path, { cookie: session.cookie })).status, 404, path);
    }
    assert.equal((await request('/app/deelnemerslijsten/1/', { cookie: session.cookie, form: { x: '1' } })).status, 404);
    assert.deepEqual(asked[0], { body: { email: 'beheer@example.nl' }, token: 'site-token' });
  });

  await testContext.test('geblokkeerd in het nieuwe CRM: binnen een minuut uitgelogd, en opnieuw inloggen helpt niet', async () => {
    const session = await login('beheer@example.nl');
    active = false;
    clock += ANSWER_TTL_MS;
    const refused = await request('/app/Beheer/', { cookie: session.cookie });
    assert.equal(refused.status, 403);
    assert.match(refused.text, /alleen voor actieve beheerders/);
    assert.equal((await request('/app/beheer/', { cookie: session.cookie })).status, 303, 'de sessie is weg');
    const again = await login('beheer@example.nl');
    assert.equal((await request('/app/beheer/', { cookie: again.cookie })).status, 403);
    assert.equal((await db.query("SELECT count(*)::int AS count FROM audit_log WHERE action = 'inloggen.geweigerd'"))[0].count, 2);
    active = true;
  });

  await testContext.test('een andere rol komt er niet in, zonder vraag aan de API', async () => {
    const before = asked.length;
    const session = await login('kantoor@example.nl');
    assert.equal((await request('/app/wachtwoord/', { cookie: session.cookie })).status, 403);
    assert.equal(asked.length, before);
  });
});
