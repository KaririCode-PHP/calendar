<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Provider;

use KaririCode\Calendar\Configuration\CalendarLimits;
use KaririCode\Calendar\Core\Availability;
use KaririCode\Calendar\Core\Expander;
use KaririCode\Calendar\Core\Ics\IcsReader;
use KaririCode\Calendar\Core\Ics\IcsWriter;
use KaririCode\Calendar\Core\SystemClock;
use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider as ContainerProvider;
use Override;
use Psr\Clock\ClockInterface;

// ── Provider: CalendarServiceProvider ────────────────────────────────
// Registers the calendar services in a KaririCode container.
// ─────────────────────────────────────────────────────────────────────

/**
 * One setup of the package: the reader, the expander and the
 * availability under the same limits, and the writer with the clock
 * given (the system's when none).
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: register() binds instances in the container.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Calendar\Configuration\CalendarLimits;
 * use KaririCode\Calendar\Core\Expander;
 * use KaririCode\Calendar\Core\Ics\IcsWriter;
 * use KaririCode\Calendar\Provider\CalendarServiceProvider;
 * use KaririCode\Contract\DI\BindableContainer;
 *
 * // The application passes its own container; this one is the smallest that serves
 * $container = new class implements BindableContainer {
 *     private array $services = [];
 *     public function get(string $id): mixed
 *     {
 *         return $this->services[$id];
 *     }
 *     public function has(string $id): bool
 *     {
 *         return isset($this->services[$id]);
 *     }
 *     public function bind(string $abstract, callable|string|null $concrete, bool $singleton = false): void
 *     {
 *     }
 *     public function instance(string $abstract, mixed $value): void
 *     {
 *         $this->services[$abstract] = $value;
 *     }
 * };
 * new CalendarServiceProvider(new CalendarLimits(maxOccurrences: 5000))->register($container);
 *
 * assert($container->get(Expander::class) instanceof Expander && $container->has(IcsWriter::class));
 * ```
 *
 * References: ADR-001; kariricode/contract, DI\ServiceProvider.
 *
 * @api
 */
final readonly class CalendarServiceProvider implements ContainerProvider
{
    public function __construct(
        private CalendarLimits $limits = new CalendarLimits(),
        private ?ClockInterface $clock = null,
    ) {}

    #[Override]
    public function register(BindableContainer $container): void
    {
        $container->instance(IcsReader::class, new IcsReader($this->limits));
        $container->instance(IcsWriter::class, new IcsWriter($this->clock ?? new SystemClock()));
        $container->instance(Expander::class, new Expander($this->limits));
        $container->instance(Availability::class, new Availability($this->limits));
    }

    #[Override]
    public function boot(): void {}
}
