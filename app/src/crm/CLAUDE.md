# CRM (schil) (`app/src/crm/`)

Alleen wat voor deze map geldt; de algemene regels staan in de root-`CLAUDE.md` en gaan bij tegenspraak voor.
Indeling in modules en parallel werken: `docs/ARCHITECTUUR.md`. Wie in deze map een bestand toevoegt of de rol van
een bestand verandert, werkt dit bestand bij in dezelfde PR (niet de tabel in de root).

## Bestanden
- CRM onder `/app/`: `routes.js` (schil: limiet, formuliergrootte, sessie, en de modules via hun ingang `<module>/index.js` in `persons/`, `booking/`, `payments/`, `trips/`, `cms/`, `media/`, `contact/`, `infobrief/`; een nieuw scherm komt in de ingang van zijn module)
- `login-routes.js` (inloggen, uitloggen, installatie, wachtwoord wijzigen)
- `dashboard-routes.js` (route van het overzicht; de reisleider krijgt `guide-dashboard.js`)
- `users.js` (gebruikers, 2FA uitzetten, `ACTION_LABELS`: omschrijving van elke actie in het auditlog)
- `audit-log.js` (auditlog lezen: filters, pagina's op id, regels en Excel-bestand voor de export) en `audit-routes.js` (`/app/auditlog/` met filters en `/app/auditlog/export.xlsx`)
- `auth.js` (sessies, halve sessie tot de tweede stap, CSRF, `requireRight`, audit)
- `export-accounts.js` (alleen lezen: gebruikers met wachtwoordhash en 2FA-geheim plus instellingen als JSON naar de standaarduitvoer, voor de overstap naar het nieuwe CRM; `docs/adr/0011`, nooit naar een bestand)
- `new-stack-access.js` (met `PUBLIC_API_URL`: alleen inloggen en Beheer blijven open, en alleen voor wie in het nieuwe CRM een actieve beheerder is; een nieuw pad dat open moet blijven komt in `OPEN_PATHS`)
- `two-factor.js` (2FA: opslag, codestap `/app/inloggen/code/`, scherm `/app/tweestaps/`)
- `totp.js` (TOTP + herstelcodes)
- `qr-code.js`
- `rights.js`
- `passwords.js`
- `layout.js`
- `menu-counters.js` (tellers naast menu-items, bijv. nieuwe berichten; `counter` in `CRM_MENU`)
- `search.js` (zoeken over het hele CRM: bronnen met hun recht en vaste SQL) en `search-routes.js` (`/app/zoeken/`; zoekveld in de kopbalk in `layout.js`)
- `ui.js` (bouwstenen voor lijsten; `renderTable` wordt op mobiel kaarten via `data-label`)
- `dashboard.js` (overzicht `/app/`: per recht ophalen en tekenen)
- `guide-dashboard.js` (overzicht `/app/` voor de reisleider: eigen vertrekken, aantallen, stand van het venster, link naar de deelnemerslijst)
- `whats-new.js` (changelog lezen: nieuws en technische details per versie, weergave) en `whats-new-routes.js` (`/app/wat-is-er-nieuw/` voor iedere ingelogde gebruiker, link in het gebruikersmenu in `layout.js`; details alleen met recht `systeem`)
