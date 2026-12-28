<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\CourseOffering;
use App\Support\Access\Reach;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminCourseOfferingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'semester_id' => 'required|uuid|exists:semesters,id',
        ]);

        $reached = Reach::departmentIds($request->user(), 'courses.view');
        $rows = CourseOffering::query()
            ->where('semester_id', $data['semester_id'])
            ->when($reached !== null, fn ($q) => $q->whereHas('course', fn ($c) => $c->whereIn('department_id', $reached)))
            ->orderBy('created_at')
            ->get();

        return response()->json($rows);
    }
}
