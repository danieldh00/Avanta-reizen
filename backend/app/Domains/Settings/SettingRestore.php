<?php

namespace App\Domains\Settings;

/**
 * What SettingsService::restore did (or, in a dry run, would do) with one setting taken over from elsewhere.
 */
enum SettingRestore: string
{
    /** The value differs from what is stored here and was (or would be) saved. */
    case Saved = 'saved';

    /** The value is already what this installation has. */
    case Unchanged = 'unchanged';

    /** No such setting here, or an internal one that only its own domain may change. */
    case Unknown = 'unknown';

    /** The value does not pass the rules of the setting (type, choices, limits), or a secret is empty. */
    case Invalid = 'invalid';
}
