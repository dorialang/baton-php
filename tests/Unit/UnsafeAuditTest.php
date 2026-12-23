<?php

declare(strict_types=1);

namespace Doria\Baton\Tests\Unit;

use Doria\Baton\Audit\UncompiledSources;
use Doria\Baton\Audit\UnsafeCodeReader;
use Doria\Baton\Audit\UnsafeFinding;
use Doria\Baton\Audit\UnsafeReport;
use Doria\Baton\Audit\UnsafeReportRenderer;
use Doria\Baton\Build\PlannedSource;
use Doria\Baton\Build\WrittenBuildPlan;
use Doria\Baton\Compiler\CompilerAdapter;
use Doria\Baton\Compiler\UnsafeFormKind;
use Doria\Baton\Diagnostics\BatonError;
use Doria\Baton\Tests\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;

final class UnsafeAuditTest extends TestCase
{
    private const SOURCE = "// é 漢字\r\nfunction run(): void\n{\n    unsafe {\n    }\n}\n";

    public function testFindsTheLineOfAByteOffsetAndRelaysWarnings(): void
    {
        $root = $this->temporaryDirectory('audit lines');
        $source = $this->source($root);
        $output = new BufferedOutput();

        $findings = $this->read($root, $source, $this->document(strlen(self::SOURCE)), $output);

        self::assertEquals([new UnsafeFinding(
            'app',
            'src/run.doria',
            4,
            (int) strpos(self::SOURCE, 'unsafe'),
            UnsafeFormKind::UnsafeContext,
            null,
        )], array_values($findings));
        self::assertSame("a warning\n", $output->fetch());
    }

    public function testRefusesASourceThatChangedOrDoesNotBelongToTheProgram(): void
    {
        $root = $this->temporaryDirectory('audit changed');
        $source = $this->source($root);
        try {
            $this->read($root, $source, $this->document(strlen(self::SOURCE) + 1), new BufferedOutput());
            self::fail('A source of another length must be refused.');
        } catch (BatonError $error) {
            self::assertSame('B0429', $error->diagnosticCode);
            self::assertSame(['baton audit unsafe'], $error->run);
        }

        $document = $this->document(strlen(self::SOURCE));
        foreach ([[], ['local/app:src/run.doria' => new PlannedSource('local/other', 'src/run.doria', $source->file)]] as $sources) {
            try {
                $this->reader($root, $document, new BufferedOutput())->read([], $root, $sources, []);
                self::fail('A source outside the program must be refused.');
            } catch (BatonError $error) {
                self::assertSame('B0420', $error->diagnosticCode);
            }
        }
    }

    public function testOrdersFindingsByPackageFileAndPosition(): void
    {
        $finding = static fn (string $package, string $path, int $offset): UnsafeFinding => new UnsafeFinding(
            $package,
            $path,
            1,
            $offset,
            UnsafeFormKind::UnsafeContext,
            null,
        );
        $ordered = [
            $finding('acme/app', 'src/a.doria', 9),
            $finding('acme/app', 'src/a.doria', 10),
            $finding('acme/app', 'src/b.doria', 1),
            $finding('acme/lib', 'src/a.doria', 0),
        ];
        $shuffled = [$ordered[3], $ordered[1], $ordered[2], $ordered[0]];
        usort($shuffled, static fn (UnsafeFinding $left, UnsafeFinding $right): int => $left->compare($right));

        self::assertSame($ordered, $shuffled);
    }

    public function testRendersFindingsNamesAndTheSourcesItDidNotCheck(): void
    {
        $output = new BufferedOutput();
        (new UnsafeReportRenderer())->render(new UnsafeReport(
            [
                new UnsafeFinding('acme/app', "src/<info>\e[31m.doria", 3, 20, UnsafeFormKind::ForeignAggregate, 'ZStream'),
                new UnsafeFinding('acme/app', 'src/z.doria', 12, 90, UnsafeFormKind::UnsafeContext, null),
                new UnsafeFinding('acme/app', 'src/z.doria', 20, 99, UnsafeFormKind::CCallableFunction, 'release'),
            ],
            4,
            2,
            [new UncompiledSources('acme/app', 1, 0), new UncompiledSources('acme/lib', 2, 3)],
        ), $output);

        self::assertSame(<<<'TEXT'
acme/app
  src/<info>\u001b[31m.doria:3  C struct or union    ZStream
  src/z.doria:12                unsafe context
  src/z.doria:20                function C can call  release

3 unsafe parts. Checked 4 sources in 2 packages.

Not checked, because no audited target compiles these sources:
  acme/app  1 binary entry
  acme/lib  2 binary entries, 3 development sources

TEXT, str_replace(PHP_EOL, "\n", $output->fetch()));
    }

    public function testAWrittenBuildPlanNamesTheFileOfEachSource(): void
    {
        $plan = new WrittenBuildPlan('/project/build-plan.json', '', json_encode(['packages' => [[
            'identity' => 'local/app',
            'root' => '/project',
            'sources' => [['identity' => 'local/app:src/run.doria', 'path' => 'src/run.doria']],
        ]]], JSON_THROW_ON_ERROR));

        self::assertEquals(['local/app:src/run.doria' => new PlannedSource(
            'local/app',
            'src/run.doria',
            '/project' . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'run.doria',
        )], $plan->sources());
    }

    private function source(string $root): PlannedSource
    {
        self::assertTrue(mkdir($root . '/src'));
        self::assertNotFalse(file_put_contents($root . '/src/run.doria', self::SOURCE));

        return new PlannedSource('local/app', 'src/run.doria', $root . '/src/run.doria');
    }

    /** @return array<string, UnsafeFinding> */
    private function read(string $root, PlannedSource $source, string $document, BufferedOutput $output): array
    {
        return $this->reader($root, $document, $output)->read(
            [],
            $root,
            ['local/app:src/run.doria' => $source],
            ['local/app' => 'app'],
        );
    }

    /** PHP stands in for the compiler and runs `metadata`, the compiler's first argument, as a script. */
    private function reader(string $root, string $document, BufferedOutput $output): UnsafeCodeReader
    {
        self::assertNotFalse(file_put_contents($root . '/document.json', $document));
        self::assertNotFalse(file_put_contents(
            $root . '/metadata',
            "<?php fwrite(STDERR, \"a warning\\n\"); readfile('document.json');",
        ));

        return new UnsafeCodeReader(new CompilerAdapter(PHP_BINARY), $output);
    }

    private function document(int $byteLength): string
    {
        $start = (int) strpos(self::SOURCE, 'unsafe');

        return json_encode([
            'schemaVersion' => 4,
            'edition' => '2026',
            'compilerRevision' => 'compiler-revision',
            'graphFingerprint' => str_repeat('a', 64),
            'selectedTarget' => ['package' => 'local/app', 'kind' => 'library', 'entrySource' => null],
            'packages' => [['identity' => 'local/app']],
            'sources' => [[
                'identity' => 'local/app:src/run.doria',
                'package' => 'local/app',
                'displayPath' => 'local/app:src/run.doria',
                'byteLength' => $byteLength,
            ]],
            'attributeClasses' => [],
            'applications' => [],
            'callables' => [],
            'testSuites' => [],
            'tests' => [],
            'unsafeForms' => [[
                'kind' => 'unsafeContext',
                'name' => null,
                'package' => 'local/app',
                'source' => 'local/app:src/run.doria',
                'location' => [
                    'source' => 'local/app:src/run.doria',
                    'displayPath' => 'local/app:src/run.doria',
                    'byteStart' => $start,
                    'byteEnd' => $start + 6,
                ],
            ]],
        ], JSON_THROW_ON_ERROR);
    }
}
