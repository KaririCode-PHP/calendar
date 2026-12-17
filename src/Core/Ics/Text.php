<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Ics;

// ── Core: Text ───────────────────────────────────────────────────────
// Escaping and folding for the text the writer sends.
// ─────────────────────────────────────────────────────────────────────

/**
 * The text rules of RFC 5545 for output: TEXT values escape the
 * backslash, ";", "," and new lines and drop other control characters
 * (§3.3.11); a parameter value with ";", ":" or "," goes in double quotes
 * and encodes a double quote, a caret and a new line with carets (RFC
 * 6868); a content line longer than 75 octets is folded, never inside a
 * UTF-8 character (§3.1).
 *
 * Preconditions: UTF-8 text.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     Text::escape("Room 1, floor 2"); // Room 1\, floor 2
 *
 * References: ADR-003; RFC 5545 §3.1, §3.3.11; RFC 6868.
 *
 * @internal
 */
final readonly class Text
{
    private const int OCTETS = 75;

    public static function escape(string $text): string
    {
        $plain = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', str_replace(["\r\n", "\r"], "\n", $text));

        return strtr($plain, ['\\' => '\\\\', ';' => '\;', ',' => '\,', "\n" => '\n']);
    }

    public static function parameter(string $value): string
    {
        $encoded = strtr((string) preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', str_replace(["\r\n", "\r"], "\n", $value)), ['^' => '^^', "\n" => '^n', '"' => "^'"]);

        return preg_match('/[;:,]/', $encoded) === 1 ? '"' . $encoded . '"' : $encoded;
    }

    /**
     * A content line folded into lines of at most 75 octets, joined by
     * CRLF and a space, never inside a UTF-8 character: the values that
     * reach a line are UTF-8, so each piece holds at least a character.
     */
    public static function fold(string $line): string
    {
        $parts = [];
        [$offset, $limit] = [0, self::OCTETS];

        while (strlen($line) - $offset > $limit) {
            $part = mb_strcut($line, $offset, $limit, 'UTF-8');
            $parts[] = $part;
            [$offset, $limit] = [$offset + strlen($part), self::OCTETS - 1];
        }

        return implode("\r\n ", [...$parts, substr($line, $offset)]);
    }
}
