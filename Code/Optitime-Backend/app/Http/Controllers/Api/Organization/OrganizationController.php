<?php

namespace App\Http\Controllers\Api\Organization;

use App\Http\Controllers\Controller;
use App\Services\Organization\OrganizationRegister;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The organisational structure as one page reads it (`GET /organization/register`):
 * the faculties and their departments, the administrative units, who leads
 * each, and what a dean and a head may do.
 */
class OrganizationController extends Controller
{
    public function register(Request $request, OrganizationRegister $register): JsonResponse
    {
        return response()->json($register->for($request->user()));
    }
}
