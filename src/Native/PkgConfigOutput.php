<?php

declare(strict_types=1);

namespace Doria\Baton\Native;

use Doria\Baton\Diagnostics\BatonError;
use Doria\Baton\Diagnostics\TerminalText;
use Doria\Baton\Manifest\LinkName;
use Doria\Baton\Toolchain\OperatingSystem;

/**
 * Turns `pkg-config --libs` output into typed link inputs.
 *
 * Only library names, search paths, macOS frameworks, and library files have a
 * meaning in a build plan. Any other option is refused, so no package can hand
 * the linker an argument of its own.
 */
final readonly class PkgConfigOutput
{
    public function __construct(
        private string $library,
        private OperatingSystem $system,
    ) {
    }

    /** @return list<LinkInput> At least one of them links code. */
    public function inputs(PkgConfigResult $result): array
    {
        $tokens = $this->tokens($result);
        $inputs = [];
        for ($index = 0; $index < count($tokens); ++$index) {
            $token = $tokens[$index];
            // `-L` and `-framework` may take the next word as their value.
            if (in_array($token, ['-L', '-framework'], true) && isset($tokens[$index + 1])) {
                $value = $tokens[++$index];
                $input = $token === '-L' ? $this->searchPath($value) : $this->framework($value);
                $inputs[] = $input ?? throw $this->unsupported($result, "{$token} {$value}");
                continue;
            }
            $inputs[] = match (true) {
                str_starts_with($token, '-L') => $this->searchPath(substr($token, 2)),
                str_starts_with($token, '-l') => $this->named(LinkInputKind::Library, substr($token, 2)),
                default => $this->file($token),
            } ?? throw $this->unsupported($result, $token);
        }
        if (!array_any($inputs, static fn (LinkInput $input): bool => $input->kind->linksCode())) {
            throw new BatonError(
                'B0326',
                'pkg-config Names No Library',
                "pkg-config package `{$result->module}`, used by native library `{$this->library}`, names no "
                    . 'library to link.',
                ["Name the library itself in {$this->entry()}, such as `system = \"name\"`."],
            );
        }

        return $inputs;
    }

    private function searchPath(string $path): ?LinkInput
    {
        return $this->isSafeAbsolute($path) ? new LinkInput(LinkInputKind::SearchPath, $path) : null;
    }

    private function framework(string $name): ?LinkInput
    {
        return $this->system === OperatingSystem::MacOs ? $this->named(LinkInputKind::Framework, $name) : null;
    }

    private function named(LinkInputKind $kind, string $name): ?LinkInput
    {
        return LinkName::isValid($name) ? new LinkInput($kind, $name) : null;
    }

    private function file(string $token): ?LinkInput
    {
        return $this->isSafeAbsolute($token)
            && preg_match('/\.(?:a|so(?:\.[0-9]+)*|dylib|tbd|lib)$/D', $token) === 1
                ? new LinkInput(LinkInputKind::File, $token)
                : null;
    }

    private function isSafeAbsolute(string $path): bool
    {
        return SystemPath::isAbsolute($path, $this->system)
            && preg_match('/[\x00-\x1f\x7f]/', $path) === 0
            && preg_match('//u', $path) === 1;
    }

    /**
     * Splits the output as pkg-config quotes it: a backslash keeps the next
     * character, and quotes keep everything between them.
     *
     * @return list<string>
     */
    private function tokens(PkgConfigResult $result): array
    {
        $tokens = [];
        $token = null;
        $quote = null;
        $length = strlen($result->output);
        for ($index = 0; $index < $length; ++$index) {
            $character = $result->output[$index];
            if ($character === '\\' && $quote !== "'" && $index + 1 < $length) {
                $token .= $result->output[++$index];
            } elseif ($quote !== null) {
                if ($character === $quote) {
                    $quote = null;
                } else {
                    $token .= $character;
                }
            } elseif ($character === '"' || $character === "'") {
                $quote = $character;
                $token ??= '';
            } elseif (ctype_space($character)) {
                if ($token !== null) {
                    $tokens[] = $token;
                    $token = null;
                }
            } else {
                $token .= $character;
            }
        }
        if ($quote !== null) {
            throw $this->unsupported($result, $quote . $token);
        }
        if ($token !== null) {
            $tokens[] = $token;
        }

        return $tokens;
    }

    private function unsupported(PkgConfigResult $result, string $token): BatonError
    {
        $option = TerminalText::singleLine($token);

        return new BatonError(
            'B0325',
            'pkg-config Option Is Not Supported',
            "pkg-config package `{$result->module}`, used by native library `{$this->library}`, asks for `{$option}`. "
                . 'Baton accepts library names, absolute search paths, absolute library files, and macOS frameworks.',
            [
                "Name the library itself in {$this->entry()}, such as `system = \"name\"`, or as `library` with "
                    . '`search-paths` for a library that ships with the package. '
                    . 'This command shows everything the package asks for:',
            ],
            ["pkg-config --libs {$result->module}"],
        );
    }

    private function entry(): string
    {
        return "the `{$this->system->value}` entry of `[native-libraries.{$this->library}]`";
    }
}
