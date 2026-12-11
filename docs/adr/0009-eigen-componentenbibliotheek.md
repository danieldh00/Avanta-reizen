# 0009 Eigen herbruikbare componentenbibliotheek

- Status: aangenomen (11-12-2026)

## Besluit
De frontend gebruikt zoveel mogelijk herbruikbare Vue-componenten. Die bibliotheek bouwen we zelf op de huidige
huisstijl, zonder UI-framework als dependency. Hij komt er vóór het eerste echte scherm (fase 0.7a). Een scherm wordt
samengesteld uit bibliotheekcomponenten plus een API-client; een nieuw of uitgebreid component is een eigen kleine PR
in `frontend/src/components/`. Een lintregel en een conventietest bewaken dat views geen kale tabellen, invoervelden
of dialogen bouwen.
