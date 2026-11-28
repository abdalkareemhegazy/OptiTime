<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A request refused for a reason the caller can act on.
 *
 * Carries one of the error codes from `lang/{ar,en}/errors.php`; the message is
 * looked up in the request's language, so the response never holds English
 * text inside the Arabic interface. The handler turns it into the common error
 * shape `{ message, code, errors?, details?, trace_id }`.
 */
class BusinessRuleException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $details  data the screen can use (alternatives, counts, minutes left)
     * @param  array<string, array<int, string>>  $errors  field errors, as a validation failure has them
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public readonly string $errorCode,
        string $message = '',
        public readonly int $status = 422,
        public readonly array $details = [],
        public readonly array $errors = [],
        public readonly array $headers = [],
    ) {
        parent::__construct($message !== '' ? $message : self::messageFor($errorCode));
    }

    /**
     * @param  array<string, scalar>  $replace  placeholders in the message (`:minutes`)
     * @param  array<string, mixed>  $details
     * @param  array<string, array<int, string>>  $errors
     * @param  array<string, string>  $headers
     */
    public static function of(
        string $code,
        int $status = 422,
        array $replace = [],
        array $details = [],
        array $errors = [],
        array $headers = [],
    ): self {
        return new self($code, self::messageFor($code, $replace), $status, $details, $errors, $headers);
    }

    /** @param  array<string, scalar>  $replace */
    public static function messageFor(string $code, array $replace = []): string
    {
        $key = 'errors.'.$code;
        $message = __($key, $replace);

        return $message === $key ? (string) __('errors.GEN_HTTP_ERROR') : (string) $message;
    }
}
