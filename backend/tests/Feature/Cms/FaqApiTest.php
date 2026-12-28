<?php

namespace Tests\Feature\Cms;

use App\Domains\Audit\AuditEntry;
use App\Domains\Blog\Post;
use App\Domains\Cms\Faq;
use App\Domains\Cms\FaqCategory;
use App\Domains\Pages\Page;
use App\Domains\Pages\PageRevision;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\ApiContract;
use Tests\TestCase;

/**
 * FAQ over the API: rights, categories, questions with a cleaned answer, slugs and limits.
 */
class FaqApiTest extends TestCase
{
    use CmsTestHelpers;
    use RefreshDatabase;

    private function category(string $name = 'Algemeen', int $order = 0): FaqCategory
    {
        return FaqCategory::create(['name' => $name, 'sort_order' => $order]);
    }

    private function question(FaqCategory $category, string $question = 'Hoe meld ik me aan?'): Faq
    {
        $faq = new Faq(['question' => $question, 'answer_html' => '<p>Via de site.</p>', 'category_id' => $category->id]);
        $faq->slug = Str::slug($question);
        $faq->save();

        return $faq;
    }

    public function test_every_route_needs_a_session_and_the_right_content(): void
    {
        $category = $this->category();
        $faq = $this->question($category);
        $routes = [
            ['getJson', '/api/faq'], ['postJson', '/api/faq/vragen'], ['getJson', '/api/faq/vragen/'.$faq->id],
            ['patchJson', '/api/faq/vragen/'.$faq->id], ['deleteJson', '/api/faq/vragen/'.$faq->id],
            ['postJson', '/api/faq/categorieen'], ['patchJson', '/api/faq/categorieen/'.$category->id],
            ['deleteJson', '/api/faq/categorieen/'.$category->id],
        ];
        $accountant = $this->accountant();
        foreach ($routes as [$method, $url]) {
            $this->withHeaders(self::SPA_ORIGIN)->{$method}($url, [])->assertUnauthorized();
        }
        foreach ($routes as [$method, $url]) {
            $this->actingAs($accountant)->withHeaders(self::SPA_ORIGIN)->{$method}($url, [])->assertForbidden();
        }
        $this->assertDatabaseHas('faqs', ['id' => $faq->id]);
        $this->assertDatabaseHas('faq_categories', ['id' => $category->id]);
    }

    public function test_an_unknown_id_is_404(): void
    {
        $editor = $this->editor();
        $unknown = (string) Str::uuid();
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->getJson('/api/faq/vragen/'.$unknown)->assertNotFound();
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->patchJson('/api/faq/vragen/'.$unknown, ['question' => 'x'])->assertNotFound();
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->deleteJson('/api/faq/categorieen/'.$unknown)->assertNotFound();
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->getJson('/api/faq/vragen/geen-uuid')->assertNotFound();
    }

    public function test_the_overview_lists_categories_with_counts_and_questions_in_order(): void
    {
        $second = $this->category('Betalen', 20);
        $first = $this->category('Algemeen', 10);
        $this->question($second, 'Wanneer betaal ik?');
        $this->question($second, 'Kan ik in termijnen betalen?');

        $response = $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN)->getJson('/api/faq')->assertOk();
        ApiContract::assertMatches($response, 'cms.faq.index');

        $this->assertSame([$first->id, $second->id], $response->collect('categories')->pluck('id')->all());
        $this->assertSame([0, 2], $response->collect('categories')->pluck('question_count')->all());
        $this->assertCount(2, $response->collect('questions'));
        $this->assertArrayNotHasKey('answer_html', $response->collect('questions.0')->all());
    }

    public function test_a_question_is_created_with_a_cleaned_answer_and_a_free_slug(): void
    {
        $editor = $this->editor();
        $category = $this->category();
        $this->question($category, 'Hoe meld ik me aan?');

        $response = $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->postJson('/api/faq/vragen', [
            'question' => '  Hoe meld ik me aan? ',
            'category_id' => $category->id,
            'answer_html' => '<p onclick="x()">Via <strong>de site</strong>.</p><script>alert(1)</script>',
            'sort_order' => 5,
        ])->assertCreated();

        $response->assertJsonPath('question', 'Hoe meld ik me aan?')
            ->assertJsonPath('slug', 'hoe-meld-ik-me-aan-2')
            ->assertJsonPath('answer_html', '<p>Via <strong>de site</strong>.</p>')
            ->assertJsonPath('sort_order', 5);
        $this->assertDatabaseHas('faqs', ['id' => $response->json('id'), 'managed_in_crm' => true]);
        $this->assertSame(1, AuditEntry::query()->where('action', 'faq.created')->where('actor_id', $editor->id)->count());
    }

    public function test_a_question_needs_a_question_a_category_and_an_answer_with_text(): void
    {
        $editor = $this->editor();
        $category = $this->category();
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->postJson('/api/faq/vragen', [])
            ->assertUnprocessable()->assertJsonValidationErrors(['question', 'category_id', 'answer_html']);
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->postJson('/api/faq/vragen', [
            'question' => 'Vraag', 'category_id' => (string) Str::uuid(), 'answer_html' => '<p>&nbsp;</p><script>x</script>',
        ])->assertUnprocessable()->assertJsonValidationErrors(['category_id', 'answer_html']);
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->postJson('/api/faq/vragen', [
            'question' => "Twee\nregels", 'category_id' => $category->id, 'answer_html' => str_repeat('a', 20_001),
        ])->assertUnprocessable()->assertJsonValidationErrors(['question', 'answer_html']);
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->postJson('/api/faq/vragen', [
            'question' => 'Vraag', 'category_id' => $category->id, 'answer_html' => "<p>Nul\0teken</p>",
        ])->assertUnprocessable()->assertJsonValidationErrors(['answer_html']);
        $this->assertSame(0, Faq::query()->count());
    }

    public function test_a_question_changes_and_keeps_its_slug(): void
    {
        $editor = $this->editor();
        $faq = $this->question($this->category());
        $other = $this->category('Betalen');

        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->patchJson('/api/faq/vragen/'.$faq->id, [
            'question' => 'Hoe schrijf ik me in?', 'category_id' => $other->id, 'answer_html' => '<h1>Zo</h1>',
        ])->assertOk()
            ->assertJsonPath('slug', 'hoe-meld-ik-me-aan')
            ->assertJsonPath('category_id', $other->id)
            ->assertJsonPath('answer_html', '<h2>Zo</h2>');
        $this->assertSame(1, AuditEntry::query()->where('action', 'faq.updated')->count());

        // Sending the same values again changes nothing and writes no audit entry.
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->patchJson('/api/faq/vragen/'.$faq->id, ['question' => 'Hoe schrijf ik me in?'])->assertOk();
        $this->assertSame(1, AuditEntry::query()->where('action', 'faq.updated')->count());

        $response = $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->getJson('/api/faq/vragen/'.$faq->id)->assertOk()
            ->assertJsonPath('question', 'Hoe schrijf ik me in?');
        ApiContract::assertMatches($response, 'cms.faq.show');
    }

    public function test_a_question_is_deleted(): void
    {
        $faq = $this->question($this->category());
        $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN)->deleteJson('/api/faq/vragen/'.$faq->id)->assertNoContent();
        $this->assertDatabaseMissing('faqs', ['id' => $faq->id]);
        $this->assertSame(1, AuditEntry::query()->where('action', 'faq.deleted')->count());
    }

    public function test_the_number_of_questions_is_limited(): void
    {
        $category = $this->category();
        $rows = [];
        for ($index = 0; $index < Faq::MAX; $index++) {
            $rows[] = ['id' => (string) Str::uuid7(), 'slug' => 'vraag-'.$index, 'question' => 'Vraag '.$index, 'category_id' => $category->id, 'created_at' => now(), 'updated_at' => now()];
        }
        Faq::query()->insert($rows);

        $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN)->postJson('/api/faq/vragen', [
            'question' => 'Nog een', 'category_id' => $category->id, 'answer_html' => '<p>Ja</p>',
        ])->assertUnprocessable()->assertJsonValidationErrors(['question']);
    }

    public function test_categories_are_created_changed_and_unique_regardless_of_case(): void
    {
        $editor = $this->editor();
        $response = $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)
            ->postJson('/api/faq/categorieen', ['name' => ' Reizen ', 'sort_order' => 30])->assertCreated()
            ->assertJsonPath('name', 'Reizen')->assertJsonPath('question_count', 0);
        $id = $response->json('id');
        $this->assertIsString($id);

        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->postJson('/api/faq/categorieen', ['name' => 'reizen'])
            ->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->postJson('/api/faq/categorieen', ['name' => '<b>x</b>'])
            ->assertUnprocessable()->assertJsonValidationErrors(['name']);

        $this->category('Algemeen');
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->patchJson('/api/faq/categorieen/'.$id, ['name' => 'ALGEMEEN'])
            ->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->patchJson('/api/faq/categorieen/'.$id, ['name' => 'Op reis', 'sort_order' => 5])
            ->assertOk()->assertJsonPath('name', 'Op reis')->assertJsonPath('sort_order', 5);
        $this->assertSame(1, AuditEntry::query()->where('action', 'faq_category.created')->count());
        $this->assertSame(1, AuditEntry::query()->where('action', 'faq_category.updated')->count());
    }

    public function test_renaming_a_category_reaches_the_blocks_of_pages_posts_and_versions(): void
    {
        $category = $this->category('Voor de reis');
        $block = fn (string $name): array => ['id' => 'b0123456789ab', 'type' => 'faq', 'data' => ['titel' => 'T', 'categorie' => $name], 'style' => []];
        $page = Page::query()->create(['path' => '/vragen/', 'title' => 'Vragen']);
        $page->blocks = [$block('voor de reis'), $block('Algemeen')];
        $page->draft = ['title' => 'Vragen', 'blocks' => [$block('Voor de reis')]];
        $page->save();
        $post = Post::query()->create(['slug' => 'tips', 'title' => 'Tips']);
        $post->draft = ['title' => 'Tips', 'blocks' => [$block('Voor de reis')]];
        $post->save();
        $other = Page::query()->create(['path' => '/anders/', 'title' => 'Anders']);
        $other->blocks = [$block('Algemeen')];
        $other->save();
        PageRevision::query()->create(['page_id' => $page->id, 'version' => 1, 'title' => 'Vragen', 'published_at' => now(), 'blocks' => [$block('Voor de reis')]]);

        $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN)->patchJson('/api/faq/categorieen/'.$category->id, ['name' => 'Voorbereiding'])
            ->assertOk()->assertJsonPath('name', 'Voorbereiding');

        $names = fn (mixed $blocks): array => array_column(array_column(is_array($blocks) ? $blocks : [], 'data'), 'categorie');
        $page->refresh();
        $this->assertSame(['Voorbereiding', 'Algemeen'], $names($page->blocks));
        $this->assertSame(['Voorbereiding'], $names($page->draft['blocks'] ?? null));
        $this->assertSame(1, $page->draft_version);
        $this->assertSame(['Voorbereiding'], $names($post->refresh()->draft['blocks'] ?? null));
        $this->assertSame(['Voorbereiding'], $names(PageRevision::query()->firstOrFail()->blocks));
        $this->assertSame(0, $other->refresh()->draft_version);
    }

    public function test_a_category_with_questions_is_not_deleted(): void
    {
        $editor = $this->editor();
        $full = $this->category('Vol');
        $this->question($full);
        $empty = $this->category('Leeg');

        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->deleteJson('/api/faq/categorieen/'.$full->id)
            ->assertUnprocessable()->assertJsonValidationErrors(['category']);
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->deleteJson('/api/faq/categorieen/'.$empty->id)->assertNoContent();
        $this->assertDatabaseHas('faq_categories', ['id' => $full->id]);
        $this->assertDatabaseMissing('faq_categories', ['id' => $empty->id]);
    }

    public function test_the_number_of_categories_is_limited(): void
    {
        for ($index = 0; $index < FaqCategory::MAX; $index++) {
            $this->category('Categorie '.$index);
        }
        $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN)->postJson('/api/faq/categorieen', ['name' => 'Te veel'])
            ->assertUnprocessable()->assertJsonValidationErrors(['name']);
    }
}
