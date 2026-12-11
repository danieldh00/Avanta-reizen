// Snelle controles vóór een push, alleen voor de delen die de branch raakt ten opzichte van origin/main:
// - nooit rechtstreeks naar main pushen;
// - vangrails van de nieuwe stack (tools/stack-guards.js) en de releasenotes (tools/release-notes.js);
// - backend/: Pint; frontend/: ESLint en Prettier (alleen als de afhankelijkheden geïnstalleerd zijn).
// De volledige tests draaien in CI. Krijgt de PR het label geen-releasenotes: AVANTA_GEEN_RELEASENOTES=1 git push …
// Overslaan in een noodgeval: AVANTA_SKIP_PRE_PUSH=1 git push …
import { execFileSync, spawnSync } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import path from 'node:path';

const root = execFileSync('git', ['rev-parse', '--show-toplevel'], { encoding: 'utf8' }).trim();

/** Run a command in a folder of the repository; returns true when it succeeds. */
function run(label, command, args, cwd = '.', env = process.env) {
  process.stdout.write(`pre-push: ${label}\n`);
  const result = spawnSync(command, args, { cwd: path.join(root, cwd), stdio: 'inherit', env });
  if (result.error) process.stderr.write(`pre-push: ${label}: ${result.error.message}\n`);
  return result.status === 0;
}

/** Files that differ between origin/main and HEAD (empty when origin/main is unknown). */
function changedFiles() {
  try {
    return execFileSync('git', ['diff', '--name-only', 'origin/main...HEAD'], { cwd: root, encoding: 'utf8' })
      .split('\n')
      .filter(Boolean);
  } catch {
    return [];
  }
}

if (process.env.AVANTA_SKIP_PRE_PUSH === '1') {
  process.stdout.write('pre-push: overgeslagen (AVANTA_SKIP_PRE_PUSH=1)\n');
  process.exit(0);
}

const updates = readFileSync(0, 'utf8').split('\n').filter(Boolean);
if (updates.some((line) => line.split(' ')[2] === 'refs/heads/main')) {
  process.stderr.write('pre-push: nooit rechtstreeks naar main pushen; werk in een eigen branch en open een PR.\n');
  process.exit(1);
}

const files = changedFiles();
const touches = (folder) => files.some((file) => file.startsWith(`${folder}/`));
const checks = [
  () => run('vangrails nieuwe stack', 'node', ['tools/stack-guards.js']),
  () =>
    run('releasenotes', 'node', ['tools/release-notes.js', '--pull-request', 'origin/main'], '.', {
      ...process.env,
      PR_LABELS: JSON.stringify(process.env.AVANTA_GEEN_RELEASENOTES === '1' ? ['geen-releasenotes'] : []),
    }),
];
if (touches('backend') && existsSync(path.join(root, 'backend/vendor/bin/pint'))) {
  checks.push(() => run('backend: Pint', 'vendor/bin/pint', ['--test'], 'backend'));
}
if (touches('frontend') && existsSync(path.join(root, 'frontend/node_modules'))) {
  checks.push(() => run('frontend: ESLint', 'npm', ['run', '--silent', 'lint'], 'frontend'));
  checks.push(() => run('frontend: Prettier', 'npm', ['run', '--silent', 'format:check'], 'frontend'));
}

const failed = checks.filter((check) => !check()).length;
if (failed > 0) {
  process.stderr.write(`pre-push: ${failed} controle(s) mislukt; los ze op of push met AVANTA_SKIP_PRE_PUSH=1.\n`);
  process.exit(1);
}
