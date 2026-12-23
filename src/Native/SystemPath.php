<?php

declare(strict_types=1);

namespace Doria\Baton\Native;

use Doria\Baton\Toolchain\OperatingSystem;

/** Absolute paths, as the system Baton builds for spells them. */
final class SystemPath
{
    public static function isAbsolute(string $path, ?OperatingSystem $system = null): bool
    {
        $posix = str_starts_with($path, '/');
        $windows = preg_match('#^(?:[A-Za-z]:[\\\\/]|\\\\\\\\)#', $path) === 1;

        return match ($system) {
            null => $posix || $windows,
            // `//server/share` is absolute on Windows; `/directory` depends on the current drive.
            OperatingSystem::Windows => $windows || str_starts_with($path, '//'),
            OperatingSystem::Linux, OperatingSystem::MacOs => $posix,
        };
    }
}
