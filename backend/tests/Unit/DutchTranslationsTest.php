<?php

namespace Tests\Unit;

use App\Domains\Bookings\PublicBookingRequest;
use App\Domains\Bookings\StoreBookingRequest;
use App\Domains\Persons\PersonBlock;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Every message Laravel has for validation, login and passwords has a Dutch line in lang/nl, so a new rule in a form
 * never shows an English message in the SPA. Pagination is left out: the API sends pages as JSON, not as links.
 */
class DutchTranslationsTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function files(): array
    {
        return ['validation' => ['validation'], 'auth' => ['auth'], 'passwords' => ['passwords']];
    }

    #[DataProvider('files')]
    public function test_every_framework_message_has_a_dutch_line(string $file): void
    {
        $english = self::keys(self::load(base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/'.$file.'.php')));
        $dutch = self::keys(self::load(lang_path('nl/'.$file.'.php')));

        $this->assertSame([], array_values(array_diff($english, $dutch)), "lang/nl/$file.php misses these lines");
    }

    public function test_a_new_rule_gets_its_dutch_message(): void
    {
        app()->setLocale('nl');
        $errors = validator(['start' => 'x', 'size' => 3], ['start' => 'starts_with:A,B', 'size' => 'multiple_of:2'])->errors();

        $this->assertSame('Start moet beginnen met een van deze waarden: A, B.', $errors->first('start'));
        $this->assertSame('Size moet een veelvoud van 2 zijn.', $errors->first('size'));
    }

    public function test_the_fields_of_bookings_and_person_blocks_have_a_dutch_name(): void
    {
        $names = trans('validation.attributes', [], 'nl');
        $this->assertIsArray($names);
        $fields = [...array_keys((new StoreBookingRequest)->rules()), ...array_keys((new PublicBookingRequest)->rules()), 'role', 'guide_id'];
        // allow_existing is a switch the screen sends itself; it never gets a message of its own.
        $this->assertSame([], array_values(array_diff($fields, array_keys($names), ['allow_existing'])));
        $blockNames = $names['fields'];
        $this->assertIsArray($blockNames);
        foreach (PersonBlock::cases() as $block) {
            $this->assertSame([], array_values(array_diff($block->fields(), array_keys($blockNames))), $block->value);
        }

        app()->setLocale('nl');
        $errors = validator([], ['first_names' => 'required', 'fields.church' => 'required'])->errors();
        $this->assertSame('Voornamen is verplicht.', $errors->first('first_names'));
        $this->assertSame('Kerkgenootschap is verplicht.', $errors->first('fields.church'));
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function load(string $path): array
    {
        $lines = require $path;
        self::assertIsArray($lines, "$path must return an array");

        return $lines;
    }

    /**
     * The keys of a translation file, nested keys as `parent.child`; the custom and attributes sections are left out.
     *
     * @param  array<array-key, mixed>  $lines
     * @return list<string>
     */
    private static function keys(array $lines, string $prefix = ''): array
    {
        $keys = [];
        foreach ($lines as $key => $value) {
            if ($prefix === '' && in_array($key, ['custom', 'attributes'], true)) {
                continue;
            }
            $keys = is_array($value) ? [...$keys, ...self::keys($value, $prefix.$key.'.')] : [...$keys, $prefix.$key];
        }

        return $keys;
    }
}
