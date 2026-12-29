<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Exception;

use KaririCode\Exception\CodeBlock;
use KaririCode\Exception\ErrorCode;
use Override;

// ── Exception: CalendarCode ──────────────────────────────────────────
// The codes of block CAL 4900–4999 in kariricode/exception's registry.
// ─────────────────────────────────────────────────────────────────────

/**
 * Every code the package throws. 4900–4919 are an iCalendar stream the
 * reader cannot read, 4920–4939 a recurrence rule and its expansion,
 * 4940–4959 an event, a period or a time zone, 4960–4979 free/busy and
 * scheduling, 4980–4999 a setting of the package. A code is stable: a case
 * is never renumbered or reused (registry rule 4).
 *
 * Preconditions: none.
 *
 * Thread-safety: an enum.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Calendar\Exception\CalendarCode;
 * use KaririCode\Calendar\Exception\InvalidRuleException;
 * use KaririCode\Calendar\ValueObject\RecurrenceRule;
 *
 * try {
 *     RecurrenceRule::parse('FREQ=OFTEN');
 * } catch (InvalidRuleException $refused) {
 * }
 *
 * assert(isset($refused) && $refused->errorCode === CalendarCode::InvalidRule);
 * assert(CalendarCode::InvalidRule->value === 4920 && CalendarCode::prefix() === 'CAL');
 * ```
 *
 * References: ADR-006; kariricode/exception, CODE-BLOCKS.md.
 *
 * @api
 */
enum CalendarCode: int implements ErrorCode
{
    case EmptyStream = 4900;
    case StreamTooLarge = 4901;
    case InvalidEncoding = 4902;
    case MalformedLine = 4903;
    case LineTooLong = 4904;
    case UnbalancedComponent = 4905;
    case TooManyComponents = 4906;
    case NestingTooDeep = 4907;
    case MissingProperty = 4908;
    case DuplicateProperty = 4909;
    case InvalidPropertyValue = 4910;
    case UnsupportedVersion = 4911;
    case UnsupportedFeature = 4912;
    case NotACalendar = 4913;
    case InvalidRule = 4920;
    case ExpansionLimit = 4921;
    case InvalidPeriod = 4940;
    case UnknownTimeZone = 4941;
    case InvalidEvent = 4942;
    case InvalidRequest = 4960;
    case InvalidSetting = 4980;

    #[Override]
    public static function prefix(): string
    {
        return 'CAL';
    }

    #[Override]
    public static function block(): CodeBlock
    {
        return new CodeBlock(4900, 4999);
    }
}
