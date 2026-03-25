<?php
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../middleware/CSRF.php';

use PHPUnit\Framework\TestCase;

/**
 * **Feature: comprehensive-bug-fixes, Property 8: CSRF Token Security**
 * **Feature: comprehensive-bug-fixes, Property 9: CSRF Timing-Safe Validation**
 * **Feature: comprehensive-bug-fixes, Property 10: CSRF Automatic Refresh**
 * 
 * Property-based tests for enhanced CSRF protection
 */
class CSRFSecurityTest extends TestCase {
    
    protected function setUp(): void {
        // Clear any existing session data
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        $_SESSION = [];
        
        // Mock server variables for testing
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['HTTP_USER_AGENT'] = 'PHPUnit Test Agent';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    }
    
    protected function tearDown(): void {
        // Clean up session
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        $_SESSION = [];
    }
    
    /**
     * **Feature: comprehensive-bug-fixes, Property 8: CSRF Token Security**
     * Test that CSRF tokens are cryptographically secure and sufficiently random
     */
    public function testCSRFTokenSecurity() {
        // Property: For any CSRF token generation, the token should be cryptographically secure and sufficiently random
        
        $tokens = [];
        $iterations = 100;
        
        // Generate multiple tokens
        for ($i = 0; $i < $iterations; $i++) {
            $token = CSRF::generateToken();
            
            // Test token properties
            $this->assertIsString($token, 'Token should be a string');
            $this->assertGreaterThanOrEqual(32, strlen($token), 'Token should be at least 32 characters long');
            $this->assertMatchesRegularExpression('/^[a-f0-9]+$/', $token, 'Token should be hexadecimal');
            
            // Ensure no duplicate tokens (extremely unlikely with secure generation)
            $this->assertNotContains($token, $tokens, 'Token should be unique');
            $tokens[] = $token;
            
            // Clear session for next iteration
            unset($_SESSION['csrf_token']);
            unset($_SESSION['csrf_token_time']);
            unset($_SESSION['csrf_tokens']);
        }
        
        // Test entropy - tokens should have good distribution
        $this->assertGreaterThan($iterations * 0.95, count(array_unique($tokens)), 'Tokens should have high uniqueness');
        
        // Test that tokens don't follow predictable patterns
        $concatenated = implode('', $tokens);
        $charCounts = array_count_values(str_split($concatenated));
        
        // Each hex character should appear roughly equally (allowing for some variance)
        foreach (range('0', '9') as $char) {
            $count = $charCounts[$char] ?? 0;
            $expected = strlen($concatenated) / 16; // 16 possible hex characters
            $this->assertGreaterThan($expected * 0.7, $count, "Character '{$char}' should appear with reasonable frequency");
            $this->assertLessThan($expected * 1.3, $count, "Character '{$char}' should not appear too frequently");
        }
    }
    
    /**
     * **Feature: comprehensive-bug-fixes, Property 9: CSRF Timing-Safe Validation**
     * Test that CSRF validation uses timing-safe comparison functions
     */
    public function testCSRFTimingSafeValidation() {
        // Property: For any CSRF token validation, the comparison should use timing-safe functions
        
        $validToken = CSRF::generateToken();
        
        // Test valid token
        $this->assertTrue(CSRF::validateToken($validToken), 'Valid token should pass validation');
        
        // Test invalid tokens with various modifications
        $invalidTokens = [
            substr($validToken, 1), // Remove first character
            $validToken . 'x', // Add character
            str_replace('a', 'b', $validToken), // Change character
            strtoupper($validToken), // Change case
            '', // Empty string
            'invalid_token_' . bin2hex(random_bytes(16)) // Completely different token
        ];
        
        foreach ($invalidTokens as $invalidToken) {
            $startTime = microtime(true);
            $result = CSRF::validateToken($invalidToken);
            $endTime = microtime(true);
            
            $this->assertFalse($result, "Invalid token should fail validation: {$invalidToken}");
            
            // Timing should be consistent (within reasonable bounds)
            $executionTime = $endTime - $startTime;
            $this->assertLessThan(0.1, $executionTime, 'Validation should complete quickly');
        }
        
        // Test that validation time is consistent regardless of token similarity
        $similarToken = $validToken;
        $similarToken[0] = ($similarToken[0] === 'a') ? 'b' : 'a'; // Change first character
        
        $times = [];
        for ($i = 0; $i < 10; $i++) {
            $startTime = microtime(true);
            CSRF::validateToken($similarToken);
            $endTime = microtime(true);
            $times[] = $endTime - $startTime;
        }
        
        // Timing variance should be minimal (timing-safe comparison)
        $avgTime = array_sum($times) / count($times);
        foreach ($times as $time) {
            $variance = abs($time - $avgTime) / $avgTime;
            $this->assertLessThan(0.5, $variance, 'Validation timing should be consistent');
        }
    }
    
    /**
     * **Feature: comprehensive-bug-fixes, Property 10: CSRF Automatic Refresh**
     * Test that CSRF tokens are automatically refreshed when expired
     */
    public function testCSRFAutomaticRefresh() {
        // Property: For any expired CSRF token, the system should automatically refresh it
        
        // Generate initial token
        $initialToken = CSRF::generateToken();
        $this->assertNotEmpty($initialToken, 'Initial token should be generated');
        
        // Simulate token expiration by manipulating session time
        $_SESSION['csrf_token_time'] = time() - 7200; // 2 hours ago (expired)
        
        // Request new token - should automatically refresh
        $newToken = CSRF::getToken();
        
        $this->assertNotEmpty($newToken, 'New token should be generated');
        $this->assertNotEquals($initialToken, $newToken, 'New token should be different from expired token');
        
        // Verify new token is valid
        $this->assertTrue(CSRF::validateToken($newToken), 'New token should be valid');
        
        // Verify old token is no longer valid
        $this->assertFalse(CSRF::validateToken($initialToken), 'Old expired token should be invalid');
    }
    
    /**
     * Test CSRF token context validation (IP, User-Agent)
     */
    public function testCSRFContextValidation() {
        $token = CSRF::generateToken();
        
        // Valid context should work
        $this->assertTrue(CSRF::validateToken($token), 'Token should be valid with same context');
        
        // Change User-Agent
        $originalUserAgent = $_SERVER['HTTP_USER_AGENT'];
        $_SERVER['HTTP_USER_AGENT'] = 'Different User Agent';
        
        // Token should be invalid with different User-Agent
        $this->assertFalse(CSRF::validateToken($token), 'Token should be invalid with different User-Agent');
        
        // Restore User-Agent
        $_SERVER['HTTP_USER_AGENT'] = $originalUserAgent;
        $this->assertTrue(CSRF::validateToken($token), 'Token should be valid again with original User-Agent');
    }
    
    /**
     * Test CSRF token extraction from various sources
     */
    public function testCSRFTokenExtraction() {
        // Test header extraction
        $_SERVER['HTTP_X_CSRF_TOKEN'] = 'header_token';
        $_POST['csrf_token'] = 'post_token';
        
        // Mock the extractToken method by testing the check method
        $_SERVER['REQUEST_METHOD'] = 'POST';
        
        // Generate valid token and set it in header
        $validToken = CSRF::generateToken();
        $_SERVER['HTTP_X_CSRF_TOKEN'] = $validToken;
        
        // Should not throw exception (token is valid)
        try {
            CSRF::check();
            $this->assertTrue(true, 'CSRF check should pass with valid header token');
        } catch (Exception $e) {
            $this->fail('CSRF check should not fail with valid token: ' . $e->getMessage());
        }
    }
    
    /**
     * Test CSRF failure rate limiting
     */
    public function testCSRFFailureRateLimit() {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['HTTP_X_CSRF_TOKEN'] = 'invalid_token';
        
        // Multiple failures should be tracked
        $initialFailures = $_SESSION['csrf_failures'] ?? 0;
        
        try {
            CSRF::check();
        } catch (Exception $e) {
            // Expected to fail
        }
        
        $this->assertGreaterThan($initialFailures, $_SESSION['csrf_failures'] ?? 0, 'Failure count should increase');
    }
    
    /**
     * Test CSRF statistics
     */
    public function testCSRFStatistics() {
        // Generate some tokens
        CSRF::generateToken();
        CSRF::generateToken();
        
        $stats = CSRF::getStats();
        
        $this->assertIsArray($stats, 'Stats should be an array');
        $this->assertArrayHasKey('tokens_active', $stats);
        $this->assertArrayHasKey('failures_count', $stats);
        $this->assertArrayHasKey('session_age', $stats);
        $this->assertArrayHasKey('token_lifetime', $stats);
        $this->assertArrayHasKey('max_tokens', $stats);
        
        $this->assertGreaterThanOrEqual(0, $stats['tokens_active'], 'Active tokens should be non-negative');
        $this->assertGreaterThanOrEqual(0, $stats['failures_count'], 'Failure count should be non-negative');
    }
    
    /**
     * Test multiple token management
     */
    public function testMultipleTokenManagement() {
        $tokens = [];
        
        // Generate multiple tokens
        for ($i = 0; $i < 3; $i++) {
            $tokens[] = CSRF::generateToken();
            // Clear current token to force new generation
            unset($_SESSION['csrf_token']);
        }
        
        // All tokens should be valid
        foreach ($tokens as $token) {
            $this->assertTrue(CSRF::validateToken($token), "Token should be valid: {$token}");
        }
        
        // Check that old tokens are cleaned up when limit is reached
        $stats = CSRF::getStats();
        $this->assertLessThanOrEqual(5, $stats['tokens_active'], 'Should not exceed maximum tokens per session');
    }
}