<?php

declare(strict_types=1);

namespace Doria\Baton\Manifest;

/** How one system finds a native library. Each value is the manifest key that names the form. */
enum NativeLibraryForm: string
{
    case PkgConfig = 'pkg-config';
    case System = 'system';
    case Library = 'library';
    case Framework = 'framework';
}
