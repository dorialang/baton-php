<?php

declare(strict_types=1);

namespace Doria\Baton\Tests\Unit;

use Doria\Baton\Dependency\ManifestFingerprint;
use Doria\Baton\Diagnostics\BatonError;
use Doria\Baton\Manifest\LinkMode;
use Doria\Baton\Manifest\ManifestLoader;
use Doria\Baton\Manifest\NativeLibraryForm;
use Doria\Baton\Manifest\Schema2Manifest;
use Doria\Baton\Manifest\UnsafePolicy;
use Doria\Baton\Manifest\WindowsSubsystem;
use Doria\Baton\Tests\TestCase;
use Doria\Baton\Toolchain\OperatingSystem;
use PHPUnit\Framework\Attributes\DataProvider;

final class NativeLibraryManifestTest extends TestCase
{
    private const PACKAGE = <<<'TOML'
manifest-version = 2
[package]
name = "acme/app"
version = "1.0.0"
edition = "2026"
TOML;

    private const SHORTHAND = self::PACKAGE . "\nkind = \"binary\"\nentry = \"src/main.doria\"\n";

    public function testEveryFormIsReadForItsSystem(): void
    {
        $manifest = $this->load(self::SHORTHAND . <<<'TOML'

[native-libraries.zlib]
link = "static"
linux = { pkg-config = "zlib" }
macos = { system = "z" }
windows = { library = "zlib", search-paths = ["native/windows/lib"], runtime-files = ["native/windows/bin/zlib1.dll"] }

[native-libraries.appkit]
macos = { framework = "AppKit" }
TOML);

        self::assertSame(['appkit', 'zlib'], array_keys($manifest->nativeLibraries));
        $zlib = $manifest->nativeLibraries['zlib'];
        self::assertSame(LinkMode::Static, $zlib->link);
        self::assertSame(NativeLibraryForm::PkgConfig, $zlib->sourceFor(OperatingSystem::Linux)?->form);
        self::assertSame('zlib', $zlib->sourceFor(OperatingSystem::Linux)->name);
        self::assertSame(NativeLibraryForm::System, $zlib->sourceFor(OperatingSystem::MacOs)?->form);
        $windows = $zlib->sourceFor(OperatingSystem::Windows);
        self::assertSame(NativeLibraryForm::Library, $windows?->form);
        self::assertSame(['native/windows/lib'], $windows->searchPaths);
        self::assertSame(['native/windows/bin/zlib1.dll'], $windows->runtimeFiles);

        $appkit = $manifest->nativeLibraries['appkit'];
        self::assertSame(LinkMode::Dynamic, $appkit->link);
        self::assertSame(NativeLibraryForm::Framework, $appkit->sourceFor(OperatingSystem::MacOs)?->form);
        self::assertNull($appkit->sourceFor(OperatingSystem::Linux));
    }

    #[DataProvider('invalidNativeLibraries')]
    public function testInvalidDeclarationNamesTheFieldAndTheFix(string $toml, string $heading, string ...$fragments): void
    {
        $error = $this->failure(self::SHORTHAND . "\n" . $toml . "\n");

        self::assertStringContainsString($heading, $error->heading);
        foreach ($fragments as $fragment) {
            self::assertStringContainsString($fragment, $error->body);
        }
        self::assertNotSame([], $error->help);
    }

    /** @return iterable<string, list<string>> */
    public static function invalidNativeLibraries(): iterable
    {
        $invalid = 'Native Library Declaration Is Invalid';
        yield 'link mode' => ["[native-libraries.z]\nlink = \"shared\"", $invalid, 'native-libraries.z.link', '"dynamic"', '"static"'];
        yield 'no form' => ["[native-libraries.z]\nlinux = {}", $invalid, 'native-libraries.z.linux', '`pkg-config`'];
        yield 'two forms' => ["[native-libraries.z]\nlinux = { system = \"z\", pkg-config = \"zlib\" }", $invalid, 'exactly one'];
        yield 'unknown system' => ["[native-libraries.z]\nfreebsd = { system = \"z\" }", 'Manifest Field Is Unknown', 'freebsd'];
        yield 'unknown field' => ["[native-libraries.z]\nlinux = { system = \"z\", flags = \"-lm\" }", 'Manifest Field Is Unknown', 'flags'];
        yield 'option as library' => ["[native-libraries.z]\nlinux = { system = \"-Wl,-rpath\" }", $invalid, 'is not a library name'];
        yield 'option as pkg-config' => ["[native-libraries.z]\nlinux = { pkg-config = \"--define-variable=a\" }", $invalid, 'is not a library name'];
        yield 'pkg-config file' => ["[native-libraries.z]\nlinux = { pkg-config = \"zlib.pc\" }", $invalid, 'pkg-config = "zlib"'];
        yield 'framework on linux' => ["[native-libraries.a]\nlinux = { framework = \"AppKit\" }", $invalid, 'only on macOS'];
        yield 'framework on windows' => ["[native-libraries.a]\nwindows = { framework = \"AppKit\" }", $invalid, 'only on macOS'];
        yield 'search path without library' => ["[native-libraries.z]\nlinux = { system = \"z\", search-paths = [\"lib\"] }", $invalid, 'native-libraries.z.linux.search-paths'];
        yield 'runtime file without library' => ["[native-libraries.z]\nlinux = { pkg-config = \"z\", runtime-files = [\"z.so\"] }", $invalid, 'native-libraries.z.linux.runtime-files'];
        yield 'library without search path' => ["[native-libraries.z]\nlinux = { library = \"z\" }", $invalid, 'system = "z"'];
        yield 'parent search path' => ["[native-libraries.z]\nwindows = { library = \"z\", search-paths = [\"../lib\"] }", 'Native Library Path Escapes Project', '../lib'];
        yield 'absolute search path' => ["[native-libraries.z]\nwindows = { library = \"z\", search-paths = [\"C:/lib\"] }", 'Native Library Path Escapes Project', 'C:/lib'];
        yield 'absolute runtime file' => ["[native-libraries.z]\nwindows = { library = \"z\", search-paths = [\"lib\"], runtime-files = [\"/z.dll\"] }", 'Native Runtime File Escapes Project', '/z.dll'];
        yield 'library is a string' => ["[native-libraries]\nz = \"zlib\"", 'Manifest Field Has Wrong Type', 'native-libraries.z'];
    }

    public function testUnsafePolicyBelongsToThePackage(): void
    {
        self::assertSame(UnsafePolicy::Allow, $this->load(self::SHORTHAND)->package->unsafePolicy);
        self::assertSame(
            UnsafePolicy::Deny,
            $this->load(self::SHORTHAND . "unsafe = \"deny\"\n")->package->unsafePolicy,
        );

        self::assertStringContainsString('"deny"', $this->failure(self::SHORTHAND . "unsafe = \"never\"\n")->body);
        $misplaced = $this->failure(str_replace('[package]', "unsafe = \"deny\"\n[package]", self::SHORTHAND));
        self::assertSame('Unsafe Policy Is Outside The Package', $misplaced->heading);
        self::assertStringContainsString('`[package]`', $misplaced->body);
    }

    public function testWindowsSubsystemBelongsToABinaryTarget(): void
    {
        $shorthand = $this->load(self::SHORTHAND . "windows-subsystem = \"gui\"\n");
        self::assertSame(WindowsSubsystem::Gui, $shorthand->targets->binaries[0]->windowsSubsystem());

        $explicit = $this->load(self::PACKAGE . <<<'TOML'

[[targets.binary]]
name = "tool"
entry = "src/tool.doria"
[[targets.binary]]
name = "window"
entry = "src/window.doria"
windows-subsystem = "gui"
TOML);
        self::assertSame(WindowsSubsystem::Console, $explicit->targets->binary('tool')?->windowsSubsystem());
        self::assertSame(WindowsSubsystem::Gui, $explicit->targets->binary('window')?->windowsSubsystem());

        $unknown = $this->failure(self::SHORTHAND . "windows-subsystem = \"windows\"\n");
        self::assertSame('Windows Subsystem Is Invalid', $unknown->heading);
        self::assertStringContainsString('"gui"', $unknown->body);
        self::assertSame('Manifest Field Is Unknown', $this->failure(
            self::PACKAGE . "\n[targets.library]\nname = \"app\"\nwindows-subsystem = \"gui\"\n",
        )->heading);
        self::assertStringContainsString('`[[targets.binary]]`', $this->failure(
            self::PACKAGE . "\nwindows-subsystem = \"gui\"\n[targets.library]\nname = \"app\"\n",
        )->body);
    }

    public function testVirtualWorkspaceDeclaresNoNativeLibraries(): void
    {
        $error = $this->failure(<<<'TOML'
manifest-version = 2
[workspace]
members = ["packages/*"]
[native-libraries.z]
linux = { system = "z" }
TOML);

        self::assertStringContainsString('native-libraries', $error->body);
    }

    public function testFingerprintChangesOnlyWhenASettingIsUsed(): void
    {
        $fingerprint = fn (string $toml): string => (new ManifestFingerprint())->calculate($this->load($toml));
        $plain = $fingerprint(self::SHORTHAND);

        // Locks written before these settings existed record this value.
        self::assertSame('90f3d22351009e6651ce321fa57d748f9caa3eaf268a1f2f82404533ab51a154', $plain);
        self::assertSame($plain, $fingerprint(self::SHORTHAND . "unsafe = \"allow\"\nwindows-subsystem = \"console\"\n"));
        $changed = [
            $fingerprint(self::SHORTHAND . "unsafe = \"deny\"\n"),
            $fingerprint(self::SHORTHAND . "windows-subsystem = \"gui\"\n"),
            $fingerprint(self::SHORTHAND . "[native-libraries.z]\nlinux = { system = \"z\" }\n"),
            $fingerprint(self::SHORTHAND . "[native-libraries.z]\nmacos = { system = \"z\" }\n"),
            $fingerprint(self::SHORTHAND . "[native-libraries.z]\nlink = \"static\"\nlinux = { system = \"z\" }\n"),
        ];
        self::assertCount(6, array_unique([$plain, ...$changed]));
    }

    private function failure(string $contents): BatonError
    {
        try {
            $this->load($contents);
        } catch (BatonError $error) {
            return $error;
        }
        self::fail('The manifest should be refused.');
    }

    private function load(string $contents): Schema2Manifest
    {
        $root = $this->temporaryDirectory('native manifest');
        self::assertNotFalse(file_put_contents($root . '/Baton.toml', $contents));
        $manifest = (new ManifestLoader())->load($root);
        self::assertInstanceOf(Schema2Manifest::class, $manifest);

        return $manifest;
    }
}
