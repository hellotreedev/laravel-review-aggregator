<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\ReviewService;
use App\Exceptions\ExternalServiceException;

class TestPurplReviews extends Command
{
    protected $signature = 'purpl:test-reviews {--fresh : Skip cache and fetch fresh data}';
    protected $description = 'Test review fetching for Purpl Digital Wallet app';

    public function handle(): int
    {
        $this->info('🚀 Fetching Purpl Digital Wallet Reviews...');
        $this->newLine();

        // Your actual Purpl app IDs
        $appStoreId = '1604057044';  // From: https://apps.apple.com/lb/app/purpl-digital-wallet/id1604057044
        $playStoreId = 'com.purplme.purplapp';  // From: https://play.google.com/store/apps/details?id=com.purplme.purplapp

        try {
            // Create service for Purpl Digital Wallet
            $reviewService = ReviewService::forApps(
                appStoreAppId: $appStoreId,
                playStoreAppId: $playStoreId,
                appStoreCountry: 'lb'  // Lebanon country code since your app is targeted there
            );

            $this->info("📱 Configured for:");
            $this->line("   App Store: Purpl Digital Wallet (ID: {$appStoreId})");
            $this->line("   Play Store: {$playStoreId}");
            $this->line("   Target Country: Lebanon (lb)");
            $this->newLine();

            // Check which services are configured
            $configuredServices = $reviewService->getConfiguredServices();
            $this->info("🔧 Configured Services: " . implode(', ', $configuredServices));
            $this->newLine();

            // Fetch reviews from both stores
            $this->info('🔍 Fetching reviews (minimum rating: 4 stars)...');
            $useCache = !$this->option('fresh');
            
            $reviews = $reviewService->fetchAllReviews(
                minRating: 4,
                limit: 20,
                sources: ['app_store', 'play_store'],
                useCache: $useCache
            );

            // Display summary
            $this->info("\n📊 REVIEW SUMMARY:");
            $this->line("==================");
            $this->line("Total Reviews Fetched: " . $reviews->total);
            $this->line("Average Rating: " . $reviews->getAverageRating() . " ⭐");
            
            if (!empty($reviews->statistics)) {
                $stats = $reviews->statistics;
                $this->line("High Rating Percentage: " . ($stats['high_rating_percentage'] ?? 'N/A') . "%");
                $this->line("Source Distribution:");
                foreach ($stats['source_distribution'] ?? [] as $source => $count) {
                    $this->line("  - " . ucfirst(str_replace('_', ' ', $source)) . ": {$count} reviews");
                }
                
                if (!empty($stats['errors'])) {
                    $this->warn("\n⚠️  Service Errors:");
                    foreach ($stats['errors'] as $service => $error) {
                        $this->error("  - " . ucfirst(str_replace('_', ' ', $service)) . ": {$error}");
                    }
                }
            }

            // Display individual reviews
            $this->info("\n📝 RECENT REVIEWS:");
            $this->line("==================");
            
            $displayCount = 0;
            foreach ($reviews->getReviews() as $review) {
                if ($displayCount >= 5) break; // Show first 5 reviews
                
                $this->newLine();
                $this->line("--- Review " . ($displayCount + 1) . " ---");
                $this->line("Source: " . ucfirst(str_replace('_', ' ', $review->source)));
                $this->line("Rating: " . str_repeat('⭐', $review->rating) . " ({$review->rating}/5)");
                $this->line("Title: " . ($review->hasTitle() ? $review->title : 'No title'));
                $this->line("Author: " . $review->authorName);
                $this->line("Date: " . $review->getFormattedDate());
                $this->line("Content: " . substr($review->content, 0, 150) . (strlen($review->content) > 150 ? '...' : ''));
                
                if ($review->hasDeveloperResponse()) {
                    $this->line("Developer Response: " . substr($review->developerResponse, 0, 100) . "...");
                }
                
                $displayCount++;
            }

            // Test filtering capabilities
            $this->info("\n🔍 FILTERING EXAMPLES:");
            $this->line("======================");
            
            // Filter by rating
            $fiveStarReviews = $reviewService->filterByRating($reviews, 5, 5);
            $this->line("5-star reviews: " . $fiveStarReviews->count());
            
            // Search for specific keywords
            $positiveReviews = $reviewService->searchReviews('easy', $reviews);
            $this->line("Reviews mentioning 'easy': " . $positiveReviews->count());
            
            $moneyReviews = $reviewService->searchReviews('money', $reviews);
            $this->line("Reviews mentioning 'money': " . $moneyReviews->count());

            // Get app info
            $this->info("\n📱 APP INFORMATION:");
            $this->line("===================");
            $appInfo = $reviewService->getAppInfo();
            
            foreach ($appInfo as $store => $info) {
                $this->line(ucfirst(str_replace('_', ' ', $store)) . ":");
                if (isset($info['error'])) {
                    $this->error("  Error: " . $info['error']);
                } else {
                    $this->line("  Name: " . ($info['name'] ?? 'N/A'));
                    $this->line("  Developer: " . ($info['developer'] ?? 'N/A'));
                    $this->line("  Rating: " . ($info['rating'] ?? 'N/A'));
                    $this->line("  Rating Count: " . ($info['rating_count'] ?? 'N/A'));
                    if (isset($info['url'])) {
                        $this->line("  URL: " . $info['url']);
                    }
                }
                $this->newLine();
            }

            $this->info("✅ Test completed successfully!");
            $this->newLine();
            $this->comment("💡 TIP: The system is currently using mock data for Play Store.");
            $this->comment("   For real Play Store reviews, configure SerpApi in your .env file.");

            return Command::SUCCESS;

        } catch (ExternalServiceException $e) {
            $this->error("❌ External Service Error: " . $e->getMessage());
            $this->error("Service: " . $e->getService());
            if ($e->getContext()) {
                $this->line("Context: " . json_encode($e->getContext(), JSON_PRETTY_PRINT));
            }
            return Command::FAILURE;
        } catch (\Exception $e) {
            $this->error("❌ General Error: " . $e->getMessage());
            $this->error("File: " . $e->getFile() . ":" . $e->getLine());
            return Command::FAILURE;
        }
    }
} 