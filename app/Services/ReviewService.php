<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\ReviewDTO;
use App\DTOs\ReviewCollectionDTO;
use App\Exceptions\ExternalServiceException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;

class ReviewService
{
    private const CACHE_TTL_MINUTES = 30;
    private const MAX_CACHE_SIZE = 1000;

    public function __construct(
        private ?AppStoreService $appStoreService = null,
        private ?PlayStoreService $playStoreService = null
    ) {}

    /**
     * Create service instances for specific app IDs
     * 
     * @param string|null $appStoreAppId App Store app ID
     * @param string|null $playStoreAppId Play Store package name
     * @param string $appStoreCountry App Store country code
     * @return self New service instance
     */
    public static function forApps(
        ?string $appStoreAppId = null,
        ?string $playStoreAppId = null,
        string $appStoreCountry = 'us'
    ): self {
        $appStoreService = null;
        $playStoreService = null;

        if ($appStoreAppId && Config::get('services.app_store.enabled', true)) {
            $appStoreService = new AppStoreService($appStoreAppId, $appStoreCountry);
        }

        if ($playStoreAppId && Config::get('services.play_store.enabled', true)) {
            $useMockData = Config::get('services.play_store.use_mock_data', true);
            $playStoreService = new PlayStoreService($playStoreAppId, $useMockData);
        }

        return new self($appStoreService, $playStoreService);
    }

    /**
     * Fetch reviews from all configured app stores
     * 
     * @param int $minRating Minimum rating to filter reviews (1-5)
     * @param int $limit Maximum number of reviews to fetch per store
     * @param array $sources Specific sources to fetch from ('app_store', 'play_store', or both)
     * @param bool $useCache Whether to use caching
     * @return ReviewCollectionDTO Collection of reviews from all sources
     * @throws ExternalServiceException
     */
    public function fetchAllReviews(
        int $minRating = 4, 
        int $limit = 50, 
        array $sources = ['app_store', 'play_store'],
        bool $useCache = true
    ): ReviewCollectionDTO {
        $cacheKey = $this->getCacheKey(['min_rating' => $minRating, 'limit' => $limit, 'sources' => $sources]);

        if ($useCache && Cache::has($cacheKey)) {
            Log::info('Returning cached reviews', ['cache_key' => $cacheKey]);
            return Cache::get($cacheKey);
        }

        $allReviews = [];
        $errors = [];

        // Fetch from App Store
        if (in_array('app_store', $sources) && $this->appStoreService) {
            try {
                $appStoreCollection = $this->appStoreService->fetchReviews($minRating, $limit);
                $allReviews = array_merge($allReviews, $appStoreCollection->getReviews());
                Log::info('Fetched reviews from App Store', ['count' => $appStoreCollection->count()]);
            } catch (ExternalServiceException $e) {
                $errors['app_store'] = $e->getMessage();
                Log::error('Failed to fetch App Store reviews', [
                    'error' => $e->getMessage(),
                    'context' => $e->getContext()
                ]);
            }
        }

        // Fetch from Play Store
        if (in_array('play_store', $sources) && $this->playStoreService) {
            try {
                $playStoreCollection = $this->playStoreService->fetchReviews($minRating, $limit);
                $allReviews = array_merge($allReviews, $playStoreCollection->getReviews());
                Log::info('Fetched reviews from Play Store', ['count' => $playStoreCollection->count()]);
            } catch (ExternalServiceException $e) {
                $errors['play_store'] = $e->getMessage();
                Log::error('Failed to fetch Play Store reviews', [
                    'error' => $e->getMessage(),
                    'context' => $e->getContext()
                ]);
            }
        }

        // Sort by date (newest first)
        usort($allReviews, function (ReviewDTO $a, ReviewDTO $b) {
            return $b->createdAt <=> $a->createdAt;
        });

        $statistics = $this->calculateStatistics($allReviews);
        
        $collection = new ReviewCollectionDTO(
            reviews: $allReviews,
            total: count($allReviews),
            currentPage: 1,
            perPage: $limit,
            statistics: array_merge($statistics, ['errors' => $errors])
        );

        if ($useCache && count($allReviews) > 0) {
            Cache::put($cacheKey, $collection, now()->addMinutes(self::CACHE_TTL_MINUTES));
        }

        return $collection;
    }

    /**
     * Fetch reviews from a specific store
     * 
     * @param string $source Source store ('app_store' or 'play_store')
     * @param int $minRating Minimum rating filter
     * @param int $limit Maximum reviews to fetch
     * @param bool $useCache Whether to use caching
     * @return ReviewCollectionDTO Collection of reviews from specified source
     * @throws ExternalServiceException
     */
    public function fetchReviewsFromSource(
        string $source, 
        int $minRating = 4, 
        int $limit = 50,
        bool $useCache = true
    ): ReviewCollectionDTO {
        if (!in_array($source, ['app_store', 'play_store'])) {
            throw new \InvalidArgumentException("Invalid source: {$source}. Must be 'app_store' or 'play_store'");
        }

        return $this->fetchAllReviews($minRating, $limit, [$source], $useCache);
    }

    /**
     * Calculate statistics for a collection of reviews
     * 
     * @param ReviewDTO[] $reviews Array of reviews
     * @return array Statistics array
     */
    public function calculateStatistics(array $reviews): array
    {
        if (empty($reviews)) {
            return [
                'total_reviews' => 0,
                'average_rating' => 0.0,
                'rating_distribution' => [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0],
                'source_distribution' => [],
                'latest_review_date' => null,
                'oldest_review_date' => null,
                'reviews_with_developer_response' => 0,
                'high_rating_percentage' => 0.0,
            ];
        }

        $ratings = array_map(fn(ReviewDTO $review) => $review->rating, $reviews);
        $sources = array_map(fn(ReviewDTO $review) => $review->source, $reviews);
        $dates = array_map(fn(ReviewDTO $review) => $review->createdAt->format('Y-m-d'), $reviews);
        
        $ratingDistribution = array_count_values($ratings);
        $sourceDistribution = array_count_values($sources);
        
        $reviewsWithResponse = array_filter($reviews, fn(ReviewDTO $review) => $review->hasDeveloperResponse());
        $highRatingReviews = array_filter($reviews, fn(ReviewDTO $review) => $review->isHighRating());

        return [
            'total_reviews' => count($reviews),
            'average_rating' => round(array_sum($ratings) / count($ratings), 2),
            'rating_distribution' => [
                1 => $ratingDistribution[1] ?? 0,
                2 => $ratingDistribution[2] ?? 0,
                3 => $ratingDistribution[3] ?? 0,
                4 => $ratingDistribution[4] ?? 0,
                5 => $ratingDistribution[5] ?? 0,
            ],
            'source_distribution' => $sourceDistribution,
            'latest_review_date' => max($dates),
            'oldest_review_date' => min($dates),
            'reviews_with_developer_response' => count($reviewsWithResponse),
            'high_rating_percentage' => round((count($highRatingReviews) / count($reviews)) * 100, 1),
        ];
    }

    /**
     * Get app information from all configured stores
     * 
     * @return array App information by store
     */
    public function getAppInfo(): array
    {
        $info = [];

        if ($this->appStoreService) {
            try {
                $info['app_store'] = $this->appStoreService->getAppInfo();
            } catch (ExternalServiceException $e) {
                Log::error('Failed to fetch App Store app info', ['error' => $e->getMessage()]);
                $info['app_store'] = ['error' => $e->getMessage()];
            }
        }

        if ($this->playStoreService) {
            try {
                $info['play_store'] = $this->playStoreService->getAppInfo();
            } catch (ExternalServiceException $e) {
                Log::error('Failed to fetch Play Store app info', ['error' => $e->getMessage()]);
                $info['play_store'] = ['error' => $e->getMessage()];
            }
        }

        return $info;
    }

    /**
     * Search reviews by keyword
     * 
     * @param string $keyword Search keyword
     * @param ReviewCollectionDTO $collection Collection to search within
     * @return ReviewCollectionDTO Filtered collection
     */
    public function searchReviews(string $keyword, ReviewCollectionDTO $collection): ReviewCollectionDTO
    {
        $keyword = strtolower(trim($keyword));
        
        if (empty($keyword)) {
            return $collection;
        }

        $filteredReviews = array_filter($collection->getReviews(), function (ReviewDTO $review) use ($keyword) {
            $searchText = strtolower($review->title . ' ' . $review->content);
            return strpos($searchText, $keyword) !== false;
        });

        return new ReviewCollectionDTO(
            reviews: array_values($filteredReviews),
            total: count($filteredReviews),
            currentPage: $collection->currentPage,
            perPage: $collection->perPage,
            statistics: $this->calculateStatistics($filteredReviews)
        );
    }

    /**
     * Filter reviews by rating range
     * 
     * @param ReviewCollectionDTO $collection Collection to filter
     * @param int $minRating Minimum rating (inclusive)
     * @param int $maxRating Maximum rating (inclusive)
     * @return ReviewCollectionDTO Filtered collection
     */
    public function filterByRating(ReviewCollectionDTO $collection, int $minRating = 1, int $maxRating = 5): ReviewCollectionDTO
    {
        $filteredReviews = array_filter($collection->getReviews(), function (ReviewDTO $review) use ($minRating, $maxRating) {
            return $review->rating >= $minRating && $review->rating <= $maxRating;
        });

        return new ReviewCollectionDTO(
            reviews: array_values($filteredReviews),
            total: count($filteredReviews),
            currentPage: $collection->currentPage,
            perPage: $collection->perPage,
            statistics: $this->calculateStatistics($filteredReviews)
        );
    }

    /**
     * Filter reviews by date range
     * 
     * @param ReviewCollectionDTO $collection Collection to filter
     * @param string|null $startDate Start date (Y-m-d format)
     * @param string|null $endDate End date (Y-m-d format)
     * @return ReviewCollectionDTO Filtered collection
     */
    public function filterByDateRange(ReviewCollectionDTO $collection, ?string $startDate = null, ?string $endDate = null): ReviewCollectionDTO
    {
        $filteredReviews = array_filter($collection->getReviews(), function (ReviewDTO $review) use ($startDate, $endDate) {
            $reviewDate = $review->createdAt->format('Y-m-d');
            
            if ($startDate && $reviewDate < $startDate) {
                return false;
            }
            if ($endDate && $reviewDate > $endDate) {
                return false;
            }
            return true;
        });

        return new ReviewCollectionDTO(
            reviews: array_values($filteredReviews),
            total: count($filteredReviews),
            currentPage: $collection->currentPage,
            perPage: $collection->perPage,
            statistics: $this->calculateStatistics($filteredReviews)
        );
    }

    /**
     * Clear review cache
     * 
     * @return void
     */
    public function clearCache(): void
    {
        Log::info('Clearing review cache');
        
        try {
            // Simple approach: clear all cache
            Cache::flush();
            
            Log::info('Review cache cleared successfully', [
                'cache_driver' => config('cache.default')
            ]);
            
        } catch (\Exception $e) {
            Log::error('Failed to clear review cache', [
                'error' => $e->getMessage(),
                'cache_driver' => config('cache.default')
            ]);
        }
    }

    /**
     * Generate cache key for review requests
     * 
     * @param array $params Request parameters
     * @return string Cache key
     */
    private function getCacheKey(array $params): string
    {
        $keyData = [
            'service' => 'reviews',
            'app_store_id' => $this->appStoreService ? 'configured' : null,
            'play_store_id' => $this->playStoreService ? 'configured' : null,
            'params' => $params
        ];
        
        return 'reviews_' . md5(json_encode($keyData));
    }

    /**
     * Check if any store services are configured
     * 
     * @return bool True if at least one service is configured
     */
    public function hasConfiguredServices(): bool
    {
        return $this->appStoreService !== null || $this->playStoreService !== null;
    }

    /**
     * Get configured service names
     * 
     * @return array Array of configured service names
     */
    public function getConfiguredServices(): array
    {
        $services = [];
        
        if ($this->appStoreService) {
            $services[] = 'app_store';
        }
        
        if ($this->playStoreService) {
            $services[] = 'play_store';
        }
        
        return $services;
    }
} 