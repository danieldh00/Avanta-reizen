#!/usr/bin/env node
/**
 * Maakt voor elke versie uit app/CHANGELOG.md die nog geen GitHub Release heeft alsnog de git-tag `v<versie>` met een
 * Release. Draait in de job `github-release` van .github/workflows/release.yml, na een geslaagd image. Zo komt een
 * versie waarvan de workflow eerder stopte (rode scan) er bij de volgende geslaagde run toch bij, en krijgt elke
 * versie een tag als één run meerdere bestanden uit `changes/` verwerkt.
 *
 * De tag wijst naar de commit die het hoofdstuk van die versie aan de changelog toevoegde. Versies van vóór de oudste
 * bestaande tag tellen niet mee.
 *
 * Gebruik: node tools/release-tags.js [--dry-run]   (nodig: `gh` met GH_TOKEN, REPO=<eigenaar>/<naam>, hele git-historie)
 */
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');

const REPO_ROOT = path.resolve(__dirname, '..');
const CHANGELOG_PATH = 'app/CHANGELOG.md';
const VERSION_HEADING = /^## (\d+\.\d+\.\d+)(?= )/;

/**
 * Vergelijkt twee versienummers.
 * @param {string} left Versie x.y.z.
 * @param {string} right Versie x.y.z.
 * @returns {number} Negatief als `left` ouder is, positief als hij nieuwer is.
 */
function compareVersions(left, right) {
  const leftParts = left.split('.').map(Number);
  const rightParts = right.split('.').map(Number);
  const index = leftParts.findIndex((part, position) => part !== rightParts[position]);
  return index === -1 ? 0 : leftParts[index] - rightParts[index];
}

/**
 * Leest per versie de titel en de tekst uit de changelog.
 * @param {string} changelog Inhoud van app/CHANGELOG.md.
 * @returns {Map<string, {title: string, body: string}>} Hoofdstuk per versie.
 */
function readChapters(changelog) {
  const chapters = new Map();
  let current = null;
  for (const line of changelog.split(/\r?\n/)) {
    const match = VERSION_HEADING.exec(line);
    if (match) {
      current = { title: line.slice(3).trim(), lines: [] };
      chapters.set(match[1], current);
    } else if (/^## /.test(line)) {
      current = null;
    } else if (current) {
      current.lines.push(line);
    }
  }
  return new Map([...chapters].map(([version, chapter]) => [version, { title: chapter.title, body: chapter.lines.join('\n').trim() }]));
}

/**
 * Bepaalt welke versies nog een tag moeten krijgen.
 * @param {string[]} versions Versies uit de changelog.
 * @param {string[]} tags Bestaande tags (`v1.2.3`; andere tags tellen niet mee).
 * @returns {string[]} Ontbrekende versies, oudste eerst.
 */
function missingVersions(versions, tags) {
  const tagged = tags.filter((tag) => /^v\d+\.\d+\.\d+$/.test(tag)).map((tag) => tag.slice(1)).sort(compareVersions);
  const sorted = [...versions].sort(compareVersions);
  // Nog helemaal geen tag: alleen de nieuwste versie, niet de hele historie.
  if (!tagged.length) return sorted.slice(-1);
  return sorted.filter((version) => !tagged.includes(version) && compareVersions(version, tagged[0]) > 0);
}

/**
 * Zoekt per versie de commit die het hoofdstuk toevoegde, uit de uitvoer van `git log --reverse -p` (oudste eerst).
 * @param {string} log Uitvoer met per commit een regel `commit <sha>` en daarna de diff.
 * @returns {Map<string, string>} Commit per versie.
 */
function commitsByVersion(log) {
  const commits = new Map();
  let sha = '';
  for (const line of log.split('\n')) {
    const commit = /^commit ([0-9a-f]{40})$/.exec(line);
    if (commit) {
      sha = commit[1];
      continue;
    }
    const heading = line.startsWith('+') ? VERSION_HEADING.exec(line.slice(1)) : null;
    if (heading && !commits.has(heading[1])) commits.set(heading[1], sha);
  }
  return commits;
}

/**
 * Voert een programma uit in de repository.
 * @param {string} program Programma.
 * @param {string[]} args Argumenten.
 * @returns {string} De uitvoer.
 */
function run(program, args) {
  return execFileSync(program, args, { cwd: REPO_ROOT, encoding: 'utf8', maxBuffer: 256 * 1024 * 1024 });
}

/**
 * Haalt de namen op van alle GitHub Releases.
 * @param {string} repo Repository als `<eigenaar>/<naam>`.
 * @returns {string[]} Tagnamen.
 */
function releasedTags(repo) {
  const tags = [];
  for (let page = 1; ; page++) {
    const names = run('gh', ['api', `repos/${repo}/releases?per_page=100&page=${page}`, '--jq', '.[].tag_name']).split('\n').filter(Boolean);
    tags.push(...names);
    if (names.length < 100) return tags;
  }
}

/**
 * Maakt de ontbrekende releases. Een oudere versie die niet lukt geeft een waarschuwing; lukt de nieuwste niet, dan
 * faalt de job.
 * @param {{repo: string, dryRun: boolean}} options Repository, en of er alleen wordt getoond wat er zou gebeuren.
 * @returns {boolean} Of de nieuwste versie een release heeft.
 */
function publishMissing({ repo, dryRun }) {
  const chapters = readChapters(fs.readFileSync(path.join(REPO_ROOT, CHANGELOG_PATH), 'utf8'));
  const missing = missingVersions([...chapters.keys()], releasedTags(repo));
  if (!missing.length) {
    console.log('Elke versie heeft al een release.');
    return true;
  }
  const newest = [...chapters.keys()].sort(compareVersions).at(-1);
  const commits = commitsByVersion(run('git', ['log', '--reverse', '--format=commit %H', '-p', '--unified=0', '--', CHANGELOG_PATH]));
  let newestDone = true;
  for (const version of missing) {
    const chapter = chapters.get(version);
    const commit = commits.get(version);
    try {
      if (!commit) throw new Error('commit niet gevonden');
      if (dryRun) {
        console.log(`v${version} -> ${commit}`);
        continue;
      }
      const note = version === newest ? '' : '\n\n_Achteraf getagd; bij deze versie hoort mogelijk geen image in de registry._';
      const url = run('gh', ['api', `repos/${repo}/releases`, '-f', `tag_name=v${version}`, '-f', `target_commitish=${commit}`,
        '-f', `name=${chapter.title}`, '-f', `body=${chapter.body}${note}`, '-f', `make_latest=${version === newest}`, '--jq', '.html_url']);
      console.log(url.trim());
    } catch (error) {
      if (version === newest) newestDone = false;
      console.log(`::${version === newest ? 'error' : 'warning'}::Release v${version} niet gemaakt: ${String(error.message).split('\n')[0]}`);
    }
  }
  return newestDone;
}

if (require.main === module) {
  const repo = process.env.REPO;
  if (!repo) {
    console.error('REPO ontbreekt (<eigenaar>/<naam>).');
    process.exit(2);
  }
  process.exitCode = publishMissing({ repo, dryRun: process.argv.includes('--dry-run') }) ? 0 : 1;
}

module.exports = { compareVersions, readChapters, missingVersions, commitsByVersion };
