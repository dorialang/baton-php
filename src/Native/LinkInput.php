<?php

declare(strict_types=1);

namespace Doria\Baton\Native;

/** One resolved link input: a library or framework name, or a path. */
final readonly class LinkInput
{
    public function __construct(
        public LinkInputKind $kind,
        public string $value,
    ) {
    }

    /** @return array<string, string> */
    public function document(): array
    {
        return ['kind' => $this->kind->value, $this->kind->field() => $this->value];
    }
}
