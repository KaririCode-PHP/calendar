<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Exception;

use KaririCode\Exception\ProtocolException;

// ── Exception: LineTooLongException ──────────────────────────────────
// A content line longer than the limit of CalendarLimits::$maxLineBytes
// once unfolded.
// ─────────────────────────────────────────────────────────────────────

/**
 * A content line longer than the limit of CalendarLimits::$maxLineBytes
 * once unfolded.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-007): family Protocol, code 4904 (CalendarCode::LineTooLong). Its
 * private constructor fixes the code; each named constructor states one
 * rule. It implements StreamRejectedException, so a catch of that name
 * takes it with the other failures of its block.
 *
 * Preconditions: built only by its named constructors; a message names
 * the rule and the limits of the package, never a value the stream or the
 * caller gave: what varies is typed data on the failure (E-047).
 *
 * Thread-safety: an exception is not shared.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Calendar\Configuration\CalendarLimits;
 * use KaririCode\Calendar\Core\Ics\IcsReader;
 * use KaririCode\Calendar\Exception\LineTooLongException;
 *
 * $ics = implode("\r\n", [
 *     'BEGIN:VCALENDAR',
 *     'VERSION:2.0',
 *     'PRODID:-//Acme//Planner//EN',
 * ]);
 * $ics .= "\r\nDESCRIPTION:" . str_repeat('x', 100);
 *
 * try {
 *     new IcsReader(new CalendarLimits(maxLineBytes: 64))->read($ics);
 * } catch (LineTooLongException $refused) {
 * }
 *
 * assert(isset($refused) && $refused->contentLine === 4 && $refused->limit === 64);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-006, ADR-007.
 *
 * @see https://www.rfc-editor.org/rfc/rfc5545#section-3.1
 *
 * @api
 */
final class LineTooLongException extends ProtocolException implements StreamRejectedException
{
    /** The number of the line, from 1. */
    public private(set) int $contentLine = 0;

    /** The most bytes a content line may take once unfolded. */
    public private(set) int $limit = 0;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: CalendarCode::LineTooLong, message: $message);
    }

    public static function beyond(int $line, int $limit): self
    {
        $failure = new self("Content line {$line} is longer than {$limit} bytes once unfolded.");
        $failure->contentLine = $line;
        $failure->limit = $limit;

        return $failure;
    }
}
