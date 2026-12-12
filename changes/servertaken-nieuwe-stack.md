---
titel: Servertaken in de nieuwe stack
---

## Nieuws
- Het nieuwe CRM toont onder Beheer de Servertaken: het vaste commando voor de server en welke taken nog open staan;
  een taak kun je ook met de hand afvinken.

## Changelog
- Nieuwe stack (pakket 3.7, deel 3): `Domains/HostTasks`, lijst in `backend/config/host-tasks.php` (test bewaakt
  gelijkheid met `deploy/apps01/servertaken.sh` en de lijst van de huidige app), stand van de host uit
  `host-tasks.json` (`HOST_STATUS_DIR`, alleen lezen; op de testomgeving gekoppeld in
  `deploy/apps01/docker-compose.yml`), `GET /api/beheer/servertaken` en `PATCH /api/beheer/servertaken/{id}`
  (recht `systeem`, audit `host_task.done`/`host_task.reopened`, limiet 60 per uur), contract
  `contracts/host-tasks.index.json`. Regel "Servertaken gedaan" in de livegang-controle.
- Instellingen: interne instelling zonder scherm (`SettingsRegistry::addInternal`, `SettingsService::updateInternal`
  met eigen auditactie).
- SPA: scherm `/app/beheer/servertaken`; skill `/servertaak` en `CLAUDE.md` noemen de tweede lijst.
