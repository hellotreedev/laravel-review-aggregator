<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Services\ReviewService;
use App\Exceptions\ExternalServiceException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class ReviewController extends Controller
{
    // Purpl app configuration
    private const PURPL_APP_STORE_ID = '1604057044';
    private const PURPL_PLAY_STORE_ID = 'com.purplme.purplapp';
    private const PURPL_APP_STORE_COUNTRY = 'lb';

    public function __construct()
    {
        // Constructor kept simple - services created on demand
    }

    /**
     * Get reviews - Main API endpoint
     */
    public function index(Request $request): JsonResponse
    {
        try {
            // Validate request parameters with proper boolean handling
            $validated = $request->validate([
                'min_rating' => 'sometimes|integer|min:1|max:5',
                'limit' => 'sometimes|integer|min:1|max:200',
                'sources' => 'sometimes|array',
                'sources.*' => 'in:app_store,play_store',
                'use_cache' => 'sometimes|in:true,false,1,0',
                'app_store_id' => 'sometimes|string',
                'play_store_id' => 'sometimes|string',
                'country' => 'sometimes|string|size:2'
            ]);

            // Convert string boolean values
            if (isset($validated['use_cache'])) {
                $validated['use_cache'] = in_array($validated['use_cache'], ['true', '1', 1, true], true);
            }

            // Create service for custom apps if provided
            $reviewService = $this->getReviewService($validated);

            $reviews = $reviewService->fetchAllReviews(
                minRating: $validated['min_rating'] ?? 4,
                limit: $validated['limit'] ?? 50,
                sources: $validated['sources'] ?? ['app_store', 'play_store'],
                useCache: $validated['use_cache'] ?? true
            );

            return response()->json([
                'success' => true,
                'data' => $reviews->toArray(),
                'meta' => [
                    'request_params' => $validated,
                    'configured_services' => $reviewService->getConfiguredServices(),
                    'cache_used' => $validated['use_cache'] ?? true
                ],
                'message' => 'Reviews fetched successfully'
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors()
            ], 422);

        } catch (ExternalServiceException $e) {
            Log::error('External service error fetching reviews', [
                'error' => $e->getMessage(),
                'service' => $e->getService(),
                'context' => $e->getContext(),
                'request_params' => $request->all()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch reviews from external service',
                'error' => $e->getMessage(),
                'service' => $e->getService()
            ], 503);

        } catch (\Exception $e) {
            Log::error('Unexpected error fetching reviews', [
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'request_params' => $request->all()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'An unexpected error occurred',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }

    /**
     * Search reviews by keyword
     */
    public function search(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'keyword' => 'required|string|min:2|max:100',
                'min_rating' => 'sometimes|integer|min:1|max:5',
                'limit' => 'sometimes|integer|min:1|max:100',
                'app_store_id' => 'sometimes|string',
                'play_store_id' => 'sometimes|string',
                'country' => 'sometimes|string|size:2'
            ]);

            $reviewService = $this->getReviewService($validated);
            
            // Fetch all reviews first
            $allReviews = $reviewService->fetchAllReviews(
                minRating: $validated['min_rating'] ?? 1,
                limit: $validated['limit'] ?? 50
            );

            // Search within the reviews
            $searchResults = $reviewService->searchReviews($validated['keyword'], $allReviews);

            return response()->json([
                'success' => true,
                'data' => $searchResults->toArray(),
                'meta' => [
                    'search_term' => $validated['keyword'],
                    'total_searched' => $allReviews->count(),
                    'matches_found' => $searchResults->count()
                ],
                'message' => "Found {$searchResults->count()} reviews matching '{$validated['keyword']}'"
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors()
            ], 422);

        } catch (\Exception $e) {
            Log::error('Error searching reviews', [
                'keyword' => $request->input('keyword'),
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to search reviews',
                'error' => config('app.debug') ? $e->getMessage() : 'Search failed'
            ], 500);
        }
    }

    /**
     * Get app information from stores
     */
    public function appInfo(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'app_store_id' => 'sometimes|string',
                'play_store_id' => 'sometimes|string',
                'country' => 'sometimes|string|size:2'
            ]);

            $reviewService = $this->getReviewService($validated);
            $appInfo = $reviewService->getAppInfo();

            return response()->json([
                'success' => true,
                'data' => $appInfo,
                'message' => 'App information retrieved successfully'
            ]);

        } catch (\Exception $e) {
            Log::error('Error fetching app info', [
                'error' => $e->getMessage(),
                'request_params' => $request->all()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch app information',
                'error' => config('app.debug') ? $e->getMessage() : 'Info fetch failed'
            ], 500);
        }
    }

    /**
     * Get comprehensive review statistics
     */
    public function stats(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'min_rating' => 'sometimes|integer|min:1|max:5',
                'limit' => 'sometimes|integer|min:1|max:500',
                'app_store_id' => 'sometimes|string',
                'play_store_id' => 'sometimes|string',
                'country' => 'sometimes|string|size:2'
            ]);

            $reviewService = $this->getReviewService($validated);

            $reviews = $reviewService->fetchAllReviews(
                minRating: $validated['min_rating'] ?? 1,
                limit: $validated['limit'] ?? 200
            );

            return response()->json([
                'success' => true,
                'data' => [
                    'overview' => [
                        'total_reviews' => $reviews->total,
                        'average_rating' => $reviews->getAverageRating(),
                        'configured_services' => $reviewService->getConfiguredServices()
                    ],
                    'statistics' => $reviews->statistics,
                    'breakdown' => [
                        'high_rating_reviews' => count($reviews->getHighRatingReviews()),
                        'app_store_reviews' => count($reviews->getReviewsBySource('app_store')),
                        'play_store_reviews' => count($reviews->getReviewsBySource('play_store'))
                    ],
                    'distribution' => $reviews->statistics['rating_distribution'] ?? [],
                    'sources' => $reviews->statistics['source_distribution'] ?? []
                ],
                'message' => 'Review statistics calculated successfully'
            ]);

        } catch (\Exception $e) {
            Log::error('Error calculating review stats', [
                'error' => $e->getMessage(),
                'request_params' => $request->all()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to calculate review statistics',
                'error' => config('app.debug') ? $e->getMessage() : 'Stats calculation failed'
            ], 500);
        }
    }

    /**
     * Clear review cache
     */
    public function clearCache(): JsonResponse
    {
        try {
            $reviewService = $this->getReviewService();
            $reviewService->clearCache();

            return response()->json([
                'success' => true,
                'message' => 'Review cache cleared successfully'
            ]);

        } catch (\Exception $e) {
            Log::error('Error clearing review cache', [
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to clear cache',
                'error' => config('app.debug') ? $e->getMessage() : 'Cache clear failed'
            ], 500);
        }
    }

    /**
     * Health check for review services
     */
    public function health(): JsonResponse
    {
        try {
            $reviewService = $this->getReviewService();
            $services = $reviewService->getConfiguredServices();
            $appInfo = $reviewService->getAppInfo();
            
            $health = [
                'services_configured' => $services,
                'services_count' => count($services),
                'app_store_working' => isset($appInfo['app_store']) && !isset($appInfo['app_store']['error']),
                'play_store_working' => isset($appInfo['play_store']) && !isset($appInfo['play_store']['error']),
                'cache_enabled' => config('cache.default') !== 'array',
                'environment' => config('app.env'),
                'timestamp' => now()->toISOString()
            ];

            return response()->json([
                'success' => true,
                'data' => $health,
                'message' => 'Review service health check completed'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Health check failed',
                'error' => $e->getMessage()
            ], 503);
        }
    }

    /**
     * Get or create ReviewService based on request parameters
     */
    private function getReviewService(array $params = []): ReviewService
    {
        // Use custom app IDs if provided, otherwise use Purpl defaults
        $appStoreId = $params['app_store_id'] ?? self::PURPL_APP_STORE_ID;
        $playStoreId = $params['play_store_id'] ?? self::PURPL_PLAY_STORE_ID;
        $country = $params['country'] ?? self::PURPL_APP_STORE_COUNTRY;

        // Create service for the specified apps
        return ReviewService::forApps(
            appStoreAppId: $appStoreId,
            playStoreAppId: $playStoreId,
            appStoreCountry: $country
        );
    }
}
