<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Guards the data model rules from docs/adr/0005: uuid ids, timestamptz times, money as integer cents and
 * PostgreSQL only. Laravel's own framework tables (cache, jobs, sessions) are allowed explicitly.
 */
class MigrationConventionsTest extends TestCase
{
    /**
     * Framework tables whose schema Laravel dictates; their migrations may use other key types. They are renamed to
     * NNNN_create_..._table.php when added (not Laravel's 0001_01_01_ names), so they follow the numbering rule.
     *
     * @var list<string>
     */
    private const FRAMEWORK_MIGRATIONS = ['_create_cache_table.php', '_create_jobs_table.php', '_create_sessions_table.php'];

    /**
     * Forbidden schema calls with the rule they break.
     *
     * @var array<string, string>
     */
    private const FORBIDDEN = [
        '/->id\(/' => 'use $table->uuid(\'id\')->primary() instead of ->id()',
        '/->(big|medium|small|tiny)?[iI]ncrements\(/' => 'auto-increment keys are not allowed; use uuid',
        '/->(foreignId|foreignIdFor)\(/' => 'use ->foreignUuid() for references',
        '/->(unsigned)?([bB]ig)?[iI]nteger\(\s*(column:\s*)?[\'"]\w*_id[\'"]/' => 'a reference (..._id) must use ->foreignUuid()',
        '/->autoIncrement\(/' => 'auto-increment keys are not allowed; use uuid',
        '/->(nullable)?[mM]orphs\(/' => 'use ->uuidMorphs() / ->nullableUuidMorphs()',
        '/->timestamps\(/' => 'use ->timestampsTz()',
        '/->(timestamp|dateTime|time)\(/' => 'use ->timestampTz() / ->dateTimeTz() / ->timeTz()',
        '/->softDeletes\(/' => 'use ->softDeletesTz()',
        '/->(unsigned)?([fF]loat|[dD]ouble|[dD]ecimal)\(/' => 'money and amounts are integer cents',
        '/sqlite/i' => 'PostgreSQL only',
    ];

    public function test_migration_files_are_numbered_without_gaps_and_match_the_last_migration_file(): void
    {
        $names = self::migrationNames();
        foreach ($names as $index => $name) {
            $this->assertMatchesRegularExpression('/^\d{4}_[a-z0-9]+(_[a-z0-9]+)*\.php$/', $name, "$name must be NNNN_description.php");
            $this->assertSame($index + 1, (int) substr($name, 0, 4), "$name: numbers run from 0001 without gaps or duplicates");
        }

        $expected = $names === [] ? 'geen' : $names[array_key_last($names)];
        $this->assertSame($expected, trim((string) File::get(database_path('laatste-migratie.txt'))), 'database/laatste-migratie.txt must name the last migration');
    }

    public function test_every_migration_follows_the_data_model_rules(): void
    {
        foreach (self::migrationNames() as $name) {
            if (self::isFrameworkMigration($name)) {
                continue;
            }

            $source = (string) file_get_contents(dirname(__DIR__, 2).'/database/migrations/'.$name);
            foreach (self::FORBIDDEN as $pattern => $rule) {
                $this->assertDoesNotMatchRegularExpression($pattern, $source, "$name: $rule");
            }
        }

        $this->addToAssertionCount(1);
    }

    public function test_the_rules_catch_a_forbidden_migration(): void
    {
        $bad = "Schema::create('x', function (Blueprint \$table) { \$table->id(); \$table->timestamps(); \$table->decimal('price'); \$table->integer('seq')->autoIncrement(); \$table->nullableMorphs('owner'); \$table->uuidMorphs('subject'); \$table->time('starts'); \$table->foreignIdFor(User::class); \$table->unsignedBigInteger('trip_id'); \$table->unsignedDecimal('price'); });";
        $broken = array_filter(self::FORBIDDEN, fn (string $rule, string $pattern): bool => preg_match($pattern, $bad) === 1, ARRAY_FILTER_USE_BOTH);

        $this->assertCount(8, $broken);
    }

    public function test_a_reference_with_a_named_argument_is_caught(): void
    {
        $rule = '/->(unsigned)?([bB]ig)?[iI]nteger\(\s*(column:\s*)?[\'"]\w*_id[\'"]/';

        $this->assertArrayHasKey($rule, self::FORBIDDEN);
        $this->assertMatchesRegularExpression($rule, "\$table->unsignedBigInteger(column: 'guide_id');");
        $this->assertMatchesRegularExpression($rule, "\$table->integer( column: 'trip_id', unsigned: true);");
    }

    public function test_the_rules_allow_plain_integer_columns_and_uuid_references(): void
    {
        $good = "Schema::create('x', function (Blueprint \$table) { \$table->uuid('id')->primary(); \$table->unsignedInteger('capacity'); \$table->integer('amount_cents'); \$table->foreignUuid('trip_id'); \$table->timestampsTz(); });";
        foreach (self::FORBIDDEN as $pattern => $rule) {
            $this->assertDoesNotMatchRegularExpression($pattern, $good, $rule);
        }
    }

    public function test_the_default_connection_is_postgresql(): void
    {
        $this->assertSame('pgsql', config('database.default'));
        $this->assertSame('pgsql', config('database.connections.'.config('database.default').'.driver'));
    }

    private static function isFrameworkMigration(string $name): bool
    {
        foreach (self::FRAMEWORK_MIGRATIONS as $suffix) {
            if (str_ends_with($name, $suffix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private static function migrationNames(): array
    {
        $directory = dirname(__DIR__, 2).'/database/migrations';
        $files = is_dir($directory) ? glob($directory.'/*.php') : [];
        $names = array_map('basename', $files === false ? [] : $files);
        sort($names);

        return $names;
    }
}
