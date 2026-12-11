# Backend (Laravel)

JSON-API van Avanta Reizen: alles onder `/api`, plus `/up`. Geen Blade en geen webroutes (`docs/adr/0001`).
Elk domein heeft een eigen map `app/Domains/<Onderwerp>/` met zijn routes in `<onderwerp>-routes.php`;
`routes/api.php` laadt die automatisch (`app/Support/DomainRoutes.php`).

```sh
cd backend
composer install
cp .env.example .env && php artisan key:generate
php artisan serve                                     # http://127.0.0.1:8000/api/status
DB_USERNAME=… DB_PASSWORD=… php artisan test          # PostgreSQL-database app_test, nooit SQLite
```

## Inloggen (Fortify + Sanctum, `docs/adr/0007`)
- `POST /api/auth/login` (`email`, `password`, `remember`) en `POST /api/auth/logout`: Fortify headless, alleen
  JSON. Eerst `GET /sanctum/csrf-cookie`; de SPA stuurt `XSRF-TOKEN` terug als `X-XSRF-TOKEN`. Vijf pogingen per
  minuut per e-mailadres en IP.
- `GET /api/user`: de ingelogde gebruiker (`id`, `name`, `email`, `may_stay_logged_in`), anders 401.
- "Ingelogd blijven" werkt alleen voor gebruikers zonder `gegevens.*`-rechten (`User::mayStayLoggedIn`), cookie
  `AUTH_REMEMBER_DAYS` dagen.
- Geen registratie: een gebruiker aanmaken met `php artisan user:create naam@example.com --name="Naam"` (wachtwoord
  minimaal 12 tekens en niet bekend uit datalekken; `--password-stdin` voor scripts).
- Inloggen, mislukte pogingen, blokkades en uitloggen staan in het auditlog (`audit_log`, append-only via een
  databasetrigger, IP ingekort, nooit het getypte e-mailadres).
