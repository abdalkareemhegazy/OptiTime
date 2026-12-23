<?php

namespace App\Enums;

/**
 * The kinds of window whose work the system does itself (plan:
 * `semester_windows.type`; proposal: "a time window for each operation —
 * availability, advising, registration, add and drop, withdrawal, grade
 * entry, appeals"), and building the term's timetable beside them.
 *
 * Each is one of the kinds the installation keeps (App\Support\Calendar\WindowKind,
 * a setting), with its names, whom it concerns and whether they are told, and
 * beside them the kinds academic affairs adds of its own. Here is only what the code itself needs: which of the system's
 * kinds a screen already holds its work to.
 *
 * A window restricts only what it names, and only once the semester has a
 * window of that kind at all: a semester with no availability window leaves
 * availability open, as it always was.
 */
enum WindowType: string
{
    case Availability = 'availability';
    case Timetabling = 'timetabling';
    case Advising = 'advising';
    case Registration = 'registration';
    case AddDrop = 'add_drop';
    case Withdrawal = 'withdrawal';
    case GradeEntry = 'grade_entry';
    case GradeAppeal = 'grade_appeal';
    case Evaluation = 'evaluation';
    case GraduationApplication = 'graduation_application';

    /** Whether a screen already holds its work to this window. */
    public function enforced(): bool
    {
        return in_array($this, [self::Availability, self::Timetabling, self::GradeEntry], true);
    }

    /** Where the people told of a window of this kind go to do its work; the calendar for the others. */
    public function route(): string
    {
        return match ($this) {
            self::Availability => '/instructor/availability',
            self::Timetabling => '/coordinator/weekly-schedule',
            self::GradeEntry => '/exams',
            default => '/calendar',
        };
    }
}
