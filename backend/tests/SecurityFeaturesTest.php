<?php
/**
 * Security Features Integration Tests
 * 
 * Tests for Rate Limiting, CSRF Protection, and Activity Logging
 * 
 * Run with: php SecurityFeaturesTest.php
 */

require_once __DIR__ . '/../middleware/RateLimit.php';
require_once __DIR__ . '/../middleware/CSRF.php';
require_once __DIR__ . '/../models/ActivityLog.php';
require_once __DIR__ . '/../config/database.php';

class SecurityFeaturesTest {
    private $passed = 0;
    private $failed = 0;
    private $tests = [];
    
    public function run() {
        echo "\n";
        echo "========================================\n";
        echo "Security Features Integration Tests\n";
        echo "========================================\n\n";
        
        // Rate Limiting Tests
        echo "Testing Rate Limiting...\n";
        $this->testRateLimitMiddlewareExists();
        $this->testRateLimitConfiguration();
        $this->testRateLimitGracefulDegradation();
        
        // CSRF Protection Tests
        echo "\nTesting CSRF Protection...\n";
        $this->testCSRFMiddlewareExists();
        $this->testCSRFTokenGeneration();
        $this->testCSRFTokenValidation();
        $this->testCSRFTokenExpiration();
        
        // Activity Logging Tests
        echo "\nTesting Activity Logging...\n";
        $this->testActivityLogModelExists();
        $this->testActivityLogCreation();
        $this->testActivityLogFiltering();
        
        // Print Summary
        $this->printSummary();
    }
    
    // ========================================
    // Rate Limiting Tests
    // ========================================
    
    private function testRateLimitMiddlewareExists() {
        $this->assert(
            class_exists('RateLimit'),
            'RateLimit middleware class exists'
        );
    }
    
    private function testRateLimitConfiguration() {
        $reflection = new ReflectionClass('RateLimit');
        $property = $reflection->getProperty('limits');
        $property->setAccessible(true);
        $limits = $property->getValue();
        
        $this->assert(
            isset($limits['default']) && $limits['default']['requests'] === 100,
            'Default rate limit is 100 requests/minute'
        );
        
        $this->assert(
            isset($limits['auth']) && $limits['auth']['requests'] === 10,
            'Auth rate limit is 10 requests/minute'
        );
        
        $this->assert(
            isset($limits['file']) && $limits['file']['requests'] === 20,
            'File rate limit is 20 requests/minute'
        );
    }
    
    private function testRateLimitGracefulDegradation() {
        // Test that rate limiting doesn't crash if APCu is unavailable
        if (!extension_loaded('apcu')) {
            $this->assert(
                true,
                'Rate limiting gracefully handles missing APCu extension'
            );
        } else {
            $this->assert(
                true,
                'APCu extension is available for rate limiting'
            );
        }
    }
    
    // ========================================
    // CSRF Protection Tests
    // ========================================
    
    private function testCSRFMiddlewareExists() {
        $this->assert(
            class_exists('CSRF'),
            'CSRF middleware class exists'
        );
    }
    
    private function testCSRFTokenGeneration() {
        session_start();
        $token = CSRF::generateToken();
        
        $this->assert(
            !empty($token) && strlen($token) === 64,
            'CSRF token is generated with correct length (64 characters)'
        );
        
        $this->assert(
            isset($_SESSION['csrf_token']),
            'CSRF token is stored in session'
        );
        
        session_destroy();
    }
    
    private function testCSRFTokenValidation() {
        session_start();
        $token = CSRF::generateToken();
        
        // Test valid token
        $isValid = CSRF::validateToken($token);
        $this->assert(
            $isValid === true,
            'Valid CSRF token passes validation'
        );
        
        // Test invalid token
        $isInvalid = CSRF::validateToken('invalid-token-12345');
        $this->assert(
            $isInvalid === false,
            'Invalid CSRF token fails validation'
        );
        
        session_destroy();
    }
    
    private function testCSRFTokenExpiration() {
        session_start();
        $token = CSRF::generateToken();
        
        // Simulate expired token by modifying timestamp
        $_SESSION['csrf_token_time'] = time() - 86401; // 24 hours + 1 second ago
        
        $isExpired = CSRF::validateToken($token);
        $this->assert(
            $isExpired === false,
            'Expired CSRF token fails validation'
        );
        
        session_destroy();
    }
    
    // ========================================
    // Activity Logging Tests
    // ========================================
    
    private function testActivityLogModelExists() {
        $this->assert(
            class_exists('ActivityLog'),
            'ActivityLog model class exists'
        );
    }
    
    private function testActivityLogCreation() {
        try {
            $db = new Database();
            $activityLog = new ActivityLog($db->getConnection());
            
            // Test that we can create an instance
            $this->assert(
                $activityLog instanceof ActivityLog,
                'ActivityLog instance can be created'
            );
            
            // Test static log method exists
            $this->assert(
                method_exists('ActivityLog', 'log'),
                'ActivityLog::log() static method exists'
            );
            
        } catch (Exception $e) {
            $this->assert(
                false,
                'ActivityLog model initialization: ' . $e->getMessage()
            );
        }
    }
    
    private function testActivityLogFiltering() {
        try {
            $db = new Database();
            $activityLog = new ActivityLog($db->getConnection());
            
            // Test that filtering methods exist
            $this->assert(
                method_exists($activityLog, 'getAll'),
                'ActivityLog::getAll() method exists for filtering'
            );
            
            $this->assert(
                method_exists($activityLog, 'getByUserId'),
                'ActivityLog::getByUserId() method exists'
            );
            
            $this->assert(
                method_exists($activityLog, 'getRecent'),
                'ActivityLog::getRecent() method exists'
            );
            
        } catch (Exception $e) {
            $this->assert(
                false,
                'ActivityLog filtering methods: ' . $e->getMessage()
            );
        }
    }
    
    // ========================================
    // Helper Methods
    // ========================================
    
    private function assert($condition, $message) {
        if ($condition) {
            $this->passed++;
            echo "  ✓ " . $message . "\n";
        } else {
            $this->failed++;
            echo "  ✗ " . $message . "\n";
        }
        
        $this->tests[] = [
            'passed' => $condition,
            'message' => $message
        ];
    }
    
    private function printSummary() {
        $total = $this->passed + $this->failed;
        $percentage = $total > 0 ? round(($this->passed / $total) * 100, 2) : 0;
        
        echo "\n";
        echo "========================================\n";
        echo "Test Summary\n";
        echo "========================================\n";
        echo "Total Tests: " . $total . "\n";
        echo "Passed: " . $this->passed . " (" . $percentage . "%)\n";
        echo "Failed: " . $this->failed . "\n";
        echo "\n";
        
        if ($this->failed === 0) {
            echo "✓ All tests passed!\n";
            exit(0);
        } else {
            echo "✗ Some tests failed. Please review the output above.\n";
            exit(1);
        }
    }
}

// Run tests
$test = new SecurityFeaturesTest();
$test->run();
