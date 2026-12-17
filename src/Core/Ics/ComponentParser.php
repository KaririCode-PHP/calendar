<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Ics;

use KaririCode\Calendar\Configuration\CalendarLimits;
use KaririCode\Calendar\Exception\StreamRejectedException;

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
    public function __construct(private CalendarLimits $limits) {}

    /**
     * @param list<array{int, string}> $lines
     */
    public function parse(array $lines): Component
    {
        if ($lines === []) {
            throw StreamRejectedException::notACalendar();
        }

        [$index, $count] = [0, 0];
        $root = $this->component(lines: $lines, index: $index, depth: 1, count: $count);

        if ($index < count($lines)) {
            throw StreamRejectedException::notACalendar();
        }

        return $root;
    }

    /**
     * The component the BEGIN at $index opens; $index ends after its END.
     *
     * @param list<array{int, string}> $lines
     */
    private function component(array $lines, int &$index, int $depth, int &$count): Component
    {
        $begin = $this->open(text: $lines[$index], depth: $depth, count: ++$count);
        $name = strtoupper($begin->value);
        [$properties, $components] = [[], []];
        ++$index;

        while ($index < count($lines)) {
            $line = ContentLine::parse($lines[$index][1], $lines[$index][0]);

            if ($line->name === 'BEGIN') {
                $components[] = $this->component(lines: $lines, index: $index, depth: $depth + 1, count: $count);

                continue;
            }

            ++$index;

            if ($line->name === 'END') {
                return strtoupper($line->value) === $name
                    ? new Component(name: $name, properties: $properties, components: $components, line: $begin->line)
                    : throw StreamRejectedException::unbalanced($line->line, 'END:' . $line->value . ' does not close ' . $name);
            }

            $properties[] = $line;
        }

        throw StreamRejectedException::unbalanced($begin->line, $name . ' is not closed');
    }

    /**
     * @param array{int, string} $text
     */
    private function open(array $text, int $depth, int $count): ContentLine
    {
        $line = ContentLine::parse($text[1], $text[0]);

        if ($line->name !== 'BEGIN') {
            throw StreamRejectedException::unbalanced($line->line, $line->name . ' lies outside any component');
        }

        if (preg_match('/\A[A-Za-z0-9-]+\z/', $line->value) !== 1) {
            throw StreamRejectedException::malformedLine($line->line, 'BEGIN names a component');
        }

        if ($count > $this->limits->maxComponents) {
            throw StreamRejectedException::tooManyComponents($this->limits->maxComponents);
        }

        if ($depth > $this->limits->maxDepth) {
            throw StreamRejectedException::nestingTooDeep($line->line, $this->limits->maxDepth);
        }

        return $line;
    }
}
