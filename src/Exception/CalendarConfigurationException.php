<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Exception;

use KaririCode\Exception\ConfigurationException;

// ── Exception: CalendarConfigurationException ────────────────────────
// A setting of the package out of its range.
// ─────────────────────────────────────────────────────────────────────

/**
 * A setting of CalendarLimits outside the range the package accepts.
 * Thrown when the limits are built, before any stream is read.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-007): family Configuration, code 4980
 * (CalendarCode::InvalidSetting). Its private constructor fixes the code;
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
 * Example:
 *
 * ```php
 * use KaririCode\Calendar\Configuration\CalendarLimits;
 * use KaririCode\Calendar\Exception\CalendarConfigurationException;
 *
 * try {
 *     new CalendarLimits(maxDepth: 0);
 * } catch (CalendarConfigurationException $refused) {
 * }
 *
 * assert(isset($refused) && $refused->setting === 'maxDepth' && $refused->maximum === 64);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-006, ADR-007.
 *
 * @see https://github.com/KaririCode-PHP/calendar/blob/main/docs/spec/SPEC-001-calendar.md
 *
 * @api
 */
final class CalendarConfigurationException extends ConfigurationException implements CalendarException
{
    /** The setting out of its range. */
    public private(set) string $setting = '';

    /** The largest value the setting takes; the smallest is 1. */
    public private(set) int $maximum = 0;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: CalendarCode::InvalidSetting, message: $message);
    }

    public static function outOfRange(string $setting, int $maximum): self
    {
        $failure = new self('The setting ' . self::quote($setting) . " runs from 1 to {$maximum}.");
        $failure->setting = $setting;
        $failure->maximum = $maximum;

        return $failure;
    }
}
