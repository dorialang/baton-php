<?php

declare(strict_types=1);

namespace Doria\Baton\Tests\Integration;

use Doria\Baton\Tests\TestCase;
use Doria\Baton\Toolchain\Platform;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/** Builds packages that bind a small C library compiled by the test itself. */
final class RealCompilerNativeLibraryTest extends TestCase
{
    use UsesRealCompiler;

    private const BINDING = <<<'DORIA'
use Doria\Std\Ffi\Library;

/** @safety The function has no preconditions. */
#[Library("answer")]
internal extern "C"
{
    function native_answer(int32 $value): int32;
}

function answer(int32 $value): int32
{
    unsafe {
        return native_answer($value);
    }
}
DORIA;

    #[DataProvider('linkModes')]
    public function testShippedLibraryOfADependencyLinksRunsAndIsRecorded(string $link): void
    {
        $compiler = $this->compiler();
        $workspace = $this->temporaryDirectory('native dependency');
        $this->binding($workspace . '/binding', "link = \"{$link}\"");
        $this->application($workspace . '/application');

        $install = $this->runBaton(['install', '--offline'], $workspace . '/application');
        self::assertSame(0, $install['exitCode'], $install['stderr']);
        $run = $this->runBaton(['run', '--offline', '--compiler', $compiler], $workspace . '/application');
        self::assertSame(0, $run['exitCode'], $run['stderr']);
        self::assertSame("42\n", $run['stdout']);

        $build = $this->runBaton(['build', '--offline', '--compiler', $compiler], $workspace . '/application');
        self::assertSame(0, $build['exitCode'], $build['stderr']);
        $directory = $workspace . '/application/build/' . Platform::host()->target() . '/development/application';
        $runtimeFiles = $link === 'dynamic' ? ['native/' . $this->libraryFile()] : [];
        self::assertSame($link === 'dynamic', is_file($directory . '/' . $this->libraryFile()));
        $receipt = json_decode(
            (string) file_get_contents($directory . '/build.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        self::assertIsArray($receipt);
        self::assertSame([[
            'compilerPackage' => 'acme/binding',
            'name' => 'answer',
            'link' => $link,
            'inputs' => [
                ['kind' => 'searchPath', 'path' => 'native'],
                ['kind' => 'library', 'name' => 'answer'],
            ],
            'runtimeFiles' => $runtimeFiles,
        ]], $receipt['nativeLibraries']);
    }

    /** @return iterable<string, array{string}> */
    public static function linkModes(): iterable
    {
        yield 'dynamic' => ['dynamic'];
        yield 'static' => ['static'];
    }

    public function testWorkspaceMemberTestsLinkTheShippedLibrary(): void
    {
        $compiler = $this->compiler();
        $root = $this->temporaryDirectory('native workspace');
        $this->file($root . '/Baton.toml', "manifest-version = 2\n[workspace]\nmembers = [\"packages/*\"]\n");
        $binding = $root . '/packages/binding';
        $this->binding($binding, 'link = "dynamic"');
        $this->file($binding . '/tests/AnswerTest.doria', <<<'DORIA'
use Doria\Std\Test\expect;

#[Test]
function answersFromC(): void
{
    expect(answer(41) == 42)->toEqual(true);
}
DORIA);

        $install = $this->runBaton(['install', '--offline'], $root);
        self::assertSame(0, $install['exitCode'], $install['stderr']);
        $test = $this->runBaton(['test', '--workspace', '--offline', '--compiler', $compiler], $root);

        self::assertSame(0, $test['exitCode'], $test['stderr'] . $test['stdout']);
        self::assertStringContainsString('PASS answersFromC', $test['stdout']);
    }

    public function testDeniedPackageRefusesUnsafeCodeAndItsDependenciesKeepTheirPolicy(): void
    {
        $compiler = $this->compiler();
        $workspace = $this->temporaryDirectory('unsafe policy');
        $application = $workspace . '/application';
        $this->binding($workspace . '/binding', 'link = "dynamic"');
        $this->application($application, 'unsafe = "deny"');

        self::assertSame(0, $this->runBaton(['install', '--offline'], $application)['exitCode']);
        $allowed = $this->runBaton(['check', '--offline', '--compiler', $compiler], $application);
        self::assertSame(0, $allowed['exitCode'], $allowed['stderr']);

        $this->file($application . '/src/hidden.doria', "function hidden(): void\n{\n    unsafe {\n    }\n}\n");
        foreach (['check', 'build'] as $command) {
            $denied = $this->runBaton([$command, '--offline', '--compiler', $compiler], $application);
            self::assertNotSame(0, $denied['exitCode']);
            self::assertStringContainsString('E0815', $denied['stderr']);
            self::assertStringContainsString('src/hidden.doria', $denied['stderr']);
        }
    }

    public function testCheckNeedsNoNativeLibraryAndBuildNamesTheMissingPackage(): void
    {
        $compiler = $this->compiler();
        if ((new ExecutableFinder())->find('pkg-config') === null) {
            self::markTestSkipped('pkg-config is not installed.');
        }
        $root = $this->temporaryDirectory('missing native library');
        $system = Platform::host()->system->value;
        $this->file($root . '/Baton.toml', <<<TOML
manifest-version = 2
[package]
name = "acme/app"
version = "1.0.0"
edition = "2026"
kind = "binary"
entry = "src/main.doria"
[autoload.namespaces]
"" = "src/"
[native-libraries.answer]
{$system} = { pkg-config = "baton-test-absent-library" }
TOML);
        $this->file($root . '/src/main.doria', self::BINDING . "\nfunction main(): void { echo answer(41); }\n");

        $check = $this->runBaton(['check', '--compiler', $compiler], $root);
        self::assertSame(0, $check['exitCode'], $check['stderr']);
        $build = $this->runBaton(['build', '--compiler', $compiler], $root);
        self::assertSame(1, $build['exitCode']);
        self::assertStringContainsString('pkg-config Does Not Know The Library', $build['stderr']);
        self::assertStringContainsString('`baton-test-absent-library.pc`', $build['stderr']);
    }

    private function binding(string $root, string $link): void
    {
        $this->file($root . '/src/Answer.doria', self::BINDING);
        $source = $root . '/native/answer.c';
        $this->file($source, "int native_answer(int value) { return value + 1; }\n");
        $cc = (new ExecutableFinder())->find('cc');
        $ar = (new ExecutableFinder())->find('ar');
        if ($cc === null || $ar === null || PHP_OS_FAMILY === 'Windows') {
            self::markTestSkipped('Building the C library needs `cc` and `ar`.');
        }
        $static = str_contains($link, 'static');
        $object = $root . '/native/answer.o';
        $library = $root . '/native/' . $this->libraryFile();
        $commands = $static
            ? [[$cc, '-c', $source, '-o', $object], [$ar, 'rcs', $root . '/native/libanswer.a', $object]]
            : [[
                $cc,
                '-shared',
                '-fPIC',
                ...(PHP_OS_FAMILY === 'Darwin' ? ['-install_name', '@rpath/' . $this->libraryFile()] : []),
                $source,
                '-o',
                $library,
            ]];
        foreach ($commands as $command) {
            $process = new Process($command);
            self::assertSame(0, $process->run(), $process->getErrorOutput());
        }
        $system = Platform::host()->system->value;
        $runtimeFiles = $static ? '' : ', runtime-files = ["native/' . $this->libraryFile() . '"]';
        $this->file($root . '/Baton.toml', <<<TOML
manifest-version = 2
[package]
name = "acme/binding"
version = "1.0.0"
edition = "2026"
[targets.library]
name = "binding"
[autoload.namespaces]
"" = "src/"
[autoload-dev.namespaces]
"" = "tests/"
[native-libraries.answer]
{$link}
{$system} = { library = "answer", search-paths = ["native"]{$runtimeFiles} }
TOML);
        if (!is_dir($root . '/tests')) {
            self::assertTrue(mkdir($root . '/tests'));
        }
    }

    private function application(string $root, string $setting = ''): void
    {
        $this->file($root . '/Baton.toml', <<<TOML
manifest-version = 2
[package]
name = "acme/application"
version = "1.0.0"
edition = "2026"
{$setting}
[[targets.binary]]
name = "application"
entry = "src/main.doria"
[autoload.namespaces]
"" = "src/"
[dependencies]
"acme/binding" = { source = "path", path = "../binding", version = "^1.0" }
TOML);
        $this->file($root . '/src/main.doria', "function main(): void\n{\n    echo answer(41) . \"\\n\";\n}\n");
    }

    private function libraryFile(): string
    {
        return PHP_OS_FAMILY === 'Darwin' ? 'libanswer.dylib' : 'libanswer.so';
    }

    private function file(string $path, string $contents): void
    {
        if (!is_dir(dirname($path))) {
            self::assertTrue(mkdir(dirname($path), 0o755, true));
        }
        self::assertNotFalse(file_put_contents($path, $contents));
    }
}
