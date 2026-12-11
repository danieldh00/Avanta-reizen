<?php

namespace Tests\Feature\Vault;

use App\Support\Vault\SealedColumns;
use App\Support\Vault\SealedJson;
use App\Support\Vault\Vault;
use App\Support\Vault\VaultException;
use App\Support\Vault\VaultRotator;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The SealedJson cast on a real PostgreSQL table, loading the keys from config and the key rotation.
 */
class SealedJsonTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = '000102030405060708090a0b0c0d0e0f101112131415161718191a1b1c1d1e1f';

    private const NEW_KEY = '1f1e1d1c1b1a191817161514131211100f0e0d0c0b0a09080706050403020100';

    protected function setUp(): void
    {
        parent::setUp();
        config(['vault.key' => self::KEY, 'vault.key_file' => null, 'vault.previous_keys' => '', 'vault.previous_keys_file' => null]);
        Schema::create('vault_test_records', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->text('name')->default('');
            $table->text('secret_data')->nullable();
            $table->text('other_data')->nullable();
            $table->timestampsTz();
        });
    }

    public function test_the_cast_seals_with_the_record_as_context(): void
    {
        $record = SealedRecord::create(['name' => 'Jan', 'secret_data' => ['church' => 'PKN']]);

        $raw = DB::table('vault_test_records')->where('id', $record->id)->value('secret_data');
        $this->assertIsString($raw);
        $this->assertStringNotContainsString('PKN', $raw);
        $this->assertSame(['church' => 'PKN'], app(Vault::class)->open($raw, 'vault_test_records:secret_data:'.$record->id));
        $this->assertSame(['church' => 'PKN'], SealedRecord::query()->findOrFail($record->id)->secret_data);
        $this->assertNull($record->other_data);
    }

    public function test_an_existing_record_can_change_its_block(): void
    {
        $record = SealedRecord::create(['name' => 'Jan']);
        $record->update(['secret_data' => ['church' => 'RKK']]);

        $this->assertSame(['church' => 'RKK'], SealedRecord::query()->findOrFail($record->id)->secret_data);
    }

    public function test_an_empty_block_is_stored_as_null(): void
    {
        $record = SealedRecord::create(['name' => 'Jan', 'secret_data' => []]);

        $this->assertNull(DB::table('vault_test_records')->where('id', $record->id)->value('secret_data'));
        $this->assertNull($record->fresh()?->secret_data);
    }

    public function test_a_block_copied_to_another_record_does_not_open(): void
    {
        $first = SealedRecord::create(['name' => 'A', 'secret_data' => ['x' => '1']]);
        $second = SealedRecord::create(['name' => 'B']);
        DB::table('vault_test_records')->where('id', $second->id)
            ->update(['secret_data' => DB::table('vault_test_records')->where('id', $first->id)->value('secret_data')]);

        $this->expectException(VaultException::class);
        SealedRecord::query()->findOrFail($second->id)->secret_data;
    }

    public function test_a_non_array_value_is_refused(): void
    {
        $this->expectException(VaultException::class);
        SealedRecord::create(['name' => 'A', 'secret_data' => 'plain text']);
    }

    public function test_a_missing_key_fails_closed(): void
    {
        config(['vault.key' => null]);
        $this->app->forgetInstance(Vault::class);

        $this->expectExceptionMessage('Vault master key is missing');
        SealedRecord::create(['name' => 'A', 'secret_data' => ['x' => '1']]);
    }

    public function test_keys_can_come_from_secret_files(): void
    {
        $dir = sys_get_temp_dir().'/vault-test-'.bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents($dir.'/key', self::NEW_KEY."\n");
        file_put_contents($dir.'/previous', "# old key\n".self::KEY."\n");
        config(['vault.key' => '', 'vault.key_file' => $dir.'/key', 'vault.previous_keys_file' => $dir.'/previous']);
        $this->app->forgetInstance(Vault::class);

        $vault = app(Vault::class);
        $this->assertSame(substr(hash_hmac('sha256', 'avanta-kluis-sleutel-id', (string) hex2bin(self::NEW_KEY)), 0, 16), $vault->keyId());
        $this->assertCount(1, $vault->previousDerivedKeys('x'));

        config(['vault.key_file' => $dir.'/missing']);
        $this->app->forgetInstance(Vault::class);
        $this->expectExceptionMessage('Vault key file is not readable.');
        app(Vault::class);
    }

    public function test_rotation_never_overwrites_a_concurrent_change(): void
    {
        $record = SealedRecord::create(['name' => 'Jan', 'secret_data' => ['church' => 'PKN']]);
        config(['vault.key' => self::NEW_KEY, 'vault.previous_keys' => self::KEY]);
        $this->app->forgetInstance(Vault::class);
        app(SealedColumns::class)->register('vault_test_records', ['secret_data']);

        // Right after the rotation has read its chunk, the app changes the block.
        $changed = false;
        DB::listen(function ($query) use ($record, &$changed): void {
            if (! $changed && str_contains($query->sql, 'from "vault_test_records"') && str_starts_with($query->sql, 'select')) {
                $changed = true;
                SealedRecord::query()->findOrFail($record->id)->update(['secret_data' => ['church' => 'RKK']]);
            }
        });
        app(VaultRotator::class)->rotate();

        $this->assertTrue($changed);
        $this->assertSame(['church' => 'RKK'], SealedRecord::query()->findOrFail($record->id)->secret_data);
    }

    public function test_rotation_reseals_everything_with_the_new_key(): void
    {
        $record = SealedRecord::create(['name' => 'Jan', 'secret_data' => ['church' => 'PKN'], 'other_data' => ['a' => 'b']]);
        $empty = SealedRecord::create(['name' => 'Leeg']);

        config(['vault.key' => self::NEW_KEY, 'vault.previous_keys' => self::KEY]);
        $this->app->forgetInstance(Vault::class);
        $columns = app(SealedColumns::class);
        $columns->register('vault_test_records', ['secret_data']);
        $columns->register('vault_test_records', ['other_data', 'secret_data']);
        $recomputed = 0;
        $columns->registerRecompute('match_keys', function (Vault $vault) use (&$recomputed): int {
            $recomputed++;

            return 0;
        });

        // Other domains register their own tables (persons); only this table matters here.
        $this->assertSame(1, app(VaultRotator::class)->rotate(dryRun: true)['vault_test_records']);
        $this->assertSame(0, $recomputed);
        $report = app(VaultRotator::class)->rotate();
        $this->assertSame([1, 0], [$report['vault_test_records'], $report['match_keys']]);
        $this->assertSame(1, $recomputed);
        $this->assertSame(0, app(VaultRotator::class)->rotate()['vault_test_records']);

        config(['vault.previous_keys' => '']);
        $this->app->forgetInstance(Vault::class);
        $fresh = SealedRecord::query()->findOrFail($record->id);
        $this->assertSame(['church' => 'PKN'], $fresh->secret_data);
        $this->assertSame(['a' => 'b'], $fresh->other_data);
        $this->assertNull(SealedRecord::query()->findOrFail($empty->id)->secret_data);
    }
}

/**
 * @property string $id
 * @property array<string, mixed>|null $secret_data
 * @property array<string, mixed>|null $other_data
 */
class SealedRecord extends Model
{
    use HasUuids;

    protected $table = 'vault_test_records';

    /** @var list<string> */
    protected $fillable = ['name', 'secret_data', 'other_data'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['secret_data' => SealedJson::class, 'other_data' => SealedJson::class];
    }
}
