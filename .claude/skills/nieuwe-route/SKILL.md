---
name: nieuwe-route
description: Voegt een API-route toe aan de nieuwe Laravel-backend (domeinmap, limiet, rechten, auditlog, tests 401/403/404). Gebruik bij elk nieuw endpoint onder /api in backend/.
---

# Nieuwe route (backend/)

Regels: `backend/CLAUDE.md`. Code en commentaar in het Engels, meldingen in `lang/nl/`.

## Stappen

1. **Domein kiezen**: `backend/app/Domains/<Onderwerp>/`. Bestaat het domein nog niet, maak de map met een
   `<onderwerp>-routes.php` en, als het eigen limieten of commando's heeft, een `<Onderwerp>ServiceProvider` in
   dezelfde map. `DomainRoutes` laadt het routebestand en `DomainProviders` de provider vanzelf; nooit `routes/web.php`.
2. **Route** in `<onderwerp>-routes.php`, met:
   - `auth:sanctum`, tenzij de route bewust openbaar is (dan in de PR-tekst zeggen waarom);
   - een eigen limiet `throttle:<naam>` met `RateLimiter::for('<naam>', …)` (per gebruiker, of per IP als openbaar);
   - een naam (`->name('<onderwerp>.<actie>')`).
3. **Controller** (één actie per klasse met `__invoke` of een resourcecontroller) in de domeinmap. Invoer via een
   Form Request of `Validator::make` met regels; eigen veldnamen in `attributes` van `lang/nl/validation.php` (alle regels hebben al een Nederlandse melding, `DutchTranslationsTest`).
4. **Rechten op de server**: een id uit de URL altijd samen met eigenaar of recht opzoeken (`firstOrFail` binnen die
   scope, zodat een record van een ander 404 geeft). Ontbrekend recht: 403 via `can:<recht>` op de route
   (Gate per `Permission`) of een Policy; reisleider alleen eigen reizen (`hasGlobalPermission` voor ongefilterde lijsten).
5. **Auditlog**: elke beheeractie en elke inzage van bijzondere gegevens met `AuditLog::record('<onderwerp>.<actie>',
   $actorId, $subject, ['reason' => …])`; nooit inhoud van persoonsgegevens, wachtwoorden of tokens.
6. **Antwoord** als JSON met alleen de velden die de SPA nodig heeft (een API Resource of een array); geen
   `SELECT *`-achtige `toArray()` van een heel model met gevoelige velden. Geen N+1: `with()` waar nodig.
7. **Tests** in `backend/tests/Feature/<Onderwerp>/`:
   - goed pad met de JSON-vorm;
   - zonder sessie 401, ontbrekend recht 403, record van een ander 404;
   - ongeldige invoer 422 met de Nederlandse melding;
   - de limiet (`assertTooManyRequests`) en de auditregel.
8. **Contract en SPA-kant**: een voorbeeldantwoord `contracts/<onderwerp>.<actie>.json` (verzonnen waarden,
   `contracts/README.md`) en in de test van het goede pad `ApiContract::assertMatches($response, '<onderwerp>.<actie>')`;
   een client in `frontend/src/api/<onderwerp>.ts` met het Zod-schema van dit antwoord (skill `/nieuw-scherm`) en een
   regel in `frontend/src/api/__tests__/contracts.test.ts`. Voorbeeld, controller en schema veranderen in dezelfde PR.
9. **Controle en afronden**
   ```sh
   cd backend && php artisan test && vendor/bin/pint --test && php -d memory_limit=1G vendor/phpstan/phpstan/phpstan analyse --no-progress
   node tools/stack-guards.js
   ```
   Daarna `changes/<naam>.md`, `docs/avg/` bij persoonsgegevens, een stand-bestand in `docs/stand/` (alleen de kernthread werkt `docs/STAND.md` bij), en skill `/pr-afronden`.
