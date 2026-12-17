<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Tests\Unit\Provider;

use KaririCode\Calendar\Configuration\CalendarLimits;
use KaririCode\Calendar\Core\Availability;
use KaririCode\Calendar\Core\Expander;
use KaririCode\Calendar\Core\Ics\IcsReader;
use KaririCode\Calendar\Core\Ics\IcsWriter;
use KaririCode\Calendar\Exception\StreamRejectedException;
use KaririCode\Calendar\Provider\CalendarServiceProvider;
use KaririCode\Calendar\Tests\Support\FixedClock;
use KaririCode\Calendar\ValueObject\Calendar;
use KaririCode\Calendar\ValueObject\Event;
use KaririCode\Calendar\ValueObject\Moment;
use KaririCode\Contract\DI\BindableContainer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CalendarServiceProvider::class)]
final class CalendarServiceProviderTest extends TestCase
{
    #[Test]
    public function theServicesAreBoundWithTheLimitsAndTheClockGiven(): void
    {
        $container = self::container();
        $provider = new CalendarServiceProvider(new CalendarLimits(maxBytes: 10), new FixedClock('2026-12-24T08:00:00Z'));

        $provider->register($container);
        $provider->boot();

        self::assertSame([IcsReader::class, IcsWriter::class, Expander::class, Availability::class], array_keys($container->instances));
        $writer = $container->get(IcsWriter::class);
        self::assertInstanceOf(IcsWriter::class, $writer);
        self::assertStringContainsString('DTSTAMP:20261224T080000Z', $writer->write(new Calendar(events: [new Event(uid: 'a', start: Moment::parse('20261225'))])));
        $reader = $container->get(IcsReader::class);
        self::assertInstanceOf(IcsReader::class, $reader);
        $this->expectException(StreamRejectedException::class);
        $reader->read('BEGIN:VCALENDAR');
    }

    #[Test]
    public function withoutAClockTheWriterReadsTheSystemsOne(): void
    {
        $container = self::container();
        (new CalendarServiceProvider())->register($container);
        $writer = $container->get(IcsWriter::class);

        self::assertInstanceOf(IcsWriter::class, $writer);
        self::assertMatchesRegularExpression('/DTSTAMP:\d{8}T\d{6}Z/', $writer->write(new Calendar(events: [new Event(uid: 'a', start: Moment::parse('20261225'))])));
        self::assertInstanceOf(Expander::class, $container->get(Expander::class));
        self::assertInstanceOf(Availability::class, $container->get(Availability::class));
    }

    /**
     * @return BindableContainer&object{instances: array<string, mixed>}
     */
    private static function container(): BindableContainer
    {
        return new class implements BindableContainer {
            /** @var array<string, mixed> */
            public array $instances = [];

            #[\Override]
            public function get(string $id): mixed
            {
                return $this->instances[$id] ?? null;
            }

            #[\Override]
            public function has(string $id): bool
            {
                return isset($this->instances[$id]);
            }

            #[\Override]
            public function bind(string $abstract, callable|string|null $concrete, bool $singleton = false): void {}

            #[\Override]
            public function instance(string $abstract, mixed $value): void
            {
                $this->instances[$abstract] = $value;
            }
        };
    }
}
