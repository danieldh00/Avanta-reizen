<?php

use App\Support\DomainRoutes;

// Every domain keeps its own routes in app/Domains/<Topic>/<topic>-routes.php; this file only loads them.
// Routes here get the /api prefix and the api middleware group from bootstrap/app.php.
DomainRoutes::load(app_path('Domains'));
