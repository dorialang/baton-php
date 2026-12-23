<?php

declare(strict_types=1);

namespace Doria\Baton\Project;

use Doria\Baton\Diagnostics\BatonError;

/** Canonical containment and exact-case checks for every path a manifest declares. */
final readonly class ProjectPathResolver
{
    public string $projectRoot;

    public function __construct(string $projectRoot)
    {
        $canonical = realpath($projectRoot);
        if ($canonical === false || !is_dir($canonical)) {
            throw $this->error('Autoload Path Escapes Project', '.', 'Project root is unavailable.');
        }
        $this->projectRoot = $canonical;
    }

    public function directory(string $relativePath): ResolvedProjectPath
    {
        return $this->resolve($relativePath, ProjectPathPurpose::AutoloadDirectory);
    }

    public function file(string $relativePath): ResolvedProjectPath
    {
        return $this->resolve($relativePath, ProjectPathPurpose::EntrySource);
    }

    public function containsCanonical(string $canonicalPath): bool
    {
        $root = $this->comparisonPath($this->projectRoot);
        $path = $this->comparisonPath($canonicalPath);

        return $path === $root || str_starts_with($path, $root . DIRECTORY_SEPARATOR);
    }

    public function projectRelative(string $canonicalPath): string
    {
        if (!$this->containsCanonical($canonicalPath)) {
            throw $this->error(
                'Source Path Escapes Project',
                $canonicalPath,
                'The canonical source path is outside the package root.',
            );
        }
        if ($this->comparisonPath($canonicalPath) === $this->comparisonPath($this->projectRoot)) {
            return '.';
        }

        return str_replace(
            DIRECTORY_SEPARATOR,
            '/',
            substr($canonicalPath, strlen($this->projectRoot) + 1),
        );
    }

    public function resolve(string $relativePath, ProjectPathPurpose $purpose): ResolvedProjectPath
    {
        $normalized = $this->normalize($relativePath, $purpose);
        $this->assertExactCase($normalized, $purpose);
        $local = $normalized === '.'
            ? $this->projectRoot
            : $this->projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $normalized);
        $canonical = realpath($local);
        if ($canonical === false) {
            if ($this->containsSymlink($normalized)) {
                throw $this->error(
                    $purpose->symlinkCycle(),
                    $normalized,
                    'The path could not be canonicalized through its symlink chain.',
                );
            }

            throw $this->error(
                $purpose->missing(),
                $normalized,
                'The configured path does not exist.',
            );
        }
        if (!$this->containsCanonical($canonical)) {
            throw $this->error(
                $purpose->symlinkEscapes(),
                $normalized,
                'The canonical target is outside the package root.',
            );
        }
        if (!($purpose->isDirectory() ? is_dir($canonical) : is_file($canonical))) {
            throw $this->error($purpose->missing(), $normalized, $purpose->wrongKind());
        }
        if (!is_readable($canonical)) {
            throw $this->error(
                $purpose->unreadable(),
                $normalized,
                'The configured path is not readable.',
            );
        }

        return new ResolvedProjectPath($normalized, $local, $canonical);
    }

    private function normalize(string $path, ProjectPathPurpose $purpose): string
    {
        $normalized = str_replace('\\', '/', $path);
        if ($normalized === ''
            || (!$purpose->isDirectory() && $normalized === '.')
            || str_contains($normalized, "\0")
            || str_starts_with($normalized, '/')
            || preg_match('/^[A-Za-z]:\//', $normalized) === 1
            || preg_match('#^[A-Za-z][A-Za-z0-9+.-]*://#', $normalized) === 1
            || in_array('..', explode('/', $normalized), true)
        ) {
            throw $this->error(
                $purpose->pathEscapes(),
                $path,
                'The path must be contained and project-relative.',
            );
        }
        $normalized = trim($normalized, '/');

        return $normalized === '' ? '.' : $normalized;
    }

    private function assertExactCase(string $relativePath, ProjectPathPurpose $purpose): void
    {
        if ($relativePath === '.') {
            return;
        }
        $parent = $this->projectRoot;
        $walked = [];
        foreach (explode('/', $relativePath) as $segment) {
            $entries = @scandir($parent);
            if ($entries === false) {
                throw $this->error(
                    $purpose->unreadableParent(),
                    implode('/', $walked),
                    'A path segment could not be inspected.',
                );
            }
            if (!in_array($segment, $entries, true)) {
                foreach ($entries as $entry) {
                    if (strcasecmp($segment, $entry) === 0) {
                        $requested = implode('/', [...$walked, $segment]);
                        $actual = implode('/', [...$walked, $entry]);
                        throw $this->error(
                            $purpose->wrongCase(),
                            $requested,
                            "Filesystem spelling is `{$actual}`.",
                        );
                    }
                }

                return;
            }
            $walked[] = $segment;
            $parent .= DIRECTORY_SEPARATOR . $segment;
        }
    }

    private function containsSymlink(string $relativePath): bool
    {
        if ($relativePath === '.') {
            return false;
        }
        $path = $this->projectRoot;
        foreach (explode('/', $relativePath) as $segment) {
            $path .= DIRECTORY_SEPARATOR . $segment;
            if (is_link($path)) {
                return true;
            }
        }

        return false;
    }

    private function comparisonPath(string $path): string
    {
        return PHP_OS_FAMILY === 'Windows' ? strtolower($path) : $path;
    }

    private function error(string $heading, string $path, string $detail): BatonError
    {
        return new BatonError(
            'B0313',
            $heading,
            "Project path: {$path}\n{$detail}",
            ['Correct the project-relative path or symlink, then run the command again.'],
        );
    }
}
