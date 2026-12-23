<?php

namespace App\Support\Calendar;

use Carbon\CarbonImmutable;

/**
 * An iCalendar file (RFC 5545), as calendar applications read one.
 *
 * Three kinds of time go in:
 *  - whole days (exams, holidays, the term's milestones), as DATE values
 *    with the end the day after the last, as the standard has it;
 *  - moments (a window opening, a registration turn), in UTC with a "Z";
 *  - lecture times, which the timetable keeps as the institution's own clock
 *    time ("08:00") with no zone, written "floating" so every calendar shows
 *    them at the hour on the timetable.
 *
 * Lines end in CRLF and are folded at 75 octets; text is escaped.
 */
final class IcsWriter
{
    /** @var list<string> */
    private array $lines = [];

    public function __construct(string $name, string $description = '')
    {
        $this->lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//OptiTime//Academic calendar//AR',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:'.self::text($name),
        ];
        if ($description !== '') {
            $this->lines[] = 'X-WR-CALDESC:'.self::text($description);
        }
        // Calendar applications that honour it fetch the subscription again every few hours.
        $this->lines[] = 'REFRESH-INTERVAL;VALUE=DURATION:PT6H';
        $this->lines[] = 'X-PUBLISHED-TTL:PT6H';
    }

    /** An event of whole days, from `$first` to `$last`, both included. */
    public function allDay(string $uid, string $summary, string $first, string $last, string $description = '', string $category = ''): self
    {
        $end = CarbonImmutable::parse($last)->addDay();

        return $this->event($uid, $summary, [
            'DTSTART;VALUE=DATE:'.CarbonImmutable::parse($first)->format('Ymd'),
            'DTEND;VALUE=DATE:'.$end->format('Ymd'),
        ], $description, $category, transparent: true);
    }

    /** An event between two moments, written in UTC. */
    public function moment(string $uid, string $summary, CarbonImmutable $start, CarbonImmutable $end, string $description = '', string $category = ''): self
    {
        return $this->event($uid, $summary, [
            'DTSTART:'.$start->utc()->format('Ymd\THis\Z'),
            'DTEND:'.$end->utc()->format('Ymd\THis\Z'),
        ], $description, $category, transparent: true);
    }

    /** An event at the institution's clock time on a day ("2026-10-04", "08:00"). */
    public function local(string $uid, string $summary, string $day, string $from, string $to, string $location = '', string $description = '', string $category = ''): self
    {
        $date = CarbonImmutable::parse($day)->format('Ymd');
        $clock = fn (string $time) => str_replace(':', '', substr($time, 0, 5)).'00';

        return $this->event($uid, $summary, [
            'DTSTART:'.$date.'T'.$clock($from),
            'DTEND:'.$date.'T'.$clock($to),
            ...($location !== '' ? ['LOCATION:'.self::text($location)] : []),
        ], $description, $category, transparent: false);
    }

    public function render(): string
    {
        $out = '';
        foreach ([...$this->lines, 'END:VCALENDAR'] as $line) {
            $out .= self::fold($line)."\r\n";
        }

        return $out;
    }

    /** @param  list<string>  $times */
    private function event(string $uid, string $summary, array $times, string $description, string $category, bool $transparent): self
    {
        $this->lines[] = 'BEGIN:VEVENT';
        $this->lines[] = 'UID:'.self::text($uid).'@optitime';
        $this->lines[] = 'DTSTAMP:'.CarbonImmutable::now()->utc()->format('Ymd\THis\Z');
        foreach ($times as $line) {
            $this->lines[] = $line;
        }
        $this->lines[] = 'SUMMARY:'.self::text($summary);
        if ($description !== '') {
            $this->lines[] = 'DESCRIPTION:'.self::text($description);
        }
        if ($category !== '') {
            $this->lines[] = 'CATEGORIES:'.self::text($category);
        }
        // A holiday or an open window does not make anyone busy; a lecture does.
        $this->lines[] = 'TRANSP:'.($transparent ? 'TRANSPARENT' : 'OPAQUE');
        $this->lines[] = 'END:VEVENT';

        return $this;
    }

    /** Backslashes, semicolons, commas and line breaks, escaped as the standard asks. */
    public static function text(string $value): string
    {
        return str_replace(
            ['\\', ';', ',', "\r\n", "\n", "\r"],
            ['\\\\', '\\;', '\\,', '\\n', '\\n', '\\n'],
            $value,
        );
    }

    /**
     * A line longer than 75 octets continues on the next, after a space;
     * never inside a character, so Arabic text stays whole.
     */
    public static function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }
        $parts = [];
        $current = '';
        $limit = 75;
        foreach (mb_str_split($line) as $char) {
            if (strlen($current) + strlen($char) > $limit) {
                $parts[] = $current;
                $current = '';
                // Continuation lines start with a space, which counts.
                $limit = 74;
            }
            $current .= $char;
        }
        $parts[] = $current;

        return implode("\r\n ", $parts);
    }
}
