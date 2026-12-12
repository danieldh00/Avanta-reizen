<?php

namespace Tests\Support;

use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Assert;
use Symfony\Component\HttpFoundation\Response;

/**
 * One description of an API answer for both stacks (structuurcheck M0-05): `contracts/<name>.json` in the root of the
 * repository is an example answer with made-up values. The backend test checks that the real answer has the same
 * shape (the same keys at every level and the same JSON types; null fits every type, a list is compared by its first
 * item), and the frontend test `src/api/__tests__/contracts.test.ts` parses the same file with the Zod schema of the
 * SPA. A change of shape therefore fails one of the two until the example, the controller and the schema agree.
 */
final class ApiContract
{
    /**
     * @param  TestResponse<Response>  $response
     */
    public static function assertMatches(TestResponse $response, string $name): void
    {
        $path = dirname(__DIR__, 3).'/contracts/'.$name.'.json';
        Assert::assertFileExists($path, "contracts/$name.json is missing");
        $expected = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $actual = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        $differences = self::differences($expected, $actual, '$');
        Assert::assertSame([], $differences, "The answer does not match contracts/$name.json");
    }

    /**
     * Where the shape of two decoded JSON values differs, as `path: expected X, got Y`.
     *
     * @return list<string>
     */
    public static function differences(mixed $expected, mixed $actual, string $path): array
    {
        if ($expected === null || $actual === null) {
            return [];
        }
        $expectedType = self::type($expected);
        $actualType = self::type($actual);
        if ($expectedType !== $actualType) {
            return ["$path: expected $expectedType, got $actualType"];
        }
        if ($expectedType === 'list') {
            /** @var list<mixed> $expected */
            /** @var list<mixed> $actual */
            return $expected === [] || $actual === [] ? [] : self::differences($expected[0], $actual[0], $path.'[0]');
        }
        if ($expectedType !== 'object') {
            return [];
        }

        /** @var array<string, mixed> $expected */
        /** @var array<string, mixed> $actual */
        $differences = [];
        foreach (array_diff(array_keys($expected), array_keys($actual)) as $missing) {
            $differences[] = "$path.$missing: missing in the answer";
        }
        foreach (array_diff(array_keys($actual), array_keys($expected)) as $extra) {
            $differences[] = "$path.$extra: not in the contract";
        }
        foreach (array_intersect(array_keys($expected), array_keys($actual)) as $key) {
            $differences = [...$differences, ...self::differences($expected[$key], $actual[$key], "$path.$key")];
        }

        return $differences;
    }

    /** The JSON type of a decoded value; an empty array counts as a list. */
    private static function type(mixed $value): string
    {
        return match (true) {
            is_array($value) => array_is_list($value) ? 'list' : 'object',
            is_int($value), is_float($value) => 'number',
            is_bool($value) => 'boolean',
            default => 'string',
        };
    }
}
