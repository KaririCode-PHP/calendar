<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Exception;

// ── Exception: InvalidValueException ─────────────────────────────────
// The marker of a value out of its rules.
// ─────────────────────────────────────────────────────────────────────

/**
 * A value the caller or a stream gave that breaks its rules (4920,
 * 4940-4942, 4960): a recurrence rule, a period, a duration, a date or a
 * time, a time zone, an event, a scheduling request. A corrected value
 * succeeds.
 *
 * Implemented by the final classes of family Validation:
 * InvalidEventException, InvalidPeriodException, InvalidRequestException,
 * InvalidRuleException, UnknownTimeZoneException. Since 2.0.0 it is an
 * interface: each failure is its own final class (ADR-007), and a catch of
 * this name keeps working.
 *
 * Preconditions: implemented only by the final exceptions of this
 * namespace.
 *
 * Thread-safety: an interface.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Calendar\Exception\CalendarCode;
 * use KaririCode\Calendar\Exception\InvalidValueException;
 * use KaririCode\Calendar\ValueObject\Duration;
 *
 * try {
 *     Duration::parse('1 hour');
 * } catch (InvalidValueException $refused) {
 * }
 *
 * assert(isset($refused) && $refused->errorCode === CalendarCode::InvalidPeriod);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-006, ADR-007.
 *
 * @see https://www.rfc-editor.org/rfc/rfc5545#section-3.3
 *
 * @api
 */
interface InvalidValueException extends CalendarException {}
