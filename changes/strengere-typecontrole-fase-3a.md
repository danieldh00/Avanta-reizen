---
titel: Strengere typecontrole, fase 3a (echte typen voor Express en de database)
---

## Changelog
- De typecontrole kent nu de echte typen van Express, pg en busboy (`@types/express`, `@types/pg`, `@types/busboy` als
  ontwikkelafhankelijkheid; niet in het image).
- Nieuw `app/src/types/` met alleen typen (`.d.ts`, geen bouwstap): `express.d.ts` voor de velden die de eigen
  middleware op een verzoek zet (`req.user`, `req.session`, `req.pending`, `req.customer`) en `database.d.ts` met
  `AvantaDb` en `AvantaDbClient`. Alle JSDoc met `{query: Function}` of `db: any` gebruikt die nu, zodat de uitkomst
  van een transactie getypt is.
- Waarden uit de querystring gaan via `queryText` en `allowedKey` (`shared/text.js`): een herhaalde parameter
  (`?status=a&status=b`) of een object (`?status[x]=1`) telt als leeg in plaats van als lijst door te lopen.
- Middleware en `guard` in JSDoc als `RequestHandler` in plaats van `Function`; `createAccountRouter` geeft
  `customerFor` en `prefillFor` getypt terug.
- Openstaande meldingen voor `noImplicitAny` van 2047 naar 1106; die optie zelf volgt in de volgende fase.
