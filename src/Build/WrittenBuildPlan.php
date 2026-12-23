<?php

declare(strict_types=1);

namespace Doria\Baton\Build;

final readonly class WrittenBuildPlan
{
    public function __construct(
        public string $path,
        public string $sha256,
        public string $bytes,
    ) {
    }

    /** @return array<string, PlannedSource> Keyed by source identity. */
    public function sources(): array
    {
        $plan = json_decode($this->bytes, true, 128, JSON_THROW_ON_ERROR);
        $packages = is_array($plan) ? $plan['packages'] ?? null : null;
        $files = [];
        foreach (is_array($packages) ? $packages : [] as $package) {
            if (!is_array($package) || !is_string($package['identity'] ?? null)
                || !is_string($package['root'] ?? null) || !is_array($package['sources'] ?? null)
            ) {
                throw new \LogicException("Build plan `{$this->path}` has an invalid package.");
            }
            foreach ($package['sources'] as $source) {
                if (!is_array($source) || !is_string($source['identity'] ?? null)
                    || !is_string($source['path'] ?? null)
                ) {
                    throw new \LogicException("Build plan `{$this->path}` has an invalid source.");
                }
                $files[$source['identity']] = new PlannedSource(
                    $package['identity'],
                    $source['path'],
                    $package['root'] . DIRECTORY_SEPARATOR
                        . str_replace('/', DIRECTORY_SEPARATOR, $source['path']),
                );
            }
        }

        return $files;
    }
}
