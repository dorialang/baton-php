<?php

declare(strict_types=1);

namespace Doria\Baton\Tests\Integration;

use Symfony\Component\Process\Process;

/** @phpstan-require-extends \Doria\Baton\Tests\TestCase */
trait UsesRealCompiler
{
    private function compiler(): string
    {
        $compiler = getenv('DORIA_COMPILER');
        if (!is_string($compiler) || $compiler === '') {
            self::markTestSkipped('Set DORIA_COMPILER to an explicit compiled doriac artifact.');
        }
        $canonical = realpath($compiler);
        self::assertIsString($canonical, 'DORIA_COMPILER must identify an existing compiled artifact.');
        self::assertTrue(is_executable($canonical), 'DORIA_COMPILER must be executable.');

        $identity = new Process([$canonical, '--version', '--json']);
        self::assertSame(0, $identity->run(), $identity->getErrorOutput());
        /** @var array{schema?: mixed, component?: mixed} $document */
        $document = json_decode($identity->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(1, $document['schema'] ?? null);
        self::assertSame('doriac', $document['component'] ?? null);

        return $canonical;
    }

    private function write(string $root, string $relative, string $contents): void
    {
        self::assertNotFalse(file_put_contents($root . '/' . $relative, $contents));
    }
}
