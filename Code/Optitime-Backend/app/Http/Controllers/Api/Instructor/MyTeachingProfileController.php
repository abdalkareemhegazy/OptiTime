<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Controllers\Api\Teaching\InstructorProfileController;
use App\Http\Controllers\Controller;
use App\Models\Instructor;
use App\Services\Teaching\TeachingProfiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A teacher's own teaching profile (Phase 6, step 1), in "My space": what
 * they can teach and the hours they carry, as the department keeps it; and
 * what is theirs to keep — their office, their office hours, and how much
 * they would like each course they can teach.
 */
class MyTeachingProfileController extends Controller
{
    public function __construct(private readonly TeachingProfiles $profiles) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->profiles->present($this->mine($request), $request->user()) + [
            'options' => $this->profiles->options(),
        ]);
    }

    public function office(Request $request): JsonResponse
    {
        $instructor = $this->mine($request);
        $data = $request->validate([
            'office_location' => ['sometimes', 'nullable', 'string', 'max:150'],
            ...InstructorProfileController::officeRules(),
        ]);
        if (array_key_exists('office_hours', $data)) {
            $this->profiles->assertSlots((array) ($data['office_hours'] ?? []));
        }
        $this->profiles->update($instructor, array_intersect_key($data, array_flip(['office_location', 'office_hours'])), $request->user());

        return response()->json($this->profiles->present($instructor->refresh(), $request->user()));
    }

    public function preferences(Request $request): JsonResponse
    {
        $instructor = $this->mine($request);
        $data = $request->validate([
            'preferences' => ['present', 'array', 'max:'.TeachingProfiles::MAX_COURSES],
            'preferences.*.course_id' => ['required', 'uuid', 'distinct'],
            'preferences.*.preference' => ['required', 'integer', 'min:1', 'max:5'],
        ]);
        $this->profiles->setPreferences($instructor, $data['preferences']);

        return response()->json($this->profiles->present($instructor->refresh(), $request->user()));
    }

    private function mine(Request $request): Instructor
    {
        $instructor = Instructor::query()->with('user')->where('user_id', $request->user()->id)->first();
        // An account that teaches nothing has no teaching profile, like the other pages of a teacher.
        abort_if(! $instructor, 403);

        return $instructor;
    }
}
