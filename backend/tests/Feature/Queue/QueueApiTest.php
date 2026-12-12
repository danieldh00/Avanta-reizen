<?php

namespace Tests\Feature\Queue;

use App\Domains\Audit\AuditEntry;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Beheer > Wachtrij over the API: rights, the list without payloads or addresses, retry and remove with audit.
 */
class QueueApiTest extends TestCase
{
    use RefreshDatabase;

    private const SPA_ORIGIN = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    private function administrator(): User
    {
        return User::factory()->role(Role::Administrator)->create();
    }

    private function failedJob(string $class = 'App\Domains\Users\InviteNotification'): string
    {
        $id = (string) Str::uuid();
        DB::table('failed_jobs')->insert([
            'uuid' => $id,
            'connection' => 'database',
            'queue' => 'default',
            'payload' => json_encode(['uuid' => $id, 'displayName' => $class, 'job' => 'Illuminate\Queue\CallQueuedHandler@call', 'data' => ['commandName' => $class, 'command' => serialize((object) ['to' => 'geheim@example.org'])]], JSON_THROW_ON_ERROR),
            'exception' => "Symfony\\Component\\Mailer\\Exception\\UnexpectedResponseException: 550 rejected for <reiziger@example.org>\n#0 stack",
            'failed_at' => now(),
        ]);

        return $id;
    }

    public function test_the_queue_needs_a_session_and_the_right_systeem(): void
    {
        $id = $this->failedJob();
        $this->withHeaders(self::SPA_ORIGIN)->getJson('/api/wachtrij')->assertUnauthorized();
        $office = User::factory()->role(Role::Office)->create();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->getJson('/api/wachtrij')->assertForbidden();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson("/api/wachtrij/mislukt/{$id}/opnieuw")->assertForbidden();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->deleteJson("/api/wachtrij/mislukt/{$id}")->assertForbidden();
        $this->assertSame(1, DB::table('failed_jobs')->count());
    }

    public function test_the_list_shows_counts_and_failed_jobs_without_payload_or_addresses(): void
    {
        $id = $this->failedJob();
        $this->failedJob('App\Domains\Onbekend\SomeJob');
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => time(), 'created_at' => time()]);

        $response = $this->actingAs($this->administrator())->withHeaders(self::SPA_ORIGIN)->getJson('/api/wachtrij')
            ->assertOk()
            ->assertJsonPath('waiting', 1)
            ->assertJsonPath('failed', 2)
            ->assertJsonCount(2, 'failed_jobs');
        $jobs = collect((array) $response->json('failed_jobs'))->keyBy('id');
        $this->assertSame('Mail: uitnodiging', data_get($jobs[$id], 'job'));
        $this->assertSame('Symfony\Component\Mailer\Exception\UnexpectedResponseException: 550 rejected for <[adres]>', data_get($jobs[$id], 'error'));
        $this->assertContains('SomeJob', $jobs->pluck('job')->all());
        $this->assertStringNotContainsString('geheim@example.org', (string) $response->getContent());
        $this->assertStringNotContainsString('reiziger@example.org', (string) $response->getContent());
    }

    public function test_a_failed_job_can_be_retried_with_audit(): void
    {
        $id = $this->failedJob();
        $admin = $this->administrator();
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->postJson("/api/wachtrij/mislukt/{$id}/opnieuw")->assertNoContent();

        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(1, DB::table('jobs')->count());
        $entry = AuditEntry::query()->where('action', 'queue.retried')->sole();
        $this->assertSame($admin->id, $entry->actor_id);
        $this->assertSame(['job' => $id], $entry->metadata);
    }

    public function test_a_failed_job_can_be_removed_with_audit(): void
    {
        $id = $this->failedJob();
        $this->actingAs($this->administrator())->withHeaders(self::SPA_ORIGIN)->deleteJson("/api/wachtrij/mislukt/{$id}")->assertNoContent();
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(1, AuditEntry::query()->where('action', 'queue.forgotten')->count());
    }

    public function test_an_unknown_or_malformed_id_answers_404(): void
    {
        $admin = $this->administrator();
        $unknown = (string) Str::uuid();
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->postJson("/api/wachtrij/mislukt/{$unknown}/opnieuw")->assertNotFound();
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->deleteJson("/api/wachtrij/mislukt/{$unknown}")->assertNotFound();
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->deleteJson('/api/wachtrij/mislukt/geen-uuid')->assertNotFound();
        $this->assertSame(0, AuditEntry::query()->where('action', 'like', 'queue.%')->count());
    }

    public function test_failed_jobs_are_pruned_daily_after_30_days(): void
    {
        $events = collect($this->app->make(Schedule::class)->events())
            ->filter(fn (Event $event): bool => str_contains((string) $event->command, 'queue:prune-failed'));
        $this->assertCount(1, $events);
        $this->assertStringContainsString('--hours=720', (string) $events->first()?->command);
    }
}
