<?php

declare(strict_types=1);

namespace Doria\Baton\Build;

/** One source file of a build plan. */
final readonly class PlannedSource
{
    public function __construct(
        public string $package,
        public string $path,
        public string $file,
    ) {
    }
}
