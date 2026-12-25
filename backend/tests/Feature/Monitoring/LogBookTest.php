<?php

namespace Tests\Feature\Monitoring;

use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Monitoring\DatabaseLogHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * The log book: warnings and errors land in app_logs without personal data; the screen filters and pages them.
 */
class LogBookTest extends TestCase
{
    use RefreshDatabase;

    private const SPA_ORIGIN = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    public function test_a_message_names_the_rule_or_record_but_never_free_text(): void
    {
        Log::channel('app_log')->error('Opschonen mislukt', ['rule' => 'persons', 'error' => 'Illuminate\\Database\\QueryException', 'name' => 'Kim Jansen']);
        Log::channel('app_log')->warning('Controle mislukt', ['reason' => 'Kim Jansen, kim@example.org', 'line_id' => 12]);

        $this->assertSame(
            ['Opschonen mislukt [regel: persons, fout: QueryException]', 'Controle mislukt [betaalregel: 12]'],
            DB::table('app_logs')->orderBy('logged_at')->orderBy('id')->pluck('message')->all(),
        );
    }

    public function test_warnings_and_errors_are_written_without_addresses_tokens_or_context(): void
    {
        Log::channel('app_log')->info('Alleen informatie');
        Log::channel('app_log')->warning('Mail aan kim@example.org mislukt, token '.str_repeat('a', 48), ['email' => 'geheim@example.org']);
        Log::channel('app_log')->error('Iets ging mis', ['exception' => new RuntimeException('kim@example.org')]);

        $rows = DB::table('app_logs')->orderBy('logged_at')->get();
        $this->assertCount(2, $rows);
        $this->assertSame('warning', $rows[0]->level);
        $this->assertSame('Mail aan [adres] mislukt, token [token]', $rows[0]->message);
        $this->assertNull($rows[0]->exception);
        $this->assertSame('error', $rows[1]->level);
        $this->assertSame(RuntimeException::class, $rows[1]->exception);
        $this->assertIsString($rows[1]->location);
        $this->assertStringStartsWith('tests/Feature/Monitoring/LogBookTest.php:', $rows[1]->location);
        $this->assertStringNotContainsString('geheim', (string) json_encode($rows));
    }

    public function test_the_default_stack_writes_to_the_log_book_and_a_failed_insert_does_not_break_a_transaction(): void
    {
        $channels = config('logging.channels.stack.channels');
        $this->assertIsArray($channels);
        $this->assertContains('app_log', $channels);

        DB::transaction(function (): void {
            DB::statement('ALTER TABLE app_logs RENAME TO app_logs_weg');
            Log::channel('app_log')->error('Zonder tabel');
            DB::statement('ALTER TABLE app_logs_weg RENAME TO app_logs');
            // The transaction still works: the failed insert was in its own savepoint.
            $this->assertSame(0, DB::table('app_logs')->count());
        });
    }

    public function test_long_messages_are_shortened(): void
    {
        $this->assertSame(500, mb_strlen(DatabaseLogHandler::scrub(str_repeat('woord ', 200))));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function personalData(): array
    {
        return [
            'telefoonnummer' => ['Bellen naar 06-12345678 mislukt', 'Bellen naar [telefoon] mislukt'],
            'internationaal nummer' => ['Nummer +31 6 1234 5678 ongeldig', 'Nummer [telefoon] ongeldig'],
            'datum' => ['Geboren 12-03-2001 klopt niet', 'Geboren [datum] klopt niet'],
            'iso-datum' => ['Datum 2001-03-12 ongeldig', 'Datum [datum] ongeldig'],
            'lang getal' => ['Rekening 123456789 onbekend', 'Rekening [telefoon] onbekend'],
            'getal van zes' => ['Code 123456 onbekend', 'Code [getal] onbekend'],
            'e-mailadres' => ['Geen mail aan jan@example.org', 'Geen mail aan [adres]'],
            'databasefout met waarden' => [
                'SQLSTATE[23505]: Unique violation: 7 ERROR: duplicate key value violates unique constraint "persons_name" DETAIL: Key (name)=(Jan Jansen) already exists. (Connection: pgsql, SQL: insert into "persons" ("name") values (Jan Jansen))',
                'Databasefout SQLSTATE[23505]',
            ],
        ];
    }

    #[DataProvider('personalData')]
    public function test_personal_data_is_masked(string $message, string $expected): void
    {
        $this->assertSame($expected, DatabaseLogHandler::scrub($message));
    }

    public function test_short_numbers_stay_readable(): void
    {
        $this->assertSame('Poging 3 van 5 op regel 1234', DatabaseLogHandler::scrub('Poging 3 van 5 op regel 1234'));
    }

    public function test_the_log_book_needs_the_right_systeem(): void
    {
        $this->withHeaders(self::SPA_ORIGIN)->getJson('/api/logboek')->assertUnauthorized();
        $office = User::factory()->role(Role::Office)->create();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->getJson('/api/logboek')->assertForbidden();
    }

    public function test_the_log_book_filters_searches_and_pages(): void
    {
        foreach (range(1, 55) as $minute) {
            DB::table('app_logs')->insert(['id' => (string) Str::uuid(), 'logged_at' => now()->subMinutes($minute), 'level' => $minute % 5 === 0 ? 'error' : 'warning', 'message' => "Melding {$minute} 100%"]);
        }
        $admin = User::factory()->role(Role::Administrator)->create();

        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/logboek')
            ->assertOk()->assertJsonPath('meta.total', 55)->assertJsonCount(50, 'data')->assertJsonPath('data.0.message', 'Melding 1 100%');
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/logboek?pagina=2')->assertJsonCount(5, 'data');
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/logboek?niveau=fout')
            ->assertJsonPath('meta.total', 11)->assertJsonPath('data.0.level', 'error');
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/logboek?zoek=Melding%2012%20')
            ->assertJsonPath('meta.total', 1);
        // % in the search is a character, not a wildcard.
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/logboek?zoek=%25')->assertJsonPath('meta.total', 55);
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/logboek?zoek=x%25y')->assertJsonPath('meta.total', 0);
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/logboek?niveau=alles')->assertUnprocessable();
    }
}
