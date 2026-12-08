<?php

namespace App\Http\Controllers\Api\System;

use App\Http\Controllers\Controller;
use App\Services\GlobalSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;

/**
 * One search across everything the caller may see (API reference §4:
 * `GET /search?q=`).
 *
 * No permission of its own: every group inside is gated by the permission
 * that opens the screen it leads to, so the answer is already narrowed to
 * what this person could have reached by hand.
 */
class SearchController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $term = (string) $request->query('q', '');

        return response()->json(
            GlobalSearch::run($request->user(), $term, App::getLocale())
            + ['min_length' => GlobalSearch::MIN_LENGTH]
        );
    }
}
