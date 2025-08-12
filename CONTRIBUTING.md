# 🤝 Contributing to Laravel Review Aggregator

Thank you for your interest in contributing to Laravel Review Aggregator! This document provides guidelines and information for contributors.

## 📋 Table of Contents

- [Code of Conduct](#code-of-conduct)
- [How Can I Contribute?](#how-can-i-contribute)
- [Development Setup](#development-setup)
- [Coding Standards](#coding-standards)
- [Testing](#testing)
- [Pull Request Process](#pull-request-process)
- [Reporting Bugs](#reporting-bugs)
- [Feature Requests](#feature-requests)
- [Questions and Discussions](#questions-and-discussions)

## 📜 Code of Conduct

This project and everyone participating in it is governed by our Code of Conduct. By participating, you are expected to uphold this code. Please report unacceptable behavior to [your-email@example.com].

## 🚀 How Can I Contribute?

### Reporting Bugs

- Use the GitHub issue tracker
- Include a clear and descriptive title
- Provide detailed steps to reproduce the bug
- Include your environment details (OS, PHP version, Laravel version)
- Include error logs if applicable

### Suggesting Enhancements

- Use the GitHub issue tracker
- Describe the enhancement in detail
- Explain why this enhancement would be useful
- Include mockups or examples if applicable

### Pull Requests

- Fork the repository
- Create a feature branch
- Make your changes
- Add tests for new functionality
- Ensure all tests pass
- Submit a pull request

## 🛠️ Development Setup

### Prerequisites

- PHP 8.1 or higher
- Composer
- Git
- Your preferred IDE

### Setup Steps

1. **Fork and Clone**
   ```bash
   git clone https://github.com/yourusername/laravel-review-aggregator.git
   cd laravel-review-aggregator
   ```

2. **Install Dependencies**
   ```bash
   composer install
   ```

3. **Environment Setup**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

4. **Database Setup**
   ```bash
   php artisan migrate
   php artisan db:seed
   ```

5. **Run Tests**
   ```bash
   composer test
   ```

## 📝 Coding Standards

### PHP Standards

- Follow [PSR-12](https://www.php-fig.org/psr/psr-12/) coding standards
- Use strict typing: `declare(strict_types=1);`
- Use meaningful variable and function names
- Add proper PHPDoc comments for public methods

### Laravel Conventions

- Follow Laravel naming conventions
- Use dependency injection
- Keep controllers thin
- Use form requests for validation
- Use resources for API responses

### Code Style Example

```php
<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\ReviewDTO;
use App\Exceptions\ExternalServiceException;
use Illuminate\Support\Facades\Log;

class ReviewService
{
    public function __construct(
        private readonly AppStoreService $appStoreService,
        private readonly PlayStoreService $playStoreService
    ) {}

    /**
     * Fetch reviews from all configured sources
     *
     * @param int $minRating Minimum rating filter
     * @param int $limit Maximum reviews to fetch
     * @return ReviewDTO[] Array of reviews
     * @throws ExternalServiceException
     */
    public function fetchAllReviews(int $minRating = 4, int $limit = 50): array
    {
        try {
            $reviews = [];
            
            // Fetch from App Store
            $appStoreReviews = $this->appStoreService->fetchReviews($minRating, $limit);
            $reviews = array_merge($reviews, $appStoreReviews);
            
            // Fetch from Play Store
            $playStoreReviews = $this->playStoreService->fetchReviews($minRating, $limit);
            $reviews = array_merge($reviews, $playStoreReviews);
            
            return $reviews;
            
        } catch (ExternalServiceException $e) {
            Log::error('Failed to fetch reviews', ['error' => $e->getMessage()]);
            throw $e;
        }
    }
}
```

## 🧪 Testing

### Test Requirements

- All new features must include tests
- All bug fixes must include tests
- Maintain at least 80% code coverage
- Use descriptive test method names

### Running Tests

```bash
# Run all tests
composer test

# Run specific test file
./vendor/bin/phpunit tests/Unit/ReviewServiceTest.php

# Run with coverage
./vendor/bin/phpunit --coverage-html coverage

# Run tests in parallel
./vendor/bin/paratest
```

### Test Example

```php
<?php

namespace Tests\Unit\Services;

use App\Services\ReviewService;
use App\Services\AppStoreService;
use App\Services\PlayStoreService;
use Tests\TestCase;

class ReviewServiceTest extends TestCase
{
    public function test_fetch_all_reviews_returns_combined_results(): void
    {
        // Arrange
        $appStoreService = $this->createMock(AppStoreService::class);
        $playStoreService = $this->createMock(PlayStoreService::class);
        
        $appStoreService->method('fetchReviews')
            ->willReturn([$this->createMockReview('app_store')]);
            
        $playStoreService->method('fetchReviews')
            ->willReturn([$this->createMockReview('play_store')]);
        
        $reviewService = new ReviewService($appStoreService, $playStoreService);
        
        // Act
        $reviews = $reviewService->fetchAllReviews();
        
        // Assert
        $this->assertCount(2, $reviews);
        $this->assertEquals('app_store', $reviews[0]->source);
        $this->assertEquals('play_store', $reviews[1]->source);
    }
    
    private function createMockReview(string $source): ReviewDTO
    {
        // Mock review creation logic
    }
}
```

## 🔄 Pull Request Process

### Before Submitting

1. **Ensure Tests Pass**
   ```bash
   composer test
   composer test:coverage
   ```

2. **Check Code Style**
   ```bash
   composer cs-check
   composer cs-fix
   ```

3. **Update Documentation**
   - Update README.md if needed
   - Update inline documentation
   - Update API documentation

### Pull Request Template

```markdown
## Description
Brief description of changes

## Type of Change
- [ ] Bug fix (non-breaking change which fixes an issue)
- [ ] New feature (non-breaking change which adds functionality)
- [ ] Breaking change (fix or feature that would cause existing functionality to not work as expected)
- [ ] Documentation update

## Testing
- [ ] All tests pass
- [ ] New tests added for new functionality
- [ ] Code coverage maintained

## Checklist
- [ ] Code follows project style guidelines
- [ ] Self-review completed
- [ ] Code commented, particularly in hard-to-understand areas
- [ ] Documentation updated
- [ ] No breaking changes introduced

## Screenshots (if applicable)
Add screenshots for UI changes

## Additional Notes
Any additional information
```

## 🐛 Reporting Bugs

### Bug Report Template

```markdown
## Bug Description
Clear and concise description of the bug

## Steps to Reproduce
1. Go to '...'
2. Click on '....'
3. Scroll down to '....'
4. See error

## Expected Behavior
What you expected to happen

## Actual Behavior
What actually happened

## Environment
- OS: [e.g., macOS 12.0]
- PHP Version: [e.g., 8.1.0]
- Laravel Version: [e.g., 10.0]
- Package Version: [e.g., 1.0.0]

## Additional Context
Any other context about the problem
```

## 💡 Feature Requests

### Feature Request Template

```markdown
## Feature Description
Clear and concise description of the feature

## Problem Statement
What problem does this feature solve?

## Proposed Solution
Describe the solution you'd like

## Alternative Solutions
Describe alternatives you've considered

## Additional Context
Any other context or screenshots
```

## ❓ Questions and Discussions

- Use GitHub Discussions for questions
- Use GitHub Issues for bugs and features
- Join our community channels for real-time help

## 📚 Resources

- [Laravel Documentation](https://laravel.com/docs)
- [PHP Standards Recommendations](https://www.php-fig.org/psr/)
- [GitHub Flow](https://guides.github.com/introduction/flow/)
- [Conventional Commits](https://www.conventionalcommits.org/)

## 🎯 Contribution Areas

We're always looking for help in these areas:

- **Documentation**: Improving guides, examples, and API docs
- **Testing**: Adding more test coverage and edge cases
- **Performance**: Optimizing existing code and algorithms
- **Features**: Adding new review sources or functionality
- **Bug Fixes**: Identifying and fixing issues
- **Examples**: Creating sample applications and integrations

## 🏆 Recognition

Contributors will be recognized in:

- README.md contributors section
- Release notes
- Project documentation
- Community acknowledgments

## 📞 Getting Help

If you need help contributing:

- Check existing issues and discussions
- Ask questions in GitHub Discussions
- Contact maintainers directly
- Join community channels

---

Thank you for contributing to Laravel Review Aggregator! 🎉

Your contributions help make this project better for everyone in the Laravel community.
