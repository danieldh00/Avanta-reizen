#!/usr/bin/env node
/**
 * Vangrails voor de nieuwe stack (backend/, frontend/): regels uit de ADR's en de opdracht die geen linter dekt.
 * Draait in CI als job `guards` (.github/workflows/guards.yml) en als test (tests/stack-guards.test.js).
 *
 * Gebruik: node tools/stack-guards.js   (meldt elke overtreding als `pad:regel  regel`, exitcode 1 bij een vondst)
 *
 * Regels:
 * - frontend: alleen src/api/http.ts roept `fetch(` aan (plus src/api/first-load-prefetch.ts: de eerste verzoeken van
 *   een pagina, die al starten voordat de hoofdbundel er is); geen axios (één API-client, ADR 0001).
 * - backend: geen routes/web.php (pure JSON-API); `env(` alleen in config/ (anders werkt config:cache niet).
 * - backend en frontend: geen IPv4-adressen behalve loopback en 0.0.0.0 (geen hostnamen of IP's in de repo).
 * - nieuwe stack en de bijbehorende docs: geen namen of ID's van taalmodellen.
 */
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');

const REPO_ROOT = path.resolve(__dirname, '..');
const BINARY_FILE = /\.(png|jpe?g|webp|gif|ico|svg|woff2?|ttf|otf|pdf|xlsx|zip|lock)$/i;
const TEST_FILE = /(^|\/)(__tests__|tests)\//;

/** De enige bestanden van de SPA die `fetch(` aanroepen: de API-client en de eerste verzoeken van een pagina. */
const FETCH_ALLOWED = new Set(['frontend/src/api/http.ts', 'frontend/src/api/first-load-prefetch.ts']);

/** IPv4-adres; loopback (127.x) en 0.0.0.0 zijn toegestaan. Versienummers met vier delen worden uitgesloten via de context. */
const IPV4 = /(?<![\w.])(\d{1,3})\.(\d{1,3})\.(\d{1,3})\.(\d{1,3})(?![\w.])/g;
/** Modelnamen; de woorden staan in stukken zodat dit bestand zichzelf niet raakt. */
const MODEL_NAME = new RegExp(['claude-(op', 'us|son', 'net|hai', 'ku|fab', 'le)', '|\\b(Op', 'us|Son', 'net|Hai', 'ku|Fab', 'le) \\d'].join(''));

/**
 * Een regel uit de vangrails.
 * @typedef {{id: string, message: string, appliesTo: (file: string) => boolean, check: (line: string, file: string) => boolean}} Rule
 */

/** @type {Rule[]} */
const RULES = [
  {
    id: 'frontend-fetch',
    message: 'roep fetch alleen aan in frontend/src/api/http.ts (gebruik api.request)',
    appliesTo: (file) => file.startsWith('frontend/src/') && !FETCH_ALLOWED.has(file) && !TEST_FILE.test(file),
    check: (line) => /(?<![\w$.])fetch\(|\b(?:window|globalThis|self)\.fetch\(/.test(line),
  },
  {
    id: 'frontend-axios',
    message: 'geen axios: gebruik api.request uit frontend/src/api/http.ts',
    appliesTo: (file) => file.startsWith('frontend/') && !file.includes('node_modules/') && /\.(ts|vue|json)$/.test(file),
    check: (line) => /['"]axios['"]/.test(line),
  },
  {
    id: 'backend-env',
    message: 'lees env() alleen in backend/config/; gebruik elders config()',
    appliesTo: (file) => /^backend\/(app|routes|database|bootstrap)\//.test(file) && file.endsWith('.php'),
    check: (line) => /(?<![\w>:$])env\(/.test(line),
  },
  {
    id: 'ip-address',
    message: 'geen IP-adressen in de repo (alleen 127.x en 0.0.0.0); zet adressen in env of secrets',
    appliesTo: (file) => /^(backend|frontend)\//.test(file) && !TEST_FILE.test(file),
    check: (line) => [...line.matchAll(IPV4)].some((match) => isRealAddress(match)),
  },
  {
    id: 'model-name',
    message: 'geen namen of ID\'s van taalmodellen in code of docs',
    appliesTo: (file) => /^(backend|frontend|ops)\//.test(file) || /^docs\/(adr\/|stand\/|STAND\.md|GITHUB-INSTELLINGEN\.md)/.test(file),
    check: (line) => MODEL_NAME.test(line),
  },
];

/**
 * Of een gevonden reeks van vier getallen een echt, niet-lokaal IPv4-adres is.
 * @param {RegExpMatchArray} match Treffer van IPV4.
 * @returns {boolean} true bij een adres dat niet in de repo hoort.
 */
function isRealAddress(match) {
  const parts = match.slice(1, 5).map(Number);
  if (parts.some((part) => part > 255)) return false;
  if (parts[0] === 127) return false;
  if (parts.every((part) => part === 0)) return false;
  // Een versienummer als "v1.2.3.4" of "version 1.2.3.4" is geen adres.
  const before = (match.input ?? '').slice(Math.max(0, (match.index ?? 0) - 9), match.index);
  return !/(v|version\s*|versie\s*)$/i.test(before);
}

/**
 * Bestanden in git die de vangrails moeten bekijken.
 * @param {string} root Map van de repository.
 * @returns {string[]} Paden ten opzichte van de repository.
 */
function trackedFiles(root = REPO_ROOT) {
  return execFileSync('git', ['ls-files', '-z'], { cwd: root, encoding: 'utf8' }).split('\0').filter(Boolean);
}

/**
 * Controleert de inhoud van één bestand.
 * @param {string} file Pad ten opzichte van de repository.
 * @param {string} text Inhoud.
 * @returns {string[]} Overtredingen als `pad:regel  melding`.
 */
function checkFile(file, text) {
  const rules = RULES.filter((rule) => rule.appliesTo(file));
  if (rules.length === 0) return [];
  const problems = [];
  text.split('\n').forEach((line, index) => {
    for (const rule of rules) {
      if (rule.check(line, file)) problems.push(`${file}:${index + 1}  ${rule.message} [${rule.id}]`);
    }
  });
  return problems;
}

/**
 * Controleert de bestandsstructuur (bestanden die er niet mogen zijn).
 * @param {string[]} files Paden ten opzichte van de repository.
 * @returns {string[]} Overtredingen.
 */
function checkStructure(files) {
  return files.includes('backend/routes/web.php')
    ? ['backend/routes/web.php  de backend is een pure JSON-API: geen web-routes [backend-web-routes]']
    : [];
}

/**
 * Loopt de hele repository na.
 * @param {string} root Map van de repository.
 * @returns {string[]} Alle overtredingen.
 */
function checkRepository(root = REPO_ROOT) {
  const files = trackedFiles(root);
  const problems = checkStructure(files);
  for (const file of files) {
    if (BINARY_FILE.test(file)) continue;
    let text;
    try {
      text = fs.readFileSync(path.join(root, file), 'utf8');
    } catch {
      continue; // in git maar lokaal verwijderd
    }
    problems.push(...checkFile(file, text));
  }
  return problems;
}

if (require.main === module) {
  const problems = checkRepository();
  if (problems.length) {
    console.error(`Vangrails nieuwe stack: ${problems.length} overtreding(en)\n${problems.join('\n')}`);
    process.exit(1);
  }
  console.log('Vangrails nieuwe stack: geen overtredingen.');
}

module.exports = { RULES, checkFile, checkStructure, checkRepository, isRealAddress };
