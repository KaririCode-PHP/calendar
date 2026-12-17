<?php

declare(strict_types=1);

/*
 * Fixtures the documentation examples share (KaririCode Spec 4.6.0 §17.3).
 *
 * `kcode docs:examples:run` runs every PHP example of the README and of
 * docs/ in a fresh process, after Composer's autoloader and this file. The
 * examples read the exports of tests/Fixture/Ics: a Google Calendar feed,
 * an Outlook invitation and an Apple Calendar export.
 */

/** The text of an export in tests/Fixture/Ics: google.ics, outlook.ics, apple.ics. */
function demo_ics(string $name): string
{
    return (string) file_get_contents(__DIR__ . '/../Fixture/Ics/' . basename($name));
}
