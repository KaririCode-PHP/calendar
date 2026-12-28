<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Exception;

use KaririCode\Exception\ProtocolException;

// ── Exception: UnbalancedComponentException ──────────────────────────
// A component without its END, an END that closes another component, or
// a property outside any component.
// ─────────────────────────────────────────────────────────────────────

/**
 * A component without its END, an END that closes another component, or a
 * property outside any component.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-007): family Protocol, code 4905
 * (CalendarCode::UnbalancedComponent). Its private constructor fixes the
 * code; each named constructor states one rule. It implements
 * StreamRejectedException, so a catch of that name takes it with the other
 * failures of its block.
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
 * use KaririCode\Calendar\Exception\UnbalancedComponentException;
 *
 * $ics = implode("\r\n", [
 *     'BEGIN:VCALENDAR',
 *     'VERSION:2.0',
 *     'PRODID:-//Acme//Planner//EN',
 *     'BEGIN:VEVENT',
 *     'END:VTODO',
 *     'END:VCALENDAR',
 * ]);
 *
 * try {
 *     new IcsReader()->read($ics);
 * } catch (UnbalancedComponentException $refused) {
 * }
 *
 * assert(isset($refused) && $refused->name === 'VEVENT' && $refused->contentLine === 5);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-006, ADR-007.
 *
 * @see https://www.rfc-editor.org/rfc/rfc5545#section-3.4
 *
 * @api
 */
final class UnbalancedComponentException extends ProtocolException implements StreamRejectedException
{
    /** The number of the line the rule broke at: the BEGIN of a component not closed. */
    public private(set) int $contentLine = 0;

    /** The component left open, or the property outside any component, as the stream names it. */
    public private(set) string $name = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: CalendarCode::UnbalancedComponent, message: $message);
    }

    public static function wrongEnd(int $line, string $name): self
    {
        $failure = new self("Line {$line}: an END does not close the component that is open.");
        $failure->contentLine = $line;
        $failure->name = $name;

        return $failure;
    }

    public static function notClosed(int $line, string $name): self
    {
        $failure = new self("Line {$line}: a component is not closed.");
        $failure->contentLine = $line;
        $failure->name = $name;

        return $failure;
    }

    public static function outsideComponent(int $line, string $name): self
    {
        $failure = new self("Line {$line}: a property lies outside any component.");
        $failure->contentLine = $line;
        $failure->name = $name;

        return $failure;
    }
}
