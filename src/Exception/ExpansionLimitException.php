<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Exception;

use KaririCode\Exception\ResourceExhaustedException;

// ── Exception: ExpansionLimitException ───────────────────────────────
// An expansion over its budget.
// ─────────────────────────────────────────────────────────────────────

/**
 * Expanding a recurrence would return more occurrences than the limit, or
 * would take more steps than the budget to reach the window: a rule that
 * never matches, a FREQ=SECONDLY over years. The expansion stops before it
 * costs more.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-007): family ResourceExhausted, code 4921
 * (CalendarCode::ExpansionLimit). Its private constructor fixes the code;
 * each named constructor states one rule.
 *
 * Preconditions: built only by its named constructors; a message names
 * the rule and the limits of the package, never a value the stream or the
 * caller gave: what varies is typed data on the failure (E-047).
 *
 * Thread-safety: an exception is not shared.
 *
 * Side effects: none.
 *
 * Example: a window of a century over FREQ=MINUTELY with maxOccurrences
 * 10000 throws occurrences(10000). FREQ=SECONDLY;BYMONTH=2;BYMONTHDAY=30
 * throws iterations(2000000).
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-002; ADR-006, ADR-007.
 *
 * @see https://www.rfc-editor.org/rfc/rfc5545#section-3.3.10
 *
 * @api
 */
final class ExpansionLimitException extends ResourceExhaustedException implements CalendarException
{
    /** The budget the expansion would exceed: occurrences, or steps. */
    public private(set) int $limit = 0;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: CalendarCode::ExpansionLimit, message: $message);
    }

    public static function occurrences(int $limit): self
    {
        $failure = new self("The expansion would return more than {$limit} occurrences; ask for a shorter window.");
        $failure->limit = $limit;

        return $failure;
    }

    public static function iterations(int $limit): self
    {
        $failure = new self("The recurrence rule needed more than {$limit} steps to reach the window; it is refused rather than followed.");
        $failure->limit = $limit;

        return $failure;
    }
}
