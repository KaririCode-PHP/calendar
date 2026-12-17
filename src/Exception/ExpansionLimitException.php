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
 * Preconditions: none.
 *
 * Thread-safety: an exception is not shared.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     throw ExpansionLimitException::occurrences(10000);
 *
 * References: ADR-002; ADR-006.
 *
 * @api
 */
final class ExpansionLimitException extends ResourceExhaustedException implements CalendarException
{
    private function __construct(CalendarCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function occurrences(int $limit): self
    {
        return new self(CalendarCode::ExpansionLimit, "The expansion would return more than {$limit} occurrences; ask for a shorter window.");
    }

    public static function iterations(int $limit): self
    {
        return new self(CalendarCode::ExpansionLimit, "The recurrence rule needed more than {$limit} steps to reach the window; it is refused rather than followed.");
    }
}
