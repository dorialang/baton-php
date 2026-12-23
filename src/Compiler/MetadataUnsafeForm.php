<?php

declare(strict_types=1);

namespace Doria\Baton\Compiler;

final readonly class MetadataUnsafeForm
{
    public function __construct(
        public UnsafeFormKind $kind,
        public ?string $name,
        public string $package,
        public string $source,
        public MetadataLocation $location,
    ) {
    }
}
