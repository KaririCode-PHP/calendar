<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Ics;

use KaririCode\Calendar\Configuration\CalendarLimits;
use KaririCode\Calendar\Exception\EmptyStreamException;
use KaririCode\Calendar\Exception\InvalidEncodingException;
use KaririCode\Calendar\Exception\LineTooLongException;
use KaririCode\Calendar\Exception\MalformedLineException;
use KaririCode\Calendar\Exception\StreamTooLargeException;

// ── Core: LineReader ─────────────────────────────────────────────────
// A stream of iCalendar text into its unfolded content lines.
// ─────────────────────────────────────────────────────────────────────

/**
 * Splits a stream into content lines (RFC 5545 §3.1). The stream is
 * UTF-8 without NUL bytes and no larger than the limit; a leading byte
 * order mark is dropped. Lines end in CRLF, or in a bare LF or CR as
 * many writers send; a line that begins with a space or a tab continues
 * the one before (folding), and blank lines are skipped. No unfolded line
 * may pass maxLineBytes.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $lines = (new LineReader($limits))->lines($stream); // [[1, 'BEGIN:VCALENDAR'], …]
 *
 * References: ADR-003; RFC 5545 §3.1, §3.1.4; ASVS 5.0 V2.2.1.
 *
 * @internal
 */
final readonly class LineReader
{
    public function __construct(private CalendarLimits $limits) {}

    /**
     * The unfolded lines, each with the number of the physical line it
     * starts on.
     *
     * @return list<array{int, string}>
     */
    public function lines(string $stream): array
    {
        [$lines, $current] = [[], null];

        foreach ($this->physical($stream) as $index => $text) {
            if ($text === '') {
                continue;
            }

            if ($text[0] === ' ' || $text[0] === "\t") {
                $current = self::fold(current: $current, physicalLine: $index + 1, text: $text);
            } else {
                if ($current !== null) {
                    $lines[] = $current;
                }

                $current = [$index + 1, $text];
            }

            if (strlen($current[1]) > $this->limits->maxLineBytes) {
                throw LineTooLongException::beyond($current[0], $this->limits->maxLineBytes);
            }
        }

        return $current === null ? $lines : [...$lines, $current];
    }

    /**
     * Continue the current line while retaining its physical start number.
     *
     * @param array{int, string}|null $current
     *
     * @return array{int, string}
     */
    private static function fold(?array $current, int $physicalLine, string $text): array
    {
        if ($current === null) {
            throw MalformedLineException::startsFolded($physicalLine);
        }

        return [$current[0], $current[1] . substr($text, 1)];
    }

    /**
     * The physical lines of a checked stream, without the byte order mark.
     *
     * @return list<string>
     */
    private function physical(string $stream): array
    {
        $this->check($stream);
        $lines = preg_split('/\r\n|\n|\r/', str_starts_with($stream, "\u{FEFF}") ? substr($stream, 3) : $stream);

        return $lines === false ? [] : $lines;
    }

    private function check(string $stream): void
    {
        if ($stream === '') {
            throw EmptyStreamException::noContent();
        }

        if (strlen($stream) > $this->limits->maxBytes) {
            throw StreamTooLargeException::beyond($this->limits->maxBytes);
        }

        if (str_contains($stream, "\0")) {
            throw InvalidEncodingException::holdsNul();
        }

        if (!mb_check_encoding($stream, 'UTF-8')) {
            throw InvalidEncodingException::notUtf8();
        }
    }
}
