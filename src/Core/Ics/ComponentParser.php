<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Ics;

use Generator;
use KaririCode\Calendar\Configuration\CalendarLimits;
use KaririCode\Calendar\Exception\MalformedLineException;
use KaririCode\Calendar\Exception\NestingTooDeepException;
use KaririCode\Calendar\Exception\NotACalendarException;
use KaririCode\Calendar\Exception\TooManyComponentsException;
use KaririCode\Calendar\Exception\UnbalancedComponentException;

// ── Core: ComponentParser ────────────────────────────────────────────
// Content lines into the tree of components they describe.
// ─────────────────────────────────────────────────────────────────────

/**
 * Builds the components of a stream from its content lines: BEGIN opens
 * one, END closes the one open with the same name, and every other line
 * is a property of the component open. The stream holds one object; a
 * property outside it, an END that does not match, a component left open,
 * more components than maxComponents or nesting deeper than maxDepth are
 * refused. The recursion is as deep as the nesting, which the limit
 * bounds.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $root = (new ComponentParser($limits))->parse($lines);
 *
 * References: ADR-003; RFC 5545 §3.4, §3.6; ASVS 5.0 V15.2.2.
 *
 * @internal
 */
final readonly class ComponentParser
{
    /** The components that the package reads, and their properties. The others are checked and left aside. */
    private const array READ = [
        'VCALENDAR' => ['VERSION' => true, 'PRODID' => true, 'CALSCALE' => true],
        'VEVENT' => [
            'UID' => true, 'DTSTART' => true, 'DTEND' => true, 'DURATION' => true, 'DTSTAMP' => true, 'SUMMARY' => true, 'DESCRIPTION' => true, 'LOCATION' => true,
            'STATUS' => true, 'TRANSP' => true, 'SEQUENCE' => true, 'RRULE' => true, 'RDATE' => true, 'EXDATE' => true, 'EXRULE' => true, 'RECURRENCE-ID' => true,
        ],
        'VTIMEZONE' => ['TZID' => true],
        'STANDARD' => ['DTSTART' => true, 'RDATE' => true, 'RRULE' => true, 'TZOFFSETFROM' => true, 'TZOFFSETTO' => true],
        'DAYLIGHT' => ['DTSTART' => true, 'RDATE' => true, 'RRULE' => true, 'TZOFFSETFROM' => true, 'TZOFFSETTO' => true],
    ];

    public function __construct(private CalendarLimits $limits) {}

    /**
     * @param Generator<int, string, mixed, void> $lines
     */
    public function parse(Generator $lines): Component
    {
        $begin = self::line($lines) ?? throw NotACalendarException::noContentLine();
        $count = 0;
        $root = $this->component(begin: $begin, lines: $lines, depth: 1, count: $count);

        if ($lines->current() !== null) {
            throw NotACalendarException::contentAfterEnd();
        }

        return $root;
    }

    /**
     * The component that $begin opens; $lines stands after its END then.
     *
     * @param Generator<int, string, mixed, void> $lines
     */
    private function component(ContentLine $begin, Generator $lines, int $depth, int &$count): Component
    {
        $this->check(begin: $begin, depth: $depth, count: ++$count);
        $name = strtoupper($begin->value);
        $read = self::READ[$name] ?? [];
        [$properties, $components] = [[], []];

        while (($line = self::line($lines)) !== null) {
            if ($line->name === 'BEGIN') {
                $component = $this->component(begin: $line, lines: $lines, depth: $depth + 1, count: $count);

                if (isset(self::READ[$component->name])) {
                    $components[] = $component;
                }
            } elseif ($line->name === 'END') {
                return strtoupper($line->value) === $name
                    ? new Component(name: $name, properties: $properties, components: $components, line: $begin->line)
                    : throw UnbalancedComponentException::wrongEnd($line->line, $name);
            } elseif (isset($read[$line->name])) {
                $properties[] = $line;
            }
        }

        throw UnbalancedComponentException::notClosed($begin->line, $name);
    }

    /**
     * The next line, null at the end of the stream.
     *
     * @param Generator<int, string, mixed, void> $lines
     *
     * @phpstan-impure
     */
    private static function line(Generator $lines): ?ContentLine
    {
        $text = $lines->current();

        if ($text === null) {
            return null;
        }

        $line = ContentLine::parse($text, $lines->key());
        $lines->next();

        return $line;
    }

    private function check(ContentLine $begin, int $depth, int $count): void
    {
        if ($begin->name !== 'BEGIN') {
            throw UnbalancedComponentException::outsideComponent($begin->line, $begin->name);
        }

        if (preg_match('/\A[A-Za-z0-9-]+\z/', $begin->value) !== 1) {
            throw MalformedLineException::componentNameExpected($begin->line);
        }

        if ($count > $this->limits->maxComponents) {
            throw TooManyComponentsException::beyond($this->limits->maxComponents);
        }

        if ($depth > $this->limits->maxDepth) {
            throw NestingTooDeepException::beyond($begin->line, $this->limits->maxDepth);
        }
    }
}
