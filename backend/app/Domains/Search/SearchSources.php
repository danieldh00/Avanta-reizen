<?php

namespace App\Domains\Search;

use App\Domains\Identity\Permission;
use App\Domains\Identity\User;
use Closure;

/**
 * The sources of the search over the whole CRM. A source needs a right (for all records when `global`), finds at most
 * `$limit` hits for the given words and says where each hit opens. Domains add their own in their service provider:
 *
 *     $this->callAfterResolving(SearchSources::class, fn (SearchSources $sources) => $sources
 *         ->add('berichten', 'Berichten', Permission::Messages, true, fn (array $words, int $limit): array => [...]));
 *
 * The built-in sources live in SearchServiceProvider. A hit holds a label and a short detail, never sealed data.
 */
final class SearchSources
{
    /** @var list<array{key: string, title: string, permission: Permission, global: bool, find: Closure(list<string>, int): list<SearchHit>}> */
    private array $sources = [];

    /**
     * @param  Closure(list<string>, int): list<SearchHit>  $find  words in lower case (at most 5), limit; returns hits
     */
    public function add(string $key, string $title, Permission $permission, bool $global, Closure $find): self
    {
        $this->sources[] = ['key' => $key, 'title' => $title, 'permission' => $permission, 'global' => $global, 'find' => $find];

        return $this;
    }

    /**
     * The sources this user may search in.
     *
     * @return list<array{key: string, title: string, permission: Permission, global: bool, find: Closure(list<string>, int): list<SearchHit>}>
     */
    public function visibleTo(User $viewer): array
    {
        return array_values(array_filter($this->sources, fn (array $source): bool => $source['global']
            ? $viewer->hasGlobalPermission($source['permission'])
            : $viewer->hasPermission($source['permission'])));
    }
}
