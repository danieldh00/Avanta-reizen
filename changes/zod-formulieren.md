---
titel: Invoercontrole met Zod voor contact- en aanmeldformulier
---

## Changelog
- Nieuwe afhankelijkheid `zod` (4.6.7) en `src/shared/form-schema.js`: het Zod-schema van een formulier wordt gemaakt
  uit dezelfde velddefinitie die het formulier tekent (`schemaFromFields`), `parseForm` maakt de invoer schoon en geeft
  per veld de eerste melding. Het type van de waarden volgt met `z.infer` uit het schema.
- Contactformulier (`CONTACT_SCHEMA`, type `ContactValues`) en aanmeldformulier (`bookingSchema`, met de regels over
  meer velden: toestemmingsvinkje bij een bijzonder veld, geboortedatum, postcode) gebruiken het; de eigen
  controlefuncties per veld zijn weg. Het CRM gebruikt hetzelfde schema bij het wijzigen van persoonsgegevens.
- Meldingen en gedrag zijn gelijk gebleven (zelfde teksten, zelfde volgorde per veld).
