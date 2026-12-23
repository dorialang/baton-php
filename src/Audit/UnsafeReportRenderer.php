<?php

declare(strict_types=1);

namespace Doria\Baton\Audit;

use Doria\Baton\Diagnostics\TerminalText;
use Symfony\Component\Console\Helper\Helper;
use Symfony\Component\Console\Output\OutputInterface;

final class UnsafeReportRenderer
{
    public function render(UnsafeReport $report, OutputInterface $output): void
    {
        $packages = [];
        foreach ($report->findings as $finding) {
            $packages[$finding->package][] = $finding;
        }
        foreach ($packages as $package => $findings) {
            $this->line($output, $package);
            $this->findings($findings, $output);
            $this->line($output, '');
        }

        $count = count($report->findings);
        $this->line(
            $output,
            ($count === 0 ? 'No unsafe code.' : $this->count($count, 'unsafe part') . '.')
                . " Checked {$this->count($report->sources, 'source')} in {$this->count($report->packages, 'package')}.",
        );
        if ($report->uncompiled === []) {
            return;
        }
        $this->line($output, '');
        $this->line($output, 'Not checked, because no audited target compiles these sources:');
        foreach ($report->uncompiled as $uncompiled) {
            $this->line($output, "  {$uncompiled->package}  " . implode(', ', array_filter([
                $uncompiled->programEntries === 0
                    ? null
                    : $this->count($uncompiled->programEntries, 'binary entry', 'binary entries'),
                $uncompiled->developmentSources === 0
                    ? null
                    : $this->count($uncompiled->developmentSources, 'development source'),
            ])));
        }
    }

    /** @param non-empty-list<UnsafeFinding> $findings */
    private function findings(array $findings, OutputInterface $output): void
    {
        $rows = array_map(static fn (UnsafeFinding $finding): array => [
            TerminalText::singleLine("{$finding->path}:{$finding->line}"),
            $finding->kind->label(),
            $finding->name ?? '',
        ], $findings);
        $places = max(array_map(static fn (array $row): int => Helper::width($row[0]), $rows));
        $kinds = max(array_map(static fn (array $row): int => Helper::width($row[1]), $rows));
        foreach ($rows as [$place, $kind, $name]) {
            $this->line($output, rtrim(
                '  ' . $place . str_repeat(' ', $places - Helper::width($place) + 2)
                    . $kind . str_repeat(' ', $kinds - Helper::width($kind) + 2)
                    . $name,
            ));
        }
    }

    private function count(int $count, string $singular, ?string $plural = null): string
    {
        return $count . ' ' . ($count === 1 ? $singular : $plural ?? $singular . 's');
    }

    /** Package text is printed as it is, without console formatting tags. */
    private function line(OutputInterface $output, string $line): void
    {
        $output->writeln(TerminalText::singleLine($line), OutputInterface::OUTPUT_RAW);
    }
}
