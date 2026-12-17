<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Exception;

use KaririCode\Exception\ProtocolException;

// ── Exception: StreamRejectedException ───────────────────────────────
// An iCalendar stream the reader cannot read.
// ─────────────────────────────────────────────────────────────────────

/**
 * The stream is not an iCalendar object the package reads: empty, too
 * large, not UTF-8, with a content line out of the grammar of RFC 5545
 * §3.1, components that do not close, a required property missing or a
 * value that does not parse. Nothing of it was returned.
 *
 * Preconditions: none.
 *
 * Thread-safety: an exception is not shared.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     throw StreamRejectedException::tooLarge(4194304);
 *
 * References: ADR-003; ADR-006; RFC 5545 §3.1, §3.6; ASVS 5.0 V2.2.1.
 *
 * @api
 */
final class StreamRejectedException extends ProtocolException implements CalendarException
{
    private function __construct(CalendarCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function empty(): self
    {
        return new self(CalendarCode::EmptyStream, 'The iCalendar stream is empty.');
    }

    public static function tooLarge(int $limit): self
    {
        return new self(CalendarCode::StreamTooLarge, "The iCalendar stream is larger than {$limit} bytes.");
    }

    public static function encoding(): self
    {
        return new self(CalendarCode::InvalidEncoding, 'The iCalendar stream must be UTF-8 without NUL bytes (RFC 5545 §3.1.4).');
    }

    public static function malformedLine(int $line, string $rule): self
    {
        return new self(CalendarCode::MalformedLine, "Content line {$line} is malformed: {$rule}.");
    }

    public static function lineTooLong(int $line, int $limit): self
    {
        return new self(CalendarCode::LineTooLong, "Content line {$line} is longer than {$limit} bytes once unfolded.");
    }

    public static function unbalanced(int $line, string $rule): self
    {
        return new self(CalendarCode::UnbalancedComponent, "Line {$line}: {$rule}.");
    }

    public static function tooManyComponents(int $limit): self
    {
        return new self(CalendarCode::TooManyComponents, "The iCalendar stream holds more than {$limit} components.");
    }

    public static function nestingTooDeep(int $line, int $limit): self
    {
        return new self(CalendarCode::NestingTooDeep, "Line {$line}: components nest deeper than {$limit}.");
    }

    public static function missingProperty(string $property, string $component): self
    {
        return new self(CalendarCode::MissingProperty, self::quote($component) . ' must carry ' . self::quote($property) . '.');
    }

    public static function duplicateProperty(string $property, string $component): self
    {
        return new self(CalendarCode::DuplicateProperty, self::quote($component) . ' carries ' . self::quote($property) . ' more than once.');
    }

    public static function invalidValue(string $property, string $reason): self
    {
        return new self(CalendarCode::InvalidPropertyValue, 'The value of ' . self::quote($property) . " is not valid: {$reason}.");
    }

    public static function unsupportedVersion(string $version): self
    {
        return new self(CalendarCode::UnsupportedVersion, 'The calendar has VERSION ' . self::quote($version) . '; only "2.0" (RFC 5545) is read.');
    }

    public static function unsupported(string $feature): self
    {
        return new self(CalendarCode::UnsupportedFeature, "The stream uses {$feature}, which the package does not read.");
    }

    public static function notACalendar(): self
    {
        return new self(CalendarCode::NotACalendar, 'The stream is not one VCALENDAR object.');
    }
}
