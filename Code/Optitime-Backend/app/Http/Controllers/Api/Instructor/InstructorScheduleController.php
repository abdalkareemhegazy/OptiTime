<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Controllers\Controller;
use App\Services\Scheduling\PersonalWeek;
use App\Services\WeeklyScheduleSemesterResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InstructorScheduleController extends Controller
{
    /** The teacher's week, with who sits in each lecture. */
    public function weekly(Request $request, PersonalWeek $weeks): JsonResponse
    {
        $teacher = $request->user()->instructor;
        abort_if(! $teacher, 403);

        return response()->json($weeks->ofTeacher($teacher, WeeklyScheduleSemesterResolver::resolveSemesterId($request)));
    }
}
