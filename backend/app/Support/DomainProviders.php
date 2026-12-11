<?php

namespace App\Support;

/**
 * Finds the service providers of all domains (app/Domains/<Topic>/<Name>ServiceProvider.php), so a new domain never
 * has to touch bootstrap/providers.php. Runs before the container exists: plain PHP only, no facades.
 */
final class DomainProviders
{
    /**
     * Class names of the domain service providers, sorted by path.
     *
     * @return list<class-string>
     */
    public static function discover(string $domainsPath): array
    {
        $files = glob($domainsPath.'/*/*ServiceProvider.php');
        $files = $files === false ? [] : $files;
        sort($files);

        $classes = [];
        foreach ($files as $file) {
            $class = 'App\\Domains\\'.basename(dirname($file)).'\\'.basename($file, '.php');
            if (class_exists($class)) {
                $classes[] = $class;
            }
        }

        return $classes;
    }
}
