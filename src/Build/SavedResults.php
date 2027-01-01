<?php

declare(strict_types=1);

namespace Doria\Baton\Build;

use Doria\Baton\Dependency\CacheRootLocator;
use Doria\Baton\Dependency\ResolvedDependencyGraph;
use Doria\Baton\Dependency\ResolvedPackage;
use Doria\Baton\Dependency\ResolvedWorkspaceGraph;

/**
 * Where the compiler keeps the machine code that later builds use again: that
 * of the project beside its build, and that of downloaded packages in the
 * dependency cache, where every project of the user finds it.
 */
final readonly class SavedResults
{
    public function __construct(
        private CacheRootLocator $cache = new CacheRootLocator(),
    ) {
    }

    /** @return list<string> The options of `doriac compile`. */
    public function options(
        string $projectDirectory,
        ResolvedDependencyGraph|ResolvedWorkspaceGraph $graph,
    ): array {
        $options = ['--saved-results', $projectDirectory];
        // A package at a path changes as the project does. An exact commit
        // stays what it is.
        $downloaded = array_filter(
            $graph->sortedPackages(),
            static fn (ResolvedPackage $package): bool => $package->source->kind === 'git',
        );
        if ($downloaded === []) {
            return $options;
        }
        array_push(
            $options,
            '--saved-package-results',
            $this->cache->locate() . DIRECTORY_SEPARATOR . 'compiled',
        );
        foreach ($downloaded as $package) {
            array_push($options, '--downloaded-package', $package->manifest->package->compilerIdentity);
        }

        return $options;
    }
}
