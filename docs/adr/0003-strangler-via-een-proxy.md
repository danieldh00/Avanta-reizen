# 0003 Strangler-aanpak via één proxy op één origin

- Status: aangenomen (11-12-2026)

## Besluit
Op de testomgeving staat één nginx-container voor beide stacks. `/api`, `/sanctum`, `/up` en elk overgezet scherm
gaan naar Laravel en de SPA; al het andere gaat naar de bestaande app. Per domein: datamodel, API met tests,
Vue-scherm met tests, en daarna het oude scherm achter een feature-vlag uit.

## Gevolgen
- SPA en API zijn same-origin: geen CORS, cookies zijn first-party.
- Terugrollen per domein = de vlag en de proxyregel terugzetten; de database van de nieuwe stack staat los.
- De site gaat pas live op de nieuwe stack.
