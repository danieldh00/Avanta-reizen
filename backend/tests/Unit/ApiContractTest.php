<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Support\ApiContract;

class ApiContractTest extends TestCase
{
    public function test_the_same_shape_matches_whatever_the_values(): void
    {
        $this->assertSame([], ApiContract::differences(
            ['id' => 'a', 'count' => 1, 'tags' => ['x'], 'note' => null, 'items' => [['ok' => true]]],
            ['id' => 'b', 'count' => 7.5, 'tags' => [], 'note' => 'tekst', 'items' => [['ok' => false], ['ok' => true]]],
            '$',
        ));
    }

    public function test_missing_extra_and_retyped_keys_are_named(): void
    {
        $this->assertSame([
            '$.name: missing in the answer',
            '$.secret: not in the contract',
            '$.count: expected number, got string',
            '$.items[0].ok: expected boolean, got number',
            '$.meta: expected object, got list',
        ], ApiContract::differences(
            ['name' => 'a', 'count' => 1, 'items' => [['ok' => true]], 'meta' => ['page' => 1]],
            ['count' => '1', 'items' => [['ok' => 1]], 'meta' => [1], 'secret' => 'x'],
            '$',
        ));
    }
}
