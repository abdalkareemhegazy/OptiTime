<?php

namespace App\Http\Requests;

use App\Scheduling\ConstraintCatalogue;
use Illuminate\Foundation\Http\FormRequest;

class GenerateScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'algorithm' => 'required|string|in:genetic,backtracking,hybrid',
        ] + self::weekRules();
    }

    /**
     * The week a run is asked to build, as a run and the check made before one
     * (Phase 6, step 7) both read it.
     *
     * @return array<string, mixed>
     */
    public static function weekRules(): array
    {
        $kept = static fn (string $list): array => [
            "{$list}.*.id" => 'nullable|string|max:64',
            "{$list}.*.section_instructor_id" => 'required|uuid',
            "{$list}.*.room_id" => 'required|uuid',
            "{$list}.*.day" => 'required|string|max:32',
            "{$list}.*.start" => 'required|date_format:H:i',
            "{$list}.*.end" => 'required|date_format:H:i',
            "{$list}.*.week_pattern" => 'nullable|string|in:every,odd,even',
        ];

        return [
            'semester_id' => 'required|uuid|exists:semesters,id',
            // Which college to build the week for. Absent means all of them,
            // which is what every request meant before this existed.
            'faculty_id' => 'nullable|uuid|exists:faculties,id',
            'department_id' => 'nullable|uuid|exists:departments,id',
            'schedule_settings' => 'nullable|array',
            'settings_id' => 'nullable|uuid|exists:schedule_settings,id',
            'baseDraft' => 'nullable|array',
            'baseDraft.sessions' => 'nullable|array',
            'rooms_override' => 'nullable|array',
            'rooms_override.*.id' => 'uuid',
            'rooms_override.*.capacity' => 'integer|min:0',
            'rooms_override.*.is_lab' => 'boolean',
            'rooms_override.*.status' => 'nullable|string|max:30',
            'seed' => 'nullable|integer',
            'instructor_availabilities' => 'nullable|array',
            'instructor_availabilities.*.instructor_id' => 'required|uuid',
            'instructor_availabilities.*.day_of_week' => 'required|string|max:32',
            'instructor_availabilities.*.start' => 'required|string|max:8',
            'instructor_availabilities.*.end' => 'required|string|max:8',
            'instructor_availabilities.*.status' => 'nullable|string|max:20',
            // The lectures locked on the board stay where they are, and the
            // rest of the week is placed around them (Phase 6, step 6). A
            // whole term's week can be locked, so as many as it holds.
            'locked_sessions' => 'nullable|array|max:5000',
            // Kept where they are for this run alone (step 7): what is not to
            // be built again, when only the missing lectures, or only those
            // caught in a clash, are.
            'kept_sessions' => 'nullable|array|max:5000',
            'mode' => 'nullable|string|in:all,missing,conflicts',
            // A hard rule this run may bend, as a heavy wish (step 7).
            'relax_rule' => 'nullable|string|in:'.implode(',', ConstraintCatalogue::relaxableKeys()),
        ] + $kept('locked_sessions') + $kept('kept_sessions');
    }
}
