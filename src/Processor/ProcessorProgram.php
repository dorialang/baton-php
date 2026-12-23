<?php

declare(strict_types=1);

namespace Doria\Baton\Processor;

use Doria\Baton\Build\BuildPlan;
use Doria\Baton\Build\BuildPlanBuilder;
use Doria\Baton\Dependency\ResolvedDependencyGraph;
use Doria\Baton\Dependency\ResolvedPackage;
use Doria\Baton\Dependency\ResolvedWorkspaceGraph;
use Doria\Baton\Diagnostics\BatonError;
use Doria\Baton\Manifest\Schema2Manifest;
use Doria\Baton\Manifest\SelectedPackageTarget;
use Doria\Baton\Native\NativeLibraryResolver;

/** The program of a processor package: its selected binary with its own dependencies. */
final readonly class ProcessorProgram
{
    private SelectedPackageTarget $selected;

    private ResolvedDependencyGraph $graph;

    public function __construct(
        private ResolvedPackage $processor,
        string $binary,
        ResolvedDependencyGraph|ResolvedWorkspaceGraph $graph,
    ) {
        $target = $processor->manifest->targets->binary($binary);
        if ($target === null) {
            throw new BatonError('B0408', 'Processor Binary Target Is Missing', $binary);
        }
        $this->selected = new SelectedPackageTarget($target);
        $this->graph = new ResolvedDependencyGraph(
            $processor->source->root,
            $processor->manifest,
            $processor->manifestFingerprint,
            $this->closure($graph),
        );
    }

    /** @param bool $links Whether the plan produces a program, which needs the native libraries. */
    public function buildPlan(bool $links = true): BuildPlan
    {
        return (new BuildPlanBuilder())->build(
            $this->processor->source->root,
            $this->processor->manifest,
            $this->selected,
            $this->processor->inventoryFor($this->selected),
            'fast',
            $this->graph,
            false,
            nativeLibraries: $links
                ? (new NativeLibraryResolver())->resolveGraph(
                    $this->processor->source->root,
                    $this->processor->manifest,
                    $this->graph,
                )
                : [],
        );
    }

    /** @return array<string, ResolvedPackage> */
    private function closure(ResolvedDependencyGraph|ResolvedWorkspaceGraph $graph): array
    {
        $result = [];
        $visit = function (Schema2Manifest $manifest) use (&$visit, &$result, $graph): void {
            foreach ($manifest->dependencies as $dependency) {
                $resolved = $graph->packages[$dependency->package] ?? null;
                if ($resolved === null || isset($result[$dependency->package])) {
                    continue;
                }
                $result[$dependency->package] = $resolved;
                $visit($resolved->manifest);
            }
        };
        $visit($this->processor->manifest);
        ksort($result, SORT_STRING);

        return $result;
    }
}
