<?php

namespace App\Domains\Redirects;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A redirect of the public site (table redirects, migration 0018): an old path that sends visitors to a new address.
 *
 * @property string $id
 * @property string $from_path
 * @property string $to_url
 * @property int $status
 * @property string $note
 * @property int $hits
 * @property Carbon|null $last_hit_at
 * @property string|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Redirect extends Model
{
    use HasUuids;

    /**
     * A target is a site path (starting with a single /, so never `//host` or `/\host`, which browsers read as another
     * host) or an https address.
     */
    public const TARGET_PATTERN = '#^(/(?![/\\\\])[^\s]*|https://[^\s/]+[^\s]*)\z#';

    protected $table = 'redirects';

    /** @var list<string> */
    protected $fillable = ['from_path', 'to_url', 'status', 'note', 'created_by'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 301, 'note' => '', 'hits' => 0];

    /**
     * Whether `$target` is allowed as a redirect target (see TARGET_PATTERN); rows from before the rule may not be.
     */
    public static function isSafeTarget(string $target): bool
    {
        return preg_match(self::TARGET_PATTERN, $target) === 1;
    }

    /**
     * Whether a redirect from `$from` to `$to` would point to itself or form a loop with another redirect.
     * `$exceptId` is the redirect being changed. A slash at the end, a query string and a fragment make no difference:
     * the visitor ends up on the same page.
     */
    public static function wouldLoop(string $from, string $to, ?string $exceptId): bool
    {
        $fromVariants = SitePath::variants($from);
        $toVariants = SitePath::variants($to);

        return array_intersect($fromVariants, $toVariants) !== [] || self::query()
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->where(fn ($query) => $query->whereIn('from_path', $toVariants)
                ->orWhereIn(DB::raw("regexp_replace(to_url, '[?#].*$', '')"), $fromVariants))->exists();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => 'integer', 'hits' => 'integer', 'last_hit_at' => 'datetime'];
    }
}
