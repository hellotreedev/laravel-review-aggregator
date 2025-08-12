<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\TestController;
use App\Services\ReviewService;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Test endpoint
Route::get('/test', [TestController::class, 'test']);

// Simple working reviews endpoint
Route::get('/reviews-simple', function () {
    try {
        $reviewService = ReviewService::forApps(
            appStoreAppId: '1604057044',
            playStoreAppId: 'com.purplme.purplapp',
            appStoreCountry: 'lb'
        );
        
        $reviews = $reviewService->fetchAllReviews(4, 5);
        
        return response()->json([
            'success' => true,
            'total_reviews' => count($reviews->reviews),
            'first_review' => count($reviews->reviews) > 0 ? [
                'title' => $reviews->reviews[0]->title,
                'author' => $reviews->reviews[0]->authorName,
                'rating' => $reviews->reviews[0]->rating,
                'source' => $reviews->reviews[0]->source,
                'has_developer_response' => !empty($reviews->reviews[0]->developerResponse)
            ] : null
        ]);
    } catch (\Exception $e) {
        return response()->json([
            'success' => false,
            'error' => $e->getMessage()
        ], 500);
    }
});

// Simple test endpoint for debugging
Route::get('/reviews-test', function () {
    return response()->json([
        'success' => true,
        'message' => 'Reviews API is working',
        'timestamp' => now()->toISOString()
    ]);
});

// Main Reviews API - supports both Purpl app and custom apps
Route::prefix('reviews')->group(function () {
    // Core endpoints
    Route::get('/', [ReviewController::class, 'index']);           // GET /api/reviews
    Route::get('/search', [ReviewController::class, 'search']);    // GET /api/reviews/search
    Route::get('/app-info', [ReviewController::class, 'appInfo']); // GET /api/reviews/app-info
    Route::get('/stats', [ReviewController::class, 'stats']);      // GET /api/reviews/stats
    Route::get('/health', [ReviewController::class, 'health']);    // GET /api/reviews/health
    Route::get('/cache', [ReviewController::class, 'clearCache']); // DELETE /api/reviews/cache
}); 