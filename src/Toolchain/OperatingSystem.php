<?php

declare(strict_types=1);

namespace Doria\Baton\Toolchain;

/** The systems Doria builds for, spelled as target triples and `Baton.toml` spell them. */
enum OperatingSystem: string
{
    case Linux = 'linux';
    case MacOs = 'macos';
    case Windows = 'windows';
}
