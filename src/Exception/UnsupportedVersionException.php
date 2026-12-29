<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Exception;

use KaririCode\Exception\ProtocolException;

// ── Exception: UnsupportedVersionException ───────────────────────────
// A calendar of another VERSION than 2.0, the one RFC 5545 defines.
// ─────────────────────────────────────────────────────────────────────

/**
 * A calendar of another VERSION than 2.0, the one RFC 5545 defines.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-007): family Protocol, code 4911 (CalendarCode::UnsupportedVersion).
 * Its private constructor fixes the code; each named constructor states
 * one rule. It implements StreamRejectedException, so a catch of that name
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
 * use KaririCode\Calendar\Exception\UnsupportedVersionException;
 *
 * $ics = implode("\r\n", [
 *     'BEGIN:VCALENDAR',
 *     'VERSION:1.0',
 *     'END:VCALENDAR',
 * ]);
 *
 * try {
 *     new IcsReader()->read($ics);
 * } catch (UnsupportedVersionException $refused) {
 * }
 *
 * assert(isset($refused) && $refused->version === '1.0');
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-006, ADR-007.
 *
 * @see https://www.rfc-editor.org/rfc/rfc5545#section-3.7.4
 *
 * @api
 */
final class UnsupportedVersionException extends ProtocolException implements StreamRejectedException
{
    /** The VERSION the stream declares. */
    public private(set) string $version = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: CalendarCode::UnsupportedVersion, message: $message);
    }

    public static function notRfc5545(string $version): self
    {
        $failure = new self('The calendar has a VERSION other than "2.0"; only RFC 5545 is read.');
        $failure->version = $version;

        return $failure;
    }
}
