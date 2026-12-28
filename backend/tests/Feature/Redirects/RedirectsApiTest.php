<?php

namespace Tests\Feature\Redirects;

use App\Domains\Audit\AuditEntry;
use App\Domains\Redirects\NotFoundEntry;
use App\Domains\Redirects\NotFoundLog;
use App\Domains\Redirects\Redirect;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\Feature\Cms\CmsTestHelpers;
use Tests\TestCase;

/**
 * Redirects and the 404 log: rights, validation (shape, loops, uniqueness), the list, the link between a new redirect
 * and its 404 entry, and the public write endpoint (site token only, capped).
 */
class RedirectsApiTest extends TestCase
{
    use CmsTestHelpers;
    use RefreshDatabase;

    private function redirect(string $from = '/oud/', string $to = '/nieuw/'): Redirect
    {
        $redirect = new Redirect(['from_path' => $from, 'to_url' => $to, 'status' => 301]);
        $redirect->save();

        return $redirect;
    }

    public function test_every_route_needs_a_session_and_the_right_content(): void
    {
        $redirect = $this->redirect();
        $entry = new NotFoundEntry;
        $entry->path = '/weg/';
        $entry->first_seen_at = now();
        $entry->last_seen_at = now();
        $entry->save();
        $routes = [
            ['getJson', '/api/doorverwijzingen'], ['postJson', '/api/doorverwijzingen'],
            ['getJson', '/api/doorverwijzingen/'.$redirect->id], ['patchJson', '/api/doorverwijzingen/'.$redirect->id],
            ['deleteJson', '/api/doorverwijzingen/'.$redirect->id], ['getJson', '/api/niet-gevonden'],
            ['deleteJson', '/api/niet-gevonden/'.$entry->id],
        ];
        $accountant = $this->accountant();
        foreach ($routes as [$method, $url]) {
            $this->withHeaders(self::SPA_ORIGIN)->{$method}($url, [])->assertUnauthorized();
        }
        foreach ($routes as [$method, $url]) {
            $this->actingAs($accountant)->withHeaders(self::SPA_ORIGIN)->{$method}($url, [])->assertForbidden();
        }
    }

    public function test_an_editor_creates_lists_changes_and_deletes_a_redirect_with_audit(): void
    {
        $editor = $this->editor();
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN);

        $id = $this->postJson('/api/doorverwijzingen', ['from_path' => '/oude-reis/', 'to_url' => '/reis/nieuw/', 'status' => 302, 'note' => ' Actie '])
            ->assertCreated()->assertJsonPath('status', 302)->assertJsonPath('note', 'Actie')->json('id');
        $id = is_string($id) ? $id : '';
        $this->getJson('/api/doorverwijzingen')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.from_path', '/oude-reis/');
        $this->patchJson('/api/doorverwijzingen/'.$id, ['to_url' => 'https://example.org/reis', 'status' => 301])
            ->assertOk()->assertJsonPath('to_url', 'https://example.org/reis');
        $this->deleteJson('/api/doorverwijzingen/'.$id)->assertNoContent();

        $this->assertDatabaseCount('redirects', 0);
        foreach (['redirect.created', 'redirect.updated', 'redirect.deleted'] as $action) {
            $this->assertSame(1, AuditEntry::query()->where('action', $action)->where('actor_id', $editor->id)->count());
        }
    }

    public function test_invalid_input_is_refused(): void
    {
        $this->redirect('/a/', '/b/');
        $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN);
        $cases = [
            'from_path' => [['from_path' => 'geen-slash', 'to_url' => '/x/', 'status' => 301], 'from_path'],
            'query' => [['from_path' => '/x/?a=1', 'to_url' => '/y/', 'status' => 301], 'from_path'],
            'space' => [['from_path' => '/x y/', 'to_url' => '/y/', 'status' => 301], 'from_path'],
            'taken' => [['from_path' => '/a/', 'to_url' => '/z/', 'status' => 301], 'from_path'],
            'http target' => [['from_path' => '/x/', 'to_url' => 'http://example.org/', 'status' => 301], 'to_url'],
            'script target' => [['from_path' => '/x/', 'to_url' => 'javascript:alert(1)', 'status' => 301], 'to_url'],
            'protocol-relative' => [['from_path' => '/x/', 'to_url' => '//evil.example/', 'status' => 301], 'to_url'],
            'backslash' => [['from_path' => '/x/', 'to_url' => '/\\evil.example', 'status' => 301], 'to_url'],
            // A trailing newline is trimmed by the framework before it gets here; NUL and inner line breaks are refused.
            'inner newline' => [['from_path' => '/x/', 'to_url' => "/y/\n/z", 'status' => 301], 'to_url'],
            'nul target' => [['from_path' => '/x/', 'to_url' => "/y\0z", 'status' => 301], 'to_url'],
            'status' => [['from_path' => '/x/', 'to_url' => '/y/', 'status' => 307], 'status'],
            'self' => [['from_path' => '/x/', 'to_url' => '/x/', 'status' => 301], 'to_url'],
            'too long once encoded' => [['from_path' => '/'.str_repeat('é', 60).'/', 'to_url' => '/a/', 'status' => 301], 'from_path'],
            'loop back' => [['from_path' => '/b/', 'to_url' => '/a/', 'status' => 301], 'to_url'],
            'self without slash' => [['from_path' => '/x/', 'to_url' => '/x', 'status' => 301], 'to_url'],
            'self with query' => [['from_path' => '/x/', 'to_url' => '/x/?a=1', 'status' => 301], 'to_url'],
            'self on own domain' => [['from_path' => '/x/', 'to_url' => 'https://avantareizen.nl/x', 'status' => 301], 'to_url'],
            'self encoded' => [['from_path' => '/café/', 'to_url' => '/caf%c3%a9/', 'status' => 301], 'to_url'],
            'loop with query' => [['from_path' => '/b', 'to_url' => '/a?x=1', 'status' => 301], 'to_url'],
            'homepage' => [['from_path' => '/', 'to_url' => '/y/', 'status' => 301], 'from_path'],
            'crm' => [['from_path' => '/App/x/', 'to_url' => '/y/', 'status' => 301], 'from_path'],
            'api' => [['from_path' => '/api', 'to_url' => '/y/', 'status' => 301], 'from_path'],
            'loop on' => [['from_path' => '/c/', 'to_url' => '/a/', 'status' => 301], 'to_url'],
        ];
        foreach ($cases as $name => [$body, $field]) {
            $this->postJson('/api/doorverwijzingen', $body)->assertUnprocessable()->assertJsonValidationErrors($field);
            $this->assertDatabaseCount('redirects', 1);
            unset($name);
        }
    }

    public function test_a_redirect_can_be_changed_without_clashing_with_itself(): void
    {
        $redirect = $this->redirect('/a/', '/b/');
        $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN);

        $this->patchJson('/api/doorverwijzingen/'.$redirect->id, ['from_path' => '/a/', 'note' => 'Nog steeds'])->assertOk();
        $this->patchJson('/api/doorverwijzingen/'.$redirect->id, ['to_url' => '/a/'])->assertUnprocessable();
    }

    public function test_a_new_redirect_removes_the_404_entry_of_its_address(): void
    {
        app(NotFoundLog::class)->record('/oude-pagina/', null);
        app(NotFoundLog::class)->record('/andere/', null);
        $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN);

        $this->postJson('/api/doorverwijzingen', ['from_path' => '/oude-pagina/', 'to_url' => '/nieuw/', 'status' => 301])->assertCreated();

        $this->assertSame(['/andere/'], NotFoundEntry::query()->pluck('path')->all());
    }

    public function test_the_404_log_lists_the_most_asked_first_and_an_entry_can_be_ignored(): void
    {
        $log = app(NotFoundLog::class);
        $log->record('/zeldzaam/', null);
        $log->record('/vaak/', 'https://www.google.com/search?q=x');
        $log->record('/vaak/', null);
        $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN);

        $list = $this->getJson('/api/niet-gevonden')->assertOk();
        $this->assertSame(['/vaak/', '/zeldzaam/'], array_column((array) $list->json('data'), 'path'));
        $list->assertJsonPath('data.0.hits', 2)->assertJsonPath('data.0.referrer_host', 'www.google.com');

        $first = $list->json('data.0.id');
        $this->deleteJson('/api/niet-gevonden/'.(is_string($first) ? $first : ''))->assertNoContent();
        $this->assertDatabaseCount('not_found_log', 1);
    }

    public function test_the_log_cuts_the_query_keeps_only_the_referrer_host_and_caps_new_addresses(): void
    {
        $log = app(NotFoundLog::class);
        $log->record('/pad/?token=geheim#x', 'https://Voorbeeld.nl/pagina?id=7');
        $log->record('/pad/', null);
        $log->record('geen-slash', null);

        $entry = NotFoundEntry::query()->firstOrFail();
        $this->assertSame('/pad/', $entry->path);
        $this->assertSame(2, $entry->hits);
        $this->assertSame('voorbeeld.nl', $entry->referrer_host);
        $this->assertSame(1, NotFoundEntry::query()->count());
    }

    public function test_a_full_log_makes_room_with_stale_rows_and_otherwise_only_counts_known_addresses(): void
    {
        $now = now()->toDateTimeString();
        $rows = [];
        for ($i = 0; $i < NotFoundEntry::MAX; $i++) {
            $rows[] = ['id' => (string) Str::uuid(), 'path' => '/p'.$i.'/', 'hits' => 1, 'referrer_host' => '', 'first_seen_at' => $now, 'last_seen_at' => $now];
        }
        foreach (array_chunk($rows, 1000) as $chunk) {
            NotFoundEntry::query()->insert($chunk);
        }
        $log = app(NotFoundLog::class);

        $log->record('/nieuw-adres/', null);
        $this->assertSame(NotFoundEntry::MAX, NotFoundEntry::query()->count());
        $this->assertFalse(NotFoundEntry::query()->where('path', '/nieuw-adres/')->exists());
        $log->record('/p1/', null);
        $this->assertSame(2, NotFoundEntry::query()->where('path', '/p1/')->value('hits'));

        Carbon::setTestNow(now()->addDays(NotFoundEntry::STALE_DAYS + 1));
        $log->record('/nieuw-adres/', null);
        Carbon::setTestNow();
        $this->assertTrue(NotFoundEntry::query()->where('path', '/nieuw-adres/')->exists());
        $this->assertLessThanOrEqual(NotFoundEntry::MAX, NotFoundEntry::query()->count());
    }

    public function test_only_the_public_site_with_its_token_writes_the_404_log(): void
    {
        $body = ['pad' => '/weg/?a=1', 'herkomst' => 'https://example.org/x'];
        $this->postJson('/api/public/niet-gevonden', $body)->assertForbidden();
        $this->withHeader('X-Avanta-Site-Token', 'verkeerd')->postJson('/api/public/niet-gevonden', $body)->assertForbidden();
        $this->assertDatabaseCount('not_found_log', 0);

        config(['services.public_site.token' => 'site-token-voor-test']);
        $site = ['X-Avanta-Site-Token' => 'site-token-voor-test'];
        $this->postJson('/api/public/niet-gevonden', $body, $site)->assertNoContent();
        $this->postJson('/api/public/niet-gevonden', ['pad' => 'geen-slash'], $site)->assertUnprocessable();
        $this->postJson('/api/public/niet-gevonden', [], $site)->assertUnprocessable();

        $this->assertSame(['/weg/'], NotFoundEntry::query()->pluck('path')->all());
    }

    public function test_changing_the_old_address_removes_its_404_entry(): void
    {
        $redirect = $this->redirect('/a/', '/b/');
        app(NotFoundLog::class)->record('/nieuw-oud/', null);
        $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN);

        $this->patchJson('/api/doorverwijzingen/'.$redirect->id, ['from_path' => '/nieuw-oud/'])->assertOk();

        $this->assertDatabaseCount('not_found_log', 0);
    }

    public function test_the_public_lookup_ignores_a_stored_unsafe_target_and_refuses_control_characters(): void
    {
        $unsafe = new Redirect(['from_path' => '/oud-onveilig/', 'to_url' => '//evil.example/', 'status' => 301]);
        $unsafe->save();
        $this->redirect('/oud-veilig/', '/ok/');

        $this->getJson('/api/public/doorverwijzing?pad='.urlencode('/oud-onveilig/'))->assertNotFound();
        $this->getJson('/api/public/doorverwijzing?pad='.urlencode('/oud-veilig/'))->assertOk()->assertJsonPath('to_url', '/ok/');
        $this->getJson('/api/public/doorverwijzing?pad='.urlencode("/a\0b"))->assertUnprocessable();
        config(['services.public_site.token' => 'site-token-voor-test']);
        $site = ['X-Avanta-Site-Token' => 'site-token-voor-test'];
        $this->postJson('/api/public/niet-gevonden', ['pad' => "/a\0b"], $site)->assertUnprocessable();
        $this->postJson('/api/public/niet-gevonden', ['pad' => '/ok/', 'herkomst' => "x\0y"], $site)->assertUnprocessable();
    }

    public function test_addresses_are_saved_the_way_the_site_asks_for_them(): void
    {
        $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN);

        $this->postJson('/api/doorverwijzingen', ['from_path' => '/café/', 'to_url' => 'https://www.avantareizen.nl/reis/?type=één', 'status' => 301])
            ->assertCreated()->assertJsonPath('from_path', '/caf%C3%A9/')->assertJsonPath('to_url', '/reis/?type=één');
        $this->postJson('/api/doorverwijzingen', ['from_path' => '/caf%c3%a9/', 'to_url' => '/x/', 'status' => 301])
            ->assertUnprocessable()->assertJsonValidationErrors('from_path');
        $this->postJson('/api/doorverwijzingen', ['from_path' => '/elders/', 'to_url' => 'https://example.org/Pad?x=1', 'status' => 301])
            ->assertCreated()->assertJsonPath('to_url', 'https://example.org/Pad?x=1');
    }
}
