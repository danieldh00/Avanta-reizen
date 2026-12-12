---
name: nieuw-scherm
description: Bouwt een scherm in de nieuwe Vue-SPA uit de componentenbibliotheek (route, API-client met Zod, view, tests, e2e met axe op 1440 en 375). Gebruik bij elk nieuw scherm in frontend/.
---

# Nieuw scherm (frontend/)

Regels: `frontend/CLAUDE.md`; opbouw van het gedeelde scherm en de componenten: `frontend/README.md`,
*Componentenbibliotheek*, en het voorbeeld op `/componenten` (`npm run dev`). UI-teksten in het Nederlands, code in
het Engels.

## Stappen

1. **API eerst**: bestaat het endpoint nog niet, bouw het met `/nieuwe-route`. Schrijf dan
   `frontend/src/api/<onderwerp>.ts`: per aanroep een functie die `api.request(pad, { schema })` gebruikt, met het
   Zod-schema van het antwoord en het type via `z.infer`. Nooit `fetch` of `axios` elders. Exporteer het schema en
   zet het met het voorbeeldantwoord uit `contracts/` in `src/api/__tests__/contracts.test.ts` (`contracts/README.md`).
2. **Route en menu per domein** (nooit `src/router/index.ts` of de schil aanpassen):
   - `src/views/<domein>/routes.ts` exporteert `routes: RouteRecordRaw[]`: children van de CRM-schil `/app`, met een
     relatief pad (`'beheer/instellingen'`), lazy import van de view en `meta: { permission: '<recht>', title: '<Naam>' }`
     (`title` vormt het kruimelpad; alleen een route met `name` wordt daar een link). De URL volgt de oude schermen (`/app/...`);
   - `src/views/<domein>/nav.ts` exporteert `nav: DomainNav` (`group`, `order`, `items` met `permission`);
   - `src/router/domains.ts` laadt beide vanzelf. Schermen buiten het CRM (`/account/...`, openbaar met
     `meta.public: true`) gaan via de kernthread in `index.ts`.
3. **View** in `src/views/<domein>/<Naam>View.vue`, alleen uit componenten van `@/components`; de CRM-schil
   (`CrmLayout.vue`, met `AppShell`) staat er al omheen:
   - lijst + detail: `SplitView` met `PageHeader`, `FilterBar`, `DataList` en bij een open record
     `SidePanel` met `PanelTabs` en `ActionBar` (Verwijderen links, Opslaan rechts); detail in de URL (`/reizen/:id`);
   - laden, leeg en fout: `LoadingState`, `EmptyState`, `ErrorState`;
   - formulieren: invoervelden met `:error="fieldError('<veld>')"`, versturen via `useSubmit`, melding met
     `showToast` of `NoticeMessage`.
   Geen kale `<table>`, `<input>`, `<select>`, `<textarea>`, `<dialog>` of `<button>`. Mist er iets, maak dan eerst
   een component (eigen bestand, export in `index.ts`, test met `expectNoAxeViolations`).
4. **Unit-tests** in `src/views/__tests__/<Naam>View.test.ts`: mock de API-client met `vi.mock`, test laden, leeg,
   fout, versturen en veldfouten. Een client krijgt een test in `src/api/__tests__/`.
5. **E2E** in `frontend/e2e/<naam>.spec.ts`: het scherm op 1440 en 375 px met `expectNoAxeViolations` en
   `expectNoHorizontalScroll`; log in zoals `e2e/login.spec.ts`.
6. **Controle**
   ```sh
   cd frontend && npm run lint && npm run format:check && npm run typecheck && npm run test:coverage
   npm run test:e2e   # met Laravel op 127.0.0.1:8000 en AVANTA_E2E_EMAIL/AVANTA_E2E_PASSWORD
   ```
   Bekijk het scherm zelf op 1440 en 375 px (een schermafbeelding alleen voor jezelf, niet in de repo).
7. **Snelheid**: noteer de grootte van het nieuwe stuk bundel (`npm run build`) in het stand-bestand van de PR (`docs/stand/<pakket>-<naam>.md`, kopje *Snelheid*; opbouw in `docs/stand/README.md`).
8. Afronden: `changes/<naam>.md`, een stand-bestand in `docs/stand/` (alleen de kernthread werkt `docs/STAND.md` bij), en skill `/pr-afronden`.
