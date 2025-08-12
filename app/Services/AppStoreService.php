<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\ReviewDTO;
use App\DTOs\ReviewCollectionDTO;
use App\Exceptions\ExternalServiceException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use DateTimeImmutable;
use SimpleXMLElement;

class AppStoreService
{
    private const BASE_URL = 'https://itunes.apple.com';
    private const TIMEOUT_SECONDS = 30;
    private const MAX_PAGES = 10;

    public function __construct(
        private readonly string $appId,
        private readonly string $country = 'us'
    ) {}

    /**
     * Fetch reviews from Apple App Store
     * 
     * @param int $minRating Minimum rating to filter reviews (1-5)
     * @param int $limit Maximum number of reviews to fetch (limited by API)
     * @return ReviewCollectionDTO Collection of ReviewDTO objects
     * @throws ExternalServiceException
     */
    public function fetchReviews(int $minRating = 4, int $limit = 100): ReviewCollectionDTO
    {
        try {
            Log::info('Starting App Store reviews fetch', [
                'app_id' => $this->appId,
                'country' => $this->country,
                'min_rating' => $minRating,
                'limit' => $limit
            ]);
            
            $reviews = [];
            $page = 1;
            
            while (count($reviews) < $limit && $page <= self::MAX_PAGES) {
                Log::debug('Fetching App Store reviews page', [
                    'page' => $page,
                    'current_reviews_count' => count($reviews),
                    'target_limit' => $limit
                ]);
                
                $pageReviews = $this->fetchReviewsPage($page, $minRating);
                
                if (empty($pageReviews)) {
                    Log::info('No more reviews found on page', [
                        'page' => $page,
                        'reviews_on_page' => 0
                    ]);
                    break;
                }
                
                Log::info('Fetched reviews from page', [
                    'page' => $page,
                    'reviews_count' => count($pageReviews)
                ]);
                
                $reviews = array_merge($reviews, $pageReviews);
                $page++;
            }
            
            $limitedReviews = array_slice($reviews, 0, $limit);
            
            Log::info('Successfully fetched App Store reviews', [
                'app_id' => $this->appId,
                'total_fetched' => count($limitedReviews),
                'pages_processed' => $page - 1,
                'min_rating_filter' => $minRating
            ]);
            
            return new ReviewCollectionDTO(
                reviews: $limitedReviews,
                total: count($limitedReviews),
                currentPage: 1,
                perPage: $limit
            );
            
        } catch (ExternalServiceException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Error fetching App Store reviews', [
                'app_id' => $this->appId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw ExternalServiceException::appStoreError(
                'Failed to fetch App Store reviews: ' . $e->getMessage(),
                ['app_id' => $this->appId]
            );
        }
    }

    /**
     * Fetch a single page of reviews from iTunes API
     * 
     * @param int $page Page number to fetch
     * @param int $minRating Minimum rating filter
     * @return ReviewDTO[] Array of ReviewDTO objects
     * @throws ExternalServiceException
     */
    private function fetchReviewsPage(int $page, int $minRating): array
    {
        try {
            $url = self::BASE_URL . "/{$this->country}/rss/customerreviews/page={$page}/id={$this->appId}/sortby=mostrecent/xml";
            
            $response = Http::timeout(self::TIMEOUT_SECONDS)->get($url);
            
            if (!$response->successful()) {
                throw ExternalServiceException::appStoreError(
                    "Failed to fetch App Store reviews page {$page}: HTTP {$response->status()}",
                    ['page' => $page, 'status' => $response->status()]
                );
            }
            
            return $this->parseAppStoreReviews($response->body(), $minRating);
            
        } catch (ExternalServiceException $e) {
            throw $e;
        } catch (\Exception $e) {
            throw ExternalServiceException::appStoreError(
                "Error fetching App Store reviews page {$page}: " . $e->getMessage(),
                ['page' => $page]
            );
        }
    }

    /**
     * Parse XML response from iTunes API
     * 
     * @param string $xml XML response body
     * @param int $minRating Minimum rating filter
     * @return ReviewDTO[] Array of ReviewDTO objects
     * @throws ExternalServiceException
     */
    private function parseAppStoreReviews(string $xml, int $minRating): array
    {
        try {
            $reviews = [];
            
            // Parse XML
            $xmlObject = simplexml_load_string($xml);
            
            if (!$xmlObject || !isset($xmlObject->entry)) {
                Log::warning('App Store XML parsing failed or no entries found', [
                    'xml_length' => strlen($xml),
                    'has_xml_object' => $xmlObject !== false,
                    'has_entries' => isset($xmlObject->entry)
                ]);
                return [];
            }
            
            $entryCount = count($xmlObject->entry);
            Log::info('App Store XML parsed successfully', [
                'total_entries' => $entryCount,
                'min_rating' => $minRating
            ]);
            
            foreach ($xmlObject->entry as $index => $entry) {
                // Check for rating using the correct namespace approach
                $ratingElement = $entry->children('im', true)->rating;
                
                if (!isset($ratingElement) || empty((string)$ratingElement)) {
                    Log::debug('Skipping App Store entry without rating', [
                        'entry_index' => $index,
                        'entry_id' => (string) ($entry->id ?? 'unknown'),
                        'has_rating' => isset($ratingElement),
                        'rating_value' => (string) ($ratingElement ?? 'null')
                    ]);
                    continue;
                }
                
                $rating = (int) $ratingElement;
                
                // Filter by minimum rating
                if ($rating < $minRating) {
                    Log::debug('Skipping App Store review below minimum rating', [
                        'entry_index' => $index,
                        'rating' => $rating,
                        'min_rating' => $minRating
                    ]);
                    continue;
                }
                
                try {
                    // Parse the date more carefully
                    $dateString = (string) ($entry->updated ?? '');
                    $createdAt = $this->parseDate($dateString);
                    
                    $review = new ReviewDTO(
                        id: 'app_store_' . (string) $entry->id,
                        title: (string) $entry->title,
                        content: (string) $entry->content,
                        rating: $rating,
                        authorName: (string) $entry->author->name,
                        createdAt: $createdAt,
                        source: 'app_store',
                        version: (string) ($entry->children('im', true)->version ?? ''),
                        developerResponse: null // App Store doesn't provide developer responses via RSS
                    );
                    
                    $reviews[] = $review;
                    
                    Log::debug('Successfully parsed App Store review', [
                        'entry_index' => $index,
                        'review_id' => (string) $entry->id,
                        'rating' => $rating,
                        'author' => (string) $entry->author->name,
                        'date' => $dateString
                    ]);
                    
                } catch (\InvalidArgumentException $e) {
                    Log::warning('Skipping invalid App Store review', [
                        'entry_index' => $index,
                        'entry_id' => (string) $entry->id,
                        'error' => $e->getMessage(),
                        'entry_data' => [
                            'title' => (string) ($entry->title ?? ''),
                            'content' => (string) ($entry->content ?? ''),
                            'rating' => $rating,
                            'author' => (string) ($entry->author->name ?? ''),
                            'updated' => (string) ($entry->updated ?? '')
                        ]
                    ]);
                    continue;
                }
            }
            
            Log::info('App Store reviews parsing completed', [
                'total_entries_processed' => $entryCount,
                'reviews_parsed' => count($reviews),
                'min_rating_filter' => $minRating
            ]);
            
            return $reviews;
            
        } catch (\Exception $e) {
            Log::error('Error parsing App Store reviews XML', [
                'error' => $e->getMessage(),
                'xml_preview' => substr($xml, 0, 500)
            ]);
            throw ExternalServiceException::appStoreError(
                'Error parsing App Store reviews XML: ' . $e->getMessage()
            );
        }
    }

    /**
     * Get app information from iTunes API
     * 
     * @return array App information
     * @throws ExternalServiceException
     */
    public function getAppInfo(): array
    {
        try {
            $url = self::BASE_URL . "/lookup?id={$this->appId}&country={$this->country}";
            
            $response = Http::timeout(self::TIMEOUT_SECONDS)->get($url);
            
            if (!$response->successful()) {
                throw ExternalServiceException::appStoreError(
                    "Failed to fetch App Store app info: HTTP {$response->status()}",
                    ['app_id' => $this->appId]
                );
            }
            
            $data = $response->json();
            
            if (!isset($data['results']) || empty($data['results'])) {
                return [];
            }
            
            $app = $data['results'][0];
            
            return [
                'name' => $app['trackName'] ?? 'Unknown App',
                'bundle_id' => $app['bundleId'] ?? '',
                'developer' => $app['artistName'] ?? 'Unknown Developer',
                'rating' => (float) ($app['averageUserRating'] ?? 0),
                'rating_count' => (int) ($app['userRatingCount'] ?? 0),
                'version' => $app['version'] ?? '',
                'url' => $app['trackViewUrl'] ?? '',
                'description' => $app['description'] ?? '',
                'price' => (float) ($app['price'] ?? 0),
                'category' => $app['primaryGenreName'] ?? ''
            ];
            
        } catch (ExternalServiceException $e) {
            throw $e;
        } catch (\Exception $e) {
            throw ExternalServiceException::appStoreError(
                'Error fetching App Store app info: ' . $e->getMessage(),
                ['app_id' => $this->appId]
            );
        }
    }

    /**
     * Parse date from iTunes API format
     * 
     * @param string $date Date string from API
     * @return DateTimeImmutable Parsed date
     */
    private function parseDate(string $date): DateTimeImmutable
    {
        try {
            // App Store RSS uses ISO 8601 format like: 2025-05-09T07:19:52-07:00
            $date = trim($date);
            
            if (empty($date)) {
                Log::warning('Empty date string from App Store, using current date');
                return new DateTimeImmutable();
            }
            
            // Try parsing with DateTimeImmutable first
            $parsedDate = new DateTimeImmutable($date);
            
            Log::debug('Successfully parsed App Store date', [
                'original_date' => $date,
                'parsed_date' => $parsedDate->format('Y-m-d H:i:s')
            ]);
            
            return $parsedDate;
            
        } catch (\Exception $e) {
            Log::warning('Failed to parse App Store date, using current date', [
                'original_date' => $date,
                'error' => $e->getMessage()
            ]);
            
            // Fallback to current date
            return new DateTimeImmutable();
        }
    }

    /**
     * Find app ID by bundle identifier or app name
     * 
     * @param string $searchTerm Bundle ID or app name to search for
     * @param string $country Country code for search
     * @return string|null App ID if found
     * @throws ExternalServiceException
     */
    public static function findAppId(string $searchTerm, string $country = 'us'): ?string
    {
        try {
            $url = self::BASE_URL . "/search?term=" . urlencode($searchTerm) . "&country={$country}&entity=software&limit=1";
            
            $response = Http::timeout(self::TIMEOUT_SECONDS)->get($url);
            
            if (!$response->successful()) {
                throw ExternalServiceException::appStoreError(
                    "Failed to search App Store: HTTP {$response->status()}",
                    ['search_term' => $searchTerm]
                );
            }
            
            $data = $response->json();
            
            if (!isset($data['results']) || empty($data['results'])) {
                return null;
            }
            
            return (string) $data['results'][0]['trackId'];
            
        } catch (ExternalServiceException $e) {
            throw $e;
        } catch (\Exception $e) {
            throw ExternalServiceException::appStoreError(
                'Error finding App Store app ID: ' . $e->getMessage(),
                ['search_term' => $searchTerm]
            );
        }
    }
} 