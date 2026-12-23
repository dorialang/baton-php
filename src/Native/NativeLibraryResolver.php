<?php

declare(strict_types=1);

namespace Doria\Baton\Native;

use Doria\Baton\Build\ActivePackageResolver;
use Doria\Baton\Dependency\ResolvedDependencyGraph;
use Doria\Baton\Dependency\ResolvedWorkspaceGraph;
use Doria\Baton\Manifest\LinkMode;
use Doria\Baton\Manifest\NativeLibraryForm;
use Doria\Baton\Manifest\NativeLibrarySource;
use Doria\Baton\Manifest\Schema2Manifest;
use Doria\Baton\Project\ProjectPathPurpose;
use Doria\Baton\Project\ProjectPathResolver;
use Doria\Baton\Toolchain\OperatingSystem;
use Doria\Baton\Toolchain\Platform;

/** Resolves `[native-libraries]` declarations to link facts for one system. */
final readonly class NativeLibraryResolver
{
    private OperatingSystem $system;

    private PkgConfig $pkgConfig;

    public function __construct(?OperatingSystem $system = null, ?PkgConfig $pkgConfig = null)
    {
        $this->system = $system ?? Platform::host()->system;
        $this->pkgConfig = $pkgConfig ?? new PkgConfig();
    }

    /**
     * The libraries of a package and of everything it is built with. Each
     * library stays with the package that declares it.
     *
     * @return array<string, non-empty-list<ResolvedNativeLibrary>> Keyed by compiler package identity.
     */
    public function resolveGraph(
        string $packageRoot,
        Schema2Manifest $manifest,
        ResolvedDependencyGraph|ResolvedWorkspaceGraph $graph,
        bool $development = false,
    ): array {
        $packages = [$manifest->package->compilerIdentity => [$packageRoot, $manifest]];
        foreach ((new ActivePackageResolver())->resolve($manifest, $graph, $development) as $package) {
            $packages[$package->manifest->package->compilerIdentity] ??= [
                $package->source->root,
                $package->manifest,
            ];
        }
        $resolved = [];
        foreach ($packages as $identity => [$root, $packageManifest]) {
            $libraries = $this->resolve($root, $packageManifest);
            if ($libraries !== []) {
                $resolved[$identity] = $libraries;
            }
        }
        ksort($resolved, SORT_STRING);

        return $resolved;
    }

    /** @return list<ResolvedNativeLibrary> In name order. */
    public function resolve(string $packageRoot, Schema2Manifest $manifest): array
    {
        $libraries = [];
        foreach ($manifest->nativeLibraries as $library) {
            $source = $library->sourceFor($this->system);
            if ($source === null) {
                continue;
            }
            $libraries[] = match ($source->form) {
                NativeLibraryForm::System => new ResolvedNativeLibrary(
                    $library->name,
                    $library->link,
                    [new LinkInput(LinkInputKind::Library, $source->name)],
                ),
                NativeLibraryForm::Framework => new ResolvedNativeLibrary(
                    $library->name,
                    $library->link,
                    [new LinkInput(LinkInputKind::Framework, $source->name)],
                ),
                NativeLibraryForm::Library => new ResolvedNativeLibrary(
                    $library->name,
                    $library->link,
                    [
                        ...array_map(
                            static fn (string $path): LinkInput => new LinkInput(LinkInputKind::SearchPath, $path),
                            $this->paths($packageRoot, $source->searchPaths, ProjectPathPurpose::NativeSearchPath),
                        ),
                        new LinkInput(LinkInputKind::Library, $source->name),
                    ],
                    $this->paths($packageRoot, $source->runtimeFiles, ProjectPathPurpose::NativeRuntimeFile),
                ),
                NativeLibraryForm::PkgConfig => $this->fromPkgConfig($packageRoot, $library->name, $library->link, $source),
            };
        }

        return $libraries;
    }

    private function fromPkgConfig(
        string $packageRoot,
        string $name,
        LinkMode $link,
        NativeLibrarySource $source,
    ): ResolvedNativeLibrary {
        $result = $this->pkgConfig->query($source->name, $name, $packageRoot, $this->system);

        return new ResolvedNativeLibrary(
            $name,
            $link,
            (new PkgConfigOutput($name, $this->system))->inputs($result),
            [],
            $result,
        );
    }

    /**
     * @param list<string> $paths
     * @return list<string>
     */
    private function paths(string $packageRoot, array $paths, ProjectPathPurpose $purpose): array
    {
        $resolver = new ProjectPathResolver($packageRoot);

        return array_map(
            static fn (string $path): string => $resolver->resolve($path, $purpose)->relativePath,
            $paths,
        );
    }
}
