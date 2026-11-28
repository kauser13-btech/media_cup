<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Business-rule failure in the voting workflow. Rendered as a consistent JSON error.
 */
class VotingException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly int $status = 422,
        public readonly array $meta = [],
    ) {
        parent::__construct($message);
    }

    public static function closed(string $message, string $code = 'voting_closed'): self
    {
        return new self($message, $code, 403);
    }

    public static function duplicate(): self
    {
        return new self('This mobile number has already been used to vote.', 'already_voted', 409);
    }

    public function render(): JsonResponse
    {
        return response()->json(array_filter([
            'success' => false,
            'message' => $this->getMessage(),
            'code' => $this->errorCode,
            'meta' => $this->meta ?: null,
        ], fn ($v) => $v !== null), $this->status);
    }
}
