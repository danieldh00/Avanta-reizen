<?php

namespace App\Domains\Cms;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One item of a site menu (table menu_items, migration 0015). A child (parent_id) only exists in the main menu and
 * has no children itself; deleting a parent deletes its children.
 *
 * @property string $id
 * @property MenuName $menu
 * @property string|null $parent_id
 * @property string $label
 * @property string $href
 * @property int $sort_order
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class MenuItem extends Model
{
    use HasUuids;

    /** Most items per menu, children included. */
    public const MAX_PER_MENU = 40;

    protected $table = 'menu_items';

    /** @var list<string> */
    protected $fillable = ['menu', 'parent_id', 'label', 'href', 'sort_order'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['menu' => MenuName::class, 'sort_order' => 'integer'];
    }

    /** @return HasMany<MenuItem, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(MenuItem::class, 'parent_id');
    }
}
