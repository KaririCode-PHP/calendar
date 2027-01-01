<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Ics;

use Generator;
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
 *     foreach ((new LineReader($limits))->lines($stream) as $number => $text) { … } // 1 => 'BEGIN:VCALENDAR'
 *
 * References: ADR-003; RFC 5545 §3.1, §3.1.4; ASVS 5.0 V2.2.1.
 *
 * @internal
 */
final readonly class LineReader
{
    public function __construct(private CalendarLimits $limits) {}

    /**
     * The unfolded lines one by one, each under the number of the physical
     * line it starts on, without the byte order mark.
     *
     * @return Generator<int, string, mixed, void>
     */
    public function lines(string $stream): Generator
    {
        $this->check($stream);
        [$position, $number] = [str_starts_with($stream, "\u{FEFF}") ? 3 : 0, 0];
        [$text, $start] = [null, 0];

        while ($position < strlen($stream)) {
            $size = strcspn($stream, "\r\n", $position);
            $first = $stream[$position];
            ++$number;

            if ($first === ' ' || $first === "\t") {
                $text ??= throw MalformedLineException::startsFolded($number);
                $text .= substr($stream, $position + 1, $size - 1); // in place: a line can have a fold for each byte
            } elseif ($size > 0) {
                if ($text !== null) {
                    yield $start => $text;
                }

                [$text, $start] = [substr($stream, $position, $size), $number];
            }

            if ($text !== null && strlen($text) > $this->limits->maxLineBytes) {
                throw LineTooLongException::beyond($start, $this->limits->maxLineBytes);
            }

            $position += $size + self::breakAt($stream, $position + $size);
        }

        if ($text !== null) {
            yield $start => $text;
        }
    }

    /** The bytes of a line break: CRLF is one. */
    private static function breakAt(string $stream, int $position): int
    {
        return substr($stream, $position, 2) === "\r\n" ? 2 : 1;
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
