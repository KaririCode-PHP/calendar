"""Regenerates rrule.json: random recurrence rules and the times python-dateutil
gives for them, the oracle of tests/Unit/Core/Recurrence/DateutilTest.php.

    python3 tests/Fixture/Dateutil/generate.py > tests/Fixture/Dateutil/rrule.json

Requires python-dateutil 2.9. Rules mixing plain and ordinal BYDAY are not
generated (dateutil intersects them, RFC 5545 unites them), nor BYWEEKNO
53 or -53 and 52 or -52 (dateutil miscounts the weeks of the year before:
ADR-002). Each case starts at a random DTSTART and lists the times up to a
window that suits its frequency, at most 40.
"""
import calendar, itertools, json, random, signal, sys
from datetime import datetime, timedelta
from dateutil import rrule as R

FREQS = ['YEARLY', 'MONTHLY', 'WEEKLY', 'DAILY', 'HOURLY', 'MINUTELY', 'SECONDLY']
CODES = dict(zip(FREQS, [R.YEARLY, R.MONTHLY, R.WEEKLY, R.DAILY, R.HOURLY, R.MINUTELY, R.SECONDLY]))
DAYS = ['MO', 'TU', 'WE', 'TH', 'FR', 'SA', 'SU']
SPAN = {'YEARLY': 365 * 40, 'MONTHLY': 365 * 6, 'WEEKLY': 400, 'DAILY': 120, 'HOURLY': 6, 'MINUTELY': 0.3, 'SECONDLY': 0.01}


class Slow(Exception):
    pass


def _alarm(*_):
    raise Slow()


def pick(r, pool, k):
    return sorted(set(r.choice(pool) for _ in range(k)))


def case(r):
    f = r.choice(FREQS)
    parts, kw = {'FREQ': f}, {}
    if r.random() < 0.4:
        parts['INTERVAL'] = kw['interval'] = r.choice([1, 2, 3, 4, 5, 7, 10, 13, 24, 25, 60, 90])
    if r.random() < 0.3:
        parts['BYMONTH'] = kw['bymonth'] = pick(r, list(range(1, 13)), r.randint(1, 4))
    if f != 'WEEKLY' and r.random() < 0.3:
        parts['BYMONTHDAY'] = kw['bymonthday'] = pick(r, [x for x in range(-31, 32) if x], r.randint(1, 3))
    if f in ('YEARLY', 'HOURLY', 'MINUTELY', 'SECONDLY') and r.random() < 0.2:
        parts['BYYEARDAY'] = kw['byyearday'] = pick(r, [x for x in range(-366, 367) if x], r.randint(1, 4))
    if f == 'YEARLY' and r.random() < 0.25:
        parts['BYWEEKNO'] = kw['byweekno'] = pick(r, [x for x in range(-51, 52) if x], r.randint(1, 3))
    if r.random() < 0.45:
        if f in ('MONTHLY', 'YEARLY') and 'BYWEEKNO' not in parts and r.random() < 0.5:
            limit = 5 if f == 'MONTHLY' or 'BYMONTH' in parts else 53
            items = sorted({(r.randrange(7), r.choice([x for x in range(-limit, limit + 1) if x])) for _ in range(r.randint(1, 3))})
            parts['BYDAY'] = ['%d%s' % (n, DAYS[d]) for d, n in items]
            kw['byweekday'] = [R.weekday(d, n) for d, n in items]
        else:
            days = pick(r, list(range(7)), r.randint(1, 4))
            parts['BYDAY'], kw['byweekday'] = [DAYS[d] for d in days], days
    if r.random() < 0.3:
        parts['BYHOUR'] = kw['byhour'] = pick(r, list(range(24)), r.randint(1, 4))
    if r.random() < 0.25:
        parts['BYMINUTE'] = kw['byminute'] = pick(r, list(range(60)), r.randint(1, 3))
    if r.random() < 0.15:
        parts['BYSECOND'] = kw['bysecond'] = pick(r, list(range(60)), r.randint(1, 3))
    if any(k.startswith('BY') for k in parts) and r.random() < 0.2:
        parts['BYSETPOS'] = kw['bysetpos'] = pick(r, [x for x in range(-10, 11) if x], r.randint(1, 3))
    if r.random() < 0.2:
        w = r.randrange(7)
        parts['WKST'], kw['wkst'] = DAYS[w], w
    start = datetime(r.randint(1990, 2035), r.randint(1, 12), r.randint(1, 28), r.randint(0, 23), r.randint(0, 59), r.randint(0, 59))
    if r.random() < 0.15:
        start = start.replace(day=min(r.choice([29, 30, 31]), calendar.monthrange(start.year, start.month)[1]))
    end = start + timedelta(days=SPAN[f])
    text = ';'.join(k + '=' + (','.join(map(str, v)) if isinstance(v, list) else str(v)) for k, v in parts.items())
    return f, kw, start, end, text


def main(seed=5545, count=320):
    signal.signal(signal.SIGALRM, _alarm)
    r = random.Random(seed)
    cases = []
    while len(cases) < count:
        f, kw, start, end, text = case(r)
        signal.setitimer(signal.ITIMER_REAL, 1.0)
        try:
            times = [d.strftime('%Y%m%dT%H%M%S') for d in itertools.islice(R.rrule(CODES[f], dtstart=start, until=end, cache=False, **kw), 40)]
        except (Slow, ValueError):
            continue
        finally:
            signal.setitimer(signal.ITIMER_REAL, 0)
        cases.append({'rule': text, 'start': start.strftime('%Y%m%dT%H%M%S'), 'until': end.strftime('%Y%m%dT%H%M%S'), 'times': times})
    json.dump({'generator': 'python-dateutil 2.9.0.post0, seed %d' % seed, 'cases': cases}, sys.stdout, indent=0)
    sys.stdout.write('\n')


main()
