<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Exception;

use KaririCode\Exception\ErrorCode;
use Throwable;

// ── Exception: CalendarException ─────────────────────────────────────
// The marker every exception of the package carries.
// ─────────────────────────────────────────────────────────────────────

/**
 * Catching CalendarException catches every refusal of the package, whatever
 * its family: a stream that cannot be read, a value out of its rules, an
 * expansion over its budget, a setting.
 *
 * Preconditions: none.
 *
 * Thread-safety: an interface.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try { $calendar = $reader->read($ics); } catch (CalendarException $e) { ... }
 *
 * References: ADR-006.
 *
 * @api
 */
interface CalendarException extends Throwable
{
    public ErrorCode $errorCode { get; }
}
