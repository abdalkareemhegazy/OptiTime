<?php

namespace App\Http\Controllers\Api\Coordinator;

use App\Http\Controllers\Controller;
use App\Services\ScheduleGenerateService;
use App\Services\ScheduleSettingAdminSerializer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CoordinatorScheduleBoardContextController extends Controller
{
    /**
     * The board's grid; for whoever moves lectures on a term's week, also the
     * times its teachers closed and the times the other faculties' versions
     * in force hold teachers and rooms (Phase 6, step 6), so a move is judged
     * against them while it is dragged.
     */
    public function show(Request $request, ScheduleGenerateService $generator): JsonResponse
    {
        $context = ScheduleSettingAdminSerializer::toWeeklyBoardContext();
        $data = $request->validate([
            'semester_id' => 'nullable|uuid|exists:semesters,id',
            'faculty_id' => 'nullable|uuid|exists:faculties,id',
        ]);
        if (! empty($data['semester_id']) && $request->user()->canPermission('schedules.update')) {
            $context['availability'] = $generator->boardAvailability(
                (string) $data['semester_id'],
                ! empty($data['faculty_id']) ? ['faculty_id' => (string) $data['faculty_id']] : null,
            );
        }

        return response()->json($context);
    }
}
