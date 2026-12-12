<?php

namespace App\Domains\GoLive;

use Closure;

/**
 * Beheer > Livegang-controle: which steps of the go-live (docs/GO-LIVE.md) the application can check itself. Every
 * domain adds its own lines in its service provider:
 *
 *     $this->callAfterResolving(GoLiveChecklist::class, fn (GoLiveChecklist $checks) => $checks
 *         ->add('Toegang en beveiliging', 20, fn (): array => [GoLiveCheck::when(...)]));
 *
 * Read only: a check never changes anything and names no persons (only counts and settings without secrets).
 */
final class GoLiveChecklist
{
    /** @var list<array{title: string, order: int, lines: Closure(): list<GoLiveCheck>}> */
    private array $groups = [];

    /**
     * @param  Closure(): list<GoLiveCheck>  $lines  evaluated on every request, so the lines show the current state
     */
    public function add(string $title, int $order, Closure $lines): self
    {
        $this->groups[] = ['title' => $title, 'order' => $order, 'lines' => $lines];

        return $this;
    }

    /**
     * The groups in order, each with its current lines; domains that use the same title share one group (in the
     * order they were added).
     *
     * @return list<array{title: string, checks: list<GoLiveCheck>}>
     */
    public function run(): array
    {
        $groups = $this->groups;
        usort($groups, fn (array $left, array $right): int => [$left['order'], $left['title']] <=> [$right['order'], $right['title']]);
        $merged = [];
        foreach ($groups as $group) {
            $merged[$group['title']] = [...($merged[$group['title']] ?? []), ...($group['lines'])()];
        }

        return array_map(
            fn (string $title, array $checks): array => ['title' => $title, 'checks' => $checks],
            array_keys($merged),
            array_values($merged),
        );
    }
}
