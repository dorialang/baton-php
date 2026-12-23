<?php

declare(strict_types=1);

/**
 * Makes the Windows runtime use UTF-8 for every path.
 *
 * PHP asks Windows for its own location through the process code page. In a
 * folder whose name that code page cannot spell, PHP_BINARY then names a file
 * that does not exist. The application manifest selects UTF-8 on Windows 10
 * version 1903 and later.
 *
 * static-php-cli runs this script at each of its patch points.
 */

if (patch_point() !== 'after-php-extract') {
    return;
}

(static function (): void {
    $path = SOURCE_PATH . '/php-src/win32/build/default.manifest';
    $manifest = file_get_contents($path);
    if ($manifest === false) {
        throw new RuntimeException("Could not read {$path}");
    }
    if (str_contains($manifest, '<activeCodePage ')) {
        return;
    }
    $setting = '<activeCodePage xmlns="http://schemas.microsoft.com/SMI/2019/WindowsSettings">UTF-8</activeCodePage>';
    $patched = str_replace('</windowsSettings>', "{$setting}</windowsSettings>", $manifest, $count);
    if ($count !== 1) {
        throw new RuntimeException("Expected one windowsSettings element in {$path}, found {$count}");
    }
    if (file_put_contents($path, $patched) === false) {
        throw new RuntimeException("Could not write {$path}");
    }
})();
