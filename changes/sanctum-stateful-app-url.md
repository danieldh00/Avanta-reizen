---
titel: Inloggen blijft behouden op de testomgeving
---

## Nieuws
- Na het inloggen op de testomgeving blijf je ingelogd (voorheen werd je direct weer naar het inlogscherm gestuurd).

## Changelog
`config/sanctum.php`: de host van `APP_URL` is altijd een stateful domein, ook als `SANCTUM_STATEFUL_DOMAINS` niet is gezet. Zonder dat startte de API geen sessie voor de SPA en gaf `/api/me` 401 na een geslaagde login. Test: `SanctumStatefulTest`.
