---
titel: Bewaartermijnen en nachtelijke opschoonronde in de nieuwe stack (fase 3.2)
---

## Nieuws
- Instellingen > Bewaartermijnen in het nieuwe CRM: de AVG-termijnen, wat een ronde nu zou opruimen, de laatste rondes
  en een knop "Nu opschonen".

## Changelog
- `backend/app/Domains/Retention`: `RetentionRule` en `RetentionRules` (domeinen registreren hun regels),
  `RetentionRunner` (cache-lock, aantallen per regel, laatste 100 rondes), `retention:run --if-enabled` elke nacht om
  03:15; regels voor verlopen sessies, verlopen account-links en het auditlog; `Domains/Queue/FailedJobsRule`
  vervangt de losse `queue:prune-failed`. API `GET /api/bewaartermijnen` en `POST /api/bewaartermijnen/opschonen`
  (recht `systeem`, audit). Instellingengroep `bewaartermijnen` met de AVG-termijnen van de huidige app.
- Migratie `0016_create_retention_runs_table`.
- `frontend`: `RetentionPanel` onder Instellingen > Bewaartermijnen.
