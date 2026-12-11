# Frontend (Vue)

SPA voor CRM, Beheer en reizigersaccount: Vue 3, TypeScript strict, Vite en vue-router (`docs/adr/0001`).
In ontwikkeling stuurt Vite `/api`, `/sanctum` en `/up` door naar Laravel (`AVANTA_BACKEND_URL`, standaard
`http://127.0.0.1:8000`), zodat SPA en API op één origin draaien.

```sh
cd frontend
npm ci
npm run dev          # http://localhost:5173/
npm run build        # typecontrole (vue-tsc) en productiebuild in dist/
```
