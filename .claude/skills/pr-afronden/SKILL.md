---
name: pr-afronden
description: Rondt een wijziging af tot een mergeklare PR volgens het branchmodel (releasenotes, checks, draft-PR, review, auto-merge). Gebruik als de code klaar is en er een PR naar main moet.
---

# PR afronden

Regels: `CLAUDE.md`, *Branchmodel* en *Checklist voor elke nieuwe feature*.

## 1. Voor de push

- [ ] Branch is `claude/<naam>` of `feature/<naam>`, vers vanaf main: `git fetch origin main && git rebase origin/main`.
- [ ] **Releasenotes** als `app/`, `backend/` of `frontend/` is gewijzigd: één bestand `changes/<korte-naam>.md` met `titel:`, optioneel
      `## Nieuws` en verplicht `## Changelog`. Geen versie-bump, niet in `app/CHANGELOG.md`. Controle:
      `node tools/release-notes.js --check`. Alleen docs/CI zonder effect: label `geen-releasenotes`.
- [ ] **Geraakte tests** lokaal (gebruik de subagent `tests`), dan:
      ```sh
      cd app && npm run lint && npm run typecheck
      cd .. && node --test "tests/*.test.js"
      ```
      Daalt het aantal `noImplicitAny`-meldingen: `npm run typecheck:update` en meecommitten.
      Nieuwe stack geraakt:
      ```sh
      node tools/stack-guards.js
      cd backend && php artisan test && vendor/bin/pint --test && php -d memory_limit=1G vendor/phpstan/phpstan/phpstan analyse --no-progress
      cd frontend && npm run lint && npm run format:check && npm run typecheck && npm run test:coverage
      ```
      Scherm of inloggen geraakt: ook `npm run test:e2e` (`frontend/CLAUDE.md`).
- [ ] **Documentatie**: `README.md` bij features en instellingen; het `CLAUDE.md` van de geraakte map onder
      `app/src/`, of `backend/CLAUDE.md` / `frontend/CLAUDE.md`; bij de ombouw een stand-bestand in `docs/stand/` (`docs/STAND.md` alleen vanuit de kernthread); `docs/avg/` als er iets aan persoonsgegevens verandert.
- [ ] **UI geraakt?** `node tools/design-check/check.js --paths=<schermen> --axe` op 1440 en 375.
- [ ] Geen modelnamen, geen verwijzing naar andere projecten, geen secrets of persoonsgegevens.

## 2. PR openen

1. `git push -u origin <branch>` en open een **draft-PR** naar `main` (`gh api repos/danieldh00/Avanta-reizen/pulls`
   met `draft=true`).
2. PR-tekst in het Nederlands: wat en waarom, kort hoe aan de checklist is voldaan, en voor Daniël alleen wat hij zelf
   moet doen (zoals een servertaak draaien).
3. Werk in de draft tot het af is: concept-PR's worden niet gereviewd, en elke push kost een review.

## 3. Naar de merge

1. Zet de PR op **ready for review**: `gh api -X POST repos/danieldh00/Avanta-reizen/pulls/<n>/ccr/ready_for_review`.
2. Wacht op groene CI (`ci.yml`, `version.yml`, bij de nieuwe stack ook `e2e`, `semgrep`, `codeql`, `guards`, `ops-images`) en de jobs **Claude code review** en **Claude security review**.
3. Los elke opmerking op of beantwoord hem met een reden, en zet de reviewdraadjes op opgelost (de ruleset eist dat).
4. Zet auto-merge aan (`.../pulls/<n>/ccr/auto_merge`, `merge_method=squash`). **Nooit** mergen zonder geslaagde
   code- én securityreview op de huidige head; geen admin-merge of bypass.
5. Loopt main voor: `git fetch origin main && git rebase origin/main` vlak voor de merge.
6. Na de merge: branch verwijderen en één korte afsluitende melding met de uitkomst.
