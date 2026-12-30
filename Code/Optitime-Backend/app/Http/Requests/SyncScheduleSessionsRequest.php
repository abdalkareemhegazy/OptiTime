<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SyncScheduleSessionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'sessions' => ['required', 'array'],
            // A lecture already saved keeps its id, and what is pinned to it
            // (a review comment) with it (Phase 6, step 5).
            'sessions.*.id' => ['nullable', 'string', 'max:64'],
            // The edit counter the screen read: a save from an older copy is refused.
            'lock_version' => ['nullable', 'integer', 'min:0'],
            // A generated week accepted into the version, by whichever engine
            // built it. The hybrid, the one recommended, was left off this
            // list, so every week it built was refused when accepted.
            'generated' => ['nullable', 'array'],
            'generated.algorithm' => ['nullable', 'string', 'in:genetic,backtracking,hybrid'],
            'sessions.*.room_id' => ['required', 'uuid', 'exists:rooms,id'],
            'sessions.*.section_instructor_id' => ['required', 'uuid', 'exists:course_section_instructors,id'],
            'sessions.*.course_offering_id' => ['required', 'uuid', 'exists:course_offerings,id'],
            'sessions.*.day' => ['required', 'string', 'max:32'],
            'sessions.*.start' => ['required', 'string', 'max:8'],
            'sessions.*.end' => ['required', 'string', 'max:8'],
            // Which weeks it is held in, and whether a new generation keeps
            // it where it is (Phase 6, step 6).
            'sessions.*.week_pattern' => ['nullable', 'string', 'in:every,odd,even'],
            'sessions.*.is_locked' => ['nullable', 'boolean'],
        ];
    }
}
