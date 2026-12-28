# frontend/ — werkgeheugen (Vue-SPA)

SPA voor CRM, Beheer en reizigersaccount (`docs/adr/0001`). Bij tegenspraak geldt de root-`CLAUDE.md`; dit bestand
vult hem aan voor `frontend/`. Code, identifiers en codecommentaar in het **Engels**; UI-teksten, docs en PR-teksten in
het **Nederlands**.

## Kaart

| Pad                            | Inhoud                                                                                                                                                              |
| ------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `src/api/http.ts`              | de enige plek die `fetch` aanroept: `api.request(pad, { schema })` met Zod, CSRF (419 opnieuw), 401 wacht op opnieuw inloggen (`src/relogin.ts`) en doet het verzoek nog eens, 422 naar veldfouten, 429 als Nederlandse melding |
| `src/api/<onderwerp>.ts`       | API-client per onderwerp met het Zod-schema van het antwoord (`auth.ts`, `system.ts`)                                                                               |
| `src/api/__tests__/contracts.test.ts` | elk voorbeeldantwoord in `contracts/` (root) moet door zijn Zod-schema; de backend controleert dezelfde bestanden |
| `src/components/`              | componentenbibliotheek (`docs/adr/0009`), import alleen via `@/components`; voorbeelden op `/componenten`; `RichTextEditor` (TipTap) laadt los via `defineAsyncComponent`, niet in de hoofdbundel; zijn schema (`rich-text-nodes.ts`) volgt `HtmlSanitizer::ALLOWED`                                                           |
| `src/composables/useSubmit.ts` | bezig, algemene fout en veldfouten van een formulier                                                                                                                |
| `src/composables/useUnsavedChanges.ts` | niet-opgeslagen werk: `const release = useUnsavedChanges(() => changed.value)` in elk paneel met een formulier; sluiten of weggaan vraagt dan eerst (`UnsavedDialog` in AppShell, `unsavedGuard` in de router); `release()` vlak voor `removed` of na aanmaken |
| `src/composables/useTripFilter.ts` | filter op reis van een lijst, begint met `?reis=<id>` uit het adres |
| `src/composables/existingPage.ts` | elke lijst met pagina's: terug naar de laatste bestaande pagina als de gevraagde leeg is |
| `src/composables/usePreview.ts`, `src/api/preview.ts` | knop *Voorbeeld* van Pagina's en Blog: bewaart het concept en opent het tijdelijke adres op de publieke site in een nieuw tabblad |
| `src/relogin.ts`, `src/views/SessionDialog.vue` | verlopen sessie: inlogvenster over het scherm, zodat getypte tekst blijft staan; `LoginSteps.vue` is gedeeld met het inlogscherm |
| `src/router/navigation-failure.ts` | een scherm dat niet kon openen (storing, geen verbinding): `App.vue` toont een foutscherm met *Opnieuw proberen* |
| `src/error-reporting.ts` | fouten die geen scherm opvangt (Vue `errorHandler`, `error`, `unhandledrejection`): één foutmelding tegelijk en een kort rapport naar `POST /api/client-errors` (soort, melding, routenaam; max. 5 per pagina); API-fouten (`ApiError`) niet |
| `src/router/`                  | routes standaard privé (`meta.public` voor openbaar), `guard.ts`, `guest-guard.ts` (inlogscherm alleen zonder sessie), `safe-redirect.ts`, `dev-routes.ts`                                                               |
| `src/router/domains.ts`        | laadt `src/views/<domein>/routes.ts` (children van `/app`) en `nav.ts` (menu) vanzelf |
| `src/views/CrmLayout.vue`      | CRM-schil op `/app`: AppShell, menu per recht (`buildNav` + `visibleNav`), kruimelpad uit `meta.title`, uitloggen |
| `src/permissions.ts`           | rechten (`PERMISSIONS`, `can`), menu-onderdelen per domein (`DomainNav`, `buildNav`, `visibleNav`) |
| `src/session.ts`               | huidige gebruiker (`ensureSession`, `clearSession`, `useSession`)                                                                                                   |
| `src/prefetch.ts`, `src/api/first-load-prefetch.ts` | klein tweede instappunt (alleen in de build, via `vite.config.ts`): start op `/app`-paden zonder querystring al vóór de hoofdbundel `GET /api/user` en de eerste gegevens van het scherm (lijst `SCREEN_DATA`); `api.request` neemt een gestart antwoord voor precies dat pad één keer over (binnen 10 s); elk verzoek dat gegevens verandert (inloggen, opslaan) wist de nog niet gebruikte antwoorden. Naast `http.ts` de enige plek met `fetch` |
| `src/boot-shell.ts`, `src/boot-shell.css` | skelet van de CRM-schil in `index.html` tot Vue start, alleen op `/app` (`data-boot` op `<html>`, gezet door `src/prefetch.ts`) |
| `public/sw.js`, `src/service-worker.ts` | service worker (alleen in de build): bewaart alleen `index.html` en `/spa-assets/`, nooit API-antwoorden; het netwerk gaat voor, de bewaarde schil (met de koppen van de server en al zijn bestanden) alleen zonder verbinding, bij een 5xx of na 4 seconden, en alleen op paden waarop de SPA echt geladen is; bij een ontbrekend bestand van een oude release laadt de router de pagina één keer opnieuw. Verandert de werking, verhoog dan `VERSION` in `sw.js` |
| `src/router/preload.ts` | `preloadRouteComponents`: start de code van het scherm vóór de inlogcontrole, zodat die tegelijk met `/api/user` laadt |
| `src/views/`                   | schermen, alleen opgebouwd uit componenten en een API-client                                                                                                        |
| `e2e/`                         | Playwright op 1440 en 375 px met axe (`a11y.ts`) tegen Laravel en de gebouwde SPA                                                                                   |

## Commando's

```sh
npm ci
npm run lint && npm run format:check && npm run typecheck
npm run test:coverage                 # Vitest, drempel 80%
npm run test:e2e                      # start zelf vite preview; Laravel moet op 127.0.0.1:8000 draaien
```

In de cloud-sandbox: `AVANTA_CHROMIUM_PATH` naar de vooraf geïnstalleerde Chromium; voor de inlogtest
`AVANTA_E2E_EMAIL` en `AVANTA_E2E_PASSWORD` van een gebruiker uit `php artisan user:create --password-stdin`
(zonder rol); voor schermen met een recht `AVANTA_E2E_ADMIN_EMAIL` en `AVANTA_E2E_ADMIN_PASSWORD` (`--role=beheerder`) en
`AVANTA_E2E_EDITOR_EMAIL` en `AVANTA_E2E_EDITOR_PASSWORD` (`--role=redacteur`, onder meer de fotobibliotheek).
De loginlimiet is 5 per minuut per adres: log per viewport per spec hooguit één keer in, en geef een nieuwe spec met
veel logins een eigen gebruiker (in `.github/workflows/e2e.yml`).

## Regels

- **Schermen uit componenten**: geen kale `<table>`, `<input>`, `<select>`, `<textarea>`, `<dialog>` of `<button>`
  in `src/views/` (ESLint + `conventions.test.ts`). Ontbreekt er iets, maak dan een component (onder 200 regels,
  export in `index.ts`, test met `expectNoAxeViolations`). Skill `/nieuw-scherm`.
- **API alleen via `api.request`** met een Zod-schema uit `zod/mini` (`z.nullable(x)`, `z.int()`, `z.extend(a, {...})`; de klassieke `zod` met methodeketens alleen in tests, anders groeit de hoofdbundel); nooit `fetch` of `axios` elders (`tools/stack-guards.js`).
  Een antwoord dat niet past is een `ApiContractError`, geen stille fout.
- **Formulieren** via `useSubmit`; veldfouten met `fieldError('<veld>')` naast het veld. Controle op de server is
  leidend; de SPA verbergt alleen.
- **Routes zijn privé** tenzij `meta.public: true`. Een scherm dat een recht vraagt krijgt `meta.permission: '<recht>'`
  (anders scherm "Geen toegang"); menu-items met `permission` en `visibleNav` (`src/permissions.ts`), knoppen met `can()`. Terugkeren na inloggen alleen via `safeRedirect`.
- **Snelheid van de eerste lading**: `vite.config.ts` zet de CRM-schil met zijn chunks als `modulepreload` in
  `index.html`, en `index.html` laadt de lettertypes vooraf. Een nieuw lijstscherm zet zijn eerste GET in `SCREEN_DATA` van `src/api/first-load-prefetch.ts`, met een regel in de
  test ernaast die de API-client aanroept (de test vergelijkt de paden). Komt er een
  groot pakket in de schil, laad het dan los (`defineAsyncComponent`), anders laadt elke pagina het vooraf.
- **TypeScript strict** en `strictTypeChecked`: geen `any`, geen onnodige type-asserties.
- Bedragen in centen (`MoneyInput`, `formatEuro`), tijden in Europe/Amsterdam (`formatDate`), exports alleen .xlsx.
- Netjes op 1440 en 375 px; een nieuw scherm krijgt een e2e-test met `expectNoAxeViolations` en
  `expectNoHorizontalScroll`.
- **Releasenotes**: elke wijziging in `frontend/` krijgt een fragment `changes/<naam>.md`.
