# Frontend (Vue)

SPA voor CRM, Beheer en reizigersaccount: Vue 3, TypeScript strict, Vite en vue-router (`docs/adr/0001`).
In ontwikkeling stuurt Vite `/api`, `/sanctum` en `/up` door naar Laravel (`AVANTA_BACKEND_URL`, standaard
`http://127.0.0.1:8000`), zodat SPA en API op één origin draaien.

```sh
cd frontend
npm ci
npm run dev          # http://localhost:5173/
npm run build        # typecontrole (vue-tsc) en productiebuild in dist/
```

## Componentenbibliotheek

Schermen worden samengesteld uit de componenten in `src/components/` (ADR 0009), geïmporteerd uit `@/components`.
De vaste opbouw is het gedeelde scherm (keuze 0.6, optie B): `AppShell` met daarin `SplitView`; links `PageHeader`,
`FilterBar` en `DataList`, rechts bij een open record `SidePanel` met `PanelTabs`, invoervelden en `ActionBar`
(Verwijderen links, Opslaan rechts). Onder 1024 px vult het zijpaneel het scherm, onder 720 px klapt het menu in en
toont `DataList` kaarten.

- Bekijk alle componenten met voorbeeldgegevens op `http://localhost:5173/componenten` (alleen `npm run dev`).
- Views gebruiken geen kale `<table>`, `<input>`, `<select>`, `<textarea>`, `<dialog>` of `<button>`: ESLint en
  `src/components/__tests__/conventions.test.ts` bewaken dat.
- Bedragen in centen (`MoneyInput`, `formatEuro`; bind `v-model:invalid` en blokkeer Opslaan zolang het bedrag ongeldig is), tijden in Europe/Amsterdam (`formatDate`), exports alleen als
  .xlsx (`ExportButton`).
- Nieuw component: eigen bestand (onder 200 regels) in `src/components/`, export in `index.ts`, test met
  `expectNoAxeViolations` in `src/components/__tests__/`.

## Instellingen

Beheer > Instellingen (`/app/beheer/instellingen/:groep/:sectie`, recht `systeem`) leest de groepen en velden uit
`GET /api/instellingen` en bouwt per sectie het formulier met `SettingsForm`. Opslaan stuurt alleen de gewijzigde
velden (`PATCH`); geheimen worden nooit getoond en zijn te wissen met het vinkje "wissen". Een nieuwe instelling komt
alleen in de backend (`backend/app/Domains/Settings`); het scherm toont hem vanzelf.

## Fotobibliotheek

Website > Fotobibliotheek (`/app/fotobibliotheek/:id?`, recht `media`) toont de foto's met `PhotoGrid`, zoekt met
`FilterBar` en uploadt met `FileInput` naar `POST /api/media`. Een nieuwe foto heeft status "Wordt verwerkt" tot de
queue de WebP-varianten heeft gemaakt; lijst en zijpaneel vragen dan elke 3 seconden opnieuw (hooguit 40 keer).
Afbeeldingen komen van `/api-media/` (in productie door nginx geserveerd, niet door Laravel).

## Reistypes en landen

Reizen > Reistypes en landen (`/app/reistypes-en-landen/:id?`, recht `reizen`) laadt alle categorieën in één keer
(ongeveer 300) en filtert in de browser op soort (`FilterChips`) en tekst. Het zijpaneel (`CategoryPanel`) wijzigt
naam, slug, soort, icoon, inleiding, volgorde en "tonen op de homepage" en stuurt alleen gewijzigde velden.
`CategoryPhoto` kiest een foto uit de fotobibliotheek (alleen foto's die klaar zijn) en `CategoryMerge` voegt een
dubbeling samen met een categorie van dezelfde soort. `/app/reistypes-en-landen/nieuw` maakt een nieuwe categorie.
