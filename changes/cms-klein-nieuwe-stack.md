---
titel: FAQ, menu's, lijstpagina's en blogcategorieën in de nieuwe stack
---

## Nieuws
- In het nieuwe CRM staan nu Veelgestelde vragen (met categorieën), Menu's, Lijstpagina's en Blogcategorieën en
  tags, onder Website. Het antwoord op een vraag schrijf je met de nieuwe teksteditor.

## Changelog
- Backend: migratie `0015_create_cms_small_tables` (tabellen `faq_categories`, `faqs`, `menu_items` met de vaste menu's
  van de site, `list_headers` met de vijf koppen, `post_terms`) en domein `app/Domains/Cms` met de API
  `/api/faq` (+ `/vragen`, `/categorieen`), `/api/menus`, `/api/lijstpaginas` en `/api/blog/categorieen-en-tags`
  (recht `content`, eigen limiet, auditlog per wijziging). Het FAQ-antwoord gaat altijd door `HtmlSanitizer`;
  menu-adressen alleen als pad op de site of https; submenu alleen onder een bovenste item van het hoofdmenu;
  maxima per lijst zoals in het oude CRM (50 categorieën, 500 vragen, 40 items per menu, 200 termen per soort).
  Foto's van lijstkoppen en termen komen uit de fotobibliotheek (`MediaCatalog`).
- Frontend: schermen `src/views/cms/` (lijst + zijpaneel, zelfde paden als het oude CRM), API-client
  `src/api/cms.ts`, e2e `e2e/cms.spec.ts` als redacteur op 1440 en 375 px met axe. De teksteditor heeft nu
  volledige woorden in de werkbalk (toegankelijke naam gelijk aan de zichtbare tekst).
