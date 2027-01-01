<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Core\Ics;

use KaririCode\Calendar\Exception\MalformedLineException;

// ── Core: ContentLine ────────────────────────────────────────────────
// One property: its name, its parameters and its value.
// ─────────────────────────────────────────────────────────────────────

/**
 * A content line read by the grammar of RFC 5545 §3.1:
 * name *(";" param) ":" value. Names of properties and parameters are
 * read without regard to case; a parameter value is a quoted string or
 * text without DQUOTE, ";", ":" and ",", several of them separated by
 * commas, and carets in it are decoded (RFC 6868). No part may hold a
 * control character other than a tab.
 *
 * Preconditions: an unfolded line.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $line = ContentLine::parse('DTSTART;TZID=America/Sao_Paulo:20261221T090000', 12);
 *     $line->parameter('TZID'); // America/Sao_Paulo
 *
 * References: ADR-003; RFC 5545 §3.1, §3.2; RFC 6868.
 *
 * @internal
 */
final readonly class ContentLine
{
    private const string NAME = '/\G[A-Za-z0-9-]+/';

    private const string PARAMETER_VALUE = '/\G(?:"([^"\x00-\x08\x0A-\x1F\x7F]*)"|([^";:,\x00-\x08\x0A-\x1F\x7F]*))/';

    /** The parameters that the package reads; the others are checked and left aside. */
    private const array READ = ['VALUE' => true, 'TZID' => true, 'RANGE' => true];

    /**
     * @param array<string, string> $parameters the first value of each that is read
     */
    private function __construct(
        public string $name,
        public array $parameters,
        public string $value,
        public int $line,
    ) {}

    public static function parse(string $text, int $line): self
    {
        $position = 0;
        $name = self::name(text: $text, position: $position, line: $line);
        $parameters = [];

        while (($text[$position] ?? '') === ';') {
            ++$position;
            $parameter = self::name(text: $text, position: $position, line: $line);
            self::expect(text: $text, position: $position, character: '=', line: $line);

            $value = self::values($text, $position);

            if (isset(self::READ[$parameter])) {
                $parameters[$parameter] ??= $value;
            }
        }

        self::expect(text: $text, position: $position, character: ':', line: $line);
        $value = substr($text, $position);

        if (preg_match('/[\x00-\x08\x0A-\x1F\x7F]/', $value) === 1) {
            throw MalformedLineException::controlCharacter($line);
        }

        return new self(name: $name, parameters: $parameters, value: $value, line: $line);
    }

    /** The first value of a parameter, or null. */
    public function parameter(string $name): ?string
    {
        return $this->parameters[$name] ?? null;
    }

    private static function name(string $text, int &$position, int $line): string
    {
        if (preg_match(self::NAME, $text, $match, 0, $position) !== 1) {
            throw MalformedLineException::nameExpected($line, $position + 1);
        }

        $position += strlen($match[0]);

        return strtoupper($match[0]);
    }

    /** The first of the values that commas separate; $position ends after the last. */
    private static function values(string $text, int &$position): string
    {
        $first = null;

        while (true) {
            preg_match(self::PARAMETER_VALUE, $text, $match, 0, $position);
            $position += strlen($match[0] ?? '');
            $first ??= self::caret(($match[1] ?? '') === '' ? $match[2] ?? '' : $match[1]);

            if (($text[$position] ?? '') !== ',') {
                return $first;
            }

            ++$position;
        }
    }

    private static function expect(string $text, int &$position, string $character, int $line): void
    {
        if (($text[$position] ?? '') !== $character) {
            throw $character === ':' ? MalformedLineException::colonExpected($line, $position + 1) : MalformedLineException::equalsExpected($line, $position + 1);
        }

        ++$position;
    }

    /** RFC 6868: ^n is a new line, ^' a double quote and ^^ a caret. */
    private static function caret(string $value): string
    {
        return str_contains($value, '^') ? strtr($value, ['^n' => "\n", '^N' => "\n", "^'" => '"', '^^' => '^']) : $value;
    }
}
