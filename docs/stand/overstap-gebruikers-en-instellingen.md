# Overstap: gebruikers, wachtwoorden en instellingen één op één over

- **Wat**: `php artisan avanta:import-node-accounts [--dry-run] [--overwrite]` leest het document van het oude CRM
  (`app/src/crm/export-accounts.js`, via een pipe, nooit via een bestand) en zet de gebruikers (adres, naam, rol,
  geblokkeerd, reisleiderprofiel via de slug, laatste login), hun scrypt-wachtwoordhash en het bevestigde
  tweestapsgeheim en de opgeslagen instellingen over. Besluit: `docs/adr/0011`.
- **Wachtwoorden**: `Identity/LegacyScrypt` controleert de oude hash (scrypt in PHP, NFKC, dezelfde grenzen als het oude
  CRM, ongeveer 3 seconden); `LegacyScryptHasher` meldt zo'n hash als "opnieuw hashen" en het inlogscherm slaat dan een
  bcrypt-hash op. Getest tegen hashes die het oude CRM zelf maakte.
- **Niet één op één** (het commando meldt het): herstelcodes van tweestapsverificatie (alleen een hash bewaard),
  sessies, instellingen zonder tegenhanger en waarden die de regels van het nieuwe CRM niet halen.
- **Servertaak**: komt in de PR die de testomgeving overzet (WordPress-import eerst, dan dit commando, dan de schakelaar).
- **Thread**: kernthread (12-12-2026)
- **Migraties**: geen
