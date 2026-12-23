<?php

declare(strict_types=1);

namespace Doria\Baton\Native;

use Doria\Baton\Diagnostics\BatonError;
use Doria\Baton\Diagnostics\TerminalText;
use Doria\Baton\Process\BoundedProcessRunner;
use Doria\Baton\Toolchain\OperatingSystem;
use Symfony\Component\Process\ExecutableFinder;

/** Asks the system's pkg-config how to link a library. */
final readonly class PkgConfig
{
    private const TIMEOUT_SECONDS = 30.0;
    private const OUTPUT_LIMIT = 1_048_576;

    private ?string $executable;

    public function __construct(?string $executable = null)
    {
        $this->executable = $executable ?? (new ExecutableFinder())->find('pkg-config');
    }

    public function executable(): ?string
    {
        return $this->executable;
    }

    public function version(): ?string
    {
        if ($this->executable === null) {
            return null;
        }
        $result = (new BoundedProcessRunner())->run(
            [$this->executable, '--version'],
            sys_get_temp_dir(),
            null,
            null,
            self::TIMEOUT_SECONDS,
            self::OUTPUT_LIMIT,
            self::OUTPUT_LIMIT,
        );

        return $result->exitCode === 0 ? TerminalText::singleLine(trim($result->stdout)) : null;
    }

    /** @param string $module A name {@see \Doria\Baton\Manifest\LinkName} accepts, so never an option. */
    public function query(
        string $module,
        string $library,
        string $workingDirectory,
        OperatingSystem $system,
    ): PkgConfigResult {
        if ($this->executable === null) {
            throw new BatonError(
                'B0323',
                'pkg-config Is Not Installed',
                "Native library `{$library}` is found through pkg-config, and no `pkg-config` command is on PATH.",
                [self::installHelp($system)],
            );
        }

        return new PkgConfigResult(
            $module,
            trim($this->run('--modversion', $module, $library, $workingDirectory)),
            $this->run('--libs', $module, $library, $workingDirectory),
        );
    }

    private function run(string $option, string $module, string $library, string $workingDirectory): string
    {
        $executable = $this->executable ?? throw new \LogicException('pkg-config must be located first.');
        $result = (new BoundedProcessRunner())->run(
            [$executable, $option, $module],
            $workingDirectory,
            null,
            null,
            self::TIMEOUT_SECONDS,
            self::OUTPUT_LIMIT,
            self::OUTPUT_LIMIT,
        );
        if ($result->timedOut || $result->outputLimitStream !== null || $result->signaled) {
            throw new BatonError(
                'B0324',
                'pkg-config Did Not Answer',
                "`pkg-config {$option} {$module}`, run for native library `{$library}`, was stopped because "
                    . ($result->timedOut ? 'it took too long.' : 'it did not end normally.'),
                ['Check what the command prints on its own:'],
                ["pkg-config {$option} {$module}"],
            );
        }
        if ($result->exitCode !== 0) {
            $detail = TerminalText::block(str_replace("\r\n", "\n", trim($result->stderr)));
            throw new BatonError(
                'B0324',
                'pkg-config Does Not Know The Library',
                "Native library `{$library}` needs the pkg-config package `{$module}`, which was not found."
                    . ($detail === '' ? '' : "\n\n{$detail}"),
                [
                    "Install the development package that provides `{$module}.pc`. If it is installed in a "
                        . 'folder of its own, add the folder that holds the file to PKG_CONFIG_PATH. '
                        . 'This command succeeds once pkg-config finds it:',
                ],
                ["pkg-config --modversion {$module}"],
            );
        }

        return $result->stdout;
    }

    private static function installHelp(OperatingSystem $system): string
    {
        return match ($system) {
            OperatingSystem::Linux => 'Install it with your package manager: `sudo apt-get install pkg-config` on '
                . 'Debian and Ubuntu, or `sudo dnf install pkgconf-pkg-config` on Fedora.',
            OperatingSystem::MacOs => 'Install it with Homebrew: `brew install pkgconf`.',
            OperatingSystem::Windows => 'Install a pkg-config program and add its folder to PATH, or ship the '
                . 'library with the package and name it with `library` and `search-paths`.',
        };
    }
}
