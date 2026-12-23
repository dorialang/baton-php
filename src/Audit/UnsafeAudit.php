<?php

declare(strict_types=1);

namespace Doria\Baton\Audit;

use Doria\Baton\Build\ActivePackageResolver;
use Doria\Baton\Build\BuildPlanWriter;
use Doria\Baton\Build\PlannedSource;
use Doria\Baton\Build\Schema2ProjectContext;
use Doria\Baton\Build\Schema2ProjectContextFactory;
use Doria\Baton\Build\WrittenBuildPlan;
use Doria\Baton\Compiler\CompilerAdapter;
use Doria\Baton\Dependency\NetworkPolicy;
use Doria\Baton\Manifest\Manifest;
use Doria\Baton\Manifest\Schema2Manifest;
use Doria\Baton\Manifest\SelectedPackageTarget;
use Doria\Baton\Processor\ProcessorProgram;
use Doria\Baton\Source\SourceDiscovery;
use Doria\Baton\Toolchain\ToolchainSelection;
use Doria\Baton\Workspace\WorkspaceContext;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Collects the unsafe code of the programs a project compiles: each audited
 * target with its development sources, generated sources and dependencies, and
 * the processors that generate those sources.
 *
 * A program holds one entry, so each target is its own compilation. A source
 * that several programs share is listed once.
 */
final class UnsafeAudit
{
    /** The package the compiler gives to a source without a build plan. */
    private const STANDALONE_PACKAGE = 'standalone';

    private readonly UnsafeCodeReader $reader;

    /** @var array<string, UnsafeFinding> */
    private array $findings = [];

    /** @var array<string, PlannedSource> Keyed by source identity. */
    private array $sources = [];

    /** @var array<string, array{root: string, manifest: Schema2Manifest}> Keyed by compiler package identity. */
    private array $packages = [];

    /** @var array<string, true> */
    private array $processors = [];

    public function __construct(
        private readonly ToolchainSelection $toolchain,
        private readonly NetworkPolicy $network,
        private readonly OutputInterface $output,
    ) {
        $this->reader = new UnsafeCodeReader(new CompilerAdapter($toolchain->compilerPath), $output);
    }

    /** Reads a schema-1 project, which is one source file. */
    public function addSingleSource(string $root, Manifest $manifest): void
    {
        $entry = str_replace('\\', '/', $manifest->entry);
        $this->add(
            [$entry],
            $root,
            [$entry => new PlannedSource(
                self::STANDALONE_PACKAGE,
                $entry,
                $root . DIRECTORY_SEPARATOR . $manifest->entry,
            )],
            [self::STANDALONE_PACKAGE => $manifest->name],
        );
    }

    public function addTarget(
        string $root,
        Schema2Manifest $manifest,
        SelectedPackageTarget $target,
        ?WorkspaceContext $workspace,
    ): void {
        $context = (new Schema2ProjectContextFactory())->create(
            $root,
            $manifest,
            $target,
            $this->toolchain,
            'development',
            network: $this->network,
            workspace: $workspace,
            development: true,
            output: $this->output,
            links: false,
        );
        foreach ($context->graph->packages as $package) {
            $this->packages[$package->manifest->package->compilerIdentity] = [
                'root' => $package->source->root,
                'manifest' => $package->manifest,
            ];
        }
        $this->packages[$manifest->package->compilerIdentity] = [
            'root' => $context->projectRoot,
            'manifest' => $manifest,
        ];
        $this->addPlan($context->buildPlan, $context->projectRoot);
        $this->addProcessors($manifest, $context);
        foreach ((new ActivePackageResolver())->resolve($manifest, $context->graph, true) as $package) {
            $this->addProcessors($package->manifest, $context);
        }
    }

    public function report(): UnsafeReport
    {
        $findings = array_values($this->findings);
        usort($findings, static fn (UnsafeFinding $left, UnsafeFinding $right): int => $left->compare($right));

        return new UnsafeReport(
            $findings,
            count($this->sources),
            count(array_unique(array_map(
                static fn (PlannedSource $source): string => $source->package,
                $this->sources,
            ))),
            $this->uncompiled(),
        );
    }

    /** A processor runs on this computer during a build, so its program is part of the audit. */
    private function addProcessors(Schema2Manifest $owner, Schema2ProjectContext $context): void
    {
        foreach ($owner->processors as $declaration) {
            // Baton resolves only the processors that this project can run.
            $processor = $context->graph->packages[$declaration->package()] ?? null;
            $key = $declaration->package() . "\0" . $declaration->binary;
            if ($processor === null || isset($this->processors[$key])) {
                continue;
            }
            $this->processors[$key] = true;
            $plan = (new BuildPlanWriter())->write(
                (new ProcessorProgram($processor, $declaration->binary, $context->graph))->buildPlan(links: false),
                $context->layout->directory . DIRECTORY_SEPARATOR
                    . 'audit-processor-' . substr(hash('sha256', $key), 0, 16) . '.json',
            );
            $this->addPlan($plan, $processor->source->root);
        }
    }

    private function addPlan(WrittenBuildPlan $plan, string $workingDirectory): void
    {
        $this->add(
            ['--build-plan', $plan->path],
            $workingDirectory,
            $plan->sources(),
            array_map(
                static fn (array $package): string => $package['manifest']->package->name,
                $this->packages,
            ),
        );
    }

    /**
     * @param list<string> $program
     * @param array<string, PlannedSource> $sources
     * @param array<string, string> $packageNames
     */
    private function add(array $program, string $workingDirectory, array $sources, array $packageNames): void
    {
        $this->findings += $this->reader->read($program, $workingDirectory, $sources, $packageNames);
        $this->sources += $sources;
    }

    /** @return list<UncompiledSources> */
    private function uncompiled(): array
    {
        $audited = [];
        foreach ($this->sources as $source) {
            $audited[$source->package] = true;
        }
        $uncompiled = [];
        foreach (array_intersect_key($this->packages, $audited) as $identity => $package) {
            $entries = 0;
            $development = 0;
            $inventory = (new SourceDiscovery($package['root']))->discoverForTooling($package['manifest']);
            foreach ($inventory->sources as $source) {
                if (isset($this->sources[$identity . ':' . $source->relativePath])) {
                    continue;
                }
                $source->origin === 'entry' ? ++$entries : ++$development;
            }
            if ($entries + $development > 0) {
                $uncompiled[] = new UncompiledSources($package['manifest']->package->name, $entries, $development);
            }
        }
        usort($uncompiled, static fn (UncompiledSources $left, UncompiledSources $right): int => strcmp(
            $left->package,
            $right->package,
        ));

        return $uncompiled;
    }
}
