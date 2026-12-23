<?php

declare(strict_types=1);

namespace Doria\Baton\Dependency;

use Doria\Baton\Diagnostics\BatonError;
use Doria\Baton\Project\ProjectPathResolver;
use Doria\Baton\Source\SourceInventory;

/** The content a live package contributes: its manifest, sources, and shipped native files. */
final class PathContentFingerprint
{
    public function calculate(ResolvedPackage $package, SourceInventory $inventory): string
    {
        $context = hash_init('sha256');
        hash_update($context, "manifest\0{$package->manifestFingerprint}\0");
        foreach ($inventory->sources as $source) {
            if ($source->scope === 'development') {
                continue;
            }
            $bytes = @file_get_contents($source->canonicalPath);
            if ($bytes === false) {
                throw new BatonError(
                    'B0340',
                    'Path Dependency Could Not Be Read',
                    "Dependency source could not be read:\n    {$source->canonicalPath}",
                );
            }
            hash_update(
                $context,
                $source->relativePath . "\0" . $source->scope . "\0" . $source->origin . "\0",
            );
            hash_update($context, pack('N', strlen($bytes)) . $bytes);
        }

        foreach ($this->nativeFiles($package) as $relativePath => $canonicalPath) {
            $hash = @hash_file('sha256', $canonicalPath);
            if ($hash === false) {
                throw new BatonError(
                    'B0340',
                    'Path Dependency Could Not Be Read',
                    "Dependency native library file could not be read:\n    {$canonicalPath}",
                );
            }
            hash_update($context, "native\0{$relativePath}\0{$hash}\0");
        }

        return hash_final($context);
    }

    /**
     * The files the package ships for its native libraries on every system. A
     * declared file that is absent adds nothing here; the build reports it on
     * the system that needs it.
     *
     * @return array<string, string> Canonical path by package-relative path.
     */
    private function nativeFiles(ResolvedPackage $package): array
    {
        $candidates = [];
        foreach ($package->manifest->nativeLibraries as $library) {
            foreach ($library->sources as $source) {
                $candidates = [...$candidates, ...$source->runtimeFiles];
                foreach ($source->searchPaths as $path) {
                    $directory = rtrim(str_replace('\\', '/', $path), '/');
                    $entries = @scandir($package->source->root . DIRECTORY_SEPARATOR . $directory);
                    foreach ($entries === false ? [] : $entries as $entry) {
                        $candidates[] = "{$directory}/{$entry}";
                    }
                }
            }
        }
        if ($candidates === []) {
            return [];
        }
        $paths = new ProjectPathResolver($package->source->root);
        $files = [];
        foreach ($candidates as $candidate) {
            $canonical = realpath($paths->projectRoot . DIRECTORY_SEPARATOR . $candidate);
            if ($canonical !== false && is_file($canonical) && $paths->containsCanonical($canonical)) {
                $files[$candidate] = $canonical;
            }
        }
        ksort($files, SORT_STRING);

        return $files;
    }
}
