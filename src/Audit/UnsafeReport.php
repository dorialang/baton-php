<?php

declare(strict_types=1);

namespace Doria\Baton\Audit;

final readonly class UnsafeReport
{
    /**
     * @param list<UnsafeFinding> $findings Ordered by package, file and position.
     * @param int $sources The number of sources the compiler reported on.
     * @param int $packages The number of packages those sources belong to.
     * @param list<UncompiledSources> $uncompiled Ordered by package.
     */
    public function __construct(
        public array $findings,
        public int $sources,
        public int $packages,
        public array $uncompiled,
    ) {
    }
}
