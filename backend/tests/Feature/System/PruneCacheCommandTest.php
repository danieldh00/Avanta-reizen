<?php

namespace Tests\Feature\System;

use App\Domains\System\PruneCacheCommand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Expired rows of the database cache go, valid ones stay.
 */
class PruneCacheCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_expired_items_and_locks_are_removed(): void
    {
        $store = Cache::store('database');
        $store->put('verlopen', 'x', 60);
        $store->put('geldig', 'x', 86_400);
        DB::table('cache_locks')->insert([
            ['key' => 'oud-slot', 'owner' => 'a', 'expiration' => now()->subMinute()->getTimestamp()],
            ['key' => 'slot', 'owner' => 'a', 'expiration' => now()->addDay()->getTimestamp()],
        ]);

        $this->travel(2)->minutes();
        $this->assertSame(0, Artisan::call(PruneCacheCommand::class));
        $this->assertStringContainsString('Verwijderd: 2', Artisan::output());

        $this->assertSame('x', $store->get('geldig'));
        $this->assertDatabaseCount('cache', 1);
        $this->assertSame(['slot'], DB::table('cache_locks')->pluck('key')->all());
    }
}
