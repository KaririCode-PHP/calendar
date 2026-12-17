<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Tests\Unit\Exception;

use KaririCode\Calendar\Enum\EventStatus;
use KaririCode\Calendar\Enum\Transparency;
use KaririCode\Calendar\Exception\CalendarCode;
use KaririCode\Calendar\Exception\CalendarConfigurationException;
use KaririCode\Calendar\Exception\CalendarException;
use KaririCode\Calendar\Exception\ExpansionLimitException;
use KaririCode\Calendar\Exception\InvalidValueException;
use KaririCode\Calendar\Exception\StreamRejectedException;
use KaririCode\Exception\ErrorCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CalendarCode::class)]
#[CoversClass(StreamRejectedException::class)]
#[CoversClass(InvalidValueException::class)]
#[CoversClass(ExpansionLimitException::class)]
#[CoversClass(CalendarConfigurationException::class)]
final class ExceptionTest extends TestCase
{
    #[Test]
    public function theCodesAreTheCalBlock(): void
    {
        self::assertSame('CAL', CalendarCode::prefix());
        self::assertSame([4900, 4999], [CalendarCode::block()->first, CalendarCode::block()->last]);
        self::assertInstanceOf(ErrorCode::class, CalendarCode::InvalidRule);
        self::assertCount(count(CalendarCode::cases()), array_unique(array_map(static fn(CalendarCode $code): int => $code->value, CalendarCode::cases())));
        self::assertSame(['TENTATIVE', 'CONFIRMED', 'CANCELLED'], array_map(static fn(EventStatus $status): string => $status->value, EventStatus::cases()));
        self::assertSame(['OPAQUE', 'TRANSPARENT'], array_map(static fn(Transparency $transparency): string => $transparency->value, Transparency::cases()));
    }

    #[Test]
    public function everyRefusalNamesItsRuleAndQuotesWhatItRepeats(): void
    {
        $refusals = [
            [StreamRejectedException::empty(), '[CAL_4900] The iCalendar stream is empty.', CalendarCode::EmptyStream],
            [StreamRejectedException::tooLarge(10), '[CAL_4901] The iCalendar stream is larger than 10 bytes.', CalendarCode::StreamTooLarge],
            [StreamRejectedException::encoding(), '[CAL_4902] The iCalendar stream must be UTF-8 without NUL bytes (RFC 5545 §3.1.4).', CalendarCode::InvalidEncoding],
            [StreamRejectedException::malformedLine(3, 'why'), '[CAL_4903] Content line 3 is malformed: why.', CalendarCode::MalformedLine],
            [StreamRejectedException::lineTooLong(3, 75), '[CAL_4904] Content line 3 is longer than 75 bytes once unfolded.', CalendarCode::LineTooLong],
            [StreamRejectedException::unbalanced(3, 'why'), '[CAL_4905] Line 3: why.', CalendarCode::UnbalancedComponent],
            [StreamRejectedException::tooManyComponents(5), '[CAL_4906] The iCalendar stream holds more than 5 components.', CalendarCode::TooManyComponents],
            [StreamRejectedException::nestingTooDeep(3, 4), '[CAL_4907] Line 3: components nest deeper than 4.', CalendarCode::NestingTooDeep],
            [StreamRejectedException::missingProperty('UID', 'VEVENT'), '[CAL_4908] "VEVENT" must carry "UID".', CalendarCode::MissingProperty],
            [StreamRejectedException::duplicateProperty('UID', 'V"EVENT'), '[CAL_4909] "V\"EVENT" carries "UID" more than once.', CalendarCode::DuplicateProperty],
            [StreamRejectedException::invalidValue('DTSTART', 'why'), '[CAL_4910] The value of "DTSTART" is not valid: why.', CalendarCode::InvalidPropertyValue],
            [StreamRejectedException::unsupportedVersion('1.0'), '[CAL_4911] The calendar has VERSION "1.0"; only "2.0" (RFC 5545) is read.', CalendarCode::UnsupportedVersion],
            [StreamRejectedException::unsupported('X'), '[CAL_4912] The stream uses X, which the package does not read.', CalendarCode::UnsupportedFeature],
            [StreamRejectedException::notACalendar(), '[CAL_4913] The stream is not one VCALENDAR object.', CalendarCode::NotACalendar],
            [InvalidValueException::invalidRule('why'), '[CAL_4920] The recurrence rule is not valid: why.', CalendarCode::InvalidRule],
            [ExpansionLimitException::occurrences(3), '[CAL_4921] The expansion would return more than 3 occurrences; ask for a shorter window.', CalendarCode::ExpansionLimit],
            [ExpansionLimitException::iterations(3), '[CAL_4921] The recurrence rule needed more than 3 steps to reach the window; it is refused rather than followed.', CalendarCode::ExpansionLimit],
            [InvalidValueException::invalidPeriod('why'), '[CAL_4940] The period is not valid: why.', CalendarCode::InvalidPeriod],
            [InvalidValueException::unknownTimeZone("Mars\n"), '[CAL_4941] The time zone "Mars\n" is neither in the IANA database nor defined by the stream.', CalendarCode::UnknownTimeZone],
            [InvalidValueException::invalidEvent('why'), '[CAL_4942] The event is not valid: why.', CalendarCode::InvalidEvent],
            [InvalidValueException::invalidRequest('why'), '[CAL_4960] The scheduling request is not valid: why.', CalendarCode::InvalidRequest],
            [CalendarConfigurationException::invalidSetting('maxBytes', 'runs from 1 to 2'), '[CAL_4980] The setting "maxBytes" runs from 1 to 2.', CalendarCode::InvalidSetting],
        ];

        foreach ($refusals as [$refusal, $message, $code]) {
            self::assertInstanceOf(CalendarException::class, $refusal);
            self::assertSame($message, $refusal->getMessage());
            self::assertSame($code, $refusal->errorCode);
        }

        self::assertCount(count(CalendarCode::cases()), array_unique(array_map(static fn(array $refusal): int => $refusal[2]->value, $refusals)));
    }
}
