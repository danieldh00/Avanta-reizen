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
