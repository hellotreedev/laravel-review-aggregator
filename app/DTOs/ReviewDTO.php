<?php

declare(strict_types=1);

namespace App\DTOs;

use DateTimeImmutable;
use InvalidArgumentException;

class ReviewDTO
{
    public function __construct(
        public readonly string $id,
        public readonly string $title,
        public readonly string $content,
        public readonly int $rating,
        public readonly string $authorName,
        public readonly DateTimeImmutable $createdAt,
        public readonly string $source, // 'app_store' | 'play_store'
        public readonly ?string $version = null,
        public readonly ?string $developerResponse = null
    ) {
        if ($rating < 1 || $rating > 5) {
            throw new InvalidArgumentException('Rating must be between 1 and 5');
        }

        if (empty(trim($content))) {
            throw new InvalidArgumentException('Review content cannot be empty');
        }

        if (!in_array($source, ['app_store', 'play_store'])) {
            throw new InvalidArgumentException('Source must be either "app_store" or "play_store"');
        }
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'content' => $this->content,
            'rating' => $this->rating,
            'author_name' => $this->authorName,
            'created_at' => $this->createdAt->format('Y-m-d H:i:s'),
            'source' => $this->source,
            'version' => $this->version,
            'developer_response' => $this->developerResponse,
        ];
    }

    public static function fromArray(array $data): self
    {
        return new self(
            id: $data['id'],
            title: $data['title'] ?? '',
            content: $data['content'],
            rating: (int) $data['rating'],
            authorName: $data['author_name'] ?? $data['author'] ?? 'Anonymous',
            createdAt: isset($data['created_at']) 
                ? new DateTimeImmutable($data['created_at']) 
                : new DateTimeImmutable($data['date'] ?? 'now'),
            source: $data['source'] ?? $data['store'] ?? 'app_store',
            version: $data['version'] ?? null,
            developerResponse: $data['developer_response'] ?? $data['response'] ?? null
        );
    }

    public function isHighRating(): bool
    {
        return $this->rating >= 4;
    }

    public function getFormattedDate(): string
    {
        return $this->createdAt->format('F j, Y');
    }

    public function hasTitle(): bool
    {
        return !empty(trim($this->title));
    }

    public function hasDeveloperResponse(): bool
    {
        return !empty($this->developerResponse);
    }
} 