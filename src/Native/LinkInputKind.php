<?php

declare(strict_types=1);

namespace Doria\Baton\Native;

/** The kinds of link input a compiler build plan carries. */
enum LinkInputKind: string
{
    case Library = 'library';
    case SearchPath = 'searchPath';
    case Framework = 'framework';
    case File = 'file';

    /** The build-plan field that holds the input's value. */
    public function field(): string
    {
        return match ($this) {
            self::Library, self::Framework => 'name',
            self::SearchPath, self::File => 'path',
        };
    }

    /** A search path on its own links nothing. */
    public function linksCode(): bool
    {
        return $this !== self::SearchPath;
    }
}
