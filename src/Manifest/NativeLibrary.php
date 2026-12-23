<?php

declare(strict_types=1);

namespace Doria\Baton\Manifest;

use Doria\Baton\Toolchain\OperatingSystem;

/** One `[native-libraries.<name>]` table: the library that `#[Library("name")]` refers to. */
final readonly class NativeLibrary
{
    /** @param array<string, NativeLibrarySource> $sources Keyed by {@see OperatingSystem} value. */
    public function __construct(
        public string $name,
        public LinkMode $link,
        public array $sources,
    ) {
    }

    /** A system without an entry has no such library. */
    public function sourceFor(OperatingSystem $system): ?NativeLibrarySource
    {
        return $this->sources[$system->value] ?? null;
    }
}
