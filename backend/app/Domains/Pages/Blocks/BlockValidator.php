<?php

namespace App\Domains\Pages\Blocks;

use App\Support\Html\HtmlSanitizer;
use Illuminate\Validation\ValidationException;

/**
 * Checks and normalises the blocks the editor sends, against BlockCatalog. Every value is read by its field kind:
 * texts trimmed, formatted text cleaned with HtmlSanitizer, a YouTube address stored as its id, an unknown choice
 * becomes the default, a missing or invalid block id gets a new one, empty rows of a repeat field are dropped. Errors
 * are collected per field as `blocks.<n>.<field>` (in a repeat field `blocks.<n>.<field>.<row>.<sub field>`) and thrown
 * together. Whether a photo exists is checked by the caller (MediaCatalog), with the ids from mediaIds().
 *
 * @phpstan-import-type Field from BlockCatalog
 * @phpstan-import-type SubField from BlockCatalog
 */
final class BlockValidator
{
    private const ID_PATTERN = '/^b[0-9a-f]{12}$/';

    private const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    private const YOUTUBE_ID = '/^[A-Za-z0-9_-]{11}$/';

    /** What a value from a site list must look like, per source. */
    private const SOURCES = ['types' => '/^[a-z0-9]+(-[a-z0-9]+)*$/', 'countries' => '/^[a-z0-9]+(-[a-z0-9]+)*$/', 'faq' => '/^[^<>\x{0000}-\x{001F}]{1,120}$/u'];

    private const MESSAGES = [
        'required' => 'Vul dit veld in.',
        'tooLong' => 'De tekst is te lang.',
        'control' => 'Gebruik geen onzichtbare tekens.',
        'link' => 'Gebruik een adres op deze site (begint met /), https://, mailto: of tel:.',
        'youtube' => 'Dit is geen YouTube-adres. Plak het adres van de video (youtube.com/watch?v=… of youtu.be/…).',
        'source' => 'Kies een waarde uit de lijst.',
        'image' => 'Kies een foto uit de fotobibliotheek.',
        'tooMany' => 'Kies minder foto\'s.',
    ];

    /** @var array<string, string> */
    private array $errors = [];

    public function __construct(private readonly HtmlSanitizer $sanitizer) {}

    /**
     * The normalised blocks, or a ValidationException with all errors.
     *
     * @param  bool  $homepage  whether homepage-only blocks are allowed (the page `/`)
     * @return list<array{id: string, type: string, data: array<string, mixed>, style: array<string, string>}>
     */
    public function validate(mixed $blocks, bool $homepage): array
    {
        $this->errors = [];
        if (! is_array($blocks) || ! array_is_list($blocks)) {
            throw ValidationException::withMessages(['blocks' => 'De blokken zijn niet goed doorgekomen. Laad de pagina opnieuw.']);
        }
        if (count($blocks) > BlockCatalog::MAX_BLOCKS) {
            throw ValidationException::withMessages(['blocks' => 'Een pagina heeft hoogstens '.BlockCatalog::MAX_BLOCKS.' blokken.']);
        }
        $result = [];
        $ids = [];
        foreach ($blocks as $index => $block) {
            $normalised = $this->block($block, "blocks.$index", $homepage);
            if ($normalised === null) {
                continue;
            }
            if (isset($ids[$normalised['id']])) {
                $normalised['id'] = self::newId();
            }
            $ids[$normalised['id']] = true;
            $result[] = $normalised;
        }
        $tripBlocks = count(array_filter($result, fn (array $block): bool => $block['type'] === 'reizen'));
        if ($tripBlocks > BlockCatalog::MAX_TRIP_BLOCKS) {
            $this->errors['blocks'] = 'Een pagina heeft hoogstens '.BlockCatalog::MAX_TRIP_BLOCKS.' blokken met reizen.';
        }
        if ($this->errors !== []) {
            throw ValidationException::withMessages($this->errors);
        }

        return $result;
    }

    /**
     * The library ids used in blocks, in order of appearance, without duplicates.
     *
     * @param  list<array<mixed>>  $blocks
     * @return list<string>
     */
    public static function mediaIds(array $blocks): array
    {
        return array_values(array_unique(array_merge([], ...array_values(self::mediaByField($blocks)))));
    }

    /**
     * Refuses blocks with a photo that is not in `$ready` (deleted, or not processed yet), with the message on the
     * field that holds it, so the editor opens that block.
     *
     * @param  list<array<mixed>>  $blocks
     * @param  list<string>  $ready
     */
    public static function checkPhotos(array $blocks, array $ready): void
    {
        $errors = [];
        foreach (self::mediaByField($blocks) as $path => $ids) {
            if (array_diff($ids, $ready) !== []) {
                $errors[$path] = 'Een foto in dit blok bestaat niet meer of is nog niet klaar. Haal hem weg of kies een andere foto.';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * The library ids per field that holds photos, keyed by `blocks.<n>.<field>`.
     *
     * @param  list<array<mixed>>  $blocks
     * @return array<string, list<string>>
     */
    private static function mediaByField(array $blocks): array
    {
        $byField = [];
        foreach ($blocks as $index => $block) {
            $data = is_array($block['data'] ?? null) ? $block['data'] : [];
            $fields = is_string($block['type'] ?? null) ? (BlockCatalog::type($block['type'])['fields'] ?? []) : [];
            foreach ($fields as $field) {
                $value = $data[$field['name']] ?? null;
                $found = match ($field['kind']) {
                    'image' => [$value],
                    'images' => is_array($value) ? $value : [],
                    default => [],
                };
                $byField["blocks.$index.{$field['name']}"] = array_values(array_filter($found, 'is_string'));
            }
        }

        return $byField;
    }

    /**
     * A new, unique block id.
     */
    public static function newId(): string
    {
        return 'b'.bin2hex(random_bytes(6));
    }

    /**
     * @return array{id: string, type: string, data: array<string, mixed>, style: array<string, string>}|null
     */
    private function block(mixed $block, string $path, bool $homepage): ?array
    {
        $type = is_array($block) && is_string($block['type'] ?? null) ? $block['type'] : '';
        $definition = BlockCatalog::type($type);
        if (! is_array($block) || $definition === null) {
            $this->errors["$path.type"] = 'Dit soort blok bestaat niet.';

            return null;
        }
        if (($definition['home_only'] ?? false) && ! $homepage) {
            $this->errors["$path.type"] = 'Dit blok kan alleen op de homepage.';

            return null;
        }
        $data = is_array($block['data'] ?? null) ? $block['data'] : [];
        /** @var array<string, mixed> $values */
        $values = [];
        foreach ($definition['fields'] as $field) {
            $values[$field['name']] = $this->value($field, $data[$field['name']] ?? null, "$path.{$field['name']}");
        }
        $this->checkRules($type, $values, $path);
        $id = is_string($block['id'] ?? null) && preg_match(self::ID_PATTERN, $block['id']) === 1 ? $block['id'] : self::newId();

        return ['id' => $id, 'type' => $type, 'data' => $values, 'style' => self::style($type, $block['style'] ?? null)];
    }

    /**
     * @param  Field|SubField  $field
     */
    private function value(array $field, mixed $value, string $path): mixed
    {
        $max = $field['max'] ?? 0;
        $required = $field['required'] ?? false;

        return match ($field['kind']) {
            'select' => $this->choice($field, $value),
            'image' => $this->image($value, $path),
            'images' => $this->images($value, $max, $path),
            'repeat' => $this->rows($field, $value, $path),
            'richtext' => $this->richText($value, $max, $required, $path),
            'youtube' => $this->youtube($value, $required, $path),
            'source' => $this->source($field, $value, $path),
            'link' => $this->link($value, $max, $required, $path),
            default => $this->text($value, $max, $required, $field['kind'] === 'textarea', $path),
        };
    }

    /**
     * @param  Field|SubField  $field
     */
    private function choice(array $field, mixed $value): string
    {
        $choices = array_map('strval', array_keys($field['choices'] ?? ['' => '']));
        $value = is_int($value) ? (string) $value : $value;

        return is_string($value) && in_array($value, $choices, true) ? $value : $choices[0];
    }

    private function text(mixed $value, int $max, bool $required, bool $multiline, string $path): string
    {
        $text = is_string($value) ? str_replace("\r\n", "\n", $value) : '';
        $text = $multiline ? trim($text) : trim((string) preg_replace('/\s+/u', ' ', $text));
        $control = $multiline ? '/[\x{0000}-\x{0009}\x{000B}-\x{001F}\x{007F}]/u' : '/[\x{0000}-\x{001F}\x{007F}]/u';
        if (preg_match($control, $text) === 1) {
            $this->errors[$path] = self::MESSAGES['control'];
        } elseif (mb_strlen($text) > $max) {
            $this->errors[$path] = self::MESSAGES['tooLong'];
        } elseif ($required && $text === '') {
            $this->errors[$path] = self::MESSAGES['required'];
        }

        return $text;
    }

    private function richText(mixed $value, int $max, bool $required, string $path): string
    {
        $html = is_string($value) ? $value : '';
        if (mb_strlen($html) > $max || strlen($html) > HtmlSanitizer::MAX_INPUT) {
            $this->errors[$path] = self::MESSAGES['tooLong'];

            return '';
        }
        $clean = $this->sanitizer->clean($html);
        if ($required && ! HtmlSanitizer::hasText($clean)) {
            $this->errors[$path] = self::MESSAGES['required'];
        }

        return $clean;
    }

    private function link(mixed $value, int $max, bool $required, string $path): string
    {
        $link = $this->text($value, $max, $required, false, $path);
        $safe = preg_match('#^(/(?!/)|https://[^\s/]+|mailto:[^\s]+@|tel:\+?[0-9 ()-]{3,})\S*$#i', $link) === 1;
        if ($link !== '' && ! isset($this->errors[$path]) && ! $safe) {
            $this->errors[$path] = self::MESSAGES['link'];
        }

        return $link;
    }

    private function youtube(mixed $value, bool $required, string $path): string
    {
        $text = is_string($value) ? trim($value) : '';
        if ($text === '') {
            if ($required) {
                $this->errors[$path] = self::MESSAGES['required'];
            }

            return '';
        }
        $id = self::youtubeId($text);
        if ($id === '') {
            $this->errors[$path] = self::MESSAGES['youtube'];
        }

        return $id;
    }

    /**
     * The id of a YouTube video from an address or an id (watch, youtu.be, embed, shorts, live, nocookie), or ''.
     */
    public static function youtubeId(string $input): string
    {
        if (preg_match(self::YOUTUBE_ID, $input) === 1) {
            return $input;
        }
        $parts = parse_url($input);
        if (! is_array($parts) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return '';
        }
        $host = (string) preg_replace('/^(www\.|m\.)/', '', strtolower($parts['host'] ?? ''));
        $pathPart = $parts['path'] ?? '';
        $candidate = '';
        if ($host === 'youtu.be') {
            $candidate = ltrim($pathPart, '/');
        } elseif ($host === 'youtube.com' || $host === 'youtube-nocookie.com') {
            if (preg_match('#^/(?:embed|shorts|live)/([^/]+)#', $pathPart, $match) === 1) {
                $candidate = $match[1];
            } elseif ($pathPart === '/watch') {
                parse_str($parts['query'] ?? '', $query);
                $candidate = is_string($query['v'] ?? null) ? $query['v'] : '';
            }
        }

        return preg_match(self::YOUTUBE_ID, $candidate) === 1 ? $candidate : '';
    }

    /**
     * @param  Field|SubField  $field
     */
    private function source(array $field, mixed $value, string $path): string
    {
        $text = is_string($value) ? trim($value) : '';
        $pattern = self::SOURCES[$field['source'] ?? ''] ?? null;
        if ($text !== '' && ($pattern === null || preg_match($pattern, $text) !== 1)) {
            $this->errors[$path] = self::MESSAGES['source'];

            return '';
        }

        return $text;
    }

    private function image(mixed $value, string $path): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_string($value) || preg_match(self::UUID_PATTERN, $value) !== 1) {
            $this->errors[$path] = self::MESSAGES['image'];

            return null;
        }

        return $value;
    }

    /**
     * @return list<string>
     */
    private function images(mixed $value, int $max, string $path): array
    {
        if ($value === null) {
            return [];
        }
        if (! is_array($value) || ! array_is_list($value)) {
            $this->errors[$path] = self::MESSAGES['image'];

            return [];
        }
        $ids = [];
        foreach ($value as $id) {
            if (! is_string($id) || preg_match(self::UUID_PATTERN, $id) !== 1) {
                $this->errors[$path] = self::MESSAGES['image'];

                return [];
            }
            $ids[$id] = true;
        }
        if (count($ids) > $max) {
            $this->errors[$path] = self::MESSAGES['tooMany'];
        }

        return array_keys($ids);
    }

    /**
     * The rows of a repeat field; a row counts only when a field other than a choice has a value.
     *
     * @param  Field|SubField  $field
     * @return list<array<string, mixed>>
     */
    private function rows(array $field, mixed $value, string $path): array
    {
        $rows = is_array($value) && array_is_list($value) ? array_slice($value, 0, $field['count'] ?? 0) : [];
        $subFields = $field['fields'] ?? [];
        $result = [];
        foreach ($rows as $row) {
            $row = is_array($row) ? $row : [];
            $index = count($result);
            /** @var array<string, mixed> $values */
            $values = [];
            $filled = false;
            foreach ($subFields as $sub) {
                $values[$sub['name']] = $this->value($sub, $row[$sub['name']] ?? null, "$path.$index.{$sub['name']}");
                $filled = $filled || ($sub['kind'] !== 'select' && $values[$sub['name']] !== '' && $values[$sub['name']] !== null);
            }
            if ($filled) {
                $result[] = $values;
            } else {
                foreach ($subFields as $sub) {
                    unset($this->errors["$path.$index.{$sub['name']}"]);
                }
            }
        }

        return $result;
    }

    /**
     * Rules over more fields of a block (a button with both text and address, a column with a title or text, ...).
     *
     * @param  array<string, mixed>  $data
     */
    private function checkRules(string $type, array $data, string $path): void
    {
        $pair = fn (string $what): string => "Vul zowel de tekst als het adres van de $what in, of geen van beide.";
        $mismatch = fn (mixed $text, mixed $link): bool => ($text !== '') !== ($link !== '');
        if (($type === 'banner' && $mismatch($data['knoptekst'], $data['link'])) || ($type === 'home-over' && $mismatch($data['linktekst'], $data['link']))) {
            $field = $type === 'banner' ? 'knoptekst' : 'linktekst';
            $this->errors["$path.".($data[$field] !== '' ? 'link' : $field)] ??= $pair($type === 'banner' ? 'knop' : 'link');
        }
        foreach ($type === 'kolommen' ? self::rowsOf($data, 'kolommen') : [] as $index => $row) {
            if ($row['titel'] === '' && $row['tekst'] === '') {
                $this->errors["$path.kolommen.$index.titel"] ??= 'Geef de kolom een titel of tekst.';
            }
            if ($row['linktekst'] !== '' && $row['link'] === '') {
                $this->errors["$path.kolommen.$index.link"] ??= 'Vul het adres van de link in.';
            }
        }
        foreach ($type === 'knoppen' ? self::rowsOf($data, 'knoppen') : [] as $index => $row) {
            if ($row['tekst'] === '') {
                $this->errors["$path.knoppen.$index.tekst"] ??= 'Vul de tekst van de knop in.';
            }
            if ($row['link'] === '') {
                $this->errors["$path.knoppen.$index.link"] ??= 'Vul het adres van de knop in.';
            }
        }
        foreach (self::rowsOf($data, 'dias') as $index => $row) {
            if ($row['titel'] === '') {
                $this->errors["$path.dias.$index.titel"] ??= 'Geef de dia een titel.';
            }
            if ($type === 'home-slider' && $mismatch($row['knoptekst'], $row['link'])) {
                $this->errors["$path.dias.$index.".($row['knoptekst'] !== '' ? 'link' : 'knoptekst')] ??= $pair('knop');
            }
        }
    }

    /**
     * The rows of a repeat field in normalised data.
     *
     * @param  array<string, mixed>  $data
     * @return list<array<mixed>>
     */
    private static function rowsOf(array $data, string $name): array
    {
        $rows = $data[$name] ?? [];

        return is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];
    }

    /**
     * The style of a block: unknown or missing choices become the default of the type.
     *
     * @return array<string, string>
     */
    private static function style(string $type, mixed $style): array
    {
        $result = BlockCatalog::defaultStyle($type);
        foreach (BlockCatalog::STYLES as $name => $option) {
            $choice = is_array($style) ? ($style[$name] ?? null) : null;
            if (is_string($choice) && array_key_exists($choice, $option['choices'])) {
                $result[$name] = $choice;
            }
        }

        return $result;
    }
}
