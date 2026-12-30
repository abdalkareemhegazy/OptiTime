<?php

namespace App\Http\Controllers\Api\Student;

use App\Http\Controllers\Controller;
use App\Services\Scheduling\PersonalWeek;
use App\Services\WeeklyScheduleSemesterResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentScheduleController extends Controller
{
    public function weekly(Request $request, PersonalWeek $weeks): JsonResponse
    {
        $student = $request->user()->student;
        abort_if(! $student, 403);

        return response()->json($weeks->ofStudent($student, WeeklyScheduleSemesterResolver::resolveSemesterId($request)));
    }
}
