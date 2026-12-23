<?php

declare(strict_types=1);

namespace Doria\Baton\Tests\Unit;

use Doria\Baton\Dependency\ManifestFingerprint;
use Doria\Baton\Dependency\PathContentFingerprint;
use Doria\Baton\Dependency\ResolvedPackage;
use Doria\Baton\Dependency\ResolvedPackageSource;
use Doria\Baton\Diagnostics\BatonError;
use Doria\Baton\Manifest\ManifestLoader;
use Doria\Baton\Manifest\Schema2Manifest;
use Doria\Baton\Native\NativeLibraryResolver;
use Doria\Baton\Native\PkgConfig;
use Doria\Baton\Native\ResolvedNativeLibrary;
use Doria\Baton\Source\SourceInventory;
use Doria\Baton\Tests\TestCase;
use Doria\Baton\Toolchain\OperatingSystem;

final class NativeLibraryResolverTest extends TestCase
{
    private const DECLARATIONS = <<<'TOML'
[native-libraries.zlib]
macos = { system = "z" }
windows = { library = "zlib", search-paths = ["native\\windows\\lib"], runtime-files = ["native/windows/bin/zlib1.dll"] }
[native-libraries.appkit]
macos = { framework = "AppKit" }
TOML;

    public function testEachSystemReceivesOnlyItsOwnLibraries(): void
    {
        $root = $this->project(self::DECLARATIONS);

        self::assertSame([], $this->documents(OperatingSystem::Linux, $root));
        self::assertSame([
            ['name' => 'appkit', 'link' => 'dynamic', 'inputs' => [['kind' => 'framework', 'name' => 'AppKit']], 'runtimeFiles' => []],
            ['name' => 'zlib', 'link' => 'dynamic', 'inputs' => [['kind' => 'library', 'name' => 'z']], 'runtimeFiles' => []],
        ], $this->documents(OperatingSystem::MacOs, $root));

        $this->write($root, 'native/windows/lib/zlib.lib');
        $this->write($root, 'native/windows/bin/zlib1.dll');
        self::assertSame([[
            'name' => 'zlib',
            'link' => 'dynamic',
            'inputs' => [
                ['kind' => 'searchPath', 'path' => 'native/windows/lib'],
                ['kind' => 'library', 'name' => 'zlib'],
            ],
            'runtimeFiles' => ['native/windows/bin/zlib1.dll'],
        ]], $this->documents(OperatingSystem::Windows, $root));
    }

    public function testShippedFilesMustExistInsideThePackageWithTheirExactSpelling(): void
    {
        $root = $this->project(self::DECLARATIONS);
        self::assertSame('Native Library Search Path Is Missing', $this->failure($root, OperatingSystem::Windows)->heading);

        $this->write($root, 'native/windows/lib/zlib.lib');
        $missing = $this->failure($root, OperatingSystem::Windows);
        self::assertSame('Native Runtime File Is Missing', $missing->heading);
        self::assertStringContainsString('native/windows/bin/zlib1.dll', $missing->body);

        $this->write($root, 'native/windows/bin/ZLIB1.dll');
        if (!is_file($root . '/native/windows/bin/zlib1.dll')) {
            self::assertSame(
                'Native Library Path Case Does Not Match',
                $this->failure($root, OperatingSystem::Windows)->heading,
            );
        }
    }

    public function testSymlinkOutOfThePackageIsRefused(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            self::markTestSkipped('Creating symlinks needs extra permission on Windows.');
        }
        $root = $this->project(self::DECLARATIONS);
        $outside = $this->temporaryDirectory('outside');
        $this->write($outside, 'zlib1.dll');
        $this->write($root, 'native/windows/lib/zlib.lib');
        self::assertTrue(mkdir($root . '/native/windows/bin'));
        self::assertTrue(symlink($outside . '/zlib1.dll', $root . '/native/windows/bin/zlib1.dll'));
        self::assertSame('Native Runtime File Escapes Project', $this->failure($root, OperatingSystem::Windows)->heading);

        unlink($root . '/native/windows/lib/zlib.lib');
        rmdir($root . '/native/windows/lib');
        self::assertTrue(symlink($outside, $root . '/native/windows/lib'));
        self::assertSame('Native Library Path Escapes Project', $this->failure($root, OperatingSystem::Windows)->heading);
    }

    public function testPkgConfigReceivesSeparateArgumentsAndItsAnswerIsKept(): void
    {
        $root = $this->project("[native-libraries.zlib]\nlink = \"static\"\nlinux = { pkg-config = \"zlib-ng\" }\n");
        $log = $root . '/arguments';
        $program = $this->pkgConfig($root, <<<'PHP'
file_put_contents(__DIR__ . '/arguments', json_encode(array_slice($argv, 1)) . "\n", FILE_APPEND);
echo $argv[1] === '--modversion' ? "2.2.4\n" : "-L/opt/zlib/lib -lz-ng \n";
PHP);

        $library = (new NativeLibraryResolver(OperatingSystem::Linux, new PkgConfig($program)))
            ->resolve($root, $this->manifest($root))[0];

        self::assertSame([
            'name' => 'zlib',
            'link' => 'static',
            'inputs' => [
                ['kind' => 'searchPath', 'path' => '/opt/zlib/lib'],
                ['kind' => 'library', 'name' => 'z-ng'],
            ],
            'runtimeFiles' => [],
        ], $library->document());
        self::assertSame('zlib-ng', $library->pkgConfig?->module);
        self::assertSame('2.2.4', $library->pkgConfig->version);
        self::assertSame("-L/opt/zlib/lib -lz-ng \n", $library->pkgConfig->output);
        self::assertSame("[\"--modversion\",\"zlib-ng\"]\n[\"--libs\",\"zlib-ng\"]\n", file_get_contents($log));
    }

    public function testMissingPackageAndMissingProgramNameTheirFix(): void
    {
        $root = $this->project("[native-libraries.zlib]\nlinux = { pkg-config = \"zlib\" }\n");
        $program = $this->pkgConfig($root, "fwrite(STDERR, \"Package zlib \\x1b[31mwas not found\\n\"); exit(1);");
        $unknown = $this->failure($root, OperatingSystem::Linux, new PkgConfig($program));
        self::assertSame('pkg-config Does Not Know The Library', $unknown->heading);
        self::assertStringContainsString('Native library `zlib`', $unknown->body);
        self::assertStringContainsString('Package zlib \u001b[31mwas not found', $unknown->body);
        self::assertStringContainsString('`zlib.pc`', $unknown->help[0]);
        self::assertSame(['pkg-config --modversion zlib'], $unknown->run);

        $path = getenv('PATH');
        try {
            putenv('PATH=' . $root);
            $absent = $this->failure($root, OperatingSystem::Linux, new PkgConfig());
        } finally {
            putenv($path === false ? 'PATH' : "PATH={$path}");
        }
        self::assertSame('pkg-config Is Not Installed', $absent->heading);
        self::assertStringContainsString('sudo apt-get install pkg-config', $absent->help[0]);
        self::assertSame([], $absent->run);
    }

    public function testRelocationPrefixesOnlyPackagePaths(): void
    {
        $root = $this->project(self::DECLARATIONS);
        $this->write($root, 'native/windows/lib/zlib.lib');
        $this->write($root, 'native/windows/bin/zlib1.dll');
        $library = (new NativeLibraryResolver(OperatingSystem::Windows))->resolve($root, $this->manifest($root))[0];

        self::assertSame([
            'name' => 'zlib',
            'link' => 'dynamic',
            'inputs' => [
                ['kind' => 'searchPath', 'path' => 'packages/app/native/windows/lib'],
                ['kind' => 'library', 'name' => 'zlib'],
            ],
            'runtimeFiles' => ['packages/app/native/windows/bin/zlib1.dll'],
        ], $library->under('packages/app/')->document());
    }

    public function testShippedFilesArePartOfALivePackagesContent(): void
    {
        $root = $this->project(self::DECLARATIONS);
        $before = $this->content($root);
        $this->write($root, 'native/windows/lib/zlib.lib', 'one');
        $library = $this->content($root);
        $this->write($root, 'native/windows/bin/zlib1.dll', 'one');
        $runtime = $this->content($root);
        $this->write($root, 'native/windows/bin/zlib1.dll', 'two');

        self::assertCount(4, array_unique([$before, $library, $runtime, $this->content($root)]));
        self::assertSame($this->content($root), $this->content($root));
    }

    private function content(string $root): string
    {
        $manifest = $this->manifest($root);

        return (new PathContentFingerprint())->calculate(
            new ResolvedPackage(
                $manifest,
                new ResolvedPackageSource('path', $root, '.', null, null, null),
                (new ManifestFingerprint())->calculate($manifest),
                new SourceInventory([]),
            ),
            new SourceInventory([]),
        );
    }

    /** @return list<array<string, mixed>> */
    private function documents(OperatingSystem $system, string $root): array
    {
        return array_map(
            static fn (ResolvedNativeLibrary $library): array => $library->document(),
            (new NativeLibraryResolver($system))->resolve($root, $this->manifest($root)),
        );
    }

    private function failure(string $root, OperatingSystem $system, ?PkgConfig $pkgConfig = null): BatonError
    {
        try {
            (new NativeLibraryResolver($system, $pkgConfig))->resolve($root, $this->manifest($root));
        } catch (BatonError $error) {
            self::assertNotSame([], $error->help);

            return $error;
        }
        self::fail('The native library should be refused.');
    }

    private function pkgConfig(string $root, string $body): string
    {
        $script = $root . '/pkg-config.php';
        $this->writeExecutable($script, "#!/usr/bin/env php\n<?php\n{$body}\n");
        if (PHP_OS_FAMILY !== 'Windows') {
            return $script;
        }
        $launcher = $root . '/fake-pkg-config.bat';
        $this->writeExecutable(
            $launcher,
            "@echo off\r\n\"" . PHP_BINARY . '" "' . $script . "\" %*\r\nexit /b %errorlevel%\r\n",
        );

        return $launcher;
    }

    private function manifest(string $root): Schema2Manifest
    {
        $manifest = (new ManifestLoader())->load($root);
        self::assertInstanceOf(Schema2Manifest::class, $manifest);

        return $manifest;
    }

    private function project(string $nativeLibraries): string
    {
        $root = $this->temporaryDirectory('native project');
        self::assertNotFalse(file_put_contents($root . '/Baton.toml', <<<TOML
manifest-version = 2
[package]
name = "acme/app"
version = "1.0.0"
edition = "2026"
kind = "binary"
entry = "src/main.doria"
{$nativeLibraries}
TOML));

        return $root;
    }

    private function write(string $root, string $relative, string $contents = 'binary'): void
    {
        $path = $root . '/' . $relative;
        if (!is_dir(dirname($path))) {
            self::assertTrue(mkdir(dirname($path), 0o755, true));
        }
        self::assertNotFalse(file_put_contents($path, $contents));
    }
}
