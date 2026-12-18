<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Ics;

use KaririCode\Calendar\Exception\DuplicatePropertyException;
use KaririCode\Calendar\Exception\MissingPropertyException;

// ── Core: Component ──────────────────────────────────────────────────
// A BEGIN … END block: its properties and the components inside it.
// ─────────────────────────────────────────────────────────────────────

/**
 * A component of the stream (RFC 5545 §3.6) as the parser found it: the
 * name after BEGIN, the content lines in order and the components it
 * holds. one() reads a property that may appear once and refuses a
 * second one.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $uid = $vevent->one('UID')?->value;
 *
 * References: ADR-003; RFC 5545 §3.4, §3.6.
 *
 * @internal
 */
final readonly class Component
{
    /**
     * @param list<ContentLine> $properties
     * @param list<Component> $components
     */
    public function __construct(
        public string $name,
        public array $properties,
        public array $components,
        public int $line,
    ) {}

    /** The property with this name, null when absent; refused when it appears more than once. */
    public function one(string $name): ?ContentLine
    {
        $found = $this->all($name);

        if (count($found) > 1) {
            throw DuplicatePropertyException::in($name, $this->name);
        }

        return $found[0] ?? null;
    }

    /** The property with this name; refused when absent or repeated. */
    public function required(string $name): ContentLine
    {
        return $this->one($name) ?? throw MissingPropertyException::in($name, $this->name);
    }

    /**
     * @return list<ContentLine>
     */
    public function all(string $name): array
    {
        return array_values(array_filter($this->properties, static fn(ContentLine $line): bool => $line->name === $name));
    }

    /**
     * @return list<Component>
     */
    public function children(string $name): array
    {
        return array_values(array_filter($this->components, static fn(Component $component): bool => $component->name === $name));
    }
}
