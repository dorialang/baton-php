<?php

declare(strict_types=1);

namespace Doria\Baton\Tests\Unit;

use Doria\Baton\Compiler\CompilerResult;
use Doria\Baton\Tests\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\ConsoleOutput;

final class CompilerResultTest extends TestCase
{
    public function testASuccessfulRunRelaysItsWarningsToTheErrorStreamUnchanged(): void
    {
        $output = new ConsoleOutput();
        $errors = new BufferedOutput();
        $output->setErrorOutput($errors);
        // Console markup in a diagnostic is text, not formatting.
        $warning = "warning[E0646]: unused capture <info>\$x</info>\n";

        (new CompilerResult(0, '{"schema":3}', $warning))->relayDiagnostics($output);

        self::assertSame($warning, $errors->fetch());
    }

    public function testOutputWithoutAnErrorStreamReceivesTheDiagnostics(): void
    {
        $output = new BufferedOutput();

        (new CompilerResult(0, '', "warning: unused\n"))->relayDiagnostics($output);
        (new CompilerResult(0, 'stdout is for Baton', ''))->relayDiagnostics($output);

        self::assertSame("warning: unused\n", $output->fetch());
    }
}
