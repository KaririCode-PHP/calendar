<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Recurrence;

use KaririCode\Calendar\Exception\ExpansionLimitException;

// ── Core: Budget ─────────────────────────────────────────────────────
// The steps and occurrences one expansion may spend.
// ─────────────────────────────────────────────────────────────────────

/**
 * Counts what an expansion spends, across every event it expands: the
 * steps of the walks (days looked at, times produced, moves from one
 * period to the next) and the occurrences returned. Past either limit
 * the expansion stops with an ExpansionLimitException, so a stream cannot
 * make the expander loop for as long as its rules allow (a SECONDLY rule
 * over a decade, a rule no day can satisfy).
 *
 * Preconditions: positive limits.
 *
 * Thread-safety: mutable; one budget per expansion, not shared.
 *
 * Side effects: spend() and take() change the count.
 *
 * Example:
 *
 *     $budget = new Budget(steps: 1000000, occurrences: 10000);
 *     $budget->spend(366);
 *
 * References: ADR-002; ASVS 5.0 V15.2.2.
 *
 * @internal
 */
final class Budget
{
    private int $spent = 0;

    private int $taken = 0;

    public function __construct(
        private readonly int $steps,
        private readonly int $occurrences,
    ) {}

    public function spend(int $work): void
    {
        $this->spent += $work;

        if ($this->spent > $this->steps) {
            throw ExpansionLimitException::iterations($this->steps);
        }
    }

    public function take(): void
    {
        ++$this->taken;

        if ($this->taken > $this->occurrences) {
            throw ExpansionLimitException::occurrences($this->occurrences);
        }
    }
}
