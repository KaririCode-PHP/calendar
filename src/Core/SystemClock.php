<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Psr\Clock\ClockInterface;

// ── Core: SystemClock ────────────────────────────────────────────────
// The clock of the machine, for the DTSTAMP the writer stamps.
// ─────────────────────────────────────────────────────────────────────

/**
 * The PSR-20 clock the writer uses when the application gives none: the
 * current time in UTC.
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless.
 *
 * Side effects: reads the system clock.
 *
 * Example:
 *
 *     (new SystemClock())->now();
 *
 * References: ADR-003; PSR-20.
 *
 * @internal
 */
final readonly class SystemClock implements ClockInterface
{
    #[Override]
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
