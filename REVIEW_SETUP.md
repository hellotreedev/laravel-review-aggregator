# Review Aggregation Setup Guide

## Environment Configuration

Add these variables to your `.env` file:

```bash
# Review Aggregation Services
# SerpApi for Google Play Store reviews (optional - provides better data)
SERPAPI_KEY=your_serpapi_key_here
SERPAPI_ENABLED=false

# App Store Configuration
APP_STORE_ENABLED=true
APP_STORE_DEFAULT_COUNTRY=us

# Play Store Configuration
PLAY_STORE_ENABLED=true
PLAY_STORE_USE_MOCK_DATA=true
```

## Quick Test

Create a simple test to verify the system works:

```php
<?php
// test_reviews.php

require_once 'vendor/autoload.php';

use App\Services\ReviewService;

// Create service with mock data for testing
$reviewService = ReviewService::forApps(
    appStoreAppId: '284910350',  // Example: YouTube app ID
    playStoreAppId: 'com.google.android.youtube'  // Example: YouTube package
);

// Fetch reviews
$reviews = $reviewService->fetchAllReviews(
    minRating: 4,
    limit: 10,
    sources: ['app_store', 'play_store']
);

echo "Total Reviews: " . $reviews->total . "\n";
echo "Average Rating: " . $reviews->getAverageRating() . "\n";

foreach ($reviews->getReviews() as $review) {
    echo "\n---\n";
    echo "Source: " . $review->source . "\n";
    echo "Rating: " . $review->rating . " stars\n";
    echo "Title: " . $review->title . "\n";
    echo "Content: " . substr($review->content, 0, 100) . "...\n";
    echo "Author: " . $review->authorName . "\n";
    echo "Date: " . $review->getFormattedDate() . "\n";
}
```

## Production Setup

### For Apple App Store (Ready to use)
- No additional setup required
- Uses iTunes RSS feed
- Real-time data

### For Google Play Store

#### Option 1: SerpApi (Recommended)
1. Sign up at [serpapi.com](https://serpapi.com)
2. Get your API key
3. Update `.env`:
   ```bash
   SERPAPI_KEY=your_actual_api_key_here
   SERPAPI_ENABLED=true
   PLAY_STORE_USE_MOCK_DATA=false
   ```

#### Option 2: Google Play Scraper Library
1. Install the library:
   ```bash
   composer require nelexa/google-play-scraper
   ```
2. Update `.env`:
   ```bash
   PLAY_STORE_USE_MOCK_DATA=false
   ```

#### Option 3: Mock Data (Development)
- No setup required
- Uses realistic mock data
- Perfect for development and testing

## API Usage Examples

### Basic Review Fetching
```php
use App\Services\ReviewService;

$service = ReviewService::forApps(
    appStoreAppId: '123456789',
    playStoreAppId: 'com.yourapp.package'
);

$reviews = $service->fetchAllReviews();
```

### Filtering and Search
```php
// High rating reviews only
$highRating = $service->filterByRating($reviews, 4, 5);

// Recent reviews
$recent = $service->filterByDateRange($reviews, '2024-01-01');

// Search for keywords
$positive = $service->searchReviews('great app', $reviews);
```

### Getting Statistics
```php
$stats = $reviews->statistics;

echo "Total: " . $stats['total_reviews'];
echo "Average: " . $stats['average_rating'];
echo "5-star: " . $stats['rating_distribution'][5];
echo "High rating %: " . $stats['high_rating_percentage'];
```

### Caching
```php
// Disable cache for fresh data
$freshReviews = $service->fetchAllReviews(useCache: false);

// Clear cache
$service->clearCache();
```

## Error Handling

The system handles errors gracefully:

```php
try {
    $reviews = $service->fetchAllReviews();
} catch (\App\Exceptions\ExternalServiceException $e) {
    echo "Service error: " . $e->getMessage();
    echo "Service: " . $e->getService();
} catch (\Exception $e) {
    echo "General error: " . $e->getMessage();
}
```

## Finding App IDs

### Apple App Store ID
- Visit the app page on iTunes/App Store
- Look at the URL: `https://apps.apple.com/us/app/app-name/id123456789`
- The ID is `123456789`

### Google Play Store Package Name
- Visit the app page on Google Play
- Look at the URL: `https://play.google.com/store/apps/details?id=com.example.app`
- The package name is `com.example.app`

## Troubleshooting

### Common Issues

1. **No reviews returned**:
   - Check app IDs are correct
   - Verify the app has reviews
   - Try lowering `minRating` parameter

2. **SerpApi not working**:
   - Verify API key is correct
   - Check your SerpApi account has credits
   - Ensure `SERPAPI_ENABLED=true`

3. **Caching issues**:
   - Clear cache: `$service->clearCache()`
   - Disable caching temporarily: `fetchAllReviews(useCache: false)`

4. **App Store country issues**:
   - Try different country codes: `us`, `gb`, `ca`, etc.
   - Some apps may not be available in all countries 