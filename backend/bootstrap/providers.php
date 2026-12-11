<?php

use App\Providers\AppServiceProvider;
use App\Support\DomainProviders;

// Domain service providers (app/Domains/<Topic>/<Name>ServiceProvider.php) are found automatically.
return [
    AppServiceProvider::class,
    ...DomainProviders::discover(dirname(__DIR__).'/app/Domains'),
];
