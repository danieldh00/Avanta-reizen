# Gedeelde hulpfuncties (`app/src/shared/`)

Alleen wat voor deze map geldt; de algemene regels staan in de root-`CLAUDE.md` en gaan bij tegenspraak voor.
Wie in deze map een bestand toevoegt of de rol van een bestand verandert, werkt dit bestand bij in dezelfde PR.

Hier staan kleine functies zonder eigen domein die meer dan één module nodig heeft. Geen database, geen routes, geen
afhankelijkheid van een module (alleen `paths.js` en `security/vault.js`). Schrijf een hulpfunctie niet opnieuw in een
module: staat hij hier, gebruik hem; heeft een tweede module hem nodig, verplaats hem hierheen.

## Bestanden
- `text.js` (`textField`, `cleanLine`, `cleanValue`, `normalizeEmail`, `validId`, `isoOrEmpty`, `CONTROL_CHARACTERS`,
  `queryText` en `allowedKey` voor waarden uit de querystring)
- `dates.js` (`TIME_ZONE`, `TODAY_SQL`, `localDay`, `localDateTime`, `localTimestamp`: alles in Europe/Amsterdam)
- `form-schema.js` (Zod voor elk formulier uit een lijst velden: `schemaFromFields` maakt het schema uit de
  velddefinitie (soorten tekst, `textarea`, `richtext`, `password`, `checkbox` met `checkedValue`, `email`, `tel`,
  `date`, `integer` met `min`/`max`, `options`, eigen `check`, eigen `messages`), `parseForm` maakt schoon en geeft
  `{values, errors}` met per veld de eerste melding, `parseFormAsync` voor een schema met een wachtende controle;
  `cleanFieldInput`, `isValidDate`, `idList`). Regels over meer velden met `superRefine`; een nieuw wachtwoord met
  `newPasswordRule` uit `security/password-check.js`.
- `errors.js` (`asError`: een opgevangen waarde (`unknown` in een `catch`) als `Error` met `code`, `status` e.d.)
- `cli-env.js` (voor de opdrachtregelhulpmiddelen: `connectionString`, `masterKeyAvailable`, `existingMasterKey`)

Elders, maar ook gedeeld: `trips/slugs.js` (`slugify`, `slugBase`, `isDuplicateSlug`), `security/tokens.js`
(`hashToken`), `export/xlsx.js` (`escapeXml`), `site/format.js` (bedragen en datums voor de website).
