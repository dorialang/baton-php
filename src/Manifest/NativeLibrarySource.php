<?php

declare(strict_types=1);

namespace Doria\Baton\Manifest;

/** Where one system finds a native library, as the manifest declares it. */
final readonly class NativeLibrarySource
{
    /**
     * @param string       $name         The pkg-config module, library, or framework.
     * @param list<string> $searchPaths  Package-relative directories; `library` form only.
     * @param list<string> $runtimeFiles Package-relative files the program loads; `library` form only.
     */
    public function __construct(
        public NativeLibraryForm $form,
        public string $name,
        public array $searchPaths = [],
        public array $runtimeFiles = [],
    ) {
    }
}
