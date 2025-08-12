<?php

declare(strict_types=1);

namespace App\Exceptions;

use Exception;
use Throwable;

class ExternalServiceException extends Exception
{
    public function __construct(
        string $message = 'External service error',
        public readonly string $service = '',
        public readonly ?array $context = null,
        int $code = 0,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }

    public function getService(): string
    {
        return $this->service;
    }

    public function getContext(): ?array
    {
        return $this->context;
    }

    public static function appStoreError(string $message, ?array $context = null): self
    {
        return new self($message, 'app_store', $context);
    }

    public static function playStoreError(string $message, ?array $context = null): self
    {
        return new self($message, 'play_store', $context);
    }
} 