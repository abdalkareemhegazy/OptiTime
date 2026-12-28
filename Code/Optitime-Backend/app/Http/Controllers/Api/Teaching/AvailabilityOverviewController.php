<?php

namespace App\Http\Controllers\Api\Teaching;

use App\Http\Controllers\Controller;
use App\Models\Instructor;
use App\Models\InstructorAvailabilityReminder;
use App\Services\AuditLogger;
use App\Services\Teaching\AvailabilityOverview;
use App\Services\Teaching\TermAvailability;
use App\Support\Teaching\AvailabilityTerms;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Following the teachers' availability for a term (Phase 6, step 2; API
 * reference: `/availability/overview`, `/availability/remind`).
 *
 * Reading needs `instructor_availability.overview` (the coordinator and
 * academic affairs for everyone, a dean for their faculty, a head for their
 * department); reminding `instructor_availability.remind`, over the teachers
 * it reaches.
 */
class AvailabilityOverviewController extends Controller
{
    public function __construct(private readonly TermAvailability $availability) {}

    public function overview(Request $request, AvailabilityOverview $overview): JsonResponse
    {
        $term = AvailabilityTerms::resolve($request->query('semester_id'));
        if ($term === null) {
            return response()->json(['term' => null, 'terms' => [], 'counts' => null, 'rows' => [], 'heat' => null, 'can' => ['remind' => false]]);
        }

        return response()->json($overview->of($term, $request->user()));
    }

    /** One teacher's week for a term. */
    public function week(Request $request, string $instructorId): JsonResponse
    {
        $instructor = Instructor::query()->with('user.department')->findOrFail($instructorId);
        $term = AvailabilityTerms::resolve($request->query('semester_id'));
        abort_if($term === null, 404);

        return response()->json($this->availability->weekOf($instructor, $term, $request->user()));
    }

    public function remind(Request $request): JsonResponse
    {
        $data = $request->validate([
            'semester_id' => ['required', 'uuid'],
            'instructor_ids' => ['sometimes', 'nullable', 'array', 'max:500'],
            'instructor_ids.*' => ['uuid'],
        ]);
        $term = AvailabilityTerms::resolve($data['semester_id']);
        $result = $this->availability->remind($term, $data['instructor_ids'] ?? null, $request->user());
        if ($result['reminded'] !== []) {
            AuditLogger::log($request->user(), 'instructor_availability.remind', InstructorAvailabilityReminder::class, (string) $term->id, [
                'semester_id' => (string) $term->id,
                'reminded' => count($result['reminded']),
                'skipped' => count($result['skipped']),
            ], $request);
        }

        return response()->json($result);
    }
}
