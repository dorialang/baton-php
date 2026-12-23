<?php

declare(strict_types=1);

namespace Doria\Baton\Compiler;

/** Schema 4: the facts of schema 3 and the unsafe code of every source. */
final readonly class MetadataDocumentV4
{
    /** @param list<MetadataUnsafeForm> $unsafeForms */
    public function __construct(
        public MetadataDocumentV3 $schema3,
        public array $unsafeForms,
    ) {
    }

    /** The number of bytes the compiler read from a source, or null for a source it does not know. */
    public function sourceLength(string $identity): ?int
    {
        foreach ($this->schema3->sources as $source) {
            if ($source['identity'] === $identity && is_int($source['byteLength'])) {
                return $source['byteLength'];
            }
        }

        return null;
    }
}
