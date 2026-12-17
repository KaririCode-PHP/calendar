<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Exception;

use KaririCode\Exception\ConfigurationException;

// ── Exception: CalendarConfigurationException ────────────────────────
// A setting of the package out of its rules.
// ─────────────────────────────────────────────────────────────────────

/**
 * A limit of the reader or of the expansion outside the range the package
 * allows.
 *
 * Preconditions: none.
 *
 * Thread-safety: an exception is not shared.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     throw CalendarConfigurationException::invalidSetting('maxBytes', 'must be between 1024 and 104857600');
 *
 * References: ADR-006.
 *
 * @api
 */
final class CalendarConfigurationException extends ConfigurationException implements CalendarException
{
    private function __construct(CalendarCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function invalidSetting(string $setting, string $rule): self
    {
        return new self(CalendarCode::InvalidSetting, 'The setting ' . self::quote($setting) . " {$rule}.");
    }
}
