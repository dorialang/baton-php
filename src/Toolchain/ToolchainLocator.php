<?php

declare(strict_types=1);

namespace Doria\Baton\Toolchain;

use Closure;
use Doria\Baton\Application;
use Doria\Baton\Compiler\CompilerAdapter;
use Doria\Baton\Diagnostics\BatonError;

/**
 * Resolves and validates `doriac` using the B5 discovery contract.
 *
 * Installed compiler sources always win. Callers may allow BATON_DORIAC and
 * PATH as lower-priority development fallbacks without letting either replace
 * the compiler shipped with Baton.
 */
final class ToolchainLocator
{
    private const IDENTITY_TIMEOUT_SECONDS = 10.0;

    private readonly string $batonExecutable;

    /** @var array<string, string> */
    private readonly array $environment;

    /** @var Closure(string): CompilerIdentity */
    private readonly Closure $identityProbe;

    /**
     * @param array<string, string>|null       $environment
     * @param Closure(string): CompilerIdentity|null $identityProbe
     */
    public function __construct(
        private readonly ?string $override = null,
        private readonly bool $allowDevelopmentFallbacks = false,
        ?string $batonExecutable = null,
        ?array $environment = null,
        private readonly ?Platform $host = null,
        ?Closure $identityProbe = null,
    ) {
        $runtimeArguments = $_SERVER['argv'] ?? null;
        $runtimeExecutable = is_array($runtimeArguments)
            && is_string($runtimeArguments[0] ?? null)
            ? $runtimeArguments[0]
            : 'baton';
        $this->environment = $environment ?? self::currentEnvironment();
        $this->batonExecutable = self::installedLauncher(
            $this->resolveBatonExecutable($batonExecutable ?? $runtimeExecutable)
        );
        $this->identityProbe = $identityProbe ?? static function (string $path): CompilerIdentity {
            $result = (new CompilerAdapter($path))->capture(
                ['--version', '--json'],
                timeoutSeconds: self::IDENTITY_TIMEOUT_SECONDS,
            );

            return CompilerIdentity::fromResult($result, $path);
        };
    }

    public function locate(): ToolchainSelection
    {
        $host = $this->host ?? Platform::host();

        if ($this->override !== null && trim($this->override) !== '') {
            return $this->select(
                $this->absolutePath(trim($this->override)),
                '--compiler development override',
                $host,
            );
        }

        $manifestPath = $this->installedManifestPath();
        if ($manifestPath !== null) {
            $manifest = ToolchainManifest::load($manifestPath);
            $manifest->assertCompatible(Application::VERSION, $host);
            $path = $this->requireExecutable(
                $manifest->compilerPath,
                'toolchain.json'
            );
            $manifest->verifyCompilerHash();
            $manifest->verifyLanguageServerHash();

            return $this->select($path, 'toolchain.json', $host, $manifest);
        }

        $besideBaton = dirname($this->batonExecutable)
            . DIRECTORY_SEPARATOR
            . $this->compilerExecutableName();
        if (is_file($besideBaton)) {
            return $this->select($besideBaton, 'compiler beside Baton', $host);
        }

        if ($this->allowDevelopmentFallbacks) {
            $fromEnvironment = $this->environment['BATON_DORIAC'] ?? '';
            if (trim($fromEnvironment) !== '') {
                return $this->select(
                    $this->absolutePath(trim($fromEnvironment)),
                    'BATON_DORIAC development override',
                    $host,
                );
            }

            $onPath = $this->searchPath($this->compilerExecutableName());
            if ($onPath !== null) {
                return $this->select($onPath, 'development PATH', $host);
            }
        }

        $developmentHelp = $this->allowDevelopmentFallbacks
            ? "No BATON_DORIAC override or doriac executable was found on the development PATH."
            : "This toolchain configuration does not allow BATON_DORIAC or PATH fallbacks.";

        // Two different readers reach this line. A user with an installed
        // toolchain needs to reinstall it; someone building the compiler needs
        // to point Baton at the artifact they just built. Naming only one of
        // those leaves the other guessing, so name both.
        throw new BatonError(
            'B0202',
            'Doria Compiler Not Found',
            "Baton could not find a compiler recorded in toolchain.json or beside:\n"
                . "    {$this->batonExecutable}\n\n{$developmentHelp}",
            $this->allowDevelopmentFallbacks
                ? [
                    'Point Baton at the compiler artifact you built, or put it on PATH:',
                ]
                : [
                    'Install a Doria toolchain, which ships Baton, doriac, doria-lsp, and',
                    'the private runtime together. To inspect what Baton can currently see:',
                ],
            $this->allowDevelopmentFallbacks
                ? ['baton run --compiler /absolute/path/to/doriac']
                : ['baton doctor'],
        );
    }

    private function select(
        string $path,
        string $source,
        Platform $host,
        ?ToolchainManifest $manifest = null,
    ): ToolchainSelection {
        $path = $this->requireExecutable($path, $source);
        $identity = ($this->identityProbe)($path);
        $identity->assertCompatible(Application::VERSION, $host, $path);

        return new ToolchainSelection($path, $source, $identity, $manifest);
    }

    private function installedManifestPath(): ?string
    {
        $candidates = [
            dirname(dirname($this->batonExecutable)) . DIRECTORY_SEPARATOR . 'toolchain.json',
        ];
        $resolved = realpath($this->batonExecutable);
        if ($resolved !== false) {
            $candidates[] = dirname(dirname($resolved)) . DIRECTORY_SEPARATOR . 'toolchain.json';
        }

        foreach (array_unique($candidates) as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function requireExecutable(string $path, string $source): string
    {
        if (!is_file($path) || !$this->isExecutable($path)) {
            throw new BatonError(
                'B0202',
                'Doria Compiler Not Found',
                "The compiler selected from {$source} is missing or not executable:\n"
                    . "    {$path}",
                ['Confirm which compiler Baton selected and whether it is still present:'],
                ['baton doctor'],
            );
        }
        if ($this->isDoriaSourceLauncher($path)) {
            throw new BatonError(
                'B0201',
                'Doria Source Launcher Is Not A Toolchain Component',
                "The compiler selected from {$source} is Doria's Cargo-backed source launcher:\n"
                    . "    {$path}\n\n"
                    . "This launcher runs Cargo from the Doria source tree on every call.\n"
                    . '`cargo build --release -p doriac` creates target/release/doriac, '
                    . 'but it does not install that executable or change which doriac Baton discovers.',
                [
                    'From a Doria source checkout, run '
                    . '`php scripts/refresh_development_toolchain.php --language-server '
                    . '/absolute/path/to/doria-language-server` to install compiled doriac and '
                    . 'doria-lsp artifacts into Cargo\'s install root.',
                    'For a compiler-only checkout, `cargo install --locked --force --path crates/doriac`',
                    'installs doriac there. Then remove or repoint the source-launcher symlink shown',
                    'above so `command -v doriac` resolves to the compiled Cargo installation.',
                    'Confirm the compiler Baton discovers after correcting the installation:',
                ],
                ['baton doctor'],
            );
        }

        return $path;
    }

    private function isDoriaSourceLauncher(string $path): bool
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }
        $prefix = fread($handle, 8192);
        fclose($handle);

        return is_string($prefix)
            && str_contains($prefix, 'Development launcher for `doriac` (cargo run from source).');
    }

    private function resolveBatonExecutable(string $path): string
    {
        if ($this->isAbsolute($path)) {
            return $path;
        }
        if (str_contains($path, '/') || str_contains($path, '\\')) {
            return $this->absolutePath($path);
        }

        return $this->searchPath($path) ?? $this->absolutePath($path);
    }

    /**
     * The public launcher runs `libexec/doria/baton.phar`, so that is the path
     * PHP reports for an installed Baton. The toolchain is laid out around the
     * launcher in `bin`.
     */
    private static function installedLauncher(string $path): string
    {
        if (!str_ends_with(str_replace('\\', '/', $path), '/libexec/doria/baton.phar')) {
            return $path;
        }

        return dirname($path, 3)
            . DIRECTORY_SEPARATOR . 'bin'
            . DIRECTORY_SEPARATOR . (PHP_OS_FAMILY === 'Windows' ? 'baton.cmd' : 'baton');
    }

    private function absolutePath(string $path): string
    {
        if ($this->isAbsolute($path)) {
            return $path;
        }

        return (getcwd() ?: '.') . DIRECTORY_SEPARATOR . $path;
    }

    private function isAbsolute(string $path): bool
    {
        return str_starts_with($path, '/')
            || str_starts_with($path, '\\')
            || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1;
    }

    private function searchPath(string $name): ?string
    {
        $pathEnvironment = $this->environment['PATH'] ?? '';
        if ($pathEnvironment === '') {
            return null;
        }

        foreach (explode(PATH_SEPARATOR, $pathEnvironment) as $directory) {
            if ($directory === '') {
                continue;
            }
            $candidate = $directory . DIRECTORY_SEPARATOR . $name;
            if (is_file($candidate) && $this->isExecutable($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function isExecutable(string $path): bool
    {
        return PHP_OS_FAMILY === 'Windows' || is_executable($path);
    }

    private function compilerExecutableName(): string
    {
        return PHP_OS_FAMILY === 'Windows' ? 'doriac.exe' : 'doriac';
    }

    /** @return array<string, string> */
    private static function currentEnvironment(): array
    {
        return getenv();
    }
}
