---
name: nieuw-crm-scherm
description: Bouwt een nieuw scherm in het CRM van de oude app (app/, /app/) volgens de vaste opbouw (routebestand, ingang van de module, menu, rechten, tests, design-controle, documentatie). Gebruik bij een nieuw CRM- of Beheerscherm in app/; voor de nieuwe Vue-SPA is het /nieuw-scherm.
---

# Nieuw CRM-scherm

Opbouw en regels: `docs/ARCHITECTUUR.md` §3a, `docs/WERKWIJZE.md` (*Leesbare code*) en `CLAUDE.md` (*Checklist voor
elke nieuwe feature*). Kijk naar een bestaand scherm als voorbeeld, zoals `app/src/contact/message-routes.js`.
Voorbeelden en aanroepen vind je met `graphify outline BESTAND` en `graphify callers NAAM` in plaats van brede greps.

## Stappen

1. **Routebestand**: `app/src/<module>/<onderwerp>-routes.js` met `// @ts-check`, een kopcommentaar en één functie
   `create<Onderwerp>Routes({ db, auth, … })` die een `express.Router()` teruggeeft.
   - Rechten op de server: `auth.requireGlobalRight('<recht>')` (of het recht per reis) als middleware op elke route.
     Een nieuw recht komt in `RIGHTS` in `app/src/crm/rights.js`.
   - Paden met `routePath` (`app/src/route-path.js`); Express 5 kent geen patroon in de parameter.
   - Id's uit de URL altijd samen met eigenaar/recht opzoeken; niet gevonden = 404.
   - HTML via `html\`…\`` en `renderCrmPage`; lijsten met de bouwstenen uit `crm/ui.js`; knoppenbalk: Verwijderen
     links, Opslaan rechts in één balk.
   - Formulieren: Zod-schema via `schemaFromFields` en `parseForm`; querystring via `queryText`/`allowedKey`; CSRF.
   - Wijzigingen in een transactie met `auth.audit(...)`; nooit persoonsgegevens of tokens in logboek of audit.
   - SQL met `$1`-parameters, geen `SELECT *`, geen N+1; index op nieuwe filters van groeiende tabellen.
2. **Ingang van de module**: één regel in `app/src/<module>/index.js`
   (`router.use(create<Onderwerp>Routes({ … }))`). `crm/routes.js` verandert alleen bij een nieuwe module.
3. **Menu**: één regel in `CRM_MENU` (`app/src/crm/layout.js`) met `label`, `href`, `icon` en `right`.
   Een Beheerscherm hoort in de groep van `beheer/instellingen/<groep>.js`.
4. **Tests**: `app/test/<onderwerp>.test.js` (eigen schema), minstens:
   - zonder sessie → naar inloggen;
   - ontbrekend recht → 403 en geen menu-item;
   - id van een andere eigenaar of onbekend id → 404;
   - geldige invoer, ongeldige invoer (melding per veld), CSRF ontbreekt, audit geschreven;
   - randgevallen (leeg, te lang, dubbel uitvoeren).
   Draai alleen deze test en `npm run lint && npm run typecheck`.
5. **Design-controle**: staat de module nog niet in `SCREEN_RULES` (`app/tools/design-check/changed-screens.js`),
   voeg een regel toe. Daarna lokaal (of via de subagent `design`):
   `node tools/design-check/check.js --paths=/app/<pad>/ --axe` op 1440 en 375.
6. **Documentatie**: het `CLAUDE.md` van de module (nieuw bestand erbij), `README.md` bij het onderdeel van de module,
   `docs/avg/` als het scherm persoonsgegevens toont of wijzigt.
7. **Releasenotes**: `changes/<naam>.md`; daarna `/pr-afronden`.
