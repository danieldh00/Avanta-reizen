---
titel: Betaalherinneringen en betaalpagina in het nieuwe CRM
---

## Nieuws
- Op de betalingenpagina van een aanmelding staat de knop Herinnering sturen, met de geschiedenis van eerdere
  herinneringen. Staat Mollie aan, dan bevat de mail een betaallink.
- Optioneel stuurt het systeem elke ochtend zelf herinneringen aan wie te laat is (Instellingen > Betalingen >
  Herinneringen; standaard uit).
- Reizigers kunnen via de betaallink online betalen op een eigen pagina.

## Changelog
Nieuwe stack: migratie 0090 (`payment_reminders`, geen adres of mailtekst), `PaymentReminders` (verzenden onder de
aanmeldingsvergrendeling, minimale afstand, maximum per termijn), commando `payments:remind` (dagelijks 08:00),
`POST /api/betalingen/{aanmelding}/herinnering`, instellingen `payment_reminder_*`. Het betalingenoverzicht leest
expliciete kolommen in plaats van `bookings.*`. SPA: openbare routes `/betalen/:link` en `/betalen/:link/klaar`;
nginx stuurt alleen de uuid-vorm naar de SPA.
