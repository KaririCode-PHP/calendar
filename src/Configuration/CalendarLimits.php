<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Configuration;

use KaririCode\Calendar\Exception\CalendarConfigurationException;

// ── Configuration: CalendarLimits ────────────────────────────────────
// What one stream and one expansion may cost.
// ─────────────────────────────────────────────────────────────────────

/**
 * The bounds the package keeps on input it does not control. A stream
 * is read only up to maxBytes, with no unfolded content line longer than
 * maxLineBytes, no more than maxComponents components nested no deeper
 * than maxDepth. An expansion returns at most maxOccurrences occurrences
 * and spends at most maxSteps steps across all the rules it walks; so
 * does the reading of the time zones of a stream. The defaults hold some
 * 1,700 events of an ordinary export and leave room in PHP's default
 * memory_limit of 128 MB. They count bytes, components and steps, not
 * memory: choose maxBytes for the memory_limit of the process.
 *
 * Preconditions: every limit from 1 to its ceiling.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Calendar\Configuration\CalendarLimits;
 * use KaririCode\Calendar\Core\Ics\IcsReader;
 *
 * $limits = new CalendarLimits(maxBytes: 4_194_304, maxOccurrences: 2000);
 * $reader = new IcsReader($limits);
 *
 * assert($limits->maxOccurrences === 2000 && $limits->maxDepth === 8);
 * ```
 *
 * References: ADR-003; ASVS 5.0 V15.2.2, V5.2.1.
 *
 * @api
 */
final readonly class CalendarLimits
{
    public function __construct(
        public int $maxBytes = 1_048_576,
        public int $maxLineBytes = 262_144,
        public int $maxComponents = 20_000,
        public int $maxDepth = 8,
        public int $maxOccurrences = 10_000,
        public int $maxSteps = 500_000,
    ) {
        $settings = [
            ['maxBytes', $maxBytes, 268_435_456],
            ['maxLineBytes', $maxLineBytes, 16_777_216],
            ['maxComponents', $maxComponents, 1_000_000],
            ['maxDepth', $maxDepth, 64],
            ['maxOccurrences', $maxOccurrences, 10_000_000],
            ['maxSteps', $maxSteps, 1_000_000_000],
        ];

        foreach ($settings as [$setting, $value, $ceiling]) {
            if ($value < 1 || $value > $ceiling) {
                throw CalendarConfigurationException::outOfRange($setting, $ceiling);
            }
        }
    }
}
