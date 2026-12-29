<?php

declare(strict_types=1);

namespace KaririCode\Calendar\Exception;

// ── Exception: StreamRejectedException ───────────────────────────────
// The marker of a stream the reader cannot read.
// ─────────────────────────────────────────────────────────────────────

/**
 * An iCalendar stream the reader cannot read (4900-4913): empty, too
 * large, not UTF-8, a content line out of the grammar, components out of
 * balance or too many, a property missing, repeated or of the wrong type,
 * a version or a feature the package does not read, not one VCALENDAR
 * object. The stream is refused whole; nothing of it is returned.
 *
 * Implemented by the final classes of family Protocol:
 * DuplicatePropertyException, EmptyStreamException,
 * InvalidEncodingException, InvalidPropertyValueException,
 * LineTooLongException, MalformedLineException, MissingPropertyException,
 * NestingTooDeepException, NotACalendarException, StreamTooLargeException,
 * TooManyComponentsException, UnbalancedComponentException,
 * UnsupportedFeatureException, UnsupportedVersionException. Since 2.0.0 it
 * is an interface: each failure is its own final class (ADR-007), and a
 * catch of this name keeps working.
 *
 * Preconditions: implemented only by the final exceptions of this
 * namespace.
 *
 * Thread-safety: an interface.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Calendar\Core\Ics\IcsReader;
 * use KaririCode\Calendar\Exception\CalendarCode;
 * use KaririCode\Calendar\Exception\StreamRejectedException;
 *
 * $ics = implode("\r\n", [
 *     'BEGIN:VCALENDAR',
 *     'VERSION:2.0',
 * ]);
 *
 * try {
 *     new IcsReader()->read($ics);   // a truncated upload
 * } catch (StreamRejectedException $refused) {
 * }
 *
 * assert(isset($refused) && $refused->errorCode === CalendarCode::UnbalancedComponent);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-006, ADR-007.
 *
 * @see https://www.rfc-editor.org/rfc/rfc5545#section-3.1
 *
 * @api
 */
interface StreamRejectedException extends CalendarException {}
