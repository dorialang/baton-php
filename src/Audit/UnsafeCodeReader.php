<?php

declare(strict_types=1);

namespace Doria\Baton\Audit;

use Doria\Baton\Build\PlannedSource;
use Doria\Baton\Compiler\CompilerAdapter;
use Doria\Baton\Compiler\CompilerResult;
use Doria\Baton\Compiler\MetadataDocumentV4;
use Doria\Baton\Compiler\MetadataReader;
use Doria\Baton\Diagnostics\BatonError;
use Symfony\Component\Console\Output\OutputInterface;

/** Asks the compiler for the unsafe code of one program and finds the line of each piece. */
final readonly class UnsafeCodeReader
{
    private const UNSUPPORTED_SCHEMA = 'unsupported metadata schema version';

    public function __construct(
        private CompilerAdapter $compiler,
        private OutputInterface $output,
    ) {
    }

    /**
     * @param list<string> $program The compiler arguments that name the program.
     * @param array<string, PlannedSource> $sources The program's sources, keyed by source identity.
     * @param array<string, string> $packageNames Manifest names, keyed by compiler package identity.
     * @return array<string, UnsafeFinding> Keyed by source identity, position and kind.
     */
    public function read(array $program, string $workingDirectory, array $sources, array $packageNames): array
    {
        $result = $this->compiler->capture(
            ['metadata', '--schema-version', '4', ...$program],
            $workingDirectory,
        );
        if (!$result->succeeded()) {
            throw $this->failure($result);
        }
        $result->relayDiagnostics($this->output);
        $document = (new MetadataReader())->schema4($result->stdout);

        $findings = [];
        $contents = [];
        foreach ($document->unsafeForms as $form) {
            $source = $sources[$form->source] ?? null;
            if ($source === null || $source->package !== $form->package) {
                throw new BatonError(
                    'B0420',
                    'Compiler Metadata Is Invalid',
                    "The compiler reported unsafe code in `{$form->source}`, which is not a source of this program.",
                );
            }
            $contents[$form->source] ??= $this->contents($source, $form->source, $document);
            $start = $form->location->byteStart;
            $findings["{$form->source}\0{$start}\0{$form->kind->value}"] = new UnsafeFinding(
                $packageNames[$form->package] ?? $form->package,
                $source->path,
                substr_count($contents[$form->source], "\n", 0, $start) + 1,
                $start,
                $form->kind,
                $form->name,
            );
        }

        return $findings;
    }

    /** The source the compiler read, so that its byte positions fit the text. */
    private function contents(PlannedSource $source, string $identity, MetadataDocumentV4 $document): string
    {
        $contents = @file_get_contents($source->file);
        if (!is_string($contents) || strlen($contents) !== $document->sourceLength($identity)) {
            throw new BatonError(
                'B0429',
                'Source Changed During The Audit',
                "The file is no longer the one the compiler read:\n    {$source->file}",
                ['List the unsafe code again:'],
                ['baton audit unsafe'],
            );
        }

        return $contents;
    }

    private function failure(CompilerResult $result): BatonError
    {
        if (str_contains($result->stderr, self::UNSUPPORTED_SCHEMA)) {
            return new BatonError(
                'B0427',
                'Compiler Does Not Report Unsafe Code',
                "The compiler at:\n    {$this->compiler->path()}\n"
                    . 'is too old to list unsafe code.',
                [
                    'Install a newer Doria toolchain, or select a newer compiler with',
                    '`--compiler <path>`. To see which compiler Baton uses:',
                ],
                ['baton doctor'],
            );
        }

        return new BatonError(
            'B0428',
            'Unsafe Code Could Not Be Listed',
            trim($result->stderr) ?: 'doriac metadata failed without a message.',
        );
    }
}
