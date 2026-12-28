<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Controllers\Controller;
use App\Models\InstructorAvailabilityProfile;
use App\Support\Teaching\AvailabilityTerms;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The cells of a teacher's week, in the shape the first screens read.
 *
 * Phase 6, step 2 gave each week its term and moved saving to
 * `PUT /instructor/availability`, which takes the whole week at once (it
 * used to go cell by cell, so a refusal half-way left half a week saved).
 * Reading stays here for anything that still asks: the week of the term
 * being collected now.
 */
class InstructorAvailabilityController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $instructor = $request->user()->instructor;
        abort_if(! $instructor, 403, 'User is not an instructor.');
        $term = AvailabilityTerms::target();
        if ($term === null) {
            return response()->json([]);
        }
        $profile = InstructorAvailabilityProfile::query()
            ->where('instructor_id', $instructor->id)->where('semester_id', $term->id)
            ->first();

        return response()->json(
            $profile ? $profile->cells()->orderBy('day_value')->orderBy('start_time')->get() : []
        );
    }
}
