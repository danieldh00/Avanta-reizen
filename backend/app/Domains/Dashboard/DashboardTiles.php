<?php

namespace App\Domains\Dashboard;

use App\Domains\Identity\Permission;
use App\Domains\Identity\User;
use Closure;

/**
 * The tiles of "Te doen" on the overview. Every domain adds its own in its service provider:
 *
 *     $this->callAfterResolving(DashboardTiles::class, fn (DashboardTiles $tiles) => $tiles
 *         ->add('late-payments', Permission::Payments, 'Te late betalingen', '/app/betalingen?weergave=te-laat',
 *             fn (): array => ['count' => 3, 'at_least' => false]));
 *
 * A tile needs the right for all records (a trip leader sees their own overview instead). A tile that fails to count
 * shows a question mark and logs the kind of error; the rest of the overview keeps working. Counts only, no persons.
 */
final class DashboardTiles
{
    /** @var list<array{key: string, permission: Permission, label: string, href: string, count: Closure(): array{count: int, at_least: bool}}> */
    private array $tiles = [];

    /**
     * @param  Closure(): array{count: int, at_least?: bool}  $count
     */
    public function add(string $key, Permission $permission, string $label, string $href, Closure $count): self
    {
        $this->tiles[] = [
            'key' => $key, 'permission' => $permission, 'label' => $label, 'href' => $href,
            'count' => fn (): array => $count() + ['at_least' => false],
        ];

        return $this;
    }

    /**
     * The tiles this user may see, in the order they were added.
     *
     * @return list<array{key: string, permission: Permission, label: string, href: string, count: Closure(): array{count: int, at_least: bool}}>
     */
    public function visibleTo(User $viewer): array
    {
        return array_values(array_filter($this->tiles, fn (array $tile): bool => $viewer->hasGlobalPermission($tile['permission'])));
    }
}
