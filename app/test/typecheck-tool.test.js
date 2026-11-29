// Tests van tools/typecheck.js: tellen per bestand, vergelijken met de grens en de afsluitcode (zonder echte tsc).
const test = require('node:test');
const assert = require('node:assert/strict');
const { countErrorsPerFile, runProblem, compareWithBaseline, baselineFrom, runTypecheck } = require('../tools/typecheck');

const OUTPUT = [
  "src/a.js(1,2): error TS7006: Parameter 'row' implicitly has an 'any' type.",
  "src/a.js(3,4): error TS7053: Element implicitly has an 'any' type.",
  "src\\b.js(5,6): error TS7006: Parameter 'req' implicitly has an 'any' type.",
  'Found 3 errors.',
].join('\n');

test('countErrorsPerFile telt de meldingen per bestand; meldingen zonder bestand apart', () => {
  assert.deepEqual(countErrorsPerFile(OUTPUT), { counts: { 'src/a.js': 2, 'src/b.js': 1 }, general: [] });
  assert.deepEqual(countErrorsPerFile(''), { counts: {}, general: [] });
  assert.deepEqual(countErrorsPerFile("error TS5023: Unknown compiler option '--foo'."), { counts: {}, general: ["error TS5023: Unknown compiler option '--foo'."] });
});

test('runProblem: alleen afsluitcode 0 zonder meldingen of 2 met meldingen in bestanden is bruikbaar', () => {
  assert.equal(runProblem({ status: 0 }, { counts: {}, general: [] }), '');
  assert.equal(runProblem({ status: 2 }, { counts: { 'src/a.js': 1 }, general: [] }), '');
  assert.equal(runProblem({ status: 1 }, { counts: { 'src/a.js': 1 }, general: [] }), '');
  assert.match(runProblem({ status: 1 }, { counts: {}, general: [] }), /afsluitcode 1/);
  assert.match(runProblem({ status: 3 }, { counts: { 'src/a.js': 1 }, general: [] }), /afsluitcode 3/);
  assert.match(runProblem({ status: 2 }, { counts: {}, general: [] }), /afsluitcode 2/, 'meldingen beloofd maar niets geteld');
  assert.match(runProblem({ status: 1 }, { counts: {}, general: ['error TS5023: x'] }), /zonder bestand/);
});

test('compareWithBaseline: hoger is fout, lager kan omlaag, een nieuw bestand begint op nul', () => {
  const { worse, better } = compareWithBaseline({ 'src/a.js': 3, 'src/b.js': 1, 'src/weg.js': 2 }, { 'src/a.js': 2, 'src/b.js': 1, 'src/nieuw.js': 1 });
  assert.deepEqual(worse, [{ file: 'src/nieuw.js', count: 1, limit: 0 }]);
  assert.deepEqual(better, [{ file: 'src/a.js', count: 2, limit: 3 }, { file: 'src/weg.js', count: 0, limit: 2 }]);
});

test('baselineFrom bewaart alleen bestanden met meldingen, gesorteerd', () => {
  assert.deepEqual(Object.keys(baselineFrom({ 'src/z.js': 1, 'src/a.js': 2, 'src/leeg.js': 0 })), ['src/a.js', 'src/z.js']);
});

test('runTypecheck: afsluitcode en meldingen per situatie', () => {
  const logs = [];
  const log = (text) => logs.push(text);
  const run = (plainStatus) => (extra) => (extra.length ? { status: 2, output: OUTPUT } : { status: plainStatus, output: plainStatus ? 'src/c.js(1,1): error TS2322: fout' : '' });

  assert.equal(runTypecheck({ run: run(1), read: () => ({}), log }), 1, 'gewone typefout');
  assert.match(logs.join('\n'), /Typecontrole mislukt/);

  logs.length = 0;
  assert.equal(runTypecheck({ run: run(0), read: () => ({ 'src/a.js': 2, 'src/b.js': 1 }), log }), 0, 'precies de grens');
  assert.match(logs.at(-1), /3 meldingen, precies de grens/);

  logs.length = 0;
  assert.equal(runTypecheck({ run: run(0), read: () => ({ 'src/a.js': 1, 'src/b.js': 1 }), log }), 1, 'boven de grens');
  assert.match(logs.join('\n'), /src\/a\.js: 2 meldingen zonder type \(grens 1\)/);

  logs.length = 0;
  assert.equal(runTypecheck({ run: run(0), read: () => ({ 'src/a.js': 5, 'src/b.js': 1 }), log }), 1, 'onder de grens: eerst vastleggen');
  assert.match(logs.join('\n'), /typecheck:update/);

  logs.length = 0;
  const crashed = (extra) => (extra.length ? { status: 1, output: 'Error: Cannot find module typescript' } : { status: 0, output: '' });
  assert.equal(runTypecheck({ run: crashed, read: () => ({}), log }), 1, 'tweede run gecrasht');
  assert.match(logs.join('\n'), /niet uitgevoerd/);
  let wrote = false;
  assert.equal(runTypecheck({ run: crashed, update: true, write: () => { wrote = true; }, log }), 1, 'geen grens wegschrijven na een crash');
  assert.equal(wrote, false);

  let raised = false;
  logs.length = 0;
  assert.equal(runTypecheck({ run: run(0), update: true, read: () => ({ 'src/a.js': 1, 'src/b.js': 1 }), write: () => { raised = true; }, log }), 1, 'boven de grens: niet vastleggen');
  assert.equal(raised, false, 'de grens gaat nooit omhoog');
  assert.match(logs.join('\n'), /alleen omlaag/);

  let written = null;
  assert.equal(runTypecheck({ run: run(0), update: true, read: () => ({ 'src/a.js': 5, 'src/b.js': 1 }), write: (baseline) => { written = baseline; }, log }), 0, 'lagere grens vastleggen');
  assert.deepEqual(written, { 'src/a.js': 2, 'src/b.js': 1 });
});

test('de echte typecontrole van de app blijft binnen de grens', () => {
  const logs = [];
  assert.equal(runTypecheck({ log: (text) => logs.push(text) }), 0, logs.join('\n'));
});
