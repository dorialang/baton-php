<?php

declare(strict_types=1);

namespace Doria\Baton\Tests\Integration;

use Doria\Baton\Tests\TestCase;

/** Lists unsafe code with the metadata of a real compiler. */
final class RealCompilerAuditTest extends TestCase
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

    private const UNSAFE_MAIN = "function main(): void\n{\n    unsafe {\n    }\n}\n";
    private const UNSAFE_TEST = "#[Test]\nfunction %s(): void\n{\n    unsafe {\n    }\n}\n";

    public function testListsEveryTargetDevelopmentSourceAndDependencyWithoutTheCLibrary(): void
    {
        $workspace = $this->temporaryDirectory('audit project');
        $this->package($workspace . '/binding', 'binding', self::library('binding') . "\n" . self::binary('tool'), <<<'TOML'
[native-libraries.answer]
linux = { pkg-config = "baton-test-absent-library" }
macos = { pkg-config = "baton-test-absent-library" }
windows = { pkg-config = "baton-test-absent-library" }
TOML);
        $this->file($workspace . '/binding/src/Answer.doria', self::BINDING);
        $this->file($workspace . '/binding/src/tool.doria', self::UNSAFE_MAIN);
        $this->file($workspace . '/binding/tests/BindingTest.doria', sprintf(self::UNSAFE_TEST, 'bindingWorks'));

        $application = $workspace . '/application';
        $this->package(
            $application,
            'application',
            self::binary('first') . "\n" . self::binary('second'),
            "[dependencies]\n\"acme/binding\" = { source = \"path\", path = \"../binding\" }",
        );
        $this->file($application . '/src/first.doria', "function main(): void\n{\n    echo answer(41);\n}\n");
        $this->file($application . '/src/second.doria', self::UNSAFE_MAIN);
        // Positions are bytes, so characters of several bytes must not move a line.
        $this->file(
            $application . '/src/prepare.doria',
            "// é 漢字 🎵\n/** @safety None. */\nunsafe function prepare(): void\n{\n}\n",
        );
        $this->file($application . '/tests/ApplicationTest.doria', sprintf(self::UNSAFE_TEST, 'applicationWorks'));
        $this->install($application);

        $audit = $this->audit($application);

        self::assertSame(0, $audit['exitCode'], $audit['stderr']);
        self::assertSame(<<<'TEXT'
acme/application
  src/prepare.doria:3            unsafe function  prepare
  src/second.doria:3             unsafe context
  tests/ApplicationTest.doria:4  unsafe context

acme/binding
  src/Answer.doria:7   C declaration   native_answer
  src/Answer.doria:12  unsafe context

5 unsafe parts. Checked 5 sources in 2 packages.

Not checked, because no audited target compiles these sources:
  acme/binding  1 binary entry, 1 development source

TEXT, $audit['stdout']);

        $selected = $this->audit($application, ['--binary', 'first']);
        self::assertSame(0, $selected['exitCode'], $selected['stderr']);
        self::assertStringNotContainsString('src/second.doria', $selected['stdout']);
        self::assertStringContainsString("  acme/application  1 binary entry\n", $selected['stdout']);
    }

    public function testSaysPlainlyThatAProjectHasNoUnsafeCode(): void
    {
        $root = $this->temporaryDirectory('audit safe');
        $this->package($root, 'safe', self::binary('safe'), '', 'unsafe = "deny"');
        $this->file($root . '/src/safe.doria', "function main(): void\n{\n    echo \"safe\\n\";\n}\n");

        $audit = $this->audit($root);

        self::assertSame(0, $audit['exitCode'], $audit['stderr']);
        self::assertSame("No unsafe code. Checked 1 source in 1 package.\n", $audit['stdout']);
    }

    public function testReadsTheSingleSourceOfASchemaOneProject(): void
    {
        $root = $this->temporaryDirectory('audit schema one');
        $this->file(
            $root . '/Baton.toml',
            "manifest-version = 1\n\n[package]\nname = \"single\"\nversion = \"0.1.0\"\nkind = \"binary\"\nentry = \"src/main.doria\"\n",
        );
        $this->file($root . '/src/main.doria', self::UNSAFE_MAIN);

        $audit = $this->audit($root);

        self::assertSame(0, $audit['exitCode'], $audit['stderr']);
        self::assertSame(
            "single\n  src/main.doria:3  unsafe context\n\n1 unsafe part. Checked 1 source in 1 package.\n",
            $audit['stdout'],
        );
    }

    public function testADeniedPackageWithUnsafeCodeGetsTheCompilersDiagnosticAndNoList(): void
    {
        $workspace = $this->temporaryDirectory('audit denied');
        $this->package($workspace . '/binding', 'binding', self::library('binding'));
        $this->file($workspace . '/binding/src/Answer.doria', self::BINDING);
        $application = $workspace . '/application';
        $this->package(
            $application,
            'application',
            self::binary('application'),
            "[dependencies]\n\"acme/binding\" = { source = \"path\", path = \"../binding\" }",
            'unsafe = "deny"',
        );
        $this->file($application . '/src/application.doria', "function main(): void\n{\n    echo answer(41);\n}\n");
        $this->install($application);

        $allowed = $this->audit($application);
        self::assertSame(0, $allowed['exitCode'], $allowed['stderr']);
        self::assertStringStartsWith("acme/binding\n", $allowed['stdout']);

        $this->file($application . '/src/hidden.doria', "function hidden(): void\n{\n    unsafe {\n    }\n}\n");
        $denied = $this->audit($application);
        self::assertSame(1, $denied['exitCode']);
        self::assertSame('', $denied['stdout']);
        self::assertStringContainsString('Error[B0428]: Unsafe Code Could Not Be Listed', $denied['stderr']);
        self::assertStringContainsString('E0815', $denied['stderr']);
        self::assertStringContainsString('src/hidden.doria', $denied['stderr']);
    }

    public function testCoversWorkspaceMembersWithoutTheDevelopmentOfADependency(): void
    {
        $root = $this->temporaryDirectory('audit workspace');
        $this->file($root . '/Baton.toml', "manifest-version = 2\n[workspace]\nmembers = [\"packages/*\"]\n");
        $packages = $root . '/packages';
        $this->package(
            $packages . '/application',
            'application',
            self::binary('application'),
            "[dependencies]\n\"acme/support\" = { source = \"path\", path = \"../support\" }",
        );
        $this->file($packages . '/application/src/application.doria', "function main(): void\n{\n    support();\n}\n");
        $this->file(
            $packages . '/application/tests/ApplicationTest.doria',
            "#[Test]\nfunction applicationWorks(): void\n{\n    support();\n}\n",
        );
        $this->package(
            $packages . '/support',
            'support',
            self::library('support'),
            "[dev-dependencies]\n\"acme/fixtures\" = { source = \"path\", path = \"../fixtures\" }",
        );
        $this->file($packages . '/support/src/Support.doria', "function support(): void\n{\n    unsafe {\n    }\n}\n");
        $this->file($packages . '/support/tests/SupportTest.doria', "#[Test]\nfunction supportWorks(): void\n{\n    fixture();\n}\n");
        $this->package($packages . '/fixtures', 'fixtures', self::library('fixtures'));
        $this->file($packages . '/fixtures/src/Fixture.doria', "function fixture(): void\n{\n    unsafe {\n    }\n}\n");
        $this->install($root);

        $member = $this->audit($root, ['--package', 'acme/application']);
        self::assertSame(0, $member['exitCode'], $member['stderr']);
        self::assertStringContainsString("acme/support\n  src/Support.doria:3  unsafe context\n", $member['stdout']);
        self::assertStringNotContainsString("acme/fixtures", $member['stdout']);
        self::assertStringContainsString("  acme/support  1 development source\n", $member['stdout']);

        $all = $this->audit($root, ['--workspace']);
        self::assertSame(0, $all['exitCode'], $all['stderr']);
        self::assertStringContainsString("acme/fixtures\n  src/Fixture.doria:3  unsafe context\n", $all['stdout']);
        self::assertStringEndsWith("2 unsafe parts. Checked 5 sources in 3 packages.\n", $all['stdout']);

        $test = $this->runBaton(
            ['test', '--package', 'acme/application', '--offline', '--compiler', $this->compiler()],
            $root,
        );
        self::assertSame(0, $test['exitCode'], $test['stderr'] . $test['stdout']);
        self::assertStringContainsString('PASS applicationWorks', $test['stdout']);
    }

    public function testCoversGeneratedSourcesAndTheProcessorThatWritesThem(): void
    {
        $workspace = $this->temporaryDirectory('audit processor');
        $this->package($workspace . '/generator', 'generator', self::binary('generator'));
        $this->file($workspace . '/generator/src/generator.doria', $this->generator(
            'src/Generated.doria',
            "function generated(): void\n{\n    unsafe {\n    }\n}\n",
        ));
        $application = $workspace . '/application';
        $this->package(
            $application,
            'application',
            self::library('application'),
            "[processors]\n\"acme/generator\" = { source = \"path\", path = \"../generator\", "
                . 'binary = "generator", attributes = ["Generate"] }',
        );
        $this->file(
            $application . '/src/Generate.doria',
            "#[Attribute]\nclass Generate {}\n\n#[Generate]\nfunction marked(): void {}\n",
        );
        $this->install($application);

        $audit = $this->runBaton(
            ['audit', 'unsafe', '--compiler', $this->compiler()],
            $application,
        );

        self::assertSame(0, $audit['exitCode'], $audit['stderr']);
        self::assertStringContainsString(
            "acme/application\n  build/generated/acme/generator/main/src/Generated.doria:3  unsafe context\n",
            $audit['stdout'],
        );
        self::assertStringContainsString("acme/generator\n  src/generator.doria:3  unsafe context\n", $audit['stdout']);
        self::assertStringEndsWith("2 unsafe parts. Checked 3 sources in 2 packages.\n", $audit['stdout']);
    }

    /** A processor that answers every request with one generated source. */
    private function generator(string $path, string $contents): string
    {
        $request = json_encode([
            'schemaVersion' => 1,
            'edition' => '2026',
            'compilerRevision' => str_repeat('0', 40),
            'graphFingerprint' => '',
        ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        $offset = strrpos($request, '"');
        self::assertIsInt($offset);
        $response = json_encode([
            'schemaVersion' => 1,
            'graphFingerprint' => '@',
            'diagnostics' => [],
            'generatedSources' => [[
                'relativePath' => $path,
                'generatedFor' => 'main',
                'contents' => $contents,
                'contentHash' => hash('sha256', $contents),
            ]],
        ], JSON_THROW_ON_ERROR);
        [$before, $after] = explode('@', addcslashes($response, '\\"${'));
        $zeros = implode(', ', array_fill(0, 64, '0'));

        return <<<DORIA
function main(): void
{
    unsafe {
    }
    Bytes \$request = read_stdin_bytes();
    writable uint8[] \$fingerprint = [{$zeros}];
    for (writable int \$index = 0; \$index < 64; \$index++) {
        \$fingerprint[\$index] = \$request[\$index + {$offset}];
    }
    echo "{$before}";
    write_stdout_bytes(Bytes::fromArray(\$fingerprint));
    echo "{$after}";
}

DORIA;
    }

    /**
     * @param list<string> $options
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private function audit(string $root, array $options = []): array
    {
        return $this->runBaton(
            ['audit', 'unsafe', '--offline', '--compiler', $this->compiler(), ...$options],
            $root,
        );
    }

    private function install(string $root): void
    {
        $install = $this->runBaton(['install', '--offline'], $root);
        self::assertSame(0, $install['exitCode'], $install['stderr']);
    }

    private static function library(string $name): string
    {
        return "[targets.library]\nname = \"{$name}\"";
    }

    private static function binary(string $name): string
    {
        return "[[targets.binary]]\nname = \"{$name}\"\nentry = \"src/{$name}.doria\"";
    }

    private function package(
        string $root,
        string $name,
        string $targets,
        string $tables = '',
        string $setting = '',
    ): void {
        foreach (['/src', '/tests'] as $directory) {
            if (!is_dir($root . $directory)) {
                self::assertTrue(mkdir($root . $directory, 0o755, true));
            }
        }
        $this->file($root . '/Baton.toml', <<<TOML
manifest-version = 2
[package]
name = "acme/{$name}"
version = "1.0.0"
edition = "2026"
{$setting}
{$targets}
[autoload.namespaces]
"" = "src/"
[autoload-dev.namespaces]
"" = "tests/"
{$tables}
TOML);
    }

    private function file(string $path, string $contents): void
    {
        if (!is_dir(dirname($path))) {
            self::assertTrue(mkdir(dirname($path), 0o755, true));
        }
        self::assertNotFalse(file_put_contents($path, $contents));
    }
}
