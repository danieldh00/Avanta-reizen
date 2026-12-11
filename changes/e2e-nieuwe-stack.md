---
titel: End-to-end tests voor de nieuwe stack
---

## Changelog
- Nieuwe stack: Playwright-tests (`frontend/e2e/`) tegen Laravel en de gebouwde Vue-SPA op 1440 en 375 px, met
  axe op WCAG 2.2 AA en een controle op horizontaal scrollen (`e2e.yml`, job `e2e`). Lokaal: `npm run test:e2e`
  in `frontend/` met Laravel op poort 8000.
