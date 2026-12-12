---
titel: Logboek en bewaking in de nieuwe stack (fase 3.3)
---

## Nieuws
- Beheer > Systeem in het nieuwe CRM: elke 5 minuten controleert de app wachtrij, planner, mail, schijfruimte, fouten
  en opschonen; een probleem geeft een melding per mail en eventueel webhook, met een knop "Nu controleren".
- Beheer > Logboek: waarschuwingen en fouten van de app, zonder e-mailadressen of sleutels, met filter en zoeken.

## Changelog
- `backend/app/Domains/Monitoring`: logkanaal `app_log` (`DatabaseLogHandler`, schoont de melding op), zes controles,
  `MonitorRunner` met incidenten (`monitor_incidents`), mail, webhook en heartbeat, `monitor:run` elke 5 minuten,
  hartslag van de planner; API `GET /api/systeem`, `POST /api/systeem/bewaking`, `GET /api/logboek` (recht `systeem`).
  Instellingengroep `systeem` (bewaking en bewaartermijn logboek); bewaarregel `app_logs`.
- `backend/app/Support/Net/PublicHttp`: uitgaande aanvragen alleen naar publieke https-adressen, adres vastgezet,
  geen redirects.
- Migratie `0017_create_app_logs_and_monitor_incidents_tables`. Het api-image logt naar `stderr` én het logboek
  (`LOG_CHANNEL=stack`, `LOG_STACK=stderr,app_log`).
- `frontend`: schermen Systeem en Logboek onder Beheer.
