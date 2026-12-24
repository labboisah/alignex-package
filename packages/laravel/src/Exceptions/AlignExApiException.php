<?php

namespace AlignEx\Laravel\Exceptions;

use RuntimeException;

class AlignExApiException extends RuntimeException
{
    /**
     * @param  array<string, mixed>|string|null  $responseBody
     */
    public function __construct(
        public readonly int $status,
        public readonly array|string|null $responseBody,
    ) {
        $message = is_array($responseBody)
            ? (string) ($responseBody['message'] ?? $responseBody['error'] ?? 'AlignEx API request failed.')
            : ($responseBody ?: 'AlignEx API request failed.');

        parent::__construct($message, $status);
    }
}
