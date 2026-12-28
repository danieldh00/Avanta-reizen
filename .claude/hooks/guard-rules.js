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

/** Woorden die vóór het eigenlijke commando kunnen staan (`then git push`, `sudo pkill`). */
const COMMAND_PREFIXES = new Set(['if', 'then', 'else', 'elif', 'do', 'while', 'until', '!', '{', 'time', 'sudo', 'env', 'command', 'exec', 'nohup', 'timeout', 'nice', 'ionice', 'xargs', 'setsid', 'stdbuf']);
/** Opties van die hulpprogramma's die een los volgend woord als waarde nemen (`sudo -u root`, `xargs -n 1`). */
const PREFIX_VALUE_OPTIONS = new Set(['-u', '-g', '-h', '-p', '-C', '-S', '-n', '-c', '-k', '-s', '-I', '-L', '-P', '-d', '-a', '-E', '-i', '-o', '-e',
  '--user', '--group', '--unset', '--chdir', '--signal', '--kill-after', '--adjustment', '--max-args', '--max-procs', '--delimiter', '--arg-file']);
/** Opties hierboven die bij een ander hulpprogramma juist zonder waarde staan (`env -i`, `sudo -n`, `sudo -E`). */
const PREFIX_FLAGS = { sudo: new Set(['-n', '-E', '-S', '-i', '-s', '-k', '-P']), env: new Set(['-i']), command: new Set(['-p']), exec: new Set(['-c']), time: new Set(['-p', '-a']), xargs: new Set(['-p', '-e', '-i']), setsid: new Set(['-c']) };
/** Opties van `git` zelf en van `git push` die een los volgend woord als waarde nemen. */
const GIT_VALUE_OPTIONS = new Set(['-C', '-c', '--git-dir', '--work-tree', '--namespace', '--exec-path']);
const PUSH_VALUE_OPTIONS = new Set(['-o', '--push-option', '--receive-pack', '--exec', '--repo']);

/**
 * Splitst een shelltekst in losse commando's met hun woorden. Houdt rekening met aanhalingstekens, regeleinden en
 * scheidingstekens, en slaat commentaar en de tekst van een heredoc over: een commitbericht of zoekterm waarin
 * `git push` staat is geen push. Een commando in `bash -c '…'` of in `"$(…)"` telt wel mee.
 * @param {string} text Het shell-commando.
 * @returns {string[][]} Per commando de woorden, vanaf de programmanaam.
 */
function parseCommands(text) {
  const source = text.replace(/\\\n/g, ' ').replace(/<<-?\s*(['"]?)(\w+)\1([^\n]*)\n[\s\S]*?\n\s*\2(?=\n|$)/g, '$3');
  const commands = [];
  const nested = [];
  let words = [];
  let word = null;
  let quote = '';
  const endWord = () => { if (word !== null) words.push(word); word = null; };
  const endCommand = () => { endWord(); if (words.length) commands.push(words); words = []; };
  for (let i = 0; i < source.length; i++) {
    const character = source[i];
    if (quote) {
      if (character === quote) quote = '';
      else if (quote === '"' && (character === '`' || source.startsWith('$(', i))) {
        const end = substitutionEnd(source, i);
        nested.push(source.slice(character === '`' ? i + 1 : i + 2, end));
        i = end;
      }
      else if (character === '\\' && quote === '"' && i + 1 < source.length) word += source[++i];
      else word += character;
    } else if (character === '"' || character === "'") {
      quote = character;
      word ??= '';
    } else if (character === '\\' && i + 1 < source.length) {
      word = (word ?? '') + source[++i];
    } else if (character === '#' && word === null) {
      while (i + 1 < source.length && source[i + 1] !== '\n') i++;
    } else if (/[\n;|&()`]/.test(character)) {
      endCommand();
    } else if (/\s/.test(character)) {
      endWord();
    } else {
      word = (word ?? '') + character;
    }
  }
  endCommand();
  return [...commands.map(stripPrefixes), ...nested.flatMap(parseCommands)].filter((command) => command.length > 0).flatMap((command) => {
    const inline = /^(ba|z|da)?sh$/.test(command[0]) ? command.findIndex((entry) => /^-[a-z]*c$/.test(entry)) : -1;
    return inline > 0 && command[inline + 1] ? [command, ...parseCommands(command[inline + 1])] : [command];
  });
}

/**
 * Zoekt het einde van een commandosubstitutie (`$(…)` of tussen backticks) binnen dubbele aanhalingstekens.
 * @param {string} source De shelltekst.
 * @param {number} start Plek van de `$` of de eerste backtick.
 * @returns {number} Plek van het sluitteken, of het einde van de tekst als dat ontbreekt.
 */
function substitutionEnd(source, start) {
  if (source[start] === '`') {
    const end = source.indexOf('`', start + 1);
    return end === -1 ? source.length : end;
  }
  let depth = 0;
  for (let i = start + 1; i < source.length; i++) {
    if (source[i] === '(') depth++;
    else if (source[i] === ')' && --depth === 0) return i;
  }
  return source.length;
}

/**
 * Neemt deze optie van een hulpprogramma het volgende woord als waarde? Ook in een bundel (`sudo -nu root`), maar niet
 * als de waarde er al aan vast zit (`xargs -n1`).
 * @param {string} prefix Het hulpprogramma.
 * @param {string} word De optie.
 * @returns {boolean} Of het volgende woord bij de optie hoort.
 */
function takesNextWord(prefix, word) {
  const takesValue = (option) => PREFIX_VALUE_OPTIONS.has(option) && !PREFIX_FLAGS[prefix]?.has(option);
  if (word.startsWith('--') || word.length === 2) return takesValue(word);
  const letters = [...word.slice(1)].map((letter) => `-${letter}`);
  return letters.findIndex(takesValue) === letters.length - 1;
}

/**
 * Haalt toewijzingen (`NAAM=waarde`) en hulpprogramma's als `sudo -u root` of `timeout 60` met hun opties vóór het
 * commando weg en laat van een pad de naam over.
 * @param {string[]} words Woorden van één commando.
 * @returns {string[]} Woorden vanaf de programmanaam.
 */
function stripPrefixes(words) {
  let start = 0;
  let prefix = '';
  while (start < words.length) {
    const word = words[start];
    const name = word.split('/').pop() ?? '';
    if (COMMAND_PREFIXES.has(name)) prefix = name;
    else if (prefix && word.startsWith('-') && word.length > 1) {
      if (takesNextWord(prefix, word)) start++;
    } else if (!/^\w+=/.test(word) && !(prefix === 'timeout' && /^[\d.]+[smhd]?$/.test(word))) {
      return [name, ...words.slice(start + 1)];
    }
    start++;
  }
  return [];
}

/**
 * Leest de `git push`-opdrachten uit een shelltekst.
 * @param {string} text Het shell-commando.
 * @returns {{directory: string, targets: string[], all: boolean, writes: boolean, deletes: boolean}[]} Per push: de map
 *   uit `git -C`, de doelbranches (leeg = de huidige branch, `HEAD` = idem), of alle branches meegaan, en of er code
 *   naar de server gaat (niet bij `--dry-run` of alleen verwijderen).
 */
function parsePushes(text) {
  const pushes = [];
  for (const words of parseCommands(text)) {
    if (words[0] !== 'git') continue;
    let index = 1;
    let directory = '';
    while (index < words.length && words[index].startsWith('-')) {
      if (words[index] === '-C') directory = words[index + 1] ?? '';
      index += GIT_VALUE_OPTIONS.has(words[index]) ? 2 : 1;
    }
    if (words[index] !== 'push') continue;
    const options = [];
    const positional = [];
    for (index++; index < words.length; index++) {
      if (!words[index].startsWith('-')) positional.push(words[index]);
      else {
        options.push(words[index]);
        if (PUSH_VALUE_OPTIONS.has(words[index])) index++;
      }
    }
    const has = (...names) => options.some((option) => names.includes(option));
    const refspecs = positional.slice(1).filter((refspec) => !/^\d*[<>]/.test(refspec));
    const deletes = has('--delete', '-d') || (refspecs.length > 0 && refspecs.every((refspec) => refspec.startsWith(':')));
    const dryRun = has('--dry-run', '-n');
    pushes.push({
      directory,
      targets: refspecs.map((refspec) => (refspec.replace(/^\+/, '').split(':').pop() ?? '').replace(/^refs\/heads\//, '')),
      all: !dryRun && has('--all', '--branches', '--mirror'),
      writes: !dryRun && !deletes,
      deletes: !dryRun && deletes,
    });
  }
  return pushes;
}

/**
 * Geeft de huidige branch van een map.
 * @param {string} directory Map van de repository.
 * @returns {string} Naam van de branch, leeg als die onbekend is.
 */
function branchOf(directory) {
  try {
    return execFileSync('git', ['symbolic-ref', '--short', '-q', 'HEAD'], { cwd: directory, encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] }).trim();
  } catch {
    return '';
  }
}

/**
 * Controleert een shell-commando.
 * @param {string} command Het commando dat Claude wil draaien.
 * @param {{currentBranch?: (directory: string) => string}} [options] Geeft de huidige branch van de map uit `git -C`
 *   (leeg = de projectmap); zonder deze functie telt een push zonder doel niet als push naar main.
 * @returns {string | null} Reden om te weigeren, of null als het mag.
 */
function checkCommand(command, options = {}) {
  const currentBranch = options.currentBranch ?? (() => '');
  const commands = parseCommands(command);
  if (commands.some((words) => words[0] === 'pkill' && words.slice(1).some((word) => /^-[a-z0-9]*f$/i.test(word) || word === '--full'))) {
    return 'Nooit `pkill -f` in de cloud-sandbox (CLAUDE.md, Harde regels). Stop een testserver op poortnummer: kill $(lsof -ti tcp:<poort>).';
  }
  const toMain = parsePushes(command).some((push) => {
    if (push.all) return true;
    if (!push.writes && !push.deletes) return false;
    const targets = push.targets.length ? push.targets : ['HEAD'];
    return targets.some((target) => (target === 'HEAD' || target === '@' ? currentBranch(push.directory) : target) === 'main');
  });
  if (toMain) {
    return 'Nooit rechtstreeks naar main pushen (CLAUDE.md, Branchmodel). Push naar je eigen claude/-branch en open een PR.';
  }
  if (commands.some((words) => words[0] === 'gh' && words[1] === 'pr' && words[2] === 'merge' && words.includes('--admin'))) {
    return 'Geen admin-merge (CLAUDE.md, Branchmodel): mergen kan alleen met geslaagde controles en reviews. Gebruik auto-merge.';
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
  // Alleen verwijderen of een proefrun brengt geen code naar GitHub.
  if (!parsePushes(command).some((push) => push.writes) || /\bAVANTA_GEEN_RELEASENOTES=1\b/.test(command)) return null;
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

module.exports = { branchOf, checkCommand, checkFileChange, checkPush, changedFilesSinceMain, existsOnMain, hasForbiddenName, parseCommands, runReleaseNotesCheck };
