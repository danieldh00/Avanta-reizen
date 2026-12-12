<?php

namespace Tests\Feature\Cms;

use App\Domains\Audit\AuditEntry;
use App\Domains\Cms\MenuItem;
use App\Domains\Cms\MenuName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\ApiContract;
use Tests\TestCase;

/**
 * Site menus over the API: rights, the seeded menus, addresses, the submenu rules and the limit per menu.
 */
class MenusApiTest extends TestCase
{
    use CmsTestHelpers;
    use RefreshDatabase;

    private function item(string $label, MenuName $menu = MenuName::Main, ?MenuItem $parent = null): MenuItem
    {
        return MenuItem::create(['menu' => $menu, 'label' => $label, 'href' => '/'.Str::slug($label).'/', 'parent_id' => $parent?->id]);
    }

    private function seeded(string $label, bool $top = true): MenuItem
    {
        return MenuItem::query()->where('label', $label)->when($top, fn ($query) => $query->whereNull('parent_id'))->firstOrFail();
    }

    public function test_every_route_needs_a_session_and_the_right_content(): void
    {
        $item = $this->seeded('Reizen');
        $routes = [['getJson', '/api/menus'], ['postJson', '/api/menus'], ['patchJson', '/api/menus/'.$item->id], ['deleteJson', '/api/menus/'.$item->id]];
        foreach ($routes as [$method, $url]) {
            $this->withHeaders(self::SPA_ORIGIN)->{$method}($url, [])->assertUnauthorized();
        }
        $accountant = $this->accountant();
        foreach ($routes as [$method, $url]) {
            $this->actingAs($accountant)->withHeaders(self::SPA_ORIGIN)->{$method}($url, [])->assertForbidden();
        }
        $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN)->patchJson('/api/menus/'.Str::uuid(), ['label' => 'x'])->assertNotFound();
        $this->assertDatabaseHas('menu_items', ['id' => $item->id]);
    }

    public function test_the_migration_seeds_both_menus_as_a_tree(): void
    {
        $response = $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN)->getJson('/api/menus')->assertOk();
        ApiContract::assertMatches($response, 'cms.menus.index');

        $this->assertSame(['hoofd', 'voet'], $response->collect('menus')->pluck('key')->all());
        $this->assertSame(['Reizen', 'Over Avanta', 'Reisleiders', 'Weblog', 'Contact'], $response->collect('menus.0.items')->pluck('label')->all());
        $this->assertCount(5, $response->collect('menus.0.items.1.children'));
        $this->assertSame('/faq/', $response->json('menus.0.items.1.children.3.href'));
        $this->assertSame(['Het Avantateam', 'Weblog', 'Contact'], $response->collect('menus.1.items')->pluck('label')->all());
        $response->assertJsonPath('max_items', MenuItem::MAX_PER_MENU);
    }

    public function test_an_item_is_created_changed_and_deleted_with_audit(): void
    {
        $editor = $this->editor();
        $parent = $this->seeded('Over Avanta');
        $id = $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->postJson('/api/menus', [
            'menu' => 'hoofd', 'parent_id' => $parent->id, 'label' => ' Visie ', 'href' => '/avanta-reizen/visie/', 'sort_order' => 60,
        ])->assertCreated()->assertJsonPath('label', 'Visie')->assertJsonPath('parent_id', $parent->id)->json('id');
        $this->assertIsString($id);

        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->patchJson('/api/menus/'.$id, ['parent_id' => null, 'href' => 'https://example.com/visie'])
            ->assertOk()->assertJsonPath('parent_id', null)->assertJsonPath('href', 'https://example.com/visie');
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->deleteJson('/api/menus/'.$id)->assertNoContent();

        $this->assertDatabaseMissing('menu_items', ['id' => $id]);
        foreach (['menu_item.created', 'menu_item.updated', 'menu_item.deleted'] as $action) {
            $this->assertSame(1, AuditEntry::query()->where('action', $action)->where('actor_id', $editor->id)->count(), $action);
        }
    }

    public function test_addresses_are_a_site_path_or_https(): void
    {
        $editor = $this->editor();
        foreach (['javascript:alert(1)', '//evil.example', 'http://example.com', 'reizen/', '/a b/', '/"x"/', 'https:///x', "/rei\0zen/", "/a\x7f/"] as $href) {
            $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->postJson('/api/menus', ['menu' => 'voet', 'label' => 'x', 'href' => $href])
                ->assertUnprocessable()->assertJsonValidationErrors(['href']);
        }
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->postJson('/api/menus', ['menu' => 'zij', 'label' => '', 'href' => '/x/'])
            ->assertUnprocessable()->assertJsonValidationErrors(['menu', 'label']);
    }

    public function test_a_submenu_only_hangs_under_a_top_item_of_the_main_menu(): void
    {
        $editor = $this->editor();
        $footer = MenuItem::query()->where('menu', 'voet')->where('label', 'Contact')->firstOrFail();
        $child = $this->seeded('Voorpret', false);
        $about = $this->seeded('Over Avanta');
        $reizen = $this->seeded('Reizen');

        $post = fn (array $values) => $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->postJson('/api/menus', $values + ['label' => 'x', 'href' => '/x/']);
        $post(['menu' => 'voet', 'parent_id' => $about->id])->assertUnprocessable()->assertJsonValidationErrors(['menu']);
        $post(['menu' => 'hoofd', 'parent_id' => $footer->id])->assertUnprocessable()->assertJsonValidationErrors(['parent_id']);
        $post(['menu' => 'hoofd', 'parent_id' => $child->id])->assertUnprocessable()->assertJsonValidationErrors(['parent_id']);
        $post(['menu' => 'hoofd', 'parent_id' => (string) Str::uuid()])->assertUnprocessable()->assertJsonValidationErrors(['parent_id']);

        // An item with a submenu stays a top item of the main menu; an item is never its own parent.
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->patchJson('/api/menus/'.$about->id, ['menu' => 'voet'])
            ->assertUnprocessable()->assertJsonValidationErrors(['menu']);
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->patchJson('/api/menus/'.$about->id, ['parent_id' => $reizen->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['parent_id']);
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->patchJson('/api/menus/'.$reizen->id, ['parent_id' => $reizen->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['parent_id']);
        // Sending the same values changes nothing.
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->patchJson('/api/menus/'.$reizen->id, ['label' => 'Reizen'])->assertOk();
        $this->assertSame(0, AuditEntry::query()->where('action', 'menu_item.updated')->count());
    }

    public function test_deleting_a_parent_deletes_its_submenu(): void
    {
        $about = $this->seeded('Over Avanta');
        $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN)->deleteJson('/api/menus/'.$about->id)->assertNoContent();
        $this->assertSame(0, MenuItem::query()->where('parent_id', $about->id)->count());
        $this->assertSame(5, AuditEntry::query()->where('action', 'menu_item.deleted')->firstOrFail()->metadata['children']);
    }

    public function test_a_menu_holds_at_most_the_maximum(): void
    {
        $editor = $this->editor();
        $have = MenuItem::query()->where('menu', 'voet')->count();
        for ($index = $have; $index < MenuItem::MAX_PER_MENU; $index++) {
            $this->item('Item '.$index, MenuName::Footer);
        }
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->postJson('/api/menus', ['menu' => 'voet', 'label' => 'Te veel', 'href' => '/x/'])
            ->assertUnprocessable()->assertJsonValidationErrors(['label']);
        // Moving a main-menu item to the full footer is refused as well.
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->patchJson('/api/menus/'.$this->seeded('Reizen')->id, ['menu' => 'voet'])
            ->assertUnprocessable()->assertJsonValidationErrors(['label']);
    }
}
