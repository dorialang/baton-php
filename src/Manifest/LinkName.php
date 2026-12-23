<?php

declare(strict_types=1);

namespace Doria\Baton\Manifest;

/**
 * The spelling of a library, framework, or pkg-config module name. It never
 * starts with `-`, so no name can be read as an option by a linker or by
 * pkg-config.
 */
final class LinkName
{
    public const DESCRIPTION = 'letters, digits, `_`, `-`, `+` and `.`, starting with a letter, digit or `_`';

    public static function isValid(string $name): bool
    {
        return preg_match('/^[A-Za-z0-9_][A-Za-z0-9_+.-]*$/D', $name) === 1;
    }
}
