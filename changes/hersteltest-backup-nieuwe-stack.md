---
titel: Automatische hersteltest van de back-up van de nieuwe stack
---

## Changelog
- `ops/backup/backup.sh`: commando `restore-test` en wekelijks na de dagelijkse back-up (`RESTORE_TEST_EVERY_DAYS`,
  standaard 7). De nieuwste back-up gaat in de wegwerpdatabase `avanta_api_restoretest` (aangemaakt door
  `ops/db/api-role.sql`, nooit de echte database); rijen per tabel en het aantal mediabestanden worden vergeleken met
  nu, daarna wordt de wegwerpdatabase leeggemaakt. Uitslag in `/backups/restore-test.json` (`geslaagd`,
  `waarschuwing`, `mislukt`); mislukt staat als `FOUT:` in het log. De rooktest draait de hersteltest elke run
  (structuurcheck M0-01; de kopie buiten de server volgt bij de hostingkeuze).
