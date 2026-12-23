<?php

declare(strict_types=1);

namespace Doria\Baton\Diagnostics;

/** Makes text from packages and external tools safe to print in a terminal. */
final class TerminalText
{
    public static function singleLine(string $value): string
    {
        return self::escape($value, false);
    }

    /** Keeps line breaks and escapes every other control character. */
    public static function block(string $value): string
    {
        return self::escape($value, true);
    }

    private static function escape(string $value, bool $preserveNewlines): string
    {
        $safe = '';
        $length = strlen($value);
        for ($index = 0; $index < $length; ++$index) {
            $byte = ord($value[$index]);
            if ($byte === 10 && $preserveNewlines) {
                $safe .= "\n";
            } elseif ($byte < 32 || $byte === 127) {
                $safe .= sprintf('\\u%04x', $byte);
            } else {
                $safe .= $value[$index];
            }
        }

        return $safe;
    }
}
