---
titel: Componentenbibliotheek voor de nieuwe CRM-schermen
---

## Changelog
- `frontend/src/components/`: eigen componentenbibliotheek (fase 0.7a, ADR 0009) volgens de gekozen schermopbouw
  (optie B, gedeeld scherm): AppShell (menu, kopbalk, kruimelpad, gebruikersmenu, meldingen), PageHeader, FilterBar en
  FilterChips, DataList (tabel vanaf 720 px, kaarten daaronder, sorteren, selectie, kolomprioriteit), ListPagination,
  SplitView, SidePanel, PanelTabs, FormField met TextInput, EmailInput, TextArea, SelectInput, CheckboxInput,
  RadioGroup, DateInput en MoneyInput (in centen), ActionBar, ConfirmDialog, StatusBadge, NoticeMessage, toasts,
  Empty/Loading/ErrorState en ExportButton (alleen .xlsx). Huisstijl en lettertype uit het huidige CRM.
- Elk component met Vitest- en axe-tests; conventietest en ESLint-regel `vue/no-restricted-html-elements`: views
  bouwen geen eigen tabel, invoerveld, knop of dialoog.
- Voorbeeldpagina `/componenten`, alleen in ontwikkeling (`router/dev-routes.ts`).
