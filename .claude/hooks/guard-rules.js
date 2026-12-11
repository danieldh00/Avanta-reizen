/**
 * Regels van de PreToolUse-hook (`guard.js`): vangt overtredingen van de harde regels uit `CLAUDE.md` af vóórdat
 * Claude een commando draait of een bestand schrijft. CI en de tests bewaken dezelfde regels; deze hook geeft alleen
 * eerder een melding. Los van `guard.js`, zodat `tests/claude-hooks.test.js` de regels zonder stdin kan testen.
 */
'use strict';

const { execFileSync, spawnSync } = require('node:child_process');

/** Verboden projectnamen, in stukken geschreven (zelfde lijst als `tests/geen-andere-projecten.test.js`). */
const FORBIDDEN_NAMES = [['aqua', 'tech']];
const FORBIDDEN_PATTERNS = FORBIDDEN_NAMES.map((parts) => new RegExp(parts.join('[\\s_-]?'), 'i'));
/** Migraties van de oude app (`NNN-naam.js`) en van de nieuwe backend (`NNNN_naam.php`). */
const MIGRATION_FILE = /^(app\/src\/database\/migrations\/\d{3}-[^/]+\.js|backend\/database\/migrations\/\d{4}_[^/]+\.php)$/;
/** Mappen waarvan een wijziging releasenotes nodig heeft (zelfde lijst als PRODUCT_FOLDERS in tools/release-notes.js). */
const PRODUCT_FOLDERS = ['app/', 'backend/', 'frontend/'];

/**
 * Controleert een shell-commando.
 * @param {string} command Het commando dat Claude wil draaien.
 * @returns {string | null} Reden om te weigeren, of null als het mag.
 */
function checkCommand(command) {
  if (/\bpkill\b[^|;&]*\s(-[a-z0-9]*f|--full\b)/.test(command)) {
    return 'Nooit `pkill -f` in de cloud-sandbox (CLAUDE.md, Harde regels). Stop een testserver op poortnummer: kill $(lsof -ti tcp:<poort>).';
  }
  if (/\bgit\s+push\b[^|;&]*\s(origin\s+)?(\+?main|HEAD:main)\b/.test(command)) {
    return 'Nooit rechtstreeks naar main pushen (CLAUDE.md, Branchmodel). Push naar je eigen claude/-branch en open een PR.';
  }
  return null;
}

/**
 * Zoekt een verboden projectnaam in een stuk tekst.
 * @param {string} text Tekst of pad.
 * @returns {boolean} Waar als er een verboden naam in staat.
 */
function hasForbiddenName(text) {
  return FORBIDDEN_PATTERNS.some((pattern) => pattern.test(text));
}

/**
 * Kijkt of een bestand al op origin/main staat (een migratie op main verandert nooit meer).
 * @param {string} relativePath Pad vanaf de root van de repo.
 * @param {string} projectDir Root van de repo.
 * @returns {boolean} Waar als het bestand op origin/main bestaat.
 */
function existsOnMain(relativePath, projectDir) {
  try {
    execFileSync('git', ['cat-file', '-e', `origin/main:${relativePath}`], { cwd: projectDir, stdio: 'ignore' });
    return true;
  } catch {
    return false;
  }
}

/**
 * Controleert een schrijfactie op een bestand.
 * @param {{relativePath: string, newText: string, oldText?: string}} change Pad vanaf de root, nieuwe tekst en
 *   (bij Edit) de te vervangen tekst.
 * @param {{existsOnMain?: (relativePath: string) => boolean}} [options] Te vervangen controle op main (voor tests).
 * @returns {string | null} Reden om te weigeren, of null als het mag.
 */
function checkFileChange(change, options = {}) {
  const { relativePath, newText, oldText = '' } = change;
  if (relativePath === 'app/CHANGELOG.md') {
    return 'app/CHANGELOG.md wordt na het mergen automatisch bijgewerkt. Schrijf releasenotes in changes/<naam>.md (changes/README.md).';
  }
  if (relativePath === 'app/package.json' && /"version"\s*:/.test(newText + oldText)) {
    return 'Het versienummer in app/package.json gaat automatisch via release.yml; een PR verandert het niet.';
  }
  if (relativePath === 'backend/routes/web.php') {
    return 'De backend is een pure JSON-API: geen routes/web.php. Zet routes in app/Domains/<Onderwerp>/<onderwerp>-routes.php (backend/CLAUDE.md).';
  }
  if (MIGRATION_FILE.test(relativePath)) {
    const onMain = options.existsOnMain ?? (() => false);
    if (onMain(relativePath)) {
      return `${relativePath} staat al op main; een migratie op main verandert nooit meer. Maak een nieuwe migratie met het volgende nummer.`;
    }
  }
  if (hasForbiddenName(relativePath) || hasForbiddenName(newText)) {
    return 'Geen verwijzingen naar andere projecten in de bestanden van deze repo (CLAUDE.md, Harde regels).';
  }
  return null;
}

/**
 * Geeft de bestanden die de branch ten opzichte van origin/main wijzigt (vastgelegd en nog niet vastgelegd).
 * @param {string} projectDir Root van de repo.
 * @returns {string[]} Paden vanaf de root.
 */
function changedFilesSinceMain(projectDir) {
  const run = (args) => execFileSync('git', args, { cwd: projectDir, encoding: 'utf8' }).split('\n').filter(Boolean);
  try {
    return [...new Set([...run(['diff', '--name-only', '--diff-filter=AM', 'origin/main...HEAD']), ...run(['diff', '--name-only', 'HEAD'])])];
  } catch {
    return [];
  }
}

/**
 * Draait de controle van de releasenotes (`tools/release-notes.js --check`).
 * @param {string} projectDir Root van de repo.
 * @returns {string | null} Foutmelding van de controle, of null als hij slaagt.
 */
function runReleaseNotesCheck(projectDir) {
  const result = spawnSync(process.execPath, ['tools/release-notes.js', '--check'], { cwd: projectDir, encoding: 'utf8' });
  return result.status === 0 ? null : `${result.stdout}${result.stderr}`.trim();
}

/**
 * Controle vóór `git push`: wijzigt de branch iets in app/, backend/ of frontend/, dan hoort er een fragment in changes/ bij en moeten alle
 * fragmenten kloppen. Bewust zonder releasenotes (label `geen-releasenotes`): zet `AVANTA_GEEN_RELEASENOTES=1` voor
 * het commando.
 * @param {string} command Het shell-commando.
 * @param {{changedFiles: () => string[], releaseNotesCheck: () => string | null}} sources Bronnen (te vervangen in tests).
 * @returns {string | null} Reden om te weigeren, of null als het mag.
 */
function checkPush(command, sources) {
  if (!/\bgit\s+push\b/.test(command) || /\bAVANTA_GEEN_RELEASENOTES=1\b/.test(command)) return null;
  const files = sources.changedFiles();
  const touchesApp = files.some((file) => !file.endsWith('.md') && PRODUCT_FOLDERS.some((folder) => file.startsWith(folder)));
  const hasFragment = files.some((file) => /^changes\/(?!README\.md$)[^/]+\.md$/.test(file));
  if (touchesApp && !hasFragment) {
    return 'Deze branch wijzigt app/, backend/ of frontend/ maar heeft geen releasenotes. Voeg changes/<naam>.md toe (changes/README.md). Bewust zonder (label geen-releasenotes)? Zet AVANTA_GEEN_RELEASENOTES=1 voor het commando.';
  }
  if (hasFragment) {
    const error = sources.releaseNotesCheck();
    if (error) return `De releasenotes kloppen niet (node tools/release-notes.js --check):\n${error}`;
  }
  return null;
}

module.exports = { checkCommand, checkFileChange, checkPush, changedFilesSinceMain, existsOnMain, hasForbiddenName, runReleaseNotesCheck };
