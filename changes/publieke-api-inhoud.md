---
titel: Publieke lees-API voor pagina's, blog, FAQ en doorverwijzingen
---

## Nieuws
- De openbare lees-API van de nieuwe stack bevat nu ook pagina's, blog, veelgestelde vragen, menu's, koppen van
  lijstpagina's, de sitemap, zoeken en de doorverwijzingen. De website kan hiermee straks al zijn inhoud uit de nieuwe
  stack halen.

## Changelog
- `/api/public/paginas?pad=`, `/blog`, `/blog/kenmerken`, `/blog/selectie?slugs=`, `/blog/bericht/{adres}`,
  `/blog/term/{categorie|tag}/{adres}`, `/faq`, `/menus`, `/lijstkoppen`, `/site`, `/sitemap`, `/zoeken?q=`,
  `/doorverwijzing?pad=` en `POST /doorverwijzing/treffer`.
- Alleen gepubliceerde inhoud in de gepubliceerde stand (nooit het concept); een gepland blogbericht blijft verborgen tot
  zijn datum. Instellingen alleen uit een vaste lijst zonder geheimen. Zelfde limiet en cache als het reisaanbod.
