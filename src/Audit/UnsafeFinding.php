<?php

declare(strict_types=1);

namespace Doria\Baton\Audit;

use Doria\Baton\Compiler\UnsafeFormKind;

/** One piece of unsafe code, where a reader finds it. */
final readonly class UnsafeFinding
{
    public function __construct(
        public string $package,
        public string $path,
        public int $line,
        public int $byteStart,
        public UnsafeFormKind $kind,
        public ?string $name,
    ) {
    }

    /** Orders by package, file and position. */
    public function compare(self $other): int
    {
        return [$this->package, $this->path, $this->byteStart, $this->kind->value]
            <=> [$other->package, $other->path, $other->byteStart, $other->kind->value];
    }
}
