/**
 * Tests voor de PreToolUse-hook in `.claude/hooks/`: de regels in `guard-rules.js` en het script `guard.js` zelf
 * (JSON op stdin, exit 2 met reden bij een overtreding), de PostToolUse-hook `lint-file.js` en de Graphify-hooks `graphify-update.sh` en `graphify-guard.sh`.
 */
const test = require('node:test');
const assert = require('node:assert/strict');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const { checkCommand, checkFileChange, checkPush } = require('../.claude/hooks/guard-rules');
const { checksFor, lintFile } = require('../.claude/hooks/lint-file');

const ROOT = path.join(__dirname, '..');
const forbiddenName = ['aqua', 'tech'].join('');

test('checkCommand weigert pkill -f en pushen naar main', () => {
  assert.match(checkCommand('pkill -f node'), /pkill -f/);
  assert.match(checkCommand('sleep 1; pkill -9f server'), /pkill -f/);
  assert.match(checkCommand('pkill --full server'), /pkill -f/);
  assert.match(checkCommand('git push origin main'), /main/);
  assert.match(checkCommand('git push origin HEAD:main'), /main/);
  assert.equal(checkCommand('pkill node'), null);
  assert.equal(checkCommand('kill $(lsof -ti tcp:3400)'), null);
  assert.equal(checkCommand('git push -u origin claude/project-thread'), null);
  assert.equal(checkCommand('git push -u origin claude/main-menu'), null);
});

test('checkCommand herkent elke schrijfwijze van een push naar main', () => {
  const onMain = { currentBranch: () => 'main' };
  const onFeature = { currentBranch: () => 'claude/x' };
  for (const command of ['git push origin feature:main', 'git push origin HEAD:refs/heads/main', 'git push origin +HEAD:main',
    'git -C /tmp/repo push origin main', 'git push -o ci.skip origin main', 'npm test && git push --force origin main 2>&1', "bash -c 'git push origin main'",
    'git push origin --delete main', 'git push origin :main', 'git push --all', 'git push --mirror origin']) {
    assert.match(String(checkCommand(command, onFeature)), /main/, command);
  }
  for (const command of ['git push', 'git push origin', 'git push -u origin HEAD', 'if true; then git push; fi']) {
    assert.match(String(checkCommand(command, onMain)), /main/, command);
    assert.equal(checkCommand(command, onFeature), null, command);
  }
  assert.match(checkCommand('gh pr merge 12 --squash --admin'), /admin-merge/);
  assert.equal(checkCommand('gh pr merge 12 --squash --auto'), null);
});

test('checkCommand kijkt door hulpprogramma\'s en substituties heen', () => {
  for (const command of ['timeout 60 pkill -f node', 'timeout -k 5 -s KILL 1.5m pkill -f node', 'sudo -u root pkill -f node', 'sudo -n pkill -f node', 'sudo -iu root pkill -f node', 'sudo -nu root pkill -f node', 'sudo -uroot pkill -f node', 'xargs -n1 pkill -f node', 'env -i A=1 pkill -f node',
    'echo node | xargs -n 1 pkill -f', 'xargs -I {} pkill -f {}', 'nice -n 10 /usr/bin/pkill -f node', '/usr/bin/sudo pkill -f x', 'stdbuf -o L pkill -f x',
    'echo "$(pkill -f node)"', 'echo "a `pkill -f node` b"', 'echo "$(echo "$(pkill -f node)")"', 'echo $(pkill -f node)']) {
    assert.match(String(checkCommand(command)), /pkill -f/, command);
  }
  assert.match(String(checkCommand('timeout 60 git push origin main')), /main/);
  for (const command of ["echo '$(pkill -f node)'", 'timeout 60 rg "pkill -f" docs', 'sudo -u root git push origin claude/x', 'echo "kosten: $(date) (pkill -f)"']) {
    assert.equal(checkCommand(command), null, command);
  }
});

test('checkCommand laat goede commando\'s en teksten over een push door', () => {
  for (const command of ['git push origin main-menu', 'git push origin main:claude/x', 'git push -u origin claude/x\ngit fetch origin main',
    'git commit -m "Uitleg: git push origin main mag niet; pkill -f ook niet"', "rg 'pkill -f' docs", 'git push --dry-run origin main',
    "git commit -F - <<'EOF'\ngit push origin main\npkill -f node\nEOF", '# git push origin main', 'echo git push origin main']) {
    assert.equal(checkCommand(command, { currentBranch: () => 'claude/x' }), null, command);
  }
  assert.match(checkCommand("cat <<'EOF' > x\ntekst\nEOF\npkill -f node"), /pkill -f/);
});

test('checkPush: verwijderen, een proefrun of tekst over git push vraagt geen releasenotes', () => {
  const sources = { changedFiles: () => ['app/a.js'], releaseNotesCheck: () => null };
  for (const command of ['git push origin --delete claude/x', 'git push origin :claude/x', 'git push --dry-run', 'rg "git push" docs', 'git commit -m "na git push"']) {
    assert.equal(checkPush(command, sources), null, command);
  }
  assert.match(checkPush('git push origin claude/x', sources), /geen releasenotes/);
});

test('checkFileChange bewaakt CHANGELOG, versie, migraties op main en andere projecten', () => {
  assert.match(checkFileChange({ relativePath: 'app/CHANGELOG.md', newText: 'x' }), /changes/);
  assert.match(checkFileChange({ relativePath: 'app/package.json', oldText: '"version": "1.0.0"', newText: '"version": "1.0.1"' }), /versienummer/);
  assert.equal(checkFileChange({ relativePath: 'app/package.json', oldText: '"zod": "4"', newText: '"zod": "5"' }), null);

  const migration = 'app/src/database/migrations/001-content-van-de-website.js';
  assert.match(checkFileChange({ relativePath: migration, newText: 'x' }, { existsOnMain: () => true }), /nooit meer/);
  assert.equal(checkFileChange({ relativePath: migration, newText: 'x' }, { existsOnMain: () => false }), null);
  assert.equal(checkFileChange({ relativePath: 'app/src/database/migrations/laatste-migratie.txt', newText: 'x' }, { existsOnMain: () => true }), null);

  assert.match(checkFileChange({ relativePath: 'docs/x.md', newText: `zoals bij ${forbiddenName}` }), /andere projecten/);
  assert.match(checkFileChange({ relativePath: `docs/${forbiddenName}.md`, newText: '' }), /andere projecten/);
  assert.equal(checkFileChange({ relativePath: 'docs/x.md', newText: 'gewone tekst' }), null);
});

test('checkPush eist releasenotes bij een wijziging in app/', () => {
  const sources = (files, error = null) => ({ changedFiles: () => files, releaseNotesCheck: () => error });
  assert.match(checkPush('git push -u origin claude/x', sources(['app/src/server.js'])), /geen releasenotes/);
  assert.match(checkPush('git push', sources(['app/src/server.js', 'changes/README.md'])), /geen releasenotes/);
  assert.equal(checkPush('git push', sources(['app/src/server.js', 'changes/nieuw-scherm.md'])), null);
  assert.match(checkPush('git push', sources(['app/a.js', 'changes/x.md'], 'titel ontbreekt')), /titel ontbreekt/);
  assert.equal(checkPush('git push', sources(['docs/x.md', '.claude/settings.json'])), null);
  assert.equal(checkPush('AVANTA_GEEN_RELEASENOTES=1 git push', sources(['app/a.js'])), null);
  assert.equal(checkPush('git status', sources(['app/a.js'])), null);
});

test('checkFileChange bewaakt de nieuwe backend: migraties op main en geen routes/web.php', () => {
  const migration = 'backend/database/migrations/0001_create_users_table.php';
  assert.match(checkFileChange({ relativePath: migration, newText: 'x' }, { existsOnMain: () => true }), /staat al op main/);
  assert.equal(checkFileChange({ relativePath: migration, newText: 'x' }, { existsOnMain: () => false }), null);
  assert.match(checkFileChange({ relativePath: 'backend/routes/web.php', newText: '<?php' }), /JSON-API/);
  assert.equal(checkFileChange({ relativePath: 'backend/routes/api.php', newText: '<?php' }), null);
});

test('checkPush eist releasenotes ook bij backend/ en frontend/', () => {
  const sources = (files) => ({ changedFiles: () => files, releaseNotesCheck: () => null });
  assert.match(checkPush('git push', sources(['backend/app/Domains/Audit/AuditLog.php'])), /geen releasenotes/);
  assert.match(checkPush('git push', sources(['frontend/src/views/LoginView.vue'])), /geen releasenotes/);
  assert.equal(checkPush('git push', sources(['frontend/src/a.ts', 'changes/x.md'])), null);
  assert.equal(checkPush('git push', sources(['docs/STAND.md'])), null);
  assert.equal(checkPush('git push', sources(['backend/CLAUDE.md'])), null);
});

test('lint-file.js kiest de controles per deel van de repo', () => {
  assert.deepEqual(checksFor('app/src/server.js')?.checks.map((check) => check.name), ['ESLint']);
  assert.deepEqual(checksFor('frontend/src/views/LoginView.vue')?.checks.map((check) => check.name), ['ESLint', 'Prettier']);
  assert.equal(checksFor('frontend/src/main.ts')?.folder, 'frontend');
  assert.deepEqual(checksFor('backend/app/Domains/Audit/AuditLog.php')?.checks.map((check) => check.name), ['Pint']);
  assert.equal(checksFor('backend/vendor/laravel/framework/x.php'), null);
  assert.equal(checksFor('docs/STAND.md'), null);
  assert.equal(lintFile(ROOT, 'bestaat-niet/x.ts'), null);
  assert.equal(lintFile(ROOT, 'docs/STAND.md'), null);
});

/**
 * Draait guard.js met een hook-invoer.
 * @param {any} event De invoer die Claude Code op stdin zet.
 * @returns {import('node:child_process').SpawnSyncReturns<string>} Resultaat van het script.
 */
function runGuard(event) {
  return spawnSync(process.execPath, [path.join(ROOT, '.claude/hooks/guard.js')], {
    input: JSON.stringify(event),
    encoding: 'utf8',
    env: { ...process.env, CLAUDE_PROJECT_DIR: ROOT },
  });
}

test('guard.js geeft exit 2 met reden bij een overtreding en 0 anders', () => {
  const blocked = runGuard({ tool_name: 'Bash', tool_input: { command: 'pkill -f node' } });
  assert.equal(blocked.status, 2);
  assert.match(blocked.stderr, /pkill -f/);

  const changelog = runGuard({ tool_name: 'Write', tool_input: { file_path: path.join(ROOT, 'app/CHANGELOG.md'), content: 'x' } });
  assert.equal(changelog.status, 2);

  const multi = runGuard({ tool_name: 'MultiEdit', tool_input: { file_path: 'docs/x.md', edits: [{ old_string: 'a', new_string: forbiddenName }] } });
  assert.equal(multi.status, 2);

  assert.equal(runGuard({ tool_name: 'Bash', tool_input: { command: 'npm test' } }).status, 0);
  assert.equal(runGuard({ tool_name: 'Write', tool_input: { file_path: '/tmp/buiten-repo.md', content: forbiddenName } }).status, 0);
  assert.equal(runGuard({ tool_name: 'Read', tool_input: { file_path: 'README.md' } }).status, 0);
});

test('guard.js laat de actie door bij onleesbare invoer', () => {
  const result = spawnSync(process.execPath, [path.join(ROOT, '.claude/hooks/guard.js')], { input: 'geen json', encoding: 'utf8' });
  assert.equal(result.status, 0);
});

test('graphify-update.sh doet niets en geeft exit 0 zonder graaf of in CI', () => {
  const fs = require('node:fs');
  const os = require('node:os');
  const emptyDir = fs.mkdtempSync(path.join(os.tmpdir(), 'graphify-hook-'));
  const script = path.join(ROOT, '.claude/hooks/graphify-update.sh');
  const withoutGraph = spawnSync('bash', [script], { env: { ...process.env, CLAUDE_PROJECT_DIR: emptyDir, GITHUB_ACTIONS: '' } });
  assert.equal(withoutGraph.status, 0);
  assert.equal(fs.existsSync(path.join(emptyDir, 'graphify-out')), false);
  fs.mkdirSync(path.join(emptyDir, 'graphify-out'));
  const inCi = spawnSync('bash', [script], { env: { ...process.env, CLAUDE_PROJECT_DIR: emptyDir, GITHUB_ACTIONS: 'true' } });
  assert.equal(inCi.status, 0);
  assert.equal(fs.existsSync(path.join(emptyDir, 'graphify-out', '.update.lock')), false);
  fs.rmSync(emptyDir, { recursive: true, force: true });
});

test('graphify-guard.sh is stil met exit 0 zonder graaf of in CI', () => {
  const fs = require('node:fs');
  const os = require('node:os');
  const emptyDir = fs.mkdtempSync(path.join(os.tmpdir(), 'graphify-guard-'));
  const script = path.join(ROOT, '.claude/hooks/graphify-guard.sh');
  const input = JSON.stringify({ tool_name: 'Grep', tool_input: { pattern: 'createServices' } });
  const withoutGraph = spawnSync('bash', [script, 'search'], { input, encoding: 'utf8', env: { ...process.env, CLAUDE_PROJECT_DIR: emptyDir, GITHUB_ACTIONS: '' } });
  assert.equal(withoutGraph.status, 0);
  assert.equal(withoutGraph.stdout, '');
  fs.mkdirSync(path.join(emptyDir, 'graphify-out'));
  fs.writeFileSync(path.join(emptyDir, 'graphify-out', 'graph.json'), '{}');
  const inCi = spawnSync('bash', [script, 'search'], { input, encoding: 'utf8', env: { ...process.env, CLAUDE_PROJECT_DIR: emptyDir, GITHUB_ACTIONS: 'true' } });
  assert.equal(inCi.status, 0);
  assert.equal(inCi.stdout, '');
  fs.rmSync(emptyDir, { recursive: true, force: true });
});
