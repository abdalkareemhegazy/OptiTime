<?php

namespace App\Exceptions;

use App\Http\Middleware\AssignRequestId;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class Handler extends ExceptionHandler
{
    protected $levels = [];

    /** Refusals the caller caused are answered, not reported. */
    protected $dontReport = [
        BusinessRuleException::class,
    ];

    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /** A status the framework raised → the code the API reference gives it. */
    private const STATUS_CODES = [
        400 => 'GEN_BAD_REQUEST',
        401 => 'AUTH_UNAUTHENTICATED',
        403 => 'GEN_FORBIDDEN',
        404 => 'GEN_NOT_FOUND',
        405 => 'GEN_METHOD_NOT_ALLOWED',
        409 => 'GEN_CONFLICT',
        422 => 'GEN_VALIDATION_FAILED',
        423 => 'GEN_LOCKED',
        429 => 'GEN_TOO_MANY_REQUESTS',
        500 => 'GEN_SERVER_ERROR',
        503 => 'GEN_MAINTENANCE',
    ];

    public function render($request, Throwable $e)
    {
        if (! $this->isApiRequest($request) || $this->isBrowserLink($request)) {
            return parent::render($request, $e);
        }

        return $this->renderApiError($request, $e);
    }

    /**
     * A person opening a shared link in a browser, not a caller reading JSON.
     * A link whose signature expired then says so on a page rather than as
     * a line of JSON.
     */
    private function isBrowserLink(Request $request): bool
    {
        return $request->isMethod('GET')
            && ! $request->expectsJson()
            && str_contains((string) $request->header('Accept'), 'text/html')
            && $request->routeIs('files.download');
    }

    /**
     * Every API error in one shape: `{ message, code, errors?, details?, trace_id }`.
     *
     * The message is in the request's language; the code is what the screens
     * translate from. Framework errors used to come back as Laravel's own
     * English sentences ("Unauthenticated.", "This action is unauthorized.").
     */
    private function renderApiError(Request $request, Throwable $e): JsonResponse
    {
        $status = 500;
        $code = 'GEN_SERVER_ERROR';
        $message = null;
        $errors = [];
        $details = [];
        $headers = [];

        if ($e instanceof BusinessRuleException) {
            $status = $e->status;
            $code = $e->errorCode;
            $message = $e->getMessage();
            $errors = $e->errors;
            $details = $e->details;
            $headers = $e->headers;
        } elseif ($e instanceof ValidationException) {
            $status = $e->status;
            $code = 'GEN_VALIDATION_FAILED';
            $errors = $e->errors();
            $first = collect($errors)->flatten()->first();
            $message = is_string($first) && $first !== '' ? $first : null;
        } elseif ($e instanceof AuthenticationException) {
            $status = 401;
            // A token was sent but is no longer good: it expired or was ended
            // from another device. No token at all is a plain "sign in first".
            $code = $request->bearerToken() ? 'AUTH_TOKEN_EXPIRED' : 'AUTH_UNAUTHENTICATED';
        } elseif ($e instanceof AuthorizationException) {
            $status = 403;
            $code = 'GEN_FORBIDDEN';
        } elseif ($e instanceof ModelNotFoundException) {
            $status = 404;
            $code = 'GEN_NOT_FOUND';
        } elseif ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();
            $code = self::STATUS_CODES[$status] ?? 'GEN_HTTP_ERROR';
            $headers = $e->getHeaders();
            if ($status === 429 && isset($headers['Retry-After'])) {
                $details['retry_after'] = (int) $headers['Retry-After'];
            }
        }

        $payload = [
            'message' => $message ?? BusinessRuleException::messageFor($code),
            'code' => $code,
        ];
        if ($errors !== []) {
            $payload['errors'] = $errors;
        }
        if ($details !== []) {
            $payload['details'] = $details;
        }
        if (config('app.debug') && $status >= 500) {
            $payload['debug'] = [
                'exception' => get_class($e),
                'message' => $e->getMessage(),
                'file' => $e->getFile().':'.$e->getLine(),
            ];
        }
        $payload['trace_id'] = $this->traceId($request);

        return new JsonResponse($payload, $status, $headers, JSON_UNESCAPED_UNICODE);
    }

    private function isApiRequest(Request $request): bool
    {
        return $request->is('api/*') || $request->expectsJson();
    }

    private function traceId(Request $request): string
    {
        $id = $request->attributes->get(AssignRequestId::ATTRIBUTE);

        return is_string($id) && $id !== '' ? $id : (string) $request->header(AssignRequestId::HEADER, '');
    }
}
