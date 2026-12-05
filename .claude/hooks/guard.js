#!/usr/bin/env node
/**
 * PreToolUse-hook: leest de geplande actie van Claude (JSON op stdin) en weigert hem met exit 2 en een reden op
 * stderr als hij een harde regel uit `CLAUDE.md` breekt. De regels zelf staan in `guard-rules.js`.
 */
'use strict';

const path = require('node:path');
const { checkCommand, checkFileChange, existsOnMain } = require('./guard-rules');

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
 * Bepaalt of de actie mag.
 * @param {any} event De hook-invoer van Claude Code.
 * @returns {string | null} Reden om te weigeren, of null.
 */
function evaluate(event) {
  const input = event.tool_input ?? {};
  if (event.tool_name === 'Bash') return checkCommand(String(input.command ?? ''));
  if (!input.file_path) return null;
  const projectDir = process.env.CLAUDE_PROJECT_DIR || event.cwd || process.cwd();
  const relativePath = path.relative(projectDir, path.resolve(projectDir, input.file_path)).split(path.sep).join('/');
  if (relativePath.startsWith('..')) return null;
  const edits = Array.isArray(input.edits) ? input.edits : [input];
  for (const edit of edits) {
    const reason = checkFileChange(
      { relativePath, newText: String(edit.new_string ?? edit.content ?? ''), oldText: String(edit.old_string ?? '') },
      { existsOnMain: (file) => existsOnMain(file, projectDir) },
    );
    if (reason) return reason;
  }
  return null;
}

readStdin()
  .then((raw) => {
    const reason = evaluate(JSON.parse(raw || '{}'));
    if (reason) {
      process.stderr.write(`${reason}\n`);
      process.exit(2);
    }
  })
  .catch(() => process.exit(0));
