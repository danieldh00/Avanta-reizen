/**
 * Tests voor de vangrails van de nieuwe stack (`tools/stack-guards.js`): elke regel vangt een overtreding en laat
 * het toegestane geval door, en de repository zelf is schoon.
 */
const test = require('node:test');
const assert = require('node:assert/strict');
const guards = require('../tools/stack-guards.js');

test('frontend: fetch alleen in src/api/http.ts, niet in tests meegeteld', () => {
  assert.equal(guards.checkFile('frontend/src/views/X.vue', 'const r = await fetch("/api/x");').length, 1);
  assert.deepEqual(guards.checkFile('frontend/src/api/http.ts', 'return fetch(path, init);'), []);
  assert.deepEqual(guards.checkFile('frontend/src/api/first-load-prefetch.ts', 'const request = fetch(path, init);'), []);
  assert.equal(guards.checkFile('frontend/src/api/other-prefetch.ts', 'fetch(url);').length, 1);
  assert.deepEqual(guards.checkFile('frontend/src/api/__tests__/http.test.ts', 'vi.stubGlobal("fetch", fetch(1));'), []);
  assert.deepEqual(guards.checkFile('frontend/src/views/X.vue', 'refetch(); prefetch(); this.fetch()'), []);
  for (const call of ['window.fetch("/api/x")', 'globalThis.fetch(url)', 'self.fetch(url)']) {
    assert.equal(guards.checkFile('frontend/src/a.ts', call).length, 1, call);
  }
});

test('frontend: geen axios', () => {
  assert.equal(guards.checkFile('frontend/package.json', '"axios": "1.0.0"').length, 1);
  assert.equal(guards.checkFile('frontend/src/a.ts', "import axios from 'axios';").length, 1);
});

test('backend: env() alleen in config/', () => {
  assert.equal(guards.checkFile('backend/app/Http/X.php', "$key = env('APP_KEY');").length, 1);
  assert.deepEqual(guards.checkFile('backend/config/app.php', "'key' => env('APP_KEY'),"), []);
  assert.deepEqual(guards.checkFile('backend/app/X.php', '$this->env(); app()->environment();'), []);
});

test('backend: routes/web.php is niet toegestaan', () => {
  assert.equal(guards.checkStructure(['backend/routes/web.php']).length, 1);
  assert.deepEqual(guards.checkStructure(['backend/routes/api.php']), []);
});

test('IP-adressen: echte adressen afgekeurd, loopback, 0.0.0.0 en versies toegestaan', () => {
  assert.equal(guards.checkFile('backend/config/x.php', "'host' => '192.168.1.20',").length, 1);
  assert.equal(guards.checkFile('frontend/vite.config.ts', "target: 'http://10.0.0.5:8000'").length, 1);
  assert.deepEqual(guards.checkFile('frontend/vite.config.ts', "'http://127.0.0.1:8000'"), []);
  assert.deepEqual(guards.checkFile('backend/config/x.php', "'listen' => '0.0.0.0',"), []);
  assert.deepEqual(guards.checkFile('backend/composer.json', '"version": "v1.2.3.4"'), []);
  assert.deepEqual(guards.checkFile('backend/x.txt', '999.1.1.1'), []);
  assert.deepEqual(guards.checkFile('backend/tests/Feature/X.php', "'REMOTE_ADDR' => '203.0.113.9'"), []);
});

test('modelnamen afgekeurd in de nieuwe stack en de docs ervan', () => {
  const name = ['claude', 'son' + 'net', '9'].join('-');
  assert.equal(guards.checkFile('docs/adr/0001-x.md', `Gebouwd met ${name}.`).length, 1);
  assert.equal(guards.checkFile('docs/stand/2.A1-instellingen.md', `Gebouwd met ${name}.`).length, 1);
  assert.equal(guards.checkFile('frontend/src/a.ts', `// ${'Hai' + 'ku'} 5 wrote this`).length, 1);
  assert.deepEqual(guards.checkFile('app/src/x.js', name), [], 'de oude app valt buiten deze vangrail');
  assert.deepEqual(guards.checkFile('frontend/src/a.ts', '// Claude Code review'), []);
});

test('de repository zelf voldoet aan de vangrails', () => {
  assert.deepEqual(guards.checkRepository(), []);
});
