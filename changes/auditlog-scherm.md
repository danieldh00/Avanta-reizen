---
titel: Auditlog-scherm met Excel-export in de nieuwe stack (fase 1.4)
---

## Nieuws
- Nieuw scherm Auditlog in het nieuwe CRM (Beheer > Auditlog, recht gebruikers): wie wat deed en wanneer, met filters
  op gebruiker, actie, soort record en periode, zoeken, details per regel in het zijpaneel en een export naar Excel.

## Changelog
- Backend: `GET /api/auditlog` (50 per pagina, nieuwste eerst; filters `gebruiker` (id of `systeem`), `actie`, `soort`,
  `record`, `van`/`tot` als kalenderdagen in Europe/Amsterdam, `zoek` in actie, record-id en metadata),
  `GET /api/auditlog/keuzes` (keuzes voor de filters) en `GET /api/auditlog.xlsx` (zelfde filters, maximaal 50.000
  regels, anders 422; de export komt eerst zelf in het auditlog als `audit.exported`; limiet 10 per 10 minuten per
  gebruiker). Alles alleen met recht `gebruikers`, net als in het huidige CRM.
- `AuditLabels`: Nederlandse omschrijving per actie en soort record; elk domein registreert de zijne in zijn eigen
  service provider (`callAfterResolving`). Een actie zonder omschrijving verschijnt met haar technische naam.
- `Identity\UserDirectory`: leesservice met alleen id en naam van gebruikers voor andere domeinen (geen N+1).
- Excel-export met OpenSpout (`openspout/openspout` 5.3): tabblad *Auditlog* (vetgedrukte, vaste kopregel, filter,
  tijden in Europe/Amsterdam) en *Over deze export*. Het API-image krijgt de PHP-extensie `zip`.
- Frontend: scherm `/app/auditlog` (lijst, filters, zoeken, bladeren, zijpaneel, `ExportButton`), API-client
  `src/api/audit.ts` met Zod; `DateInput` accepteert `undefined` voor `min`/`max`. E2E controleert het scherm in de
  bestaande gebruikersspec (zelfde login).
