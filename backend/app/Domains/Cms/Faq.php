<?php

namespace App\Domains\Cms;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A frequently asked question (table faqs, migration 0015). `answer_html` is always cleaned by HtmlSanitizer before
 * it is saved; `slug` is made from the question and stays when the question changes (anchor on /faq/).
 *
 * @property string $id
 * @property int|null $legacy_post
 * @property string $slug
 * @property string $question
 * @property string $answer_html
 * @property string $category_id
 * @property int $sort_order
 * @property bool $managed_in_crm
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Faq extends Model
{
    use HasUuids;

    /** Most questions; the old CRM had the same limit. */
    public const MAX = 500;

    protected $table = 'faqs';

    /** @var list<string> */
    protected $fillable = ['question', 'answer_html', 'category_id', 'sort_order'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'managed_in_crm' => 'boolean', 'legacy_post' => 'integer'];
    }

    /** @return BelongsTo<FaqCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(FaqCategory::class, 'category_id');
    }
}
