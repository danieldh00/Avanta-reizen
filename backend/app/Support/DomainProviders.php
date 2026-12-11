<?php

namespace App\Support;

/**
 * Finds the service providers of all domains (app/Domains/<Topic>/<Name>ServiceProvider.php), so a new domain never
 * has to touch bootstrap/providers.php. Runs before the container exists: plain PHP only, no facades. The glob over a
 * handful of files costs microseconds per boot, so the list is not cached.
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
            // A provider that does not load (file name, class or namespace mismatch) must not vanish silently:
            // without it Gates and rate limiters are missing and routes answer 403 or 500.
            if (! class_exists($class)) {
                throw new \LogicException("Service provider {$file} does not define class {$class}.");
            }
            $classes[] = $class;
        }

        return $classes;
    }
}
