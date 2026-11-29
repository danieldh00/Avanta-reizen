// @ts-check
/**
 * Typecontrole op de JSDoc (`npm run typecheck`), in twee stappen:
 * 1. `tsc` met `tsconfig.json`: moet foutloos zijn.
 * 2. `tsc` met daarbovenop `noImplicitAny` (de laatste stap naar `strict`, SC07): per bestand mag het aantal meldingen
 *    niet hoger worden dan in `typecheck-baseline.json`. Een nieuw bestand begint op nul. Daalt het aantal in een
 *    bestand, dan legt `npm run typecheck:update` de nieuwe grens vast; zo gaat de grens alleen omlaag.
 * Staat de grens overal op nul, dan kan `noImplicitAny` (of `strict: true`) gewoon aan in `tsconfig.json` en verdwijnt
 * de tweede stap.
 */

const fs = require('node:fs');
const path = require('node:path');
const { spawnSync } = require('node:child_process');

const APP_DIR = path.join(__dirname, '..');
const BASELINE_FILE = path.join(APP_DIR, 'typecheck-baseline.json');
const TSC = path.join(APP_DIR, 'node_modules', 'typescript', 'bin', 'tsc');

/**
 * Telt de meldingen van `tsc` per bestand.
 * @param {string} output Uitvoer van `tsc --pretty false`.
 * @returns {Record<string, number>} Aantal meldingen per bestand (pad zoals `tsc` het geeft, met `/`).
 */
function countErrorsPerFile(output) {
  /** @type {Record<string, number>} */
  const counts = {};
  for (const line of String(output || '').split(/\r?\n/)) {
    const match = /^(.+?)\(\d+,\d+\): error TS\d+:/.exec(line);
    if (!match) continue;
    const file = match[1].replace(/\\/g, '/');
    counts[file] = (counts[file] || 0) + 1;
  }
  return counts;
}

/**
 * Vergelijkt de meldingen per bestand met de grens.
 * @param {Record<string, number>} baseline Grens per bestand (ontbrekend = 0).
 * @param {Record<string, number>} counts Huidige meldingen per bestand.
 * @returns {{worse: Array<{file: string, count: number, limit: number}>, better: Array<{file: string, count: number, limit: number}>}}
 *   Bestanden boven de grens, en bestanden eronder (de grens kan omlaag).
 */
function compareWithBaseline(baseline, counts) {
  const files = [...new Set([...Object.keys(baseline), ...Object.keys(counts)])].sort();
  const worse = [];
  const better = [];
  for (const file of files) {
    const count = counts[file] || 0;
    const limit = baseline[file] || 0;
    if (count > limit) worse.push({ file, count, limit });
    else if (count < limit) better.push({ file, count, limit });
  }
  return { worse, better };
}

/**
 * Maakt de grens van de huidige stand: alleen bestanden met meldingen, op naam gesorteerd.
 * @param {Record<string, number>} counts Meldingen per bestand.
 * @returns {Record<string, number>} De nieuwe grens.
 */
function baselineFrom(counts) {
  return Object.fromEntries(Object.keys(counts).sort().filter((file) => counts[file] > 0).map((file) => [file, counts[file]]));
}

/**
 * Draait `tsc` met extra opties.
 * @param {string[]} extra Extra opties.
 * @returns {{status: number, output: string}} Afsluitcode en uitvoer (stdout en stderr samen).
 */
function runTsc(extra) {
  const result = spawnSync(process.execPath, [TSC, '-p', 'tsconfig.json', '--pretty', 'false', ...extra], { cwd: APP_DIR, encoding: 'utf8' });
  return { status: result.status === null ? 1 : result.status, output: `${result.stdout || ''}${result.stderr || ''}` };
}

/**
 * Leest de grens.
 * @returns {Record<string, number>} Grens per bestand (leeg als het bestand ontbreekt).
 */
function readBaseline() {
  if (!fs.existsSync(BASELINE_FILE)) return {};
  return JSON.parse(fs.readFileSync(BASELINE_FILE, 'utf8'));
}

/**
 * Schrijft de grens.
 * @param {Record<string, number>} baseline Grens per bestand.
 * @returns {void}
 */
function writeBaseline(baseline) {
  fs.writeFileSync(BASELINE_FILE, `${JSON.stringify(baseline, null, 2)}\n`);
}

/**
 * Voert beide stappen uit.
 * @param {{update?: boolean, run?: (extra: string[]) => {status: number, output: string},
 *   read?: () => Record<string, number>, write?: (baseline: Record<string, number>) => void,
 *   log?: (text: string) => void}} [options] `update`: de grens vastleggen; de rest is voor de tests.
 * @returns {number} Afsluitcode: 0 als alles klopt.
 */
function runTypecheck(options = {}) {
  const run = options.run || runTsc;
  const read = options.read || readBaseline;
  const write = options.write || writeBaseline;
  const log = options.log || ((text) => console.log(text));
  const plain = run([]);
  if (plain.status !== 0) {
    log(plain.output.trim());
    log('Typecontrole mislukt (zie hierboven).');
    return 1;
  }
  const counts = countErrorsPerFile(run(['--noImplicitAny']).output);
  const total = Object.values(counts).reduce((sum, count) => sum + count, 0);
  if (options.update) {
    write(baselineFrom(counts));
    log(`Grens voor noImplicitAny vastgelegd: ${total} meldingen in ${Object.keys(counts).length} bestanden.`);
    return 0;
  }
  const { worse, better } = compareWithBaseline(read(), counts);
  for (const entry of worse) log(`${entry.file}: ${entry.count} meldingen zonder type (grens ${entry.limit}). Geef de nieuwe code een type in JSDoc.`);
  if (worse.length) {
    log('Meer meldingen voor noImplicitAny dan de grens. Zie ze met: npx tsc -p tsconfig.json --noImplicitAny');
    return 1;
  }
  if (better.length) log(`Minder meldingen zonder type in ${better.length} bestand(en): leg de lagere grens vast met npm run typecheck:update.`);
  log(`Typecontrole in orde (noImplicitAny: ${total} meldingen, binnen de grens).`);
  return 0;
}

if (require.main === module) process.exitCode = runTypecheck({ update: process.argv.includes('--update') });

module.exports = { countErrorsPerFile, compareWithBaseline, baselineFrom, runTypecheck };
