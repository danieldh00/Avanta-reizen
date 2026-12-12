<?php

namespace App\Domains\NodeTransfer;

use App\Domains\Identity\SecuritySettings;
use Illuminate\Support\Str;

/**
 * Which setting of this installation a setting key of the previous CRM belongs to. The previous CRM names keys in
 * camelCase (`seoIndexing`), this one in snake_case (`seo_indexing`); only the keys below changed name besides that.
 * A key without a counterpart here is reported by the move, never guessed.
 */
final class NodeSettingKeys
{
    /** Previous key => key here, where more than the case style differs. */
    private const RENAMED = [
        'mfaRequiredFor' => SecuritySettings::TWO_FACTOR_REQUIRED_FOR,
    ];

    /**
     * Previous keys that are never taken over: the state of the previous server (which server tasks were done) says
     * nothing about this one.
     */
    private const NOT_TRANSFERRED = ['hostTasksDone'];

    public static function isTransferred(string $nodeKey): bool
    {
        return ! in_array($nodeKey, self::NOT_TRANSFERRED, true);
    }

    public static function localKey(string $nodeKey): string
    {
        return self::RENAMED[$nodeKey] ?? Str::snake($nodeKey);
    }
}
