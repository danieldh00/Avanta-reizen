/**
 * Tests voor tools/release-tags.js: hoofdstukken lezen, ontbrekende versies bepalen en de commit per versie vinden.
 */
const test = require('node:test');
const assert = require('node:assert/strict');
const { compareVersions, readChapters, missingVersions, commitsByVersion } = require('../tools/release-tags.js');

test('compareVersions vergelijkt als getallen', () => {
  assert.ok(compareVersions('1.10.0', '1.9.9') > 0);
  assert.ok(compareVersions('1.6.7', '1.7.0') < 0);
  assert.equal(compareVersions('1.7.0', '1.7.0'), 0);
});

test('readChapters geeft titel en tekst per versie, zonder de tekst van een ander kopje', () => {
  const chapters = readChapters('# Changelog\n\n## 1.1.0 — 2026-12-28 — Nieuw\n\n- Punt\n\n### Details\ntekst\n\n## Eerder\n\noud\n\n## 1.0.9 — 2026-12-27 — Oud\n\nx\n');
  assert.deepEqual([...chapters.keys()], ['1.1.0', '1.0.9']);
  assert.deepEqual(chapters.get('1.1.0'), { title: '1.1.0 — 2026-12-28 — Nieuw', body: '- Punt\n\n### Details\ntekst' });
  assert.equal(chapters.get('1.0.9').body, 'x');
});

test('missingVersions: gaten en nieuwe versies, niets van vóór de eerste tag', () => {
  assert.deepEqual(missingVersions(['1.1.0', '1.0.10', '1.0.9', '1.0.8', '0.9.0'], ['v1.0.8', 'v1.0.10', 'los']), ['1.0.9', '1.1.0']);
  assert.deepEqual(missingVersions(['1.0.1', '1.0.0'], ['v1.0.0', 'v1.0.1']), []);
  assert.deepEqual(missingVersions(['1.0.1', '1.0.0'], []), ['1.0.1']);
});

test('commitsByVersion: de eerste commit die het kopje toevoegt telt, ook bij twee versies in één commit', () => {
  const first = 'a'.repeat(40);
  const second = 'b'.repeat(40);
  const log = `commit ${first}\n+## 1.0.1 — 2026-01-01 — A\n+## 1.0.2 — 2026-01-01 — B\ncommit ${second}\n-## 1.0.1 — 2026-01-01 — A\n+## 1.0.1 — 2026-01-01 — A beter\n+## 1.0.3 — 2026-01-02 — C\n`;
  assert.deepEqual(Object.fromEntries(commitsByVersion(log)), { '1.0.1': first, '1.0.2': first, '1.0.3': second });
});
