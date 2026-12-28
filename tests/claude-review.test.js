/**
 * Tests voor de stap "Wat is gewijzigd" in .github/workflows/claude-review.yml: het script draait hier echt, met een
 * nagemaakte `gh`. Bewaakt dat een push met alleen tekst de verplichte review niet groen maakt zolang de code ervoor
 * niet is beoordeeld.
 */
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { spawnSync } = require('node:child_process');

const WORKFLOW = path.join(__dirname, '..', '.github', 'workflows', 'claude-review.yml');
const JOBS = ['Claude code review', 'Claude security review'];
const CODE = 'a'.repeat(40);
const TEXT = 'b'.repeat(40);

/**
 * Haalt het script van de stap "Wat is gewijzigd" uit een job.
 * @param {string} job Naam van de job.
 * @returns {string} Het shellscript.
 */
function scopeScript(job) {
  const text = fs.readFileSync(WORKFLOW, 'utf8');
  const part = text.slice(text.indexOf(`    name: ${job}\n`));
  const step = part.slice(part.indexOf('- name: Wat is gewijzigd'));
  const lines = step.slice(step.indexOf('        run: |\n') + '        run: |\n'.length).split('\n');
  const end = lines.findIndex((line) => line.trim() && !line.startsWith('          '));
  return lines.slice(0, end).map((line) => line.slice(10)).join('\n');
}

/**
 * Draait het script met antwoorden van een nagemaakte GitHub-API.
 * @param {string} job Naam van de job.
 * @param {{action: string, runs?: {id: number, sha: string, job: string, step: string}[], pull: string[], since?: string[]}} scenario
 *   Eerdere runs, de bestanden van de hele PR en die sinds de laatste review.
 * @returns {Record<string, string>} De uitkomsten van de stap.
 */
function runScope(job, scenario) {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'avanta-review-'));
  const files = (names) => names.map((filename) => ({ filename, patch: '+x' }));
  const answers = {
    '/pulls/1/commits': [{ sha: CODE }, { sha: TEXT }],
    '/pulls/1/files': files(scenario.pull),
    '/workflows/claude-review.yml/runs': { workflow_runs: (scenario.runs ?? []).map((run) => ({ id: run.id, head_sha: run.sha })) },
    '/compare/': { files: files(scenario.since ?? []) },
    ...Object.fromEntries((scenario.runs ?? []).map((run) => [`/actions/runs/${run.id}/jobs`, {
      jobs: JOBS.map((name) => ({ name, conclusion: run.job, steps: [{ name: 'Run anthropics/claude-code-action@x', conclusion: run.step }] })),
    }])),
  };
  fs.writeFileSync(path.join(root, 'answers.json'), JSON.stringify(answers));
  // Nagemaakte gh: zoekt het antwoord bij het adres en past --jq toe met de echte jq.
  fs.writeFileSync(path.join(root, 'gh'), `#!/usr/bin/env node
const { spawnSync } = require('node:child_process');
const args = process.argv.slice(2);
const answers = require(${JSON.stringify(path.join(root, 'answers.json'))});
const url = args.find((arg) => arg.startsWith('repos/'));
const key = Object.keys(answers).find((part) => url.includes(part));
if (!key) process.exit(1);
const out = spawnSync('jq', ['-r', args[args.indexOf('--jq') + 1]], { input: JSON.stringify(answers[key]), encoding: 'utf8' });
process.stdout.write(out.stdout); process.stderr.write(out.stderr); process.exit(out.status);
`, { mode: 0o755 });
  const output = path.join(root, 'output');
  fs.writeFileSync(output, '');
  const result = spawnSync('bash', ['-e', '-c', scopeScript(job)], {
    encoding: 'utf8',
    env: {
      ...process.env, PATH: `${root}:${process.env.PATH}`, GITHUB_OUTPUT: output, REPO: 'e/n', NUMBER: '1', ACTION: scenario.action, AUTHOR: 'mens',
      BRANCH: 'claude/x', HEAD_SHA: TEXT, JOB_NAME: job, MODEL_FULL: 'groot', MODEL_PUSH: 'klein',
    },
  });
  const lines = fs.readFileSync(output, 'utf8').split('\n').filter(Boolean);
  fs.rmSync(root, { recursive: true, force: true });
  assert.equal(result.status, 0, result.stderr);
  return Object.fromEntries(lines.map((line) => [line.slice(0, line.indexOf('=')), line.slice(line.indexOf('=') + 1)]));
}

for (const job of JOBS) {
  test(`${job}: een nieuwe PR wordt helemaal beoordeeld, alleen tekst niet`, () => {
    assert.deepEqual(runScope(job, { action: 'opened', pull: ['app/src/server.js'] }), { review: 'true', model: 'groot', since: '' });
    assert.equal(runScope(job, { action: 'opened', pull: ['docs/x.md'] }).review, 'false');
  });

  test(`${job}: na een afgeronde review telt alleen wat erna kwam`, () => {
    const runs = [{ id: 7, sha: CODE, job: 'success', step: 'success' }];
    assert.equal(runScope(job, { action: 'synchronize', runs, pull: ['app/a.js', 'docs/x.md'], since: ['docs/x.md'] }).review, 'false');
    assert.deepEqual(runScope(job, { action: 'synchronize', runs, pull: ['app/a.js'], since: ['app/b.js'] }), { review: 'true', model: 'klein', since: CODE });
  });

  test(`${job}: een afgebroken, mislukte of overgeslagen review telt niet, ook niet van een andere PR`, () => {
    const pull = ['app/a.js', 'docs/x.md'];
    const since = ['docs/x.md'];
    for (const run of [{ job: 'cancelled', step: 'cancelled' }, { job: 'failure', step: 'failure' }, { job: 'success', step: 'skipped' }]) {
      const outcome = runScope(job, { action: 'synchronize', runs: [{ id: 7, sha: CODE, ...run }], pull, since });
      assert.deepEqual(outcome, { review: 'true', model: 'groot', since: '' }, JSON.stringify(run));
    }
    const other = [{ id: 7, sha: 'c'.repeat(40), job: 'success', step: 'success' }];
    assert.equal(runScope(job, { action: 'synchronize', runs: other, pull, since }).review, 'true');
  });
}
