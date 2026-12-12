---
titel: Reizigersaccount in het nieuwe CRM-stack
---

## Nieuws
- Reizigers kunnen een account maken, hun adres bevestigen, inloggen en hun aanmeldingen zien onder Mijn reizen. Hun gegevens halen ze op als Excel-bestand na een code per e-mail; het wachtwoord wijzigen kan daar ook.

## Changelog
Nieuwe stack: `/api/reiziger` met een eigen sessie (cookie `avanta_reiziger`), tabellen `customer_accounts`, `customer_sessions` en `customer_tokens` (migratie 0150), schermen onder `/account`. Tokens in e-maillinks staan na de `#` en gaan niet naar de server of naar Analytics. Registreren geeft voor elk adres hetzelfde antwoord, met limieten per adres en een algemeen plafond.

Het bevestigen en herstellen van een reizigersaccount heeft een ruimere limiet per adres (60 per 15 minuten), en de aanvraag van een herstellink geeft sneller en voor elk adres even snel antwoord.
