<?php

declare(strict_types=1);

namespace App\DTOs;

class ReviewCollectionDTO
{
    /**
     * @param ReviewDTO[] $reviews
     */
    public function __construct(
        public readonly array $reviews,
        public readonly int $total,
        public readonly int $currentPage = 1,
        public readonly int $perPage = 20,
        public readonly array $statistics = []
    ) {}

    public function toArray(): array
    {
        return [
            'data' => array_map(fn(ReviewDTO $review) => $review->toArray(), $this->reviews),
            'meta' => [
                'total' => $this->total,
                'current_page' => $this->currentPage,
                'per_page' => $this->perPage,
                'total_pages' => (int) ceil($this->total / $this->perPage),
                'has_more' => $this->currentPage < ceil($this->total / $this->perPage),
            ],
            'statistics' => $this->statistics,
        ];
    }

    public function isEmpty(): bool
    {
        return empty($this->reviews);
    }

    public function count(): int
    {
        return count($this->reviews);
    }

    public function getReviews(): array
    {
        return $this->reviews;
    }

    public function getHighRatingReviews(): array
    {
        return array_filter($this->reviews, fn(ReviewDTO $review) => $review->isHighRating());
    }

    public function getReviewsBySource(string $source): array
    {
        return array_filter($this->reviews, fn(ReviewDTO $review) => $review->source === $source);
    }

    public function getAverageRating(): float
    {
        if (empty($this->reviews)) {
            return 0.0;
        }

        $totalRating = array_sum(array_map(fn(ReviewDTO $review) => $review->rating, $this->reviews));
        return round($totalRating / count($this->reviews), 2);
    }
} 