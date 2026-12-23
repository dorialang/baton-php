<?php

declare(strict_types=1);

namespace Doria\Baton\Manifest;

/** The kind of program Windows starts for a binary target. Other systems ignore it. */
enum WindowsSubsystem: string
{
    case Console = 'console';
    case Gui = 'gui';
}
