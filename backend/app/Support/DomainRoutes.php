<?php

namespace App\Support;

use Illuminate\Support\Facades\File;

/**
 * Loads the route files of all domains, so a new domain never has to touch routes/api.php.
 */
final class DomainRoutes
{
    /**
     * Require every app/Domains/<Topic>/<topic>-routes.php file in a stable (alphabetical) order.
     */
    public static function load(string $domainsPath): void
    {
        foreach (self::files($domainsPath) as $file) {
            require $file;
        }
    }

    /**
     * The route files of all domains, sorted by path.
     *
     * @return list<string>
     */
    public static function files(string $domainsPath): array
    {
        if (! File::isDirectory($domainsPath)) {
            return [];
        }

        $files = [];
        foreach (File::directories($domainsPath) as $directory) {
            foreach (File::glob($directory.'/*-routes.php') as $file) {
                $files[] = $file;
            }
        }
        sort($files);

        return $files;
    }
}
