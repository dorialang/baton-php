<?php

declare(strict_types=1);

namespace Doria\Baton;

use Doria\Baton\Commands\BuildCommand;
use Doria\Baton\Commands\CheckCommand;
use Doria\Baton\Commands\DoctorCommand;
use Doria\Baton\Commands\FetchCommand;
use Doria\Baton\Commands\InstallCommand;
use Doria\Baton\Commands\AddCommand;
use Doria\Baton\Commands\RemoveCommand;
use Doria\Baton\Commands\ProjectCommand;
use Doria\Baton\Commands\TestCommand;
use Doria\Baton\Commands\TreeCommand;
use Doria\Baton\Commands\WhyCommand;
use Doria\Baton\Commands\UpdateCommand;
use Doria\Baton\Commands\NewCommand;
use Doria\Baton\Commands\RunCommand;
use Doria\Baton\Commands\StageGatedCommand;
use Doria\Baton\Commands\VersionCommand;
use Doria\Baton\Diagnostics\BatonError;
use Symfony\Component\Console\Application as SymfonyApplication;

/**
 * Builds the Baton CLI and freezes the bootstrap command boundary (plan B0).
 *
 * Available commands map to compiler capabilities that already exist. Commands
 * reserved for later stages are still *recognized* — they emit a stage-aware
 * diagnostic instead of an "unknown command" error, so the accepted language and
 * package design are never approximated by a temporary convention.
 */
final class Application
{
    /** Toolchain CalVer (zero-padded month), distinct from a package SemVer. */
    public const VERSION = '2026.03.1-canary';

    public static function create(): SymfonyApplication
    {
        $application = new SymfonyApplication('baton', self::VERSION);
        $definition = $application->getDefinition();
        $options = $definition->getOptions();
        unset($options['version']);
        $definition->setOptions($options);

        $application->addCommands([
            new NewCommand(),
            new CheckCommand(),
            new BuildCommand(),
            new RunCommand(),
            new DoctorCommand(),
            new VersionCommand(),
            new InstallCommand(),
            new AddCommand(),
            new RemoveCommand(),
            new UpdateCommand(),
            new FetchCommand(),
            new TreeCommand(),
            new WhyCommand(),
            new ProjectCommand(),
            new TestCommand(),
        ]);

        $application->addCommands(self::stageGatedCommands());

        return $application;
    }

    /**
     * Commands recognized by the frozen boundary but not yet available in this
     * bootstrap build. Each returns a Baton diagnostic rather than executing.
     *
     * @return list<StageGatedCommand>
     */
    private static function stageGatedCommands(): array
    {
        $stage33 = static fn (string $name, string $reason): BatonError => new BatonError(
            'B0102',
            "`baton {$name}` Is Not Available in This Toolchain",
            $reason
        );

        return [
            // Deliberately outside the completed Stage 33 product contract.
            new StageGatedCommand('publish', 'Publish the package', $stage33(
                'publish',
                "Publishing requires a later package-distribution and security decision."
            )),
            new StageGatedCommand('bench', 'Run project benchmarks', $stage33(
                'bench',
                "Benchmark orchestration is reserved for a later stage."
            )),
            // The inventory is compiler metadata, which `doriac` does not offer yet.
            new StageGatedCommand('audit', 'List the unsafe code of a project and its dependencies', $stage33(
                'audit unsafe',
                'The list of unsafe code comes from the compiler, and this compiler does not report it. '
                    . 'To keep unsafe code out of a package, set `unsafe = "deny"` in the `[package]` table '
                    . 'of its Baton.toml.'
            )),
        ];
    }
}
