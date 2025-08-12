# 🚀 Laravel Review Aggregator

[![Laravel](https://img.shields.io/badge/Laravel-10.x-red.svg)](https://laravel.com)
[![PHP](https://img.shields.io/badge/PHP-8.1+-blue.svg)](https://php.net)
[![License](https://img.shields.io/badge/License-MIT-green.svg)](LICENSE)
[![Stars](https://img.shields.io/github/stars/yourusername/laravel-review-aggregator)](https://github.com/yourusername/laravel-review-aggregator)
[![Forks](https://img.shields.io/github/forks/yourusername/laravel-review-aggregator)](https://github.com/yourusername/laravel-review-aggregator)

A powerful Laravel package for aggregating app reviews from multiple platforms including Apple App Store and Google Play Store. Get unified access to user feedback, ratings, and reviews across all your app distribution channels.

## ✨ Features

- 🔄 **Multi-Platform Support**: Apple App Store & Google Play Store
- 🎯 **Unified API**: Single endpoint for all review sources
- ⚡ **Smart Caching**: Configurable caching to reduce API calls
- 🔍 **Advanced Filtering**: Filter by rating, source, date, and more
- 🔎 **Full-Text Search**: Search across review content and titles
- 📊 **Rich Analytics**: Comprehensive statistics and metrics
- 🛡️ **Error Handling**: Graceful fallbacks and detailed logging
- 🎨 **Customizable**: Easy to extend and customize for your needs

## 📋 Requirements

- PHP 8.1 or higher
- Laravel 10.x or higher
- GuzzleHTTP (for API requests)
- Carbon (for date handling)

## 🚀 Quick Start

### 1. Installation

```bash
composer require yourusername/laravel-review-aggregator
```

### 2. Publish Configuration

```bash
php artisan vendor:publish --provider="YourNamespace\ReviewAggregator\ReviewAggregatorServiceProvider"
```

### 3. Environment Variables

Add these to your `.env` file:

```env
# App Store Configuration
APP_STORE_ENABLED=true
APP_STORE_DEFAULT_COUNTRY=us

# Play Store Configuration
PLAY_STORE_ENABLED=true
PLAY_STORE_USE_MOCK_DATA=true

# Optional: SerpAPI for real Play Store data
SERPAPI_KEY=your_serpapi_key_here
SERPAPI_ENABLED=false
```

### 4. Basic Usage

```php
use YourNamespace\ReviewAggregator\ReviewService;

// Create service instance
$reviewService = ReviewService::forApps(
    appStoreAppId: '1234567890',
    playStoreAppId: 'com.yourapp.name',
    appStoreCountry: 'us'
);

// Fetch reviews
$reviews = $reviewService->fetchAllReviews(
    minRating: 4,
    limit: 50
);

// Access data
echo "Total reviews: " . $reviews->total;
echo "Average rating: " . $reviews->getAverageRating();
```

## 📖 Documentation

For detailed documentation, examples, and advanced usage, check out our [📚 Documentation](REVIEW_INTEGRATION_DOCS.html).

## 🔌 API Endpoints

| Method | Endpoint | Description |
|--------|----------|-------------|
| `GET` | `/api/reviews` | Fetch reviews from all sources |
| `GET` | `/api/reviews/search` | Search reviews by keyword |
| `GET` | `/api/reviews/stats` | Get review statistics |
| `GET` | `/api/reviews/app-info` | Get app information |
| `GET` | `/api/reviews/health` | Service health check |
| `DELETE` | `/api/reviews/cache` | Clear review cache |

## 🎯 Use Cases

- **Mobile App Analytics**: Track user satisfaction across platforms
- **Customer Support**: Monitor and respond to user feedback
- **Product Development**: Identify areas for improvement
- **Marketing**: Showcase positive reviews and ratings
- **Competitive Analysis**: Monitor competitor app performance

## 🛠️ Advanced Usage

### Custom App Configuration

```php
$reviewService = ReviewService::forApps(
    appStoreAppId: 'your_app_store_id',
    playStoreAppId: 'com.yourcompany.app',
    appStoreCountry: 'gb'
);
```

### Source-Specific Fetching

```php
// App Store only
$appStoreReviews = $reviewService->fetchAllReviews(
    sources: ['app_store'],
    limit: 100
);

// Play Store only
$playStoreReviews = $reviewService->fetchAllReviews(
    sources: ['play_store'],
    limit: 100
);
```

### Advanced Filtering

```php
// High-rating reviews only
$fiveStarReviews = $reviewService->fetchAllReviews(
    minRating: 5,
    limit: 200
);

// Search within reviews
$searchResults = $reviewService->searchReviews('excellent', $reviews);

// Filter by date range
$recentReviews = $reviewService->filterByDateRange(
    $reviews, 
    '2024-01-01', 
    '2024-12-31'
);
```

## 🔧 Configuration

### App Store Settings

The App Store service uses the public RSS feed, so no API key is required. Just ensure you have the correct App Store ID for your app.

### Play Store Settings

By default, the Play Store service uses mock data for development. For production, you can enable SerpAPI integration for real data.

### Caching

```php
// Disable caching for real-time data
$reviews = $reviewService->fetchAllReviews(
    useCache: false
);

// Custom cache TTL (in minutes)
$reviews = $reviewService->fetchAllReviews(
    useCache: true,
    cacheTtl: 60 // 1 hour
);
```

## 🧪 Testing

```bash
# Run tests
composer test

# Run with coverage
composer test -- --coverage-html coverage
```

## 📊 Example Response

```json
{
  "success": true,
  "data": {
    "data": [
      {
        "id": "app_store_123",
        "title": "Great app!",
        "content": "Really love this app...",
        "rating": 5,
        "author_name": "John Doe",
        "source": "app_store",
        "created_at": "2024-01-15T10:30:00Z"
      }
    ],
    "statistics": {
      "total_reviews": 85,
      "average_rating": 4.98,
      "source_distribution": {
        "app_store": 40,
        "play_store": 45
      }
    }
  }
}
```

## 🤝 Contributing

We welcome contributions! Please see our [Contributing Guide](CONTRIBUTING.md) for details.

### Development Setup

1. Fork the repository
2. Clone your fork: `git clone https://github.com/yourusername/laravel-review-aggregator.git`
3. Install dependencies: `composer install`
4. Create a feature branch: `git checkout -b feature/amazing-feature`
5. Make your changes and add tests
6. Run tests: `composer test`
7. Commit your changes: `git commit -m 'Add amazing feature'`
8. Push to the branch: `git push origin feature/amazing-feature`
9. Open a Pull Request

## 🐛 Troubleshooting

### Common Issues

**No App Store Reviews:**
- Verify your App Store ID is correct
- Check if the app exists in the specified country
- Ensure `APP_STORE_ENABLED=true` in `.env`

**No Play Store Reviews:**
- Verify your package name is correct
- Check `PLAY_STORE_ENABLED=true` in `.env`
- If using real API, verify `SERPAPI_KEY` is set

**Cache Issues:**
- Use the clear cache endpoint: `DELETE /api/reviews/cache`
- Check cache configuration in `config/cache.php`

### Debugging

```php
// Enable debug logging
LOG_LEVEL=debug

// Check service health
GET /api/reviews/health

// Test individual services
$reviewService = ReviewService::forApps();
$services = $reviewService->getConfiguredServices();
dd($services); // Should show ['app_store', 'play_store']
```

## 📄 License

This project is licensed under the MIT License - see the [LICENSE](LICENSE) file for details.

## 🙏 Acknowledgments

- [Laravel](https://laravel.com) - The amazing PHP framework
- [Apple App Store RSS](https://developer.apple.com/library/archive/documentation/AudioVideo/Conceptual/iTuneSearchAPI/) - For App Store reviews
- [SerpAPI](https://serpapi.com/) - For Play Store data (optional)

## 📞 Support

- 📧 **Email**: support@yourcompany.com
- 💬 **Discord**: [Join our community](https://discord.gg/yourcommunity)
- 🐛 **Issues**: [GitHub Issues](https://github.com/yourusername/laravel-review-aggregator/issues)
- 📚 **Documentation**: [Full Documentation](REVIEW_INTEGRATION_DOCS.html)

## ⭐ Star History

[![Star History Chart](https://api.star-history.com/svg?repos=yourusername/laravel-review-aggregator&type=Date)](https://star-history.com/#yourusername/laravel-review-aggregator&Date)

---

<div align="center">
  <strong>Made with ❤️ by the Laravel Review Aggregator Team</strong><br>
  <sub>If this project helps you, please give it a ⭐️</sub>
</div>
