# Audit 28-12: bewaking

- **Wat**: M5 (alarmmail buiten de wachtrij om), M6 (actuele ernst van een incident), M7 (controle op back-up en
  hersteltest via het volume `api-backup-status`), M8 (heartbeat alleen vanuit het nieuwe CRM zodra de site op de API
  draait), M9 (livegang-controle: mailserver, bewaking, meldadres, heartbeat, betalingen), L8 (melding als de laatste ronde
  te oud is), L9 (afgebroken opschoonronde), L10 (https-controle en knop *Testmelding*), L11 (slot van geplande taken
  vervalt na 10 of 120 minuten). Nieuwe controle op de sleutel van de kluis. M58 deels: Beheer > Systeem linkt naar de
  schermen die alleen de oude app heeft.
- **Thread**: server, releases en bewaking
- **Migraties**: geen
- **Open**: vóór het opruimen van `app/` (fase 5) eigen schermen voor updates, download van back-ups en onderhoudsmodus in
  het nieuwe Beheer. De onderhoudsmodus van de oude app sluit het nieuwe CRM en de API niet.

## Open voor Daniël
Meldadres en heartbeatadres invullen (Beheer > Instellingen > Systeem > Bewaking) en daarna in Beheer > Systeem op
*Testmelding* klikken.
