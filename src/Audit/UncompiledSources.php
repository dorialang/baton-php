<?php

declare(strict_types=1);

namespace Doria\Baton\Audit;

/** The sources of one package that no audited program compiles. */
final readonly class UncompiledSources
{
    public function __construct(
        public string $package,
        public int $programEntries,
        public int $developmentSources,
    ) {
    }
}
