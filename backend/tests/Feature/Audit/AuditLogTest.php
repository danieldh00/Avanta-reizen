<?php

namespace Tests\Feature\Audit;

use App\Domains\Audit\AuditEntry;
use App\Domains\Audit\AuditLog;
use App\Domains\Identity\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The audit log is append-only: the database itself refuses UPDATE, DELETE and TRUNCATE.
 */
class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_record_stores_actor_subject_ip_and_metadata(): void
    {
        $user = User::factory()->create();

        $entry = app(AuditLog::class)->record('test.action', $user->id, $user, ['reason' => 'x']);

        $fresh = AuditEntry::query()->findOrFail($entry->id);
        $this->assertSame('test.action', $fresh->action);
        $this->assertSame($user->id, $fresh->actor_id);
        $this->assertSame($user->getMorphClass(), $fresh->subject_type);
        $this->assertSame($user->id, $fresh->subject_id);
        $this->assertSame('127.0.0.0', $fresh->ip);
        $this->assertSame(['reason' => 'x'], $fresh->metadata);
        $this->assertLessThanOrEqual(now()->addSecond()->getTimestamp(), $fresh->occurred_at->getTimestamp());
    }

    public function test_ip_addresses_are_stored_shortened(): void
    {
        $this->app->instance('request', Request::create('/', 'GET', server: ['REMOTE_ADDR' => '203.0.113.77']));
        $this->assertSame('203.0.113.0', app(AuditLog::class)->record('a')->ip);

        $this->app->instance('request', Request::create('/', 'GET', server: ['REMOTE_ADDR' => '2001:db8:85a3:8d3:1319:8a2e:370:7348']));
        $this->assertSame('2001:db8:85a3::', app(AuditLog::class)->record('b')->ip);
    }

    public function test_an_entry_cannot_be_updated(): void
    {
        $entry = app(AuditLog::class)->record('test.action');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('append-only');
        DB::table('audit_log')->where('id', $entry->id)->update(['action' => 'changed']);
    }

    public function test_an_entry_cannot_be_deleted(): void
    {
        $entry = app(AuditLog::class)->record('test.action');

        $this->expectException(QueryException::class);
        DB::table('audit_log')->where('id', $entry->id)->delete();
    }

    public function test_the_table_cannot_be_truncated(): void
    {
        $this->expectException(QueryException::class);
        DB::statement('TRUNCATE audit_log');
    }
}
