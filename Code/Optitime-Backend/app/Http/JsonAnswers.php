<?php

namespace App\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\ResponseFactory;

/**
 * Makes the JSON answers with their Arabic as it is written. Escaped, each
 * letter is six characters on the way instead of two, and both ends spend
 * their time on the difference.
 */
final class JsonAnswers extends ResponseFactory
{
    public function json($data = [], $status = 200, array $headers = [], $options = 0): JsonResponse
    {
        return parent::json($data, $status, $headers, $options | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
