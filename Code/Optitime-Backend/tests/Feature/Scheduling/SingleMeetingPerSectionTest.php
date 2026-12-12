<?php

namespace Tests\Feature\Scheduling;

use App\Models\Course;
use App\Models\CourseSection;
use App\Scheduling\ScheduleSettings;
use App\Scheduling\TimeGrid;
use App\Services\SectionMeetingPlanner;
use PHPUnit\Framework\TestCase;

/**
 * A section takes one place in the week, for as long as its teaching lasts.
 *
 * The old grid cut every course into lectures of one standard length, so a
 * three-hour course arrived as three separate hours scattered across the week
 * and a ninety-minute lab was rounded to fit a box. A lecture now runs for as
 * long as the course says, once, and the week is built around that.
 */
class SingleMeetingPerSectionTest extends TestCase
{
    private function settings(array $overrides = []): ScheduleSettings
    {
        return ScheduleSettings::fromArray($overrides + [
            'study_days' => ['sunday' => true],
            'day_start' => '08:00',
            'day_end' => '16:00',
            'step_minutes' => 30,
            'gap_minutes' => 0,
            'break_times' => [],
            'hard_constraints' => [],
            'soft_constraints' => [],
            'room_constraints' => [],
            'load_settings' => [],
            'capacity_threshold' => 1.0,
            'max_daily_lectures' => 0,
        ]);
    }

    private function course(int $required, ?int $room = null, ?int $lab = null): Course
    {
        $course = new Course;
        $course->required_hours = $required;
        $course->room_consumed_hours = $room;
        $course->lab_consumed_hours = $lab;

        return $course;
    }

    private function section(string $type = 'room'): CourseSection
    {
        $section = new CourseSection;
        $section->section_type = $type;

        return $section;
    }

    private function plan(Course $course, CourseSection $section, ?ScheduleSettings $settings = null): array
    {
        $settings ??= $this->settings();

        return SectionMeetingPlanner::meetings($course, $section, $settings, TimeGrid::for($settings));
    }

    public function test_a_three_hour_course_is_one_three_hour_lecture(): void
    {
        $this->assertSame([180], $this->plan($this->course(3), $this->section()));
    }

    public function test_a_lab_is_one_lecture_of_the_hours_the_lab_consumes(): void
    {
        $course = $this->course(3, room: 3, lab: 2);

        $this->assertSame([120], $this->plan($course, $this->section('lab')));
        // And the theory half of the same course keeps its own three hours.
        $this->assertSame([180], $this->plan($course, $this->section()));
    }

    public function test_the_credit_hours_do_not_decide_how_long_the_lecture_is(): void
    {
        // Same credit, different contact time: a course worth three hours that
        // meets for two is a two-hour lecture.
        $this->assertSame([120], $this->plan($this->course(3, room: 2), $this->section()));
        $this->assertSame([240], $this->plan($this->course(3, room: 4), $this->section()));
    }

    public function test_a_section_may_ask_to_be_split(): void
    {
        $section = $this->section();
        $section->meetings_per_week = 2;

        // Three hours asked for in two sittings: an hour and a half each, and
        // they still add up to the week the course carries.
        $plan = $this->plan($this->course(3), $section);
        $this->assertSame([90, 90], $plan);
        $this->assertSame(180, array_sum($plan));
    }

    public function test_a_section_may_state_a_length_of_its_own(): void
    {
        $section = $this->section();
        $section->meeting_minutes = 45;

        $this->assertSame([45], $this->plan($this->course(3), $section));
    }

    public function test_an_odd_split_still_adds_up_to_the_whole_week(): void
    {
        $section = $this->section();
        $section->meetings_per_week = 4;

        // Three hours in four sittings does not divide evenly on a five-minute
        // grain; the remainder joins the first rather than being lost.
        $plan = $this->plan($this->course(3), $section);
        $this->assertCount(4, $plan);
        $this->assertSame(180, array_sum($plan));
    }

    public function test_a_lecture_no_stretch_of_the_day_can_hold_is_split_rather_than_dropped(): void
    {
        // Lunch cuts the day into two stretches of four hours; a six-hour
        // course cannot be taught in one sitting anywhere in this week.
        $settings = $this->settings([
            'break_times' => [['day' => 'sunday', 'start' => '12:00', 'end' => '13:00']],
        ]);

        $plan = $this->plan($this->course(6), $this->section(), $settings);

        $this->assertSame([180, 180], $plan);
        foreach ($plan as $minutes) {
            $this->assertLessThanOrEqual(240, $minutes, 'a meeting longer than any open stretch can never be placed');
        }
    }

    public function test_it_splits_when_the_people_teaching_it_cannot_take_it_whole(): void
    {
        $settings = $this->settings();

        // The day has room for three hours; whoever teaches this is only ever
        // free in stretches of ninety minutes.
        $plan = SectionMeetingPlanner::meetings(
            $this->course(3),
            $this->section(),
            $settings,
            TimeGrid::for($settings),
            fn (int $minutes): bool => $minutes <= 90,
        );

        $this->assertSame([90, 90], $plan);
        $this->assertSame(180, array_sum($plan));
    }

    public function test_a_stated_length_is_a_decision_the_fit_test_does_not_overrule(): void
    {
        $settings = $this->settings();
        $section = $this->section();
        $section->meeting_minutes = 180;

        // Somebody chose three hours for this section. If nobody can take it,
        // that is a problem to report, not one to quietly rewrite.
        $plan = SectionMeetingPlanner::meetings(
            $this->course(3),
            $section,
            $settings,
            TimeGrid::for($settings),
            fn (int $minutes): bool => $minutes <= 90,
        );

        $this->assertSame([180], $plan);
    }

    public function test_a_lecture_that_fits_the_day_is_left_whole(): void
    {
        $settings = $this->settings([
            'break_times' => [['day' => 'sunday', 'start' => '12:00', 'end' => '13:00']],
        ]);

        // Four hours fits the morning exactly, so it stays one lecture.
        $this->assertSame([240], $this->plan($this->course(4), $this->section(), $settings));
    }
}
