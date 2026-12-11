#!/usr/bin/env node
/**
 * PostToolUse-hook: controleert het bestand dat Claude net heeft bewerkt, met het gereedschap van zijn deel van de
 * repo. Bij fouten gaat de uitvoer met exit 2 terug naar Claude, zodat hij ze meteen herstelt in plaats van pas in CI.
 * - app/**.js: ESLint van de oude app;
 * - frontend/**.{ts,vue}: ESLint en Prettier van de SPA;
 * - backend/**.php: Pint (alleen controleren, niet herschrijven).
 * Ontbreken de afhankelijkheden van dat deel (nog geen `npm ci` of `composer install`), dan doet de hook niets.
 */
'use strict';

const fs = require('node:fs');
const path = require('node:path');
const { spawnSync } = require('node:child_process');

/**
 * Leest stdin helemaal in.
 * @returns {Promise<string>} De inhoud van stdin.
 */
async function readStdin() {
  let data = '';
  for await (const chunk of process.stdin) data += chunk;
  return data;
}

/**
 * Bepaalt welke controles bij een bestand horen.
 * @param {string} relativePath Pad vanaf de root van de repo.
 * @returns {{folder: string, checks: {name: string, bin: string, args: string[]}[]} | null} Map en controles, of null.
 */
function checksFor(relativePath) {
  if (/^app\/.+\.js$/.test(relativePath)) {
    return { folder: 'app', checks: [{ name: 'ESLint', bin: 'node_modules/.bin/eslint', args: ['--no-warn-ignored'] }] };
  }
  if (/^frontend\/.+\.(ts|vue)$/.test(relativePath)) {
    return {
      folder: 'frontend',
      checks: [
        { name: 'ESLint', bin: 'node_modules/.bin/eslint', args: ['--no-warn-ignored'] },
        { name: 'Prettier', bin: 'node_modules/.bin/prettier', args: ['--check'] },
      ],
    };
  }
  if (/^backend\/.+\.php$/.test(relativePath) && !relativePath.startsWith('backend/vendor/')) {
    return { folder: 'backend', checks: [{ name: 'Pint', bin: 'vendor/bin/pint', args: ['--test'] }] };
  }
  return null;
}

/**
 * Draait de controles op één bestand.
 * @param {string} projectDir Root van de repo.
 * @param {string} filePath Pad uit het hook-event (absoluut of relatief).
 * @returns {string | null} Foutmelding voor Claude, of null als alles klopt of niets te controleren is.
 */
function lintFile(projectDir, filePath) {
  const absolute = path.resolve(projectDir, filePath);
  const relativePath = path.relative(projectDir, absolute).split(path.sep).join('/');
  const plan = checksFor(relativePath);
  if (plan === null || !fs.existsSync(absolute)) return null;
  const folder = path.join(projectDir, plan.folder);
  for (const check of plan.checks) {
    const bin = path.join(folder, check.bin);
    if (!fs.existsSync(bin)) continue;
    const result = spawnSync(bin, [...check.args, absolute], { cwd: folder, encoding: 'utf8' });
    if (result.status !== 0 && result.status !== null) {
      return `${check.name} vond fouten in ${relativePath}:\n${result.stdout}${result.stderr}`;
    }
  }
  return null;
}

if (require.main === module) {
  readStdin()
    .then((raw) => {
      const event = JSON.parse(raw || '{}');
      const filePath = event.tool_input?.file_path;
      if (!filePath) return;
      const projectDir = process.env.CLAUDE_PROJECT_DIR || event.cwd || process.cwd();
      const error = lintFile(projectDir, filePath);
      if (error) {
        process.stderr.write(error);
        process.exit(2);
      }
    })
    .catch(() => process.exit(0));
}

module.exports = { checksFor, lintFile };
