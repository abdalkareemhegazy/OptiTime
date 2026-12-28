<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Controllers\Controller;
use App\Models\Instructor;
use App\Models\InstructorAvailabilityProfile;
use App\Services\AuditLogger;
use App\Services\Teaching\TermAvailability;
use App\Support\Teaching\AvailabilityTerms;
use App\Support\Teaching\AvailabilityWeek;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A teacher's own availability for a term (Phase 6, step 2; API reference:
 * `/me/availability?semester_id`): their week read, saved as a whole as a
 * draft, and submitted. Without a term asked for, the term being collected
 * now (or the one being planned).
 */
class MyAvailabilityController extends Controller
{
    public function __construct(private readonly TermAvailability $availability) {}

    public function show(Request $request): JsonResponse
    {
        $instructor = $this->mine($request);
        $term = AvailabilityTerms::resolve($request->query('semester_id'));

        return response()->json($this->availability->mine($instructor, $term));
    }

    public function save(Request $request): JsonResponse
    {
        $instructor = $this->mine($request);
        $data = $request->validate([
            'semester_id' => ['required', 'uuid'],
            'cells' => ['present', 'array', 'max:'.AvailabilityWeek::MAX_CELLS],
            'cells.*.day' => ['required', 'string', 'max:16'],
            'cells.*.start' => ['required', 'date_format:H:i'],
            'cells.*.end' => ['required', 'date_format:H:i'],
            'cells.*.status' => ['required', 'string', 'max:20'],
            'cells.*.reason_code' => ['nullable', 'string', 'max:30'],
            'cells.*.reason' => ['nullable', 'string', 'max:'.AvailabilityWeek::MAX_REASON],
            'notes' => ['nullable', 'string', 'max:'.TermAvailability::MAX_NOTES],
            'submit' => ['sometimes', 'boolean'],
        ]);
        $term = AvailabilityTerms::resolve($data['semester_id']);

        $result = $this->availability->save(
            $instructor,
            $term,
            $data['cells'],
            $data['notes'] ?? null,
            (bool) ($data['submit'] ?? false),
            $request->user(),
        );
        if ($result['changed'] || $result['submitted']) {
            AuditLogger::log(
                $request->user(),
                $result['submitted'] ? 'instructor_availability.submit' : 'instructor_availability.save',
                InstructorAvailabilityProfile::class,
                (string) $instructor->id,
                ['semester_id' => (string) $term->id, 'cells' => count($data['cells']), 'changed' => $result['changed']],
                $request,
            );
        }

        return response()->json($result['view'] + ['result' => [
            'changed' => $result['changed'],
            'submitted' => $result['submitted'],
        ]]);
    }

    private function mine(Request $request): Instructor
    {
        $instructor = Instructor::query()->with('user')->where('user_id', $request->user()->id)->first();
        // An account that teaches nothing has no week to give, like the other pages of a teacher.
        abort_if(! $instructor, 403);

        return $instructor;
    }
}
