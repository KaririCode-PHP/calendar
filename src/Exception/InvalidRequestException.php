<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Exception;

use KaririCode\Exception\ValidationException;

// ── Exception: InvalidRequestException ───────────────────────────────
// A scheduling request the package cannot answer: a slot or a step
// shorter than a second.
// ─────────────────────────────────────────────────────────────────────

/**
 * A scheduling request the package cannot answer: a slot or a step shorter
 * than a second.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-007): family Validation, code 4960 (CalendarCode::InvalidRequest).
 * Its private constructor fixes the code; each named constructor states
 * one rule. It implements InvalidValueException, so a catch of that name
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
 * use KaririCode\Calendar\Core\Availability;
 * use KaririCode\Calendar\Exception\CalendarCode;
 * use KaririCode\Calendar\Exception\InvalidRequestException;
 * use KaririCode\Calendar\ValueObject\Period;
 *
 * $morning = new Period(
 *     new DateTimeImmutable('2026-12-21T09:00:00Z'),
 *     new DateTimeImmutable('2026-12-21T12:00:00Z'),
 * );
 *
 * try {
 *     new Availability()->slots([], $morning, lengthSeconds: 0);
 * } catch (InvalidRequestException $refused) {
 * }
 *
 * assert(isset($refused) && $refused->errorCode === CalendarCode::InvalidRequest);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-006, ADR-007.
 *
 * @see https://www.rfc-editor.org/rfc/rfc5545#section-3.6.4
 *
 * @api
 */
final class InvalidRequestException extends ValidationException implements InvalidValueException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: CalendarCode::InvalidRequest, message: $message);
    }

    public static function slotTooShort(): self
    {
        return new self('The scheduling request is not valid: a slot and its step last at least one second.');
    }
}
