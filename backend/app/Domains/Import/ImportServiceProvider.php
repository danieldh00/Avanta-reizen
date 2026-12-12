<?php

namespace App\Domains\Import;

use Illuminate\Support\ServiceProvider;

/**
 * The WordPress import (artisan only; no routes).
 */
class ImportServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ImportWordPressCommand::class]);
        }
    }
}
