<?php

declare(strict_types=1);

namespace Doria\Baton\Manifest;

/** Whether a native library is loaded when the program runs or built into it. */
enum LinkMode: string
{
    case Dynamic = 'dynamic';
    case Static = 'static';
}
