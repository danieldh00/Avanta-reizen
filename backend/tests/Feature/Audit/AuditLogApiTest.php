<?php

namespace Tests\Feature\Audit;

use App\Domains\Audit\AuditEntry;
use App\Domains\Audit\ExportAuditLogController;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\XLSX\Reader;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * /api/auditlog, /api/auditlog/keuzes and /api/auditlog.xlsx: read-only, only with the right `gebruikers`, filters on
 * user, action, kind of subject, record and period (calendar days in Amsterdam), and an audited Excel export.
 */
class AuditLogApiTest extends TestCase
{
    use RefreshDatabase;

    private const SPA = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    private function admin(): User
    {
        return User::factory()->role(Role::Administrator)->create(['name' => 'Anna Beheer']);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function entry(string $action, ?string $actorId, string $occurredAt, ?User $subject = null, array $metadata = []): string
    {
        $id = (string) Str::uuid();
        DB::table('audit_log')->insert([
            'id' => $id,
            'occurred_at' => $occurredAt,
            'actor_id' => $actorId,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->id,
            'ip' => '192.168.1.0',
            'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
        ]);

        return $id;
    }

    public function test_every_route_needs_a_session_and_the_right(): void
    {
        $paths = ['/api/auditlog', '/api/auditlog/keuzes', '/api/auditlog.xlsx'];
        foreach ($paths as $path) {
            $this->withHeaders(self::SPA)->getJson($path)->assertUnauthorized();
        }
        $this->actingAs(User::factory()->role(Role::Office)->create());
        foreach ($paths as $path) {
            $this->withHeaders(self::SPA)->getJson($path)->assertForbidden();
        }
    }

    public function test_the_list_shows_labels_names_and_newest_first(): void
    {
        $admin = $this->admin();
        $kim = User::factory()->create(['name' => 'Kim Kantoor']);
        $this->entry('user.blocked', $admin->id, '2026-12-01 10:00:00+00', $kim, ['reason' => 'test', 'remember' => true]);
        $this->entry('auth.failed', null, '2026-12-02 10:00:00+00');
        $this->entry('iets.onbekends', (string) Str::uuid(), '2026-11-30 10:00:00+00');

        $response = $this->actingAs($admin)->withHeaders(self::SPA)->getJson('/api/auditlog')->assertOk();

        $response->assertJsonPath('total', 3)->assertJsonPath('page', 1)->assertJsonPath('page_size', 50)
            ->assertJsonPath('items.0.action', 'auth.failed')
            ->assertJsonPath('items.0.action_label', 'Inloggen mislukt')
            ->assertJsonPath('items.0.actor_id', null)
            ->assertJsonPath('items.1.action_label', 'Gebruiker geblokkeerd')
            ->assertJsonPath('items.1.actor_name', 'Anna Beheer')
            ->assertJsonPath('items.1.subject_label', 'Gebruiker')
            ->assertJsonPath('items.1.subject_id', $kim->id)
            ->assertJsonPath('items.1.ip', '192.168.1.0')
            ->assertJsonPath('items.1.details', 'reason: test; remember: ja')
            ->assertJsonPath('items.2.action_label', 'iets.onbekends')
            ->assertJsonPath('items.2.actor_name', null);
        $first = $response->json('items.0');
        $this->assertIsArray($first);
        $this->assertSame(['id', 'occurred_at', 'action', 'action_label', 'actor_id', 'actor_name', 'subject_type', 'subject_label', 'subject_id', 'ip', 'details'], array_keys($first));
    }

    public function test_the_filters_narrow_the_list(): void
    {
        $admin = $this->admin();
        $kim = User::factory()->create();
        $this->entry('user.blocked', $admin->id, '2026-12-01 10:00:00+00', $kim);
        $this->entry('user.unblocked', $admin->id, '2026-12-03 10:00:00+00', $kim);
        $this->entry('auth.failed', null, '2026-12-02 10:00:00+00', null, ['reason' => 'invalid_credentials']);
        $this->entry('auth.login', $kim->id, '2026-12-01 23:30:00+00');
        $get = fn (string $query) => $this->actingAs($admin)->withHeaders(self::SPA)->getJson('/api/auditlog?'.$query)->assertOk();

        $get('gebruiker='.$admin->id)->assertJsonPath('total', 2);
        $get('gebruiker=systeem')->assertJsonPath('total', 1)->assertJsonPath('items.0.action', 'auth.failed');
        $get('actie=user.blocked')->assertJsonPath('total', 1);
        $get('zoek=INVALID')->assertJsonPath('total', 1)->assertJsonPath('items.0.action', 'auth.failed');
        $get('zoek=unblock')->assertJsonPath('total', 1);
        $get('zoek='.substr($kim->id, 0, 8))->assertJsonPath('total', 2);
        // The Dutch label from the screen works as well, in any case.
        $get('zoek='.urlencode('gebruiker GEBLOKKEERD'))->assertJsonPath('total', 1)->assertJsonPath('items.0.action', 'user.blocked');
        $get('zoek=100%25')->assertJsonPath('total', 0);
        $get('soort='.urlencode(User::class).'&record='.$kim->id)->assertJsonPath('total', 2);
        // 23:30 UTC on 1 December is 2 December in Amsterdam.
        $get('van=2026-12-02&tot=2026-12-02')->assertJsonPath('total', 2);
        $get('van=2026-12-01&tot=2026-12-01')->assertJsonPath('total', 1);
    }

    public function test_invalid_filters_are_refused_in_dutch(): void
    {
        $admin = $this->admin();
        $get = fn (string $query) => $this->actingAs($admin)->withHeaders(self::SPA)->getJson('/api/auditlog?'.$query);

        $get('gebruiker=iemand')->assertUnprocessable()->assertJsonValidationErrors('gebruiker');
        $get('actie=DROP%20TABLE')->assertUnprocessable()->assertJsonValidationErrors('actie');
        $get('record=12')->assertUnprocessable()->assertJsonValidationErrors('record');
        $get('van=01-12-2026')->assertUnprocessable()->assertJsonValidationErrors('van');
        $get('van=2026-12-05&tot=2026-12-01')->assertUnprocessable()->assertJsonValidationErrors('tot');
    }

    public function test_the_list_pages_by_fifty(): void
    {
        $admin = $this->admin();
        for ($index = 0; $index < 51; $index++) {
            $this->entry('auth.login', $admin->id, sprintf('2026-12-01 10:%02d:00+00', $index));
        }

        $this->actingAs($admin)->withHeaders(self::SPA)->getJson('/api/auditlog?pagina=2')->assertOk()
            ->assertJsonPath('pages', 2)->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.occurred_at', '2026-12-01T10:00:00+00:00');
    }

    public function test_the_choices_hold_users_actions_and_kinds(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->withHeaders(self::SPA)->getJson('/api/auditlog/keuzes')->assertOk();

        $response->assertJsonPath('users.0', ['id' => $admin->id, 'name' => 'Anna Beheer']);
        $actions = $response->json('actions');
        $subjects = $response->json('subjects');
        $this->assertIsArray($actions);
        $this->assertIsArray($subjects);
        $this->assertContains(['value' => 'audit.exported', 'label' => 'Auditlog geëxporteerd (.xlsx)'], $actions);
        $this->assertContains(['value' => 'media.uploaded', 'label' => 'Foto geüpload'], $actions);
        $this->assertContains(['value' => User::class, 'label' => 'Gebruiker'], $subjects);
    }

    public function test_the_export_is_an_audited_excel_file_with_the_filters(): void
    {
        $admin = $this->admin();
        $this->entry('user.blocked', $admin->id, '2026-12-01 10:00:00+00', User::factory()->create(), ['reason' => 'x']);
        $this->entry('auth.failed', null, '2026-12-02 10:00:00+00');

        $response = $this->actingAs($admin)->withHeaders(self::SPA)->get('/api/auditlog.xlsx?actie=user.blocked')->assertOk();

        $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('auditlog-'.now('Europe/Amsterdam')->format('Y-m-d').'.xlsx', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $sheets = $this->readWorkbook($response);
        $this->assertSame(['Tijdstip', 'Gebruiker', 'Actie', 'Soort record', 'Record', 'IP-reeks', 'Details', 'Actiecode'], $sheets['Auditlog'][0]);
        $this->assertCount(2, $sheets['Auditlog']);
        $this->assertSame('Anna Beheer', $sheets['Auditlog'][1][1]);
        $this->assertSame('Gebruiker geblokkeerd', $sheets['Auditlog'][1][2]);
        $this->assertEquals(new \DateTimeImmutable('2026-12-01 11:00:00'), $sheets['Auditlog'][1][0]);
        $this->assertContains(['Actie', 'Gebruiker geblokkeerd'], $sheets['Over deze export']);
        $this->assertContains(['Geëxporteerd door', 'Anna Beheer'], $sheets['Over deze export']);

        $audit = AuditEntry::query()->where('action', 'audit.exported')->sole();
        $this->assertSame($admin->id, $audit->actor_id);
        $this->assertSame(['filters' => 'Actie'], $audit->metadata);
    }

    public function test_the_export_leaves_out_its_own_entry(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->withHeaders(self::SPA)->get('/api/auditlog.xlsx')->assertOk();

        $this->assertCount(1, $this->readWorkbook($response)['Auditlog']);
    }

    public function test_an_export_above_the_maximum_is_refused(): void
    {
        $admin = $this->admin();
        DB::statement(
            "INSERT INTO audit_log (id, occurred_at, action) SELECT gen_random_uuid(), now() - interval '1 hour', 'auth.login' FROM generate_series(1, ?)",
            [ExportAuditLogController::MAX_ROWS + 1],
        );

        $this->actingAs($admin)->withHeaders(self::SPA)->getJson('/api/auditlog.xlsx')
            ->assertUnprocessable()->assertJsonValidationErrors('van');
        $this->assertFalse(AuditEntry::query()->where('action', 'audit.exported')->exists());
    }

    public function test_the_export_is_throttled(): void
    {
        $admin = $this->admin();
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->actingAs($admin)->withHeaders(self::SPA)->get('/api/auditlog.xlsx')->assertOk();
        }

        $this->actingAs($admin)->withHeaders(self::SPA)->get('/api/auditlog.xlsx')->assertTooManyRequests();
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return array<string, list<array<int, mixed>>>
     */
    private function readWorkbook(TestResponse $response): array
    {
        $file = $response->baseResponse;
        $this->assertInstanceOf(BinaryFileResponse::class, $file);
        $reader = new Reader;
        $reader->open($file->getFile()->getPathname());
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = $row->toArray();
            }
        }
        $reader->close();

        return $sheets;
    }
}
