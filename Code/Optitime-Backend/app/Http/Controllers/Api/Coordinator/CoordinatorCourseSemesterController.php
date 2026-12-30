<?php

namespace App\Http\Controllers\Api\Coordinator;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Semester;
use App\Services\AuditLogger;
use App\Support\Access\Reach;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The courses page's switch: whether a course is offered in a term.
 *
 * Once the offerings have their status (Phase 6, step 3), the switch keeps it
 * in step: switched on, a cancelled offering is a draft again and a new one
 * starts as a draft, not yet estimated; switched off, a draft is cancelled. A
 * confirmed offering is not switched off here: academic affairs reopens it
 * first, as on the offerings page. A closed term offers what it offered, and a
 * person keeps the courses of the departments they reach.
 */
class CoordinatorCourseSemesterController extends Controller
{
    public function sync(Request $request): JsonResponse
    {
        $data = $request->validate([
            'course_id' => 'required|uuid|exists:courses,id',
            'semester_id' => 'required|uuid|exists:semesters,id',
            'status' => 'required|string|max:32',
        ]);
        $course = Course::query()->findOrFail($data['course_id']);
        Reach::assertCovers($request->user(), 'courses.update', (string) $course->department_id);
        if (! Semester::query()->findOrFail($data['semester_id'])->isOpen()) {
            throw BusinessRuleException::of('OFR_TERM_CLOSED', 409);
        }
        $active = in_array(strtolower($data['status']), ['active', 'published', '1', 'true'], true);
        // An archived course is out of use: restore it before offering it again.
        if ($active && ! $course->is_active) {
            throw BusinessRuleException::of('CUR_COURSE_ARCHIVED', 409);
        }
        $offering = CourseOffering::query()->firstOrNew([
            'course_id' => $course->id,
            'semester_id' => $data['semester_id'],
        ]);
        if (! $active && $offering->exists && $offering->status === CourseOffering::CONFIRMED) {
            throw BusinessRuleException::of('OFR_CONFIRMED', 409);
        }
        if ($active && (! $offering->exists || $offering->status === CourseOffering::CANCELLED)) {
            $offering->status = CourseOffering::DRAFT;
        } elseif (! $active) {
            $offering->status = CourseOffering::CANCELLED;
        }
        $offering->is_active = $active;
        $offering->save();
        AuditLogger::log($request->user(), 'course_offering.sync', CourseOffering::class, $offering->getKey(), $data, $request);

        return response()->json($offering->fresh());
    }
}
