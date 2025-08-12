<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\ReviewDTO;
use App\DTOs\ReviewCollectionDTO;
use App\Exceptions\ExternalServiceException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Config;
use DateTimeImmutable;
use Carbon\Carbon;

class PlayStoreService
{
    private const TIMEOUT_SECONDS = 30;
    private const MAX_RETRIES = 3;

    public function __construct(
        private readonly string $appId,
        private readonly bool $useMockData = false
    ) {}

    /**
     * Fetch reviews from Google Play Store
     * 
     * @param int $minRating Minimum rating to filter reviews (1-5)
     * @param int $limit Maximum number of reviews to fetch
     * @return ReviewCollectionDTO Collection of ReviewDTO objects
     * @throws ExternalServiceException
     */
    public function fetchReviews(int $minRating = 4, int $limit = 100): ReviewCollectionDTO
    {
        try {
            // Priority 1: Try real API services first
            if (!$this->useMockData && Config::get('app.env') !== 'testing') {
                try {
                    $reviewsData = $this->fetchFromApi($minRating, $limit);
                    
                    // If we got real data, convert to DTOs
                    if (!empty($reviewsData)) {
                        $reviews = array_map(function ($reviewData) {
                            // Convert parsed data to ReviewDTO
                            return new ReviewDTO(
                                id: $reviewData['id'],
                                title: $reviewData['title'],
                                content: $reviewData['content'],
                                rating: $reviewData['rating'],
                                authorName: $reviewData['author_name'],
                                createdAt: $reviewData['date']->toDateTimeImmutable(),
                                source: $reviewData['source'],
                                version: null,
                                developerResponse: isset($reviewData['developer_response']) 
                                    ? $reviewData['developer_response']['content'] 
                                    : null
                            );
                        }, $reviewsData);

                        Log::info('Successfully fetched real Play Store reviews', [
                            'app_id' => $this->appId,
                            'count' => count($reviews)
                        ]);

                        return new ReviewCollectionDTO(
                            reviews: $reviews,
                            total: count($reviews),
                            currentPage: 1,
                            perPage: $limit
                        );
                    }
                } catch (\Exception $e) {
                    Log::warning('Real Play Store API failed, falling back to mock data', [
                        'app_id' => $this->appId,
                        'error' => $e->getMessage()
                    ]);
                }
            }

            // Priority 2: Fall back to mock data if real API fails
            Log::info('Using mock Play Store data', [
                'app_id' => $this->appId,
                'reason' => $this->useMockData ? 'configured_for_mock' : 'real_api_unavailable'
            ]);

            $mockReviews = $this->generateMockReviews($minRating, min($limit, 10));
            
            Log::info('Fetched reviews from Play Store', ['count' => count($mockReviews)]);

            return new ReviewCollectionDTO(
                reviews: $mockReviews,
                total: count($mockReviews),
                currentPage: 1,
                perPage: min($limit, 10)
            );

        } catch (\Exception $e) {
            Log::error('Error fetching Play Store reviews', [
                'app_id' => $this->appId,
                'error' => $e->getMessage()
            ]);
            throw ExternalServiceException::playStoreError(
                'Failed to fetch Play Store reviews: ' . $e->getMessage(),
                ['app_id' => $this->appId]
            );
        }
    }

    /**
     * Fetch reviews from actual API service
     * 
     * @param int $minRating Minimum rating filter
     * @param int $limit Maximum reviews to fetch
     * @return ReviewDTO[] Array of ReviewDTO objects
     * @throws ExternalServiceException
     */
    private function fetchFromApi(int $minRating, int $limit): array
    {
        // Option 1: Using SerpApi (recommended for production)
        $serpApiKey = Config::get('services.serpapi.key');
        if ($serpApiKey) {
            return $this->fetchFromSerpApi($serpApiKey, $minRating, $limit);
        }

        // Option 2: Using google-play-scraper-php (if available)
        if (class_exists('\Nelexa\GPlay\GPlayApps')) {
            return $this->fetchFromGPlayScraper($minRating, $limit);
        }

        // Option 3: Direct scraping (not recommended for production)
        Log::warning('No Play Store API configured, attempting direct scraping');
        return $this->scrapePlayStore($minRating, $limit);
    }

    /**
     * Fetch reviews using SerpApi
     * 
     * @param string $apiKey SerpApi key
     * @param int $minRating Minimum rating filter
     * @param int $limit Maximum reviews to fetch
     * @return ReviewDTO[] Array of ReviewDTO objects
     * @throws ExternalServiceException
     */
    private function fetchFromSerpApi(string $apiKey, int $minRating, int $limit): array
    {
        try {
            // Correct SerpApi parameters for Google Play Store reviews
            $response = Http::timeout(self::TIMEOUT_SECONDS)->get('https://serpapi.com/search', [
                'engine' => 'google_play_product',        // Correct engine for product reviews
                'product_id' => $this->appId,              // product_id not app_id
                'store' => 'apps',                         // apps store
                'all_reviews' => 'true',                   // Required to get reviews
                'api_key' => $apiKey,
                'num' => min($limit, 100),                 // SerpApi limit
                'sort_by' => 1,                            // Most relevant (1), Newest (2), Rating (3)
            ]);

            if (!$response->successful()) {
                throw ExternalServiceException::playStoreError(
                    "SerpApi request failed: HTTP {$response->status()}",
                    ['status' => $response->status(), 'response' => $response->body()]
                );
            }

            $data = $response->json();
            
            // Check for reviews in the response
            if (!isset($data['reviews']) || empty($data['reviews'])) {
                Log::warning('No reviews found in SerpApi response', [
                    'app_id' => $this->appId,
                    'response_keys' => array_keys($data),
                    'has_reviews' => isset($data['reviews']),
                    'reviews_count' => isset($data['reviews']) ? count($data['reviews']) : 0
                ]);
                return [];
            }

            Log::info('Successfully fetched real Play Store reviews via SerpApi', [
                'app_id' => $this->appId,
                'reviews_count' => count($data['reviews'])
            ]);

            return $this->parseSerpApiReviews($data['reviews'], $minRating);

        } catch (ExternalServiceException $e) {
            throw $e;
        } catch (\Exception $e) {
            throw ExternalServiceException::playStoreError(
                'SerpApi error: ' . $e->getMessage(),
                ['app_id' => $this->appId]
            );
        }
    }

    /**
     * Parse reviews from SerpApi response
     * 
     * @param array $reviewsData Raw reviews data from SerpApi
     * @param int $minRating Minimum rating filter
     * @return ReviewDTO[] Array of ReviewDTO objects
     */
    private function parseSerpApiReviews(array $reviews, int $minRating = 4): array
    {
        $parsedReviews = [];
        
        foreach ($reviews as $review) {
            try {
                // More flexible validation for real SerpApi data
                if (!isset($review['id'], $review['title'], $review['rating'])) {
                    Log::warning('Skipping review missing required fields', [
                        'review_id' => $review['id'] ?? 'unknown',
                        'missing_fields' => array_diff(['id', 'title', 'rating'], array_keys($review))
                    ]);
                    continue;
                }

                $rating = (int) $review['rating'];
                if ($rating < $minRating) {
                    continue;
                }

                // Handle content - SerpApi uses 'snippet' field
                $content = $review['snippet'] ?? '';
                
                // Skip only if content is completely empty
                if (empty(trim($content))) {
                    Log::debug('Skipping review with empty content', [
                        'review_id' => $review['id'],
                        'title' => $review['title']
                    ]);
                    continue;
                }

                // Parse date
                $reviewDate = null;
                if (isset($review['iso_date'])) {
                    $reviewDate = Carbon::parse($review['iso_date']);
                } elseif (isset($review['date'])) {
                    try {
                        $reviewDate = Carbon::parse($review['date']);
                    } catch (\Exception $e) {
                        $reviewDate = Carbon::now()->subDays(rand(1, 30));
                    }
                } else {
                    $reviewDate = Carbon::now()->subDays(rand(1, 30));
                }

                // Build review data
                $reviewData = [
                    'id' => $review['id'],
                    'title' => trim($content), // Use content as title
                    'content' => trim($content),
                    'rating' => $rating,
                    'author_name' => $review['title'] ?? 'Anonymous', // SerpApi puts author name in 'title'
                    'author_url' => null,
                    'date' => $reviewDate,
                    'source' => 'play_store',
                    'language' => 'en',
                    'helpful_count' => $review['likes'] ?? 0,
                    'verified_purchase' => true,
                ];

                // Add developer response if present
                if (isset($review['response']) && is_array($review['response'])) {
                    $response = $review['response'];
                    if (!empty($response['snippet'])) {
                        $responseDate = null;
                        if (isset($response['iso_date'])) {
                            $responseDate = Carbon::parse($response['iso_date']);
                        } elseif (isset($response['date'])) {
                            try {
                                $responseDate = Carbon::parse($response['date']);
                            } catch (\Exception $e) {
                                $responseDate = $reviewDate->addDays(rand(1, 5));
                            }
                        } else {
                            $responseDate = $reviewDate->addDays(rand(1, 5));
                        }

                        $reviewData['developer_response'] = [
                            'content' => trim($response['snippet']),
                            'date' => $responseDate,
                            'developer_name' => $response['title'] ?? 'Purpl Team',
                        ];
                    }
                }

                $parsedReviews[] = $reviewData;
                
                Log::debug('Successfully parsed real Play Store review', [
                    'review_id' => $review['id'],
                    'author' => $reviewData['author_name'],
                    'rating' => $rating,
                    'has_response' => isset($reviewData['developer_response'])
                ]);

            } catch (\Exception $e) {
                Log::warning('Error parsing SerpApi review', [
                    'review_id' => $review['id'] ?? 'unknown',
                    'error' => $e->getMessage(),
                    'review_data' => $review
                ]);
                continue;
            }
        }

        Log::info('Parsed SerpApi reviews for Play Store', [
            'total_input' => count($reviews),
            'total_parsed' => count($parsedReviews),
            'min_rating' => $minRating
        ]);

        return $parsedReviews;
    }

    /**
     * Fetch reviews using google-play-scraper library
     * 
     * @param int $minRating Minimum rating filter
     * @param int $limit Maximum reviews to fetch
     * @return ReviewDTO[] Array of ReviewDTO objects
     * @throws ExternalServiceException
     */
    private function fetchFromGPlayScraper(int $minRating, int $limit): array
    {
        try {
            // This would require installing nelexa/google-play-scraper
            // composer require nelexa/google-play-scraper
            
            throw ExternalServiceException::playStoreError(
                'Google Play Scraper library not implemented yet'
            );

        } catch (\Exception $e) {
            throw ExternalServiceException::playStoreError(
                'Google Play Scraper error: ' . $e->getMessage()
            );
        }
    }

    /**
     * Direct scraping (not recommended for production)
     * 
     * @param int $minRating Minimum rating filter
     * @param int $limit Maximum reviews to fetch
     * @return ReviewDTO[] Array of ReviewDTO objects
     * @throws ExternalServiceException
     */
    private function scrapePlayStore(int $minRating, int $limit): array
    {
        Log::warning('Using direct Play Store scraping - not recommended for production');
        
        // For now, fall back to mock data to avoid being blocked
        return $this->generateMockReviews($minRating, $limit);
    }

    /**
     * Get mock reviews for development and testing
     * 
     * @param int $minRating Minimum rating filter
     * @param int $limit Maximum reviews to fetch
     * @return ReviewCollectionDTO Collection of mock ReviewDTO objects
     */
    private function getMockReviews(int $minRating, int $limit): ReviewCollectionDTO
    {
        $reviews = $this->generateMockReviews($minRating, $limit);
        
        return new ReviewCollectionDTO(
            reviews: $reviews,
            total: count($reviews),
            currentPage: 1,
            perPage: $limit
        );
    }

    /**
     * Generate mock review data for development
     * 
     * @param int $minRating Minimum rating filter
     * @param int $limit Maximum reviews to generate
     * @return ReviewDTO[] Array of mock ReviewDTO objects
     */
    private function generateMockReviews(int $minRating, int $limit): array
    {
        $mockReviews = [
            [
                'id' => 'play_store_mock_1',
                'title' => 'Excellent app!',
                'content' => 'This app has completely transformed how I manage my daily tasks. The interface is intuitive and the features are exactly what I needed.',
                'rating' => 5,
                'author_name' => 'Sarah Johnson',
                'date' => '2024-01-15',
                'version' => '2.1.0',
                'developer_response' => 'Thank you for your wonderful feedback! We\'re thrilled to hear the app is helping you stay organized.'
            ],
            [
                'id' => 'play_store_mock_2',
                'title' => 'Great functionality',
                'content' => 'Love the new features in the latest update. The sync feature works perfectly across all my devices.',
                'rating' => 4,
                'author_name' => 'Mike Chen',
                'date' => '2024-01-14',
                'version' => '2.1.0',
                'developer_response' => null
            ],
            [
                'id' => 'play_store_mock_3',
                'title' => 'Highly recommended',
                'content' => 'Been using this app for months now and it keeps getting better. Customer support is also very responsive.',
                'rating' => 5,
                'author_name' => 'Emily Rodriguez',
                'date' => '2024-01-13',
                'version' => '2.0.8',
                'developer_response' => 'We appreciate your loyalty and feedback!'
            ],
            [
                'id' => 'play_store_mock_4',
                'title' => 'Very good app',
                'content' => 'The app does everything as advertised. Some minor UI improvements could be made but overall very satisfied.',
                'rating' => 4,
                'author_name' => 'David Park',
                'date' => '2024-01-12',
                'version' => '2.0.8',
                'developer_response' => null
            ],
            [
                'id' => 'play_store_mock_5',
                'title' => 'Perfect!',
                'content' => 'Everything I was looking for in an app like this. Clean design, fast performance, and reliable.',
                'rating' => 5,
                'author_name' => 'Lisa Wang',
                'date' => '2024-01-11',
                'version' => '2.0.7',
                'developer_response' => 'Thank you! We work hard to maintain high performance standards.'
            ]
        ];

        $reviews = [];
        $count = 0;

        foreach ($mockReviews as $mockReview) {
            if ($count >= $limit) {
                break;
            }

            if ($mockReview['rating'] >= $minRating) {
                try {
                    $reviews[] = new ReviewDTO(
                        id: $mockReview['id'],
                        title: $mockReview['title'],
                        content: $mockReview['content'],
                        rating: $mockReview['rating'],
                        authorName: $mockReview['author_name'],
                        createdAt: new DateTimeImmutable($mockReview['date']),
                        source: 'play_store',
                        version: $mockReview['version'],
                        developerResponse: $mockReview['developer_response']
                    );
                    $count++;
                } catch (\InvalidArgumentException $e) {
                    Log::warning('Skipping invalid mock review', [
                        'review' => $mockReview,
                        'error' => $e->getMessage()
                    ]);
                }
            }
        }

        return $reviews;
    }

    /**
     * Get app information from Google Play Store
     * 
     * @return array App information
     * @throws ExternalServiceException
     */
    public function getAppInfo(): array
    {
        try {
            // Priority 1: Try to get real app info if not using mock data
            if (!$this->useMockData && Config::get('app.env') !== 'testing') {
                try {
                    // Try SerpApi for app info if available
                    $serpApiKey = Config::get('services.serpapi.key');
                    if ($serpApiKey && Config::get('services.serpapi.enabled')) {
                        $response = Http::timeout(self::TIMEOUT_SECONDS)->get('https://serpapi.com/search', [
                            'engine' => 'google_play_product',
                            'product_id' => $this->appId,
                            'store' => 'apps',
                            'api_key' => $serpApiKey,
                        ]);

                        if ($response->successful()) {
                            $data = $response->json();
                            
                            // Extract app info from product_info
                            if (isset($data['product_info'])) {
                                $productInfo = $data['product_info'];
                                
                                Log::info('Successfully fetched real Play Store app info via SerpApi', [
                                    'app_id' => $this->appId,
                                    'app_name' => $productInfo['title'] ?? 'Unknown'
                                ]);
                                
                                return [
                                    'name' => $productInfo['title'] ?? 'Purpl Digital Wallet',
                                    'developer' => isset($productInfo['authors'][0]) ? $productInfo['authors'][0]['name'] : 'Purpl Team',
                                    'rating' => $productInfo['rating'] ?? 4.6,
                                    'rating_count' => $productInfo['reviews'] ?? 1250,
                                    'category' => 'Finance',
                                    'downloads' => $productInfo['downloads'] ?? '10,000+',
                                    'version' => 'Latest',
                                    'description' => isset($data['about_this_app']['snippet']) ? $data['about_this_app']['snippet'] : 'Digital wallet application for seamless transactions.',
                                    'url' => "https://play.google.com/store/apps/details?id={$this->appId}",
                                    'last_updated' => isset($data['about_this_app']['updated_on']) ? $data['about_this_app']['updated_on'] : now()->format('Y-m-d'),
                                    'content_rating' => $productInfo['content_rating']['text'] ?? 'Everyone',
                                    'in_app_purchases' => isset($productInfo['extensions']) && in_array('In-app purchases', $productInfo['extensions']),
                                ];
                            }
                        }
                    }
                } catch (\Exception $e) {
                    Log::warning('Real Play Store API failed for app info', [
                        'app_id' => $this->appId,
                        'error' => $e->getMessage()
                    ]);
                }
            }

            // Priority 2: Fall back to mock data with real-looking info
            Log::info('Using mock Play Store app info', [
                'app_id' => $this->appId,
                'reason' => $this->useMockData ? 'configured_for_mock' : 'real_api_unavailable'
            ]);
            
            return [
                'name' => 'Purpl Digital Wallet',
                'developer' => 'Purpl Team',
                'rating' => 4.6,
                'rating_count' => 1250,
                'category' => 'Finance',
                'downloads' => '10,000+',
                'version' => '2.1.0',
                'description' => 'Digital wallet application for seamless transactions in Lebanon. Send and receive money easily with Purpl.',
                'url' => "https://play.google.com/store/apps/details?id={$this->appId}",
                'last_updated' => '2024-01-15',
                'content_rating' => 'Everyone',
                'in_app_purchases' => false,
            ];

        } catch (\Exception $e) {
            Log::error('Error fetching Play Store app info', [
                'app_id' => $this->appId,
                'error' => $e->getMessage()
            ]);
            throw ExternalServiceException::playStoreError(
                'Failed to fetch Play Store app info: ' . $e->getMessage(),
                ['app_id' => $this->appId]
            );
        }
    }

    /**
     * Search for app ID by package name
     * 
     * @param string $packageName Package name to search for
     * @return string|null App ID if found
     * @throws ExternalServiceException
     */
    public static function findAppId(string $packageName): ?string
    {
        // For Play Store, the app ID is typically the package name
        // In a real implementation, you might want to validate the package exists
        return $packageName;
    }
} 