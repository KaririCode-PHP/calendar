<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Exception;

use KaririCode\Exception\ProtocolException;

// ── Exception: MalformedLineException ────────────────────────────────
// A content line that breaks the grammar of RFC 5545 §3.1.
// ─────────────────────────────────────────────────────────────────────

/**
 * A content line that breaks the grammar of RFC 5545 §3.1.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-007): family Protocol, code 4903 (CalendarCode::MalformedLine). Its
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
 * use KaririCode\Calendar\Core\Ics\IcsReader;
 * use KaririCode\Calendar\Exception\MalformedLineException;
 *
 * $ics = implode("\r\n", [
 *     'BEGIN:VCALENDAR',
 *     'VERSION:2.0',
 *     'PRODID:-//Acme//Planner//EN',
 *     'SUMMARY',
 *     'END:VCALENDAR',
 * ]);
 *
 * try {
 *     new IcsReader()->read($ics);
 * } catch (MalformedLineException $refused) {
 * }
 *
 * assert(isset($refused) && $refused->contentLine === 4 && $refused->column === 8);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-006, ADR-007.
 *
 * @see https://www.rfc-editor.org/rfc/rfc5545#section-3.1
 *
 * @api
 */
final class MalformedLineException extends ProtocolException implements StreamRejectedException
{
    /** The number of the line, from 1; a folded line has the number of its first physical line. */
    public private(set) int $contentLine = 0;

    /** The column, from 1, where the grammar broke; null when the rule names none. */
    public private(set) ?int $column = null;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: CalendarCode::MalformedLine, message: $message);
    }

    public static function startsFolded(int $line): self
    {
        $failure = new self("Content line {$line} is malformed: the stream starts with a folded line.");
        $failure->contentLine = $line;

        return $failure;
    }

    public static function controlCharacter(int $line): self
    {
        $failure = new self("Content line {$line} is malformed: its value holds a control character.");
        $failure->contentLine = $line;

        return $failure;
    }

    public static function nameExpected(int $line, int $column): self
    {
        $failure = new self("Content line {$line} is malformed: a name of letters, digits and \"-\" was expected at column {$column}.");
        $failure->contentLine = $line;
        $failure->column = $column;

        return $failure;
    }

    public static function equalsExpected(int $line, int $column): self
    {
        $failure = new self("Content line {$line} is malformed: \"=\" was expected at column {$column}.");
        $failure->contentLine = $line;
        $failure->column = $column;

        return $failure;
    }

    public static function colonExpected(int $line, int $column): self
    {
        $failure = new self("Content line {$line} is malformed: \":\" was expected at column {$column}.");
        $failure->contentLine = $line;
        $failure->column = $column;

        return $failure;
    }

    public static function componentNameExpected(int $line): self
    {
        $failure = new self("Content line {$line} is malformed: BEGIN names a component of letters, digits and \"-\".");
        $failure->contentLine = $line;

        return $failure;
    }
}
