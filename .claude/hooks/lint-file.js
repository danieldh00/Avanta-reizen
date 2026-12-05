#!/usr/bin/env node
/**
 * PostToolUse-hook: draait ESLint op het JavaScript-bestand onder app/ dat Claude net heeft bewerkt. Bij fouten gaat
 * de uitvoer met exit 2 terug naar Claude, zodat hij ze meteen herstelt in plaats van pas in CI. Zonder
 * app/node_modules (nog geen `npm ci`) doet de hook niets.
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

readStdin()
  .then((raw) => {
    const event = JSON.parse(raw || '{}');
    const filePath = event.tool_input?.file_path;
    if (!filePath || !filePath.endsWith('.js')) return;
    const projectDir = process.env.CLAUDE_PROJECT_DIR || event.cwd || process.cwd();
    const appDir = path.join(projectDir, 'app');
    const absolute = path.resolve(projectDir, filePath);
    const eslint = path.join(appDir, 'node_modules', '.bin', 'eslint');
    if (!absolute.startsWith(appDir + path.sep) || !fs.existsSync(eslint) || !fs.existsSync(absolute)) return;
    const result = spawnSync(eslint, ['--no-warn-ignored', absolute], { cwd: appDir, encoding: 'utf8' });
    if (result.status === 1) {
      process.stderr.write(`ESLint vond fouten in ${path.relative(projectDir, absolute)}:\n${result.stdout}`);
      process.exit(2);
    }
  })
  .catch(() => process.exit(0));
