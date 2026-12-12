---
titel: Scherm Blog in de nieuwe stack
---

## Nieuws
- Nieuw scherm Blog (Website > Blog, recht `content`): berichten maken, de inhoud opbouwen uit dezelfde blokken als
  pagina's, een publicatiedatum kiezen (in de toekomst = ingepland), categorieën, tags en het uitgelichte bericht
  kiezen, het adres wijzigen (met doorverwijzing), versies terugzetten en online of offline zetten.

## Changelog
- `/api/blog/{id}` geeft ook `term_choices` (alle categorieën en tags), zodat het scherm ze kan aanbieden.
- API-contract `posts.index`.
- `ActionBar`: knoppen lopen op een smal scherm door naar een volgende regel in plaats van buiten beeld te vallen.
