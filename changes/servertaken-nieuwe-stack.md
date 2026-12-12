---
titel: Servertaken in de nieuwe stack
---

## Nieuws
- Het nieuwe CRM toont onder Beheer de Servertaken: het vaste commando voor de server en welke taken nog open staan;
  een taak kun je ook met de hand afvinken.
- Op de testomgeving openen het overzicht en de klare schermen (gebruikers, auditlog, fotobibliotheek, reistypes en
  landen, reisleiders, deelnemers, instellingen) nu het nieuwe CRM; inloggen daarvoor gaat via /inloggen.
- Eerste beheerder van het nieuwe CRM: het vaste servercommando met `nieuw-crm-beheerder <e-mailadres>` aan het eind
  geeft een tijdelijk wachtwoord (uitleg in Beheer > Servertaken).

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
- Proxy: `/app`, `/app/account` en de klare CRM-schermen van de nieuwe stack gaan naar de SPA (`ops/web/spa-paths.conf`);
  de overige `/app/`-paden, ook `/app/inloggen/`, blijven bij de huidige app. Rooktest uitgebreid.
- `php artisan user:admin-access <e-mail>` (Identity) en servertaak-actie `nieuw-crm-beheerder` in
  `deploy/apps01/servertaken.sh`: nieuwe of bestaande gebruiker wordt beheerder met een gegenereerd tijdelijk
  wachtwoord (alleen in de terminal), geblokkeerd eraf, tweestapsverificatie en sessies uit; audit `user.admin_access`.
