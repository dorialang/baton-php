<?php

declare(strict_types=1);

namespace Doria\Baton\Native;

use Doria\Baton\Manifest\LinkMode;

/** The link facts of one native library on the system Baton builds for. */
final readonly class ResolvedNativeLibrary
{
    /**
     * @param list<LinkInput> $inputs       In link order.
     * @param list<string>    $runtimeFiles Package-relative files the compiler places beside the program.
     */
    public function __construct(
        public string $name,
        public LinkMode $link,
        public array $inputs,
        public array $runtimeFiles = [],
        public ?PkgConfigResult $pkgConfig = null,
    ) {
    }

    /**
     * The same library for a package whose compiler root is a parent directory
     * of the package, `$prefix` levels up.
     */
    public function under(string $prefix): self
    {
        return new self(
            $this->name,
            $this->link,
            array_map(
                static fn (LinkInput $input): LinkInput => $input->kind->field() === 'path'
                    && !SystemPath::isAbsolute($input->value)
                        ? new LinkInput($input->kind, $prefix . $input->value)
                        : $input,
                $this->inputs,
            ),
            array_map(static fn (string $file): string => $prefix . $file, $this->runtimeFiles),
            $this->pkgConfig,
        );
    }

    /** @return array{name: string, link: string, inputs: list<array<string, string>>, runtimeFiles: list<string>} */
    public function document(): array
    {
        return [
            'name' => $this->name,
            'link' => $this->link->value,
            'inputs' => array_map(static fn (LinkInput $input): array => $input->document(), $this->inputs),
            'runtimeFiles' => $this->runtimeFiles,
        ];
    }
}
