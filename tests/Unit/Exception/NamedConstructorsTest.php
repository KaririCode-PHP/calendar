<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Tests\Unit\Exception;

use KaririCode\Calendar\Exception\CalendarCode;
use KaririCode\Calendar\Exception\CalendarConfigurationException;
use KaririCode\Calendar\Exception\CalendarException;
use KaririCode\Calendar\Exception\DuplicatePropertyException;
use KaririCode\Calendar\Exception\EmptyStreamException;
use KaririCode\Calendar\Exception\ExpansionLimitException;
use KaririCode\Calendar\Exception\InvalidEncodingException;
use KaririCode\Calendar\Exception\InvalidEventException;
use KaririCode\Calendar\Exception\InvalidPeriodException;
use KaririCode\Calendar\Exception\InvalidPropertyValueException;
use KaririCode\Calendar\Exception\InvalidRequestException;
use KaririCode\Calendar\Exception\InvalidRuleException;
use KaririCode\Calendar\Exception\LineTooLongException;
use KaririCode\Calendar\Exception\MalformedLineException;
use KaririCode\Calendar\Exception\MissingPropertyException;
use KaririCode\Calendar\Exception\NestingTooDeepException;
use KaririCode\Calendar\Exception\NotACalendarException;
use KaririCode\Calendar\Exception\StreamTooLargeException;
use KaririCode\Calendar\Exception\TooManyComponentsException;
use KaririCode\Calendar\Exception\UnbalancedComponentException;
use KaririCode\Calendar\Exception\UnknownTimeZoneException;
use KaririCode\Calendar\Exception\UnsupportedFeatureException;
use KaririCode\Calendar\Exception\UnsupportedVersionException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Every named constructor of every failure (ADR-007): the code it carries,
 * the message it writes, the data it keeps and the refusal it keeps behind
 * it. The arguments are distinct, so a datum written to the wrong property,
 * or not written, fails its case; the messages are the fixed texts of the
 * rules, with the limits and the names RFC 5545 gives.
 */
#[CoversClass(CalendarConfigurationException::class)]
#[CoversClass(DuplicatePropertyException::class)]
#[CoversClass(EmptyStreamException::class)]
#[CoversClass(ExpansionLimitException::class)]
#[CoversClass(InvalidEncodingException::class)]
#[CoversClass(InvalidEventException::class)]
#[CoversClass(InvalidPeriodException::class)]
#[CoversClass(InvalidPropertyValueException::class)]
#[CoversClass(InvalidRequestException::class)]
#[CoversClass(InvalidRuleException::class)]
#[CoversClass(LineTooLongException::class)]
#[CoversClass(MalformedLineException::class)]
#[CoversClass(MissingPropertyException::class)]
#[CoversClass(NestingTooDeepException::class)]
#[CoversClass(NotACalendarException::class)]
#[CoversClass(StreamTooLargeException::class)]
#[CoversClass(TooManyComponentsException::class)]
#[CoversClass(UnbalancedComponentException::class)]
#[CoversClass(UnknownTimeZoneException::class)]
#[CoversClass(UnsupportedFeatureException::class)]
#[CoversClass(UnsupportedVersionException::class)]
final class NamedConstructorsTest extends TestCase
{
    /** @return array<string, array{\Closure(): CalendarException, CalendarCode, string, array<string, mixed>, bool}> */
    public static function namedConstructors(): array
    {
        return [
            'EmptyStreamException::noContent' => [
                static fn(): CalendarException => EmptyStreamException::noContent(),
                CalendarCode::EmptyStream,
                '[CAL_4900] The iCalendar stream is empty.',
                [],
                false,
            ],
            'StreamTooLargeException::beyond' => [
                static fn(): CalendarException => StreamTooLargeException::beyond(limit: 17),
                CalendarCode::StreamTooLarge,
                '[CAL_4901] The iCalendar stream is larger than 17 bytes.',
                ['limit' => 17],
                false,
            ],
            'InvalidEncodingException::notUtf8' => [
                static fn(): CalendarException => InvalidEncodingException::notUtf8(),
                CalendarCode::InvalidEncoding,
                '[CAL_4902] The iCalendar stream must be UTF-8 (RFC 5545 §3.1.4).',
                [],
                false,
            ],
            'InvalidEncodingException::holdsNul' => [
                static fn(): CalendarException => InvalidEncodingException::holdsNul(),
                CalendarCode::InvalidEncoding,
                '[CAL_4902] The iCalendar stream must not hold a NUL byte (RFC 5545 §3.1).',
                [],
                false,
            ],
            'MalformedLineException::startsFolded' => [
                static fn(): CalendarException => MalformedLineException::startsFolded(line: 17),
                CalendarCode::MalformedLine,
                '[CAL_4903] Content line 17 is malformed: the stream starts with a folded line.',
                ['contentLine' => 17],
                false,
            ],
            'MalformedLineException::controlCharacter' => [
                static fn(): CalendarException => MalformedLineException::controlCharacter(line: 17),
                CalendarCode::MalformedLine,
                '[CAL_4903] Content line 17 is malformed: its value holds a control character.',
                ['contentLine' => 17],
                false,
            ],
            'MalformedLineException::nameExpected' => [
                static fn(): CalendarException => MalformedLineException::nameExpected(line: 17, column: 24),
                CalendarCode::MalformedLine,
                '[CAL_4903] Content line 17 is malformed: a name of letters, digits and "-" was expected at column 24.',
                ['contentLine' => 17, 'column' => 24],
                false,
            ],
            'MalformedLineException::equalsExpected' => [
                static fn(): CalendarException => MalformedLineException::equalsExpected(line: 17, column: 24),
                CalendarCode::MalformedLine,
                '[CAL_4903] Content line 17 is malformed: "=" was expected at column 24.',
                ['contentLine' => 17, 'column' => 24],
                false,
            ],
            'MalformedLineException::colonExpected' => [
                static fn(): CalendarException => MalformedLineException::colonExpected(line: 17, column: 24),
                CalendarCode::MalformedLine,
                '[CAL_4903] Content line 17 is malformed: ":" was expected at column 24.',
                ['contentLine' => 17, 'column' => 24],
                false,
            ],
            'MalformedLineException::componentNameExpected' => [
                static fn(): CalendarException => MalformedLineException::componentNameExpected(line: 17),
                CalendarCode::MalformedLine,
                '[CAL_4903] Content line 17 is malformed: BEGIN names a component of letters, digits and "-".',
                ['contentLine' => 17],
                false,
            ],
            'LineTooLongException::beyond' => [
                static fn(): CalendarException => LineTooLongException::beyond(line: 17, limit: 24),
                CalendarCode::LineTooLong,
                '[CAL_4904] Content line 17 is longer than 24 bytes once unfolded.',
                ['contentLine' => 17, 'limit' => 24],
                false,
            ],
            'UnbalancedComponentException::wrongEnd' => [
                static fn(): CalendarException => UnbalancedComponentException::wrongEnd(line: 17, name: 'name-wrongEnd'),
                CalendarCode::UnbalancedComponent,
                '[CAL_4905] Line 17: an END does not close the component that is open.',
                ['contentLine' => 17, 'name' => 'name-wrongEnd'],
                false,
            ],
            'UnbalancedComponentException::notClosed' => [
                static fn(): CalendarException => UnbalancedComponentException::notClosed(line: 17, name: 'name-notClosed'),
                CalendarCode::UnbalancedComponent,
                '[CAL_4905] Line 17: a component is not closed.',
                ['contentLine' => 17, 'name' => 'name-notClosed'],
                false,
            ],
            'UnbalancedComponentException::outsideComponent' => [
                static fn(): CalendarException => UnbalancedComponentException::outsideComponent(line: 17, name: 'name-outsideComponent'),
                CalendarCode::UnbalancedComponent,
                '[CAL_4905] Line 17: a property lies outside any component.',
                ['contentLine' => 17, 'name' => 'name-outsideComponent'],
                false,
            ],
            'TooManyComponentsException::beyond' => [
                static fn(): CalendarException => TooManyComponentsException::beyond(limit: 17),
                CalendarCode::TooManyComponents,
                '[CAL_4906] The iCalendar stream holds more than 17 components.',
                ['limit' => 17],
                false,
            ],
            'NestingTooDeepException::beyond' => [
                static fn(): CalendarException => NestingTooDeepException::beyond(line: 17, limit: 24),
                CalendarCode::NestingTooDeep,
                '[CAL_4907] Line 17: components nest deeper than 24.',
                ['contentLine' => 17, 'limit' => 24],
                false,
            ],
            'MissingPropertyException::in' => [
                static fn(): CalendarException => MissingPropertyException::in(property: 'property-in', component: 'component-in'),
                CalendarCode::MissingProperty,
                '[CAL_4908] "component-in" must carry "property-in".',
                ['property' => 'property-in', 'component' => 'component-in'],
                false,
            ],
            'MissingPropertyException::noObservance' => [
                static fn(): CalendarException => MissingPropertyException::noObservance(),
                CalendarCode::MissingProperty,
                '[CAL_4908] "VTIMEZONE" must carry a "STANDARD" or a "DAYLIGHT" component.',
                ['component' => 'VTIMEZONE'],
                false,
            ],
            'DuplicatePropertyException::in' => [
                static fn(): CalendarException => DuplicatePropertyException::in(property: 'property-in', component: 'component-in'),
                CalendarCode::DuplicateProperty,
                '[CAL_4909] "component-in" carries "property-in" more than once.',
                ['property' => 'property-in', 'component' => 'component-in'],
                false,
            ],
            'InvalidPropertyValueException::notInteger' => [
                static fn(): CalendarException => InvalidPropertyValueException::notInteger(property: 'property-notInteger'),
                CalendarCode::InvalidPropertyValue,
                '[CAL_4910] The value of "property-notInteger" is not valid: an integer was expected.',
                ['property' => 'property-notInteger'],
                false,
            ],
            'InvalidPropertyValueException::notUtcOffset' => [
                static fn(): CalendarException => InvalidPropertyValueException::notUtcOffset(property: 'property-notUtcOffset'),
                CalendarCode::InvalidPropertyValue,
                '[CAL_4910] The value of "property-notUtcOffset" is not valid: an offset ±HHMM or ±HHMMSS was expected.',
                ['property' => 'property-notUtcOffset'],
                false,
            ],
            'InvalidPropertyValueException::notDuration' => [
                static fn(): CalendarException => InvalidPropertyValueException::notDuration(property: 'property-notDuration', previous: InvalidPeriodException::notMomentText()),
                CalendarCode::InvalidPropertyValue,
                '[CAL_4910] The value of "property-notDuration" is not valid: a non-negative DURATION was expected.',
                ['property' => 'property-notDuration'],
                true,
            ],
            'InvalidPropertyValueException::notOneMoment' => [
                static fn(): CalendarException => InvalidPropertyValueException::notOneMoment(property: 'property-notOneMoment'),
                CalendarCode::InvalidPropertyValue,
                '[CAL_4910] The value of "property-notOneMoment" is not valid: one DATE or DATE-TIME was expected.',
                ['property' => 'property-notOneMoment'],
                false,
            ],
            'InvalidPropertyValueException::notMomentType' => [
                static fn(): CalendarException => InvalidPropertyValueException::notMomentType(property: 'property-notMomentType'),
                CalendarCode::InvalidPropertyValue,
                '[CAL_4910] The value of "property-notMomentType" is not valid: its VALUE parameter is neither DATE nor DATE-TIME.',
                ['property' => 'property-notMomentType'],
                false,
            ],
            'InvalidPropertyValueException::notMomentText' => [
                static fn(): CalendarException => InvalidPropertyValueException::notMomentText(property: 'property-notMomentText', previous: InvalidPeriodException::notMomentText()),
                CalendarCode::InvalidPropertyValue,
                '[CAL_4910] The value of "property-notMomentText" is not valid: the text is neither DATE nor DATE-TIME (RFC 5545 §3.3.4, §3.3.5).',
                ['property' => 'property-notMomentText'],
                true,
            ],
            'InvalidPropertyValueException::typeMismatch' => [
                static fn(): CalendarException => InvalidPropertyValueException::typeMismatch(property: 'property-typeMismatch'),
                CalendarCode::InvalidPropertyValue,
                '[CAL_4910] The value of "property-typeMismatch" is not valid: its VALUE parameter names another type than the text has.',
                ['property' => 'property-typeMismatch'],
                false,
            ],
            'InvalidPropertyValueException::timeZoneDefinedTwice' => [
                static fn(): CalendarException => InvalidPropertyValueException::timeZoneDefinedTwice(),
                CalendarCode::InvalidPropertyValue,
                '[CAL_4910] The value of "TZID" is not valid: two VTIMEZONE components define the same one in two different ways.',
                ['property' => 'TZID'],
                false,
            ],
            'InvalidPropertyValueException::unknownStatus' => [
                static fn(): CalendarException => InvalidPropertyValueException::unknownStatus(),
                CalendarCode::InvalidPropertyValue,
                '[CAL_4910] The value of "STATUS" is not valid: a VEVENT is TENTATIVE, CONFIRMED or CANCELLED.',
                ['property' => 'STATUS'],
                false,
            ],
            'InvalidPropertyValueException::unknownTransparency' => [
                static fn(): CalendarException => InvalidPropertyValueException::unknownTransparency(),
                CalendarCode::InvalidPropertyValue,
                '[CAL_4910] The value of "TRANSP" is not valid: OPAQUE or TRANSPARENT was expected.',
                ['property' => 'TRANSP'],
                false,
            ],
            'UnsupportedVersionException::notRfc5545' => [
                static fn(): CalendarException => UnsupportedVersionException::notRfc5545(version: 'version-notRfc5545'),
                CalendarCode::UnsupportedVersion,
                '[CAL_4911] The calendar has a VERSION other than "2.0"; only RFC 5545 is read.',
                ['version' => 'version-notRfc5545'],
                false,
            ],
            'UnsupportedFeatureException::periodValues' => [
                static fn(): CalendarException => UnsupportedFeatureException::periodValues(property: 'property-periodValues'),
                CalendarCode::UnsupportedFeature,
                '[CAL_4912] The stream uses "property-periodValues" values of type PERIOD, which the package does not read.',
                ['property' => 'property-periodValues'],
                false,
            ],
            'UnsupportedFeatureException::calendarScale' => [
                static fn(): CalendarException => UnsupportedFeatureException::calendarScale(scale: 'scale-calendarScale'),
                CalendarCode::UnsupportedFeature,
                '[CAL_4912] The stream uses a CALSCALE other than GREGORIAN, which the package does not read.',
                ['scale' => 'scale-calendarScale'],
                false,
            ],
            'UnsupportedFeatureException::exrule' => [
                static fn(): CalendarException => UnsupportedFeatureException::exrule(),
                CalendarCode::UnsupportedFeature,
                '[CAL_4912] The stream uses EXRULE, which RFC 5545 deprecates and the package does not read.',
                [],
                false,
            ],
            'UnsupportedFeatureException::rangedRecurrenceId' => [
                static fn(): CalendarException => UnsupportedFeatureException::rangedRecurrenceId(),
                CalendarCode::UnsupportedFeature,
                '[CAL_4912] The stream uses RECURRENCE-ID with RANGE, which the package does not read.',
                [],
                false,
            ],
            'NotACalendarException::noContentLine' => [
                static fn(): CalendarException => NotACalendarException::noContentLine(),
                CalendarCode::NotACalendar,
                '[CAL_4913] The stream is not one VCALENDAR object: it holds no content line.',
                [],
                false,
            ],
            'NotACalendarException::contentAfterEnd' => [
                static fn(): CalendarException => NotACalendarException::contentAfterEnd(),
                CalendarCode::NotACalendar,
                '[CAL_4913] The stream is not one VCALENDAR object: content follows the END of its first component.',
                [],
                false,
            ],
            'NotACalendarException::otherRoot' => [
                static fn(): CalendarException => NotACalendarException::otherRoot(),
                CalendarCode::NotACalendar,
                '[CAL_4913] The stream is not one VCALENDAR object: its first component is another.',
                [],
                false,
            ],
            'InvalidRuleException::frequencyMissing' => [
                static fn(): CalendarException => InvalidRuleException::frequencyMissing(),
                CalendarCode::InvalidRule,
                '[CAL_4920] The recurrence rule is not valid: FREQ is required.',
                ['part' => 'FREQ'],
                false,
            ],
            'InvalidRuleException::unknownFrequency' => [
                static fn(): CalendarException => InvalidRuleException::unknownFrequency(),
                CalendarCode::InvalidRule,
                '[CAL_4920] The recurrence rule is not valid: FREQ is SECONDLY, MINUTELY, HOURLY, DAILY, WEEKLY, MONTHLY or YEARLY.',
                ['part' => 'FREQ'],
                false,
            ],
            'InvalidRuleException::unknownWeekStart' => [
                static fn(): CalendarException => InvalidRuleException::unknownWeekStart(),
                CalendarCode::InvalidRule,
                '[CAL_4920] The recurrence rule is not valid: WKST is MO, TU, WE, TH, FR, SA or SU.',
                ['part' => 'WKST'],
                false,
            ],
            'InvalidRuleException::notPositiveInteger' => [
                static fn(): CalendarException => InvalidRuleException::notPositiveInteger(part: 'part-notPositiveInteger'),
                CalendarCode::InvalidRule,
                '[CAL_4920] The recurrence rule is not valid: part-notPositiveInteger is not a positive integer.',
                ['part' => 'part-notPositiveInteger'],
                false,
            ],
            'InvalidRuleException::outOfRange' => [
                static fn(): CalendarException => InvalidRuleException::outOfRange(part: 'part-outOfRange', low: 24, high: 31),
                CalendarCode::InvalidRule,
                '[CAL_4920] The recurrence rule is not valid: part-outOfRange takes integers from 24 to 31.',
                ['part' => 'part-outOfRange', 'low' => 24, 'high' => 31],
                false,
            ],
            'InvalidRuleException::outOfRangeOrZero' => [
                static fn(): CalendarException => InvalidRuleException::outOfRangeOrZero(part: 'part-outOfRangeOrZero', low: 24, high: 31),
                CalendarCode::InvalidRule,
                '[CAL_4920] The recurrence rule is not valid: part-outOfRangeOrZero takes integers from 24 to 31, zero excluded.',
                ['part' => 'part-outOfRangeOrZero', 'low' => 24, 'high' => 31],
                false,
            ],
            'InvalidRuleException::countWithUntil' => [
                static fn(): CalendarException => InvalidRuleException::countWithUntil(),
                CalendarCode::InvalidRule,
                '[CAL_4920] The recurrence rule is not valid: COUNT and UNTIL exclude each other.',
                [],
                false,
            ],
            'InvalidRuleException::ordinalDayFrequency' => [
                static fn(): CalendarException => InvalidRuleException::ordinalDayFrequency(),
                CalendarCode::InvalidRule,
                '[CAL_4920] The recurrence rule is not valid: an ordinal BYDAY needs FREQ=MONTHLY, or FREQ=YEARLY without BYWEEKNO.',
                ['part' => 'BYDAY'],
                false,
            ],
            'InvalidRuleException::monthDayWeekly' => [
                static fn(): CalendarException => InvalidRuleException::monthDayWeekly(),
                CalendarCode::InvalidRule,
                '[CAL_4920] The recurrence rule is not valid: BYMONTHDAY does not go with FREQ=WEEKLY.',
                ['part' => 'BYMONTHDAY'],
                false,
            ],
            'InvalidRuleException::yearDayFrequency' => [
                static fn(): CalendarException => InvalidRuleException::yearDayFrequency(),
                CalendarCode::InvalidRule,
                '[CAL_4920] The recurrence rule is not valid: BYYEARDAY does not go with FREQ=DAILY, WEEKLY or MONTHLY.',
                ['part' => 'BYYEARDAY'],
                false,
            ],
            'InvalidRuleException::weekNoNotYearly' => [
                static fn(): CalendarException => InvalidRuleException::weekNoNotYearly(),
                CalendarCode::InvalidRule,
                '[CAL_4920] The recurrence rule is not valid: BYWEEKNO needs FREQ=YEARLY.',
                ['part' => 'BYWEEKNO'],
                false,
            ],
            'InvalidRuleException::bySetPosAlone' => [
                static fn(): CalendarException => InvalidRuleException::bySetPosAlone(),
                CalendarCode::InvalidRule,
                '[CAL_4920] The recurrence rule is not valid: BYSETPOS needs another BYxxx rule part.',
                ['part' => 'BYSETPOS'],
                false,
            ],
            'InvalidRuleException::notNameValue' => [
                static fn(): CalendarException => InvalidRuleException::notNameValue(position: 17),
                CalendarCode::InvalidRule,
                '[CAL_4920] The recurrence rule is not valid: rule part 17 is not NAME=VALUE.',
                ['position' => 17],
                false,
            ],
            'InvalidRuleException::repeatedPart' => [
                static fn(): CalendarException => InvalidRuleException::repeatedPart(part: 'part-repeatedPart'),
                CalendarCode::InvalidRule,
                '[CAL_4920] The recurrence rule is not valid: part-repeatedPart appears more than once.',
                ['part' => 'part-repeatedPart'],
                false,
            ],
            'InvalidRuleException::unknownPart' => [
                static fn(): CalendarException => InvalidRuleException::unknownPart(part: 'part-unknownPart'),
                CalendarCode::InvalidRule,
                '[CAL_4920] The recurrence rule is not valid: a rule part is not one of RFC 5545.',
                ['part' => 'part-unknownPart'],
                false,
            ],
            'InvalidRuleException::notIntegerList' => [
                static fn(): CalendarException => InvalidRuleException::notIntegerList(part: 'part-notIntegerList'),
                CalendarCode::InvalidRule,
                '[CAL_4920] The recurrence rule is not valid: part-notIntegerList is not a list of integers.',
                ['part' => 'part-notIntegerList'],
                false,
            ],
            'InvalidRuleException::untilNotMoment' => [
                static fn(): CalendarException => InvalidRuleException::untilNotMoment(previous: InvalidPeriodException::notMomentText()),
                CalendarCode::InvalidRule,
                '[CAL_4920] The recurrence rule is not valid: UNTIL is neither DATE nor DATE-TIME text.',
                ['part' => 'UNTIL'],
                true,
            ],
            'InvalidRuleException::ordinalOutOfRange' => [
                static fn(): CalendarException => InvalidRuleException::ordinalOutOfRange(),
                CalendarCode::InvalidRule,
                '[CAL_4920] The recurrence rule is not valid: a BYDAY ordinal runs from -53 to 53.',
                ['part' => 'BYDAY'],
                false,
            ],
            'InvalidRuleException::notWeekdayNum' => [
                static fn(): CalendarException => InvalidRuleException::notWeekdayNum(),
                CalendarCode::InvalidRule,
                '[CAL_4920] The recurrence rule is not valid: a BYDAY value is a weekday with an optional ordinal, such as MO or -1SU.',
                ['part' => 'BYDAY'],
                false,
            ],
            'InvalidPeriodException::durationOutOfRange' => [
                static fn(): CalendarException => InvalidPeriodException::durationOutOfRange(),
                CalendarCode::InvalidPeriod,
                '[CAL_4940] The period is not valid: a duration counts from 0 to 999999 days and from 0 to 999999999 seconds.',
                [],
                false,
            ],
            'InvalidPeriodException::notDuration' => [
                static fn(): CalendarException => InvalidPeriodException::notDuration(),
                CalendarCode::InvalidPeriod,
                '[CAL_4940] The period is not valid: the text is not a duration of RFC 5545 §3.3.6.',
                [],
                false,
            ],
            'InvalidPeriodException::endsBeforeStart' => [
                static fn(): CalendarException => InvalidPeriodException::endsBeforeStart(),
                CalendarCode::InvalidPeriod,
                '[CAL_4940] The period is not valid: it ends before it starts.',
                [],
                false,
            ],
            'InvalidPeriodException::occurrenceEndsBeforeStart' => [
                static fn(): CalendarException => InvalidPeriodException::occurrenceEndsBeforeStart(),
                CalendarCode::InvalidPeriod,
                '[CAL_4940] The period is not valid: an occurrence ends before it starts.',
                [],
                false,
            ],
            'InvalidPeriodException::notADate' => [
                static fn(): CalendarException => InvalidPeriodException::notADate(),
                CalendarCode::InvalidPeriod,
                '[CAL_4940] The period is not valid: the year, the month and the day name no date of the calendar.',
                [],
                false,
            ],
            'InvalidPeriodException::notMomentText' => [
                static fn(): CalendarException => InvalidPeriodException::notMomentText(),
                CalendarCode::InvalidPeriod,
                '[CAL_4940] The period is not valid: the text is neither DATE nor DATE-TIME (RFC 5545 §3.3.4, §3.3.5).',
                [],
                false,
            ],
            'InvalidPeriodException::notTimeOfDay' => [
                static fn(): CalendarException => InvalidPeriodException::notTimeOfDay(),
                CalendarCode::InvalidPeriod,
                '[CAL_4940] The period is not valid: the text names no time of day.',
                [],
                false,
            ],
            'InvalidPeriodException::yearOutOfRange' => [
                static fn(): CalendarException => InvalidPeriodException::yearOutOfRange(),
                CalendarCode::InvalidPeriod,
                '[CAL_4940] The period is not valid: times run from the year 1 to the year 9999.',
                [],
                false,
            ],
            'UnknownTimeZoneException::notInDatabase' => [
                static fn(): CalendarException => UnknownTimeZoneException::notInDatabase(timeZone: 'timeZone-notInDatabase'),
                CalendarCode::UnknownTimeZone,
                '[CAL_4941] The time zone is neither in the IANA database nor defined by the stream.',
                ['timeZone' => 'timeZone-notInDatabase'],
                false,
            ],
            'UnknownTimeZoneException::offsetOutOfRange' => [
                static fn(): CalendarException => UnknownTimeZoneException::offsetOutOfRange(offset: 17),
                CalendarCode::UnknownTimeZone,
                '[CAL_4941] A fixed time zone is at most 23:59:59 east or west of UTC.',
                ['offset' => 17],
                false,
            ],
            'UnknownTimeZoneException::idNotUtf8' => [
                static fn(): CalendarException => UnknownTimeZoneException::idNotUtf8(),
                CalendarCode::UnknownTimeZone,
                '[CAL_4941] The id of a time zone the stream defines is not UTF-8.',
                [],
                false,
            ],
            'UnknownTimeZoneException::definedOffsetOutOfRange' => [
                static fn(): CalendarException => UnknownTimeZoneException::definedOffsetOutOfRange(timeZone: 'timeZone-definedOffsetOutOfRange'),
                CalendarCode::UnknownTimeZone,
                '[CAL_4941] A time zone the stream defines has an offset beyond 23:59:59 east or west of UTC.',
                ['timeZone' => 'timeZone-definedOffsetOutOfRange'],
                false,
            ],
            'UnknownTimeZoneException::transitionsOutOfOrder' => [
                static fn(): CalendarException => UnknownTimeZoneException::transitionsOutOfOrder(timeZone: 'timeZone-transitionsOutOfOrder'),
                CalendarCode::UnknownTimeZone,
                '[CAL_4941] A time zone the stream defines lists its transitions out of order.',
                ['timeZone' => 'timeZone-transitionsOutOfOrder'],
                false,
            ],
            'InvalidEventException::productIdNotText' => [
                static fn(): CalendarException => InvalidEventException::productIdNotText(),
                CalendarCode::InvalidEvent,
                '[CAL_4942] The event is not valid: PRODID is UTF-8 text without control characters.',
                [],
                false,
            ],
            'InvalidEventException::sharedUid' => [
                static fn(): CalendarException => InvalidEventException::sharedUid(uid: 'uid-sharedUid'),
                CalendarCode::InvalidEvent,
                '[CAL_4942] The event is not valid: two events share a UID.',
                ['uid' => 'uid-sharedUid'],
                false,
            ],
            'InvalidEventException::sharedRecurrence' => [
                static fn(): CalendarException => InvalidEventException::sharedRecurrence(uid: 'uid-sharedRecurrence'),
                CalendarCode::InvalidEvent,
                '[CAL_4942] The event is not valid: two events share a UID and a recurrence id.',
                ['uid' => 'uid-sharedRecurrence'],
                false,
            ],
            'InvalidEventException::uidNotText' => [
                static fn(): CalendarException => InvalidEventException::uidNotText(),
                CalendarCode::InvalidEvent,
                '[CAL_4942] The event is not valid: the UID is UTF-8 text of 1 to 1024 characters without control characters.',
                [],
                false,
            ],
            'InvalidEventException::textNotUtf8' => [
                static fn(): CalendarException => InvalidEventException::textNotUtf8(),
                CalendarCode::InvalidEvent,
                '[CAL_4942] The event is not valid: SUMMARY, DESCRIPTION and LOCATION are UTF-8 text.',
                [],
                false,
            ],
            'InvalidEventException::negativeSequence' => [
                static fn(): CalendarException => InvalidEventException::negativeSequence(),
                CalendarCode::InvalidEvent,
                '[CAL_4942] The event is not valid: SEQUENCE is not negative.',
                [],
                false,
            ],
            'InvalidEventException::endAndDuration' => [
                static fn(): CalendarException => InvalidEventException::endAndDuration(),
                CalendarCode::InvalidEvent,
                '[CAL_4942] The event is not valid: DTEND and DURATION exclude each other.',
                [],
                false,
            ],
            'InvalidEventException::allDayPartOfDay' => [
                static fn(): CalendarException => InvalidEventException::allDayPartOfDay(),
                CalendarCode::InvalidEvent,
                '[CAL_4942] The event is not valid: an all-day event lasts whole days.',
                [],
                false,
            ],
            'InvalidEventException::endOfAnotherKind' => [
                static fn(): CalendarException => InvalidEventException::endOfAnotherKind(),
                CalendarCode::InvalidEvent,
                '[CAL_4942] The event is not valid: DTEND and DTSTART are both dates, both floating times or both times with a zone.',
                [],
                false,
            ],
            'InvalidEventException::endBeforeStart' => [
                static fn(): CalendarException => InvalidEventException::endBeforeStart(),
                CalendarCode::InvalidEvent,
                '[CAL_4942] The event is not valid: DTEND comes before DTSTART.',
                [],
                false,
            ],
            'InvalidEventException::additionOfAnotherKind' => [
                static fn(): CalendarException => InvalidEventException::additionOfAnotherKind(),
                CalendarCode::InvalidEvent,
                '[CAL_4942] The event is not valid: RDATE and DTSTART are both dates or both times.',
                [],
                false,
            ],
            'InvalidEventException::allDayExcludesTimes' => [
                static fn(): CalendarException => InvalidEventException::allDayExcludesTimes(),
                CalendarCode::InvalidEvent,
                '[CAL_4942] The event is not valid: an all-day event excludes dates, not times.',
                [],
                false,
            ],
            'InvalidRequestException::slotTooShort' => [
                static fn(): CalendarException => InvalidRequestException::slotTooShort(),
                CalendarCode::InvalidRequest,
                '[CAL_4960] The scheduling request is not valid: a slot and its step last at least one second.',
                [],
                false,
            ],
            'ExpansionLimitException::occurrences' => [
                static fn(): CalendarException => ExpansionLimitException::occurrences(limit: 17),
                CalendarCode::ExpansionLimit,
                '[CAL_4921] The expansion would return more than 17 occurrences; ask for a shorter window.',
                ['limit' => 17],
                false,
            ],
            'ExpansionLimitException::iterations' => [
                static fn(): CalendarException => ExpansionLimitException::iterations(limit: 17),
                CalendarCode::ExpansionLimit,
                '[CAL_4921] The recurrence rule needed more than 17 steps to reach the window; it is refused rather than followed.',
                ['limit' => 17],
                false,
            ],
            'CalendarConfigurationException::outOfRange' => [
                static fn(): CalendarException => CalendarConfigurationException::outOfRange(setting: 'setting-outOfRange', maximum: 24),
                CalendarCode::InvalidSetting,
                '[CAL_4980] The setting "setting-outOfRange" runs from 1 to 24.',
                ['setting' => 'setting-outOfRange', 'maximum' => 24],
                false,
            ],
        ];
    }

    /** @param array<string, mixed> $data */
    #[DataProvider('namedConstructors')]
    #[Test]
    public function aNamedConstructorWritesItsRuleAndKeepsItsData(\Closure $build, CalendarCode $code, string $message, array $data, bool $keepsARefusal): void
    {
        $failure = $build();

        self::assertInstanceOf(CalendarException::class, $failure);
        self::assertSame($code, $failure->errorCode);
        self::assertSame($code->value, $failure->getCode());
        self::assertSame($message, $failure->getMessage());

        foreach ($data as $property => $value) {
            self::assertSame($value, $failure->{$property}, $property);
        }

        self::assertSame($keepsARefusal, $failure->getPrevious() instanceof InvalidPeriodException);
    }

    #[Test]
    public function everyNamedConstructorHasACase(): void
    {
        $named = [];

        foreach (glob(__DIR__ . '/../../../src/Exception/*Exception.php') ?: [] as $file) {
            $name = 'KaririCode\\Calendar\\Exception\\' . basename($file, '.php');

            if (!class_exists($name) && !interface_exists($name)) {
                self::fail($name . ' is not a type');
            }

            $class = new ReflectionClass($name);

            foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC | ReflectionMethod::IS_STATIC) as $method) {
                if ($method->getDeclaringClass()->getName() === $class->getName()) {
                    $named[] = $class->getShortName() . '::' . $method->getName();
                }
            }
        }

        sort($named);
        $cases = array_keys(self::namedConstructors());
        sort($cases);

        self::assertSame($named, $cases);
    }
}
