---
titel: Releases werken weer
---

## Changelog
- `release.yml` stopte sinds 1.6.8 op de image-scan, omdat de laag met Alpine-updates uit de buildcache kwam. Die laag
  krijgt nu een datum (`APK_REFRESH`) en wordt opnieuw gebouwd; op de server gebeurt dat wekelijks (`install.sh`).
- `tools/release-tags.js` maakt de tag en GitHub Release voor elke versie die er nog geen heeft, ook voor versies uit een
  mislukte run en bij meerdere fragmenten in één run.
- CI: mislukt de voorbereidende job `changes`, dan draaien de tests juist wel (eerder: overgeslagen en groen). Een
  wijziging in de lijst met servertaken start ook de backendtests.
- Design-controle: een foutpagina (HTTP 4xx/5xx) of een inlogformulier dat niet werkt telt als ernst hoog.
- De hook tegen pushen naar main ontleedt het commando in plaats van de tekst te doorzoeken, en `session-start.sh` zet de
  pre-push-controle aan.
- `ops/docker-compose.yml`: alleen de API vult een nieuw mediavolume; bij een nieuwe installatie kon het volume anders van
  root zijn en was uploaden onmogelijk.
