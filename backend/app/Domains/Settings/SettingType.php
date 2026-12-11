<?php

namespace App\Domains\Settings;

/**
 * The kinds of setting, the same as in the current app (app/src/beheer/settings.js). The type decides the input on
 * the screen, the validation and how the value is stored.
 */
enum SettingType: string
{
    case Text = 'text';
    case Email = 'email';
    case Url = 'url';
    case Textarea = 'textarea';
    case Boolean = 'bool';
    case Integer = 'int';
    case Choice = 'enum';
    case Secret = 'secret';

    /** Whether the value is a string (the types that trim, have a maximum length and may be required). */
    public function isText(): bool
    {
        return match ($this) {
            self::Boolean, self::Integer, self::Choice => false,
            default => true,
        };
    }
}
