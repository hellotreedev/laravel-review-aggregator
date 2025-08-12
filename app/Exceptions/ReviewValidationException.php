<?php

declare(strict_types=1);

namespace App\Exceptions;

use Exception;
use Throwable;

class ReviewValidationException extends Exception
{
    public function __construct(
        string $message = 'Review validation failed',
        public readonly ?array $errors = null,
        int $code = 422,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }

    public function getErrors(): ?array
    {
        return $this->errors;
    }

    public static function invalidRating(int $rating): self
    {
        return new self(
            "Invalid rating: {$rating}. Rating must be between 1 and 5.",
            ['rating' => ["Rating must be between 1 and 5, got {$rating}"]]
        );
    }

    public static function emptyContent(): self
    {
        return new self(
            'Review content cannot be empty',
            ['content' => ['Review content is required']]
        );
    }

    public static function invalidSource(string $source): self
    {
        return new self(
            "Invalid review source: {$source}",
            ['source' => ["Source must be either 'app_store' or 'play_store', got '{$source}'"]]
        );
    }
} 