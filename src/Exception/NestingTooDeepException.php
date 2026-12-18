<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Exception;

use KaririCode\Exception\ProtocolException;

// ── Exception: NestingTooDeepException ───────────────────────────────
// Components nested deeper than the limit of CalendarLimits::$maxDepth.
// ─────────────────────────────────────────────────────────────────────

/**
 * Components nested deeper than the limit of CalendarLimits::$maxDepth.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-007): family Protocol, code 4907 (CalendarCode::NestingTooDeep). Its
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
 * Example: a VALARM nested nine levels down read with maxDepth 8 throws
 * beyond($line, 8).
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-006, ADR-007.
 *
 * @see https://www.rfc-editor.org/rfc/rfc5545#section-3.4
 *
 * @api
 */
final class NestingTooDeepException extends ProtocolException implements StreamRejectedException
{
    /** The number of the BEGIN line that went too deep. */
    public private(set) int $contentLine = 0;

    /** The deepest nesting a stream may have. */
    public private(set) int $limit = 0;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: CalendarCode::NestingTooDeep, message: $message);
    }

    public static function beyond(int $line, int $limit): self
    {
        $failure = new self("Line {$line}: components nest deeper than {$limit}.");
        $failure->contentLine = $line;
        $failure->limit = $limit;

        return $failure;
    }
}
