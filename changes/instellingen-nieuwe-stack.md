---
titel: Instellingen in de nieuwe backend (fase 2.A1, deel 1)
---

## Changelog
- Nieuw domein `backend/app/Domains/Settings`: tabel `settings` (migratie 0005), velddefinities per groep en sectie
  (`SettingField`, `SettingSection`, `SettingGroup`, `SettingsRegistry`), `SettingsService::get()` voor andere domeinen
  en de groep Organisatie (contact, weblog, balk "in ontwikkeling") met dezelfde standaardwaarden als de huidige app.
- API voor Beheer > Instellingen, alleen met het recht `systeem` en een eigen limiet: `GET /api/instellingen`,
  `GET` en `PATCH /api/instellingen/{groep}/{sectie}`. Invoer per veld gecontroleerd, opgeslagen in één transactie met
  één auditregel (alleen de gewijzigde sleutels, nooit waarden). Geheimen versleuteld opgeslagen en nooit teruggegeven.
- Nederlandse meldingen voor `url`, `regex`, `not_regex` en `between`; `in` zegt nu "kies een van de mogelijkheden".
