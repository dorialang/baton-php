<?php

declare(strict_types=1);

namespace Doria\Baton\Native;

/** What pkg-config said about one library, kept as evidence for the build receipt. */
final readonly class PkgConfigResult
{
    public function __construct(
        public string $module,
        public string $version,
        public string $output,
    ) {
    }
}
