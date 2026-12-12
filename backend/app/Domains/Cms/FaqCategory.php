<?php

namespace App\Domains\Cms;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A category of the frequently asked questions (table faq_categories, migration 0015), shown in sort_order.
 *
 * @property string $id
 * @property string $name
 * @property int $sort_order
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class FaqCategory extends Model
{
    use HasUuids;

    /** Most categories; the old CRM had the same limit. */
    public const MAX = 50;

    protected $table = 'faq_categories';

    /** @var list<string> */
    protected $fillable = ['name', 'sort_order'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }

    /** @return HasMany<Faq, $this> */
    public function questions(): HasMany
    {
        return $this->hasMany(Faq::class, 'category_id');
    }
}
