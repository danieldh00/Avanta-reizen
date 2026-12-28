# GitHub-instellingen (afvinklijst)

Instellingen die niet in code staan en alleen een beheerder van de repository kan zetten. Bij elke nieuwe verplichte
controle of workflow werkt de PR die hem toevoegt deze lijst bij. Volgorde: eerst de workflow op `main` laten draaien,
dan pas de controle verplicht maken (een controle die nog nooit gedraaid heeft, blokkeert elke PR).

## 1. Ruleset van `main` (Settings > Rules > Rulesets)

Verplichte controles (*Require status checks to pass*). Een overgeslagen job (`if:`) telt als geslaagd, dus elke
controle mag verplicht zijn, ook als hij alleen bij een deel van de PR's echt draait.

| Controle | Workflow | Sinds | Staat erin? |
|---|---|---|---|
| `test` | `ci.yml` (oude app) | bestaand | ja |
| `version-must-increase` | `version.yml` | bestaand | ja |
| `secrets` | `security.yml` (gitleaks) | bestaand | ja |
| `Claude code review` | `claude-review.yml` | bestaand | ja |
| `Claude security review` | `claude-review.yml` | bestaand | ja |
| `backend` | `ci.yml` (Pint, PHPStan max, PHPUnit met dekking 80%) | 0.1b | [ ] |
| `frontend` | `ci.yml` (ESLint, Prettier, Vitest met dekking 80%, vue-tsc) | 0.1b | [ ] |
| `codeql` | `codeql.yml` (alleen `frontend/`, besluit 11-12-2026) | 0.4 | [ ] |
| `semgrep` | `semgrep.yml` (PHP, TypeScript, geheimen) | 0.4 | [ ] |
| `guards` | `guards.yml` (`tools/stack-guards.js`, root-tests, releasenotes) | 0.4 | [ ] |
| `e2e` | `e2e.yml` (Playwright 1440/375 + axe WCAG 2.2 AA) | 0.4b | [ ] |
| `ops-images` | `images.yml` (build, rooktest en Trivy van `ops/`) | 0.4, echt actief na 0.5 | [ ] |
| `dependencies` | `security.yml` (composer en npm audit) | 0.4 | optioneel |

Verder in dezelfde ruleset (bestaand, ter controle):
- [ ] *Require a pull request before merging*, *Require conversation resolution*.
- [ ] *Block force pushes* en *Restrict deletions* aan.
- [ ] Bypass alleen *Repository admin* (nodig voor de releasecommit van `release.yml`).

## 2. Tags en releases

`release.yml` maakt na elke geslaagde release de tag `v<versie>` met een GitHub Release (ADR 0008), met het token van de
workflow (`GITHUB_TOKEN`, recht `contents: write`). Versies die nog geen tag hebben, bijvoorbeeld omdat een eerdere run
stopte, komen er dan ook bij (`tools/release-tags.js`).
- [ ] Optioneel: een tag-ruleset op `v*` (*Restrict creations, updates, deletions*) met *GitHub Actions* als bypass,
  zodat alleen de workflow versietags maakt. Zonder die bypass faalt de job `github-release`.

## 3. Code security (Settings > Code security)

- [ ] *Secret scanning* en *Push protection* aan.
- [ ] *Code scanning*: CodeQL **niet** via *Default setup*; de geavanceerde workflow `codeql.yml` doet het. Staat
  Default setup aan, dan weigert GitHub de uploads van de workflow.
- [ ] *Dependabot alerts* mag aan (meldingen); updates komen van Renovate (`renovate.json`), die ook `backend/`
  (composer) en `frontend/` (npm) bijhoudt. Geen Dependabot-updates erbij, om dubbele PR's te voorkomen.
- [ ] **Renovate-app activeren (nodig)**: <https://github.com/apps/renovate>, *Install* of *Configure*, en deze repository
  kiezen. Alles is vastgepind op digest of commit-SHA; zonder Renovate komen beveiligingsupdates van de basisimages,
  acties en pakketten nooit vanzelf binnen. Werkt het, dan verschijnt er een issue *Dependency Dashboard* en op
  maandagochtend een PR.

## 4. Actions (Settings > Actions > General)

- [ ] *Workflow permissions*: standaard alleen lezen; elke workflow vraagt zelf wat hij nodig heeft.
- [ ] *Allow GitHub Actions to create and approve pull requests*: uit.

## 5. Lokaal (per clone, geen repo-instelling)

- `git config core.hooksPath .githooks` zet de pre-push-controle aan (`.githooks/pre-push.mjs`).
