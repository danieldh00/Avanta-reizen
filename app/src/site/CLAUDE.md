# Site (`app/src/site/`)

Alleen wat voor deze map geldt; de algemene regels staan in de root-`CLAUDE.md` en gaan bij tegenspraak voor.
Indeling in modules en parallel werken: `docs/ARCHITECTUUR.md`. Wie in deze map een bestand toevoegt of de rol van
een bestand verandert, werkt dit bestand bij in dezelfde PR (niet de tabel in de root).

## Bestanden
- `routes.js` (alle publieke URL's)
- `preview-routes.js` (`/voorbeeld/<token>/`: het voorbeeld van een concept uit het nieuwe CRM, alleen met de API-bron; nooit bewaard, geïndexeerd of gemeten)
- `content.js` (queries)
- `layout.js` (kop/voet)
- `page-view.js` (blog, tags, pagina's, FAQ, contact)
- `html.js` (escaping)
- `format.js`
- `seo.js` (JSON-LD, sitemap, robots.txt, llms.txt)
- `site-settings.js` (`res.locals.site`)
- `site-context.js` (middleware die `res.locals.site` per verzoek zet, met menu's, noindex, HSTS-preload en CSP; bepaalt welke adressen op de API wachten: alleen pagina's, nooit bestanden, foto's of het CRM)
- `video-consent.js` (startvlak van een YouTube-video: pas na een klik verbinding; ook voor het blok Video in `cms/block-render.js`)
- `redirects.js` (doorverwijzingen + 404-tellers; formulier van een nieuwe doorverwijzing als Zod-schema `REDIRECT_SCHEMA`)
- `analytics.js` (GA4-meet-ID, Clarity-project en de pagina's zonder Clarity of zonder Analytics, CSP; de cookiebalk zelf staat in `public/js/analytics.js`)
- `icons.js` (eigen SVG-iconen, inline)
- `homepage.js` (standaardinhoud van de vaste homepage en de controle van `DATA_DIR/homepage.json`, alleen nog bron voor de overname) en `home-view.js` (HTML van de homepage)
- `trip-view.js` (reizen en reisleiders)
- `site-content.js` (controle van `DATA_DIR/site-content.json`: lijstkoppen, reisleiders, tags, uitgelicht bericht, archieflink en fotogalerijen; alleen nog bron voor de overname, de site leest het niet)
- `content-transfer.js` (zet `site-content.json` en `homepage.json` eenmalig per deel over naar de database, `content_transfers`: lijstkoppen, reisleiders, galerijen als strookblok, blog (tags, uitgelicht, archieflink als instelling) en homepage als blokpagina; draait bij de start van de app en na de import)
- `json-store.js` (`readJsonFile`: leest die JSON-bestanden eenmalig voor de overname)
- `api/` (de publieke site op de Laravel-API, aan met `PUBLIC_API_URL`): `public-api-client.js` (verzoeken met `X-Avanta-Site-Token` en `X-Avanta-Visitor-Ip`, geheugen van 30 s, gedeelde aanroepen, een bewaard antwoord tot 10 min als de API wegvalt, `PublicApiError`), `api-content.js` (dezelfde methoden en velden als `content.js`), `api-photos.js` (foto's met versies: grootste versie als adres, versies voor `srcset` via `registerVariants` in `media/formats.js`; foto-id's in blokken worden foto's), `api-forms.js` (contact- en aanmeldformulier naar `POST /api/public/contact` en `/aanmelden`: ja/nee en vinkjes als echte waarden, antwoord van de API als melding of veldfouten; de routes `contact/routes.js` en `booking/routes.js` kiezen de API zodra `publicSite` er is), `public-source.js` (bundelt inhoud, menu's, lijstkoppen, instellingen, doorverwijzingen, de formulieren en de sitesleutel van de captcha uit `/api/public/site`; `publicSourceFromEnv`). `server.js` kiest: zonder `PUBLIC_API_URL` alles uit de eigen database, het CRM (`/app/`) blijft altijd op de eigen database.
