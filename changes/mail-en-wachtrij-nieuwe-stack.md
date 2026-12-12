---
titel: E-mail en wachtrij in de nieuwe stack (fase 3.1)
---

## Nieuws
- Beheer > Instellingen > E-mail in het nieuwe CRM: mailserver (SMTP of Exchange Online-connector), meldingen aan
  kantoor, bevestiging aan de reiziger, infobrief-tempo en mail-opmaak, met een knop voor een testmail.
- Nieuw scherm Beheer > Wachtrij: hoeveel taken wachten, welke mislukt zijn, en een mislukte taak opnieuw proberen of
  verwijderen.

## Changelog
- `backend/app/Domains/Mail`: instellingengroep `e-mail` (velden en standaarden als in de huidige app), standaardmailer
  `avanta` (`SettingsTransport`) die de mailserver per bericht uit de instellingen leest, afzender en antwoordadres zet
  en het logo inbedt; altijd TLS 1.2+ met gecontroleerd certificaat (STARTTLS verplicht), alleen naar een openbaar
  adres en verbonden op het gecontroleerde adres (`MailHostGuard` met `Support/Net/PublicAddress`, ook CGNAT en IPv6 met een IPv4-adres erin geweigerd; `MAIL_ALLOW_PRIVATE_HOSTS` voor lokaal). Testmail
  `POST /api/e-mail/testmail`, alleen naar het eigen adres (recht
  `systeem`, 5/min en 30/dag, audit) met Nederlands advies op basis van de SMTP-code. Mail-opmaak in
  `resources/views/mail` (kleur met contrastcontrole, voettekst).
- `backend/app/Domains/Queue`: `GET /api/wachtrij`, opnieuw proberen en verwijderen van mislukte taken (audit), zonder
  payload of e-mailadressen; mislukte taken na 30 dagen gewist (`queue:prune-failed`, dagelijks 03:40).
- Migratie `0013_create_jobs_table` (jobs, job_batches, failed_jobs); `QUEUE_CONNECTION=database` in `ops/` en
  `backend/.env.example`. Test `QueuedMailTest`: elke notificatie loopt via de wachtrij.
- `frontend`: testmail onder Instellingen > E-mail > Mailserver (`TestMailForm`), scherm `views/queue` (Wachtrij).
