<?php

declare(strict_types=1);

namespace Doria\Baton\Manifest;

/** Whether a package's sources may contain unsafe code. `doriac` enforces it. */
enum UnsafePolicy: string
{
    case Allow = 'allow';
    case Deny = 'deny';
}
