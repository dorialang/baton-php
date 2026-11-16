<?php

declare(strict_types=1);

namespace Doria\Baton\Compiler;

use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** The captured result of a compiler invocation. */
final class CompilerResult
{
    public function __construct(
        public readonly int $exitCode,
        public readonly string $stdout,
        public readonly string $stderr,
    ) {
    }

    public function succeeded(): bool
    {
        return $this->exitCode === 0;
    }

    /**
     * Show the compiler's diagnostics to the user on the error stream. A
     * successful compilation can still report warnings, and Baton reads only
     * stdout, so a captured run that succeeds relays its stderr unchanged.
     */
    public function relayDiagnostics(OutputInterface $output): void
    {
        if ($this->stderr === '') {
            return;
        }
        $stream = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $stream->write($this->stderr, false, OutputInterface::OUTPUT_RAW);
    }
}
