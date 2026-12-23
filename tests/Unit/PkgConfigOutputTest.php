<?php

declare(strict_types=1);

namespace Doria\Baton\Tests\Unit;

use Doria\Baton\Diagnostics\BatonError;
use Doria\Baton\Native\LinkInput;
use Doria\Baton\Native\PkgConfigOutput;
use Doria\Baton\Native\PkgConfigResult;
use Doria\Baton\Tests\TestCase;
use Doria\Baton\Toolchain\OperatingSystem;
use PHPUnit\Framework\Attributes\DataProvider;

final class PkgConfigOutputTest extends TestCase
{
    /** @param list<list<string>> $expected */
    #[DataProvider('supportedOutput')]
    public function testSupportedOptionsBecomeTypedInputs(OperatingSystem $system, string $output, array $expected): void
    {
        self::assertSame($expected, array_map(
            static fn (LinkInput $input): array => [$input->kind->value, $input->value],
            $this->inputs($system, $output),
        ));
    }

    /** @return iterable<string, array{OperatingSystem, string, list<list<string>>}> */
    public static function supportedOutput(): iterable
    {
        yield 'library' => [OperatingSystem::Linux, "-lz \n", [['library', 'z']]];
        yield 'joined and separate search paths' => [
            OperatingSystem::Linux,
            '-L/opt/one/lib -L /opt/two/lib -lgtk-4 -lstdc++',
            [['searchPath', '/opt/one/lib'], ['searchPath', '/opt/two/lib'], ['library', 'gtk-4'], ['library', 'stdc++']],
        ];
        yield 'escaped and quoted spaces' => [
            OperatingSystem::Linux,
            '-L/opt/my\ libs "-L/opt/more libs" -L\'/opt/last libs\' -lz',
            [['searchPath', '/opt/my libs'], ['searchPath', '/opt/more libs'], ['searchPath', '/opt/last libs'], ['library', 'z']],
        ];
        yield 'library files' => [
            OperatingSystem::Linux,
            '/usr/lib/libz.a /usr/lib/libz.so /usr/lib/libz.so.1.3',
            [['file', '/usr/lib/libz.a'], ['file', '/usr/lib/libz.so'], ['file', '/usr/lib/libz.so.1.3']],
        ];
        yield 'macOS framework and files' => [
            OperatingSystem::MacOs,
            '-framework CoreFoundation /opt/lib/libz.dylib /sdk/usr/lib/libz.tbd',
            [['framework', 'CoreFoundation'], ['file', '/opt/lib/libz.dylib'], ['file', '/sdk/usr/lib/libz.tbd']],
        ];
        yield 'Windows paths' => [
            OperatingSystem::Windows,
            '-LC:/vcpkg/lib C:\\\\vcpkg\\\\lib\\\\z.lib -lz',
            [['searchPath', 'C:/vcpkg/lib'], ['file', 'C:\\vcpkg\\lib\\z.lib'], ['library', 'z']],
        ];
    }

    #[DataProvider('refusedOutput')]
    public function testUnknownOptionIsRefusedByNameWithTheLibraryAndFix(
        OperatingSystem $system,
        string $output,
        string $token,
    ): void {
        try {
            $this->inputs($system, $output);
        } catch (BatonError $error) {
            self::assertSame('B0325', $error->diagnosticCode);
            self::assertStringContainsString("`{$token}`", $error->body);
            self::assertStringContainsString('native library `zlib`', $error->body);
            self::assertStringContainsString("the `{$system->value}` entry of `[native-libraries.zlib]`", $error->help[0]);
            self::assertSame(['pkg-config --libs zlib-package'], $error->run);

            return;
        }
        self::fail('The option should be refused.');
    }

    /** @return iterable<string, array{OperatingSystem, string, string}> */
    public static function refusedOutput(): iterable
    {
        yield 'thread option' => [OperatingSystem::Linux, '-lz -pthread', '-pthread'];
        yield 'linker option' => [OperatingSystem::Linux, '-Wl,-rpath,/tmp -lz', '-Wl,-rpath,/tmp'];
        yield 'plugin' => [OperatingSystem::Linux, '-fplugin=/tmp/evil.so -lz', '-fplugin=/tmp/evil.so'];
        yield 'relative search path' => [OperatingSystem::Linux, '-Llib -lz', '-Llib'];
        yield 'separate relative search path' => [OperatingSystem::Linux, '-L lib -lz', '-L lib'];
        yield 'search path without a value' => [OperatingSystem::Linux, '-lz -L', '-L'];
        yield 'exact library file name' => [OperatingSystem::Linux, '-l:libz.a', '-l:libz.a'];
        yield 'library without a name' => [OperatingSystem::Linux, '-l z', '-l'];
        yield 'relative file' => [OperatingSystem::Linux, 'lib/libz.a', 'lib/libz.a'];
        yield 'object file' => [OperatingSystem::Linux, '/tmp/start.o', '/tmp/start.o'];
        yield 'framework outside macOS' => [OperatingSystem::Linux, '-framework AppKit', '-framework AppKit'];
        yield 'framework search path' => [OperatingSystem::MacOs, '-F/Library/Frameworks -lz', '-F/Library/Frameworks'];
        yield 'framework without a value' => [OperatingSystem::MacOs, '-lz -framework', '-framework'];
        yield 'drive path outside Windows' => [OperatingSystem::Linux, '-LC:/lib -lz', '-LC:/lib'];
        yield 'open quote' => [OperatingSystem::Linux, '-lz "-lm', '"-lm'];
        yield 'control character' => [OperatingSystem::Linux, "-lz -\x1b[2J", '-\u001b[2J'];
    }

    public function testOutputThatNamesNoLibraryIsRefused(): void
    {
        foreach (['', "\n", '-L/usr/lib'] as $output) {
            try {
                $this->inputs(OperatingSystem::Linux, $output);
                self::fail('Output without a library should be refused.');
            } catch (BatonError $error) {
                self::assertSame('pkg-config Names No Library', $error->heading);
                self::assertStringContainsString('`zlib`', $error->body);
            }
        }
    }

    /** @return list<LinkInput> */
    private function inputs(OperatingSystem $system, string $output): array
    {
        return (new PkgConfigOutput('zlib', $system))->inputs(new PkgConfigResult('zlib-package', '1.3', $output));
    }
}
