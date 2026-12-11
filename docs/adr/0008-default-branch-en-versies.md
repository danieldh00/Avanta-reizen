# 0008 Default branch `main`, versies als git-tags

- Status: aangenomen (11-12-2026)

## Besluit
- De default branch blijft `main`; waar documenten "master" noemen, lees de default branch.
- De nieuwe stack krijgt versies als git-tags met GitHub Releases, uitsluitend gemaakt door de release-workflow.
  De nummering loopt door vanaf de huidige 1.x; bij de cutover wordt het 2.0.0 (alleen op Daniëls woord).
- Elke PR met app-wijzigingen heeft een fragment in `changes/`. Het scherm "Wat is er nieuw" leest een
  `releases.json` die de build maakt. Tot de cutover blijft de huidige release van `app/` werken zoals nu.
