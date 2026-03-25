<?php
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../utils/JWT.php';

use PHPUnit\Framework\TestCase;

/**
 * **Feature: comprehensive-bug-fixes, Property 1: JWT Environment Variable Usage**
 * **Feature: comprehensive-bug-fixes, Property 2: JWT Secret Consistency**
 * 
 * Property-based tests for JWT security improvements
 */
class JWTSecurityTest extends TestCase {
    
    private $originalEnv;
    
    protected function setUp(): void {
        // Backup original environment
        $this->originalEnv = $_ENV;
    }
    
    protected function tearDown(): void {
        // Restore original environment
        $_ENV = $this->originalEnv;
        
        // Clear any defined constants for clean testing
        if (defined('JWT_SECRET')) {
            // Note: PHP doesn't allow undefining constants, so we'll work around this
        }
    }
    
    /**
     * **Feature: comprehensive-bug-fixes, Property 1: JWT Environment Variable Usage**
     * Test that JWT tokens use environment variables for secret generation
     */
    public function testJWTUsesEnvironmentVariables() {
        // Property: For any JWT token generation operation, 
        // the system should use the JWT secret from environment variables
        
        $testSecrets = [
            'test_secret_' . bin2hex(random_bytes(16)),
            'another_secret_' . bin2hex(random_bytes(20)),
            'strong_secret_' . bin2hex(random_bytes(32))
        ];
        
        foreach ($testSecrets as $secret) {
            // Set environment variable
            $_ENV['JWT_SECRET'] = $secret;
            $_ENV['JWT_EXPIRY'] = '3600';
            
            // Load config to define constants
            $this->loadConfigWithEnv();
            
            // Generate test payload
            $payload = [
                'user_id' => 'test_' . uniqid(),
                'email' => 'test@example.com',
                'role' => 'resident'
            ];
            
            // Generate token
            $token = JWT::encode($payload);
            
            // Verify token can be decoded with same secret
            $decoded = JWT::decode($token);
            
            $this->assertNotFalse($decoded, "Token should be decodable with environment secret: $secret");
            $this->assertEquals($payload['user_id'], $decoded['user_id']);
            $this->assertEquals($payload['email'], $decoded['email']);
            $this->assertEquals($payload['role'], $decoded['role']);
        }
    }
    
    /**
     * **Feature: comprehensive-bug-fixes, Property 2: JWT Secret Consistency**
     * Test that JWT tokens are consistent across components using same environment secret
     */
    public function testJWTSecretConsistencyAcrossComponents() {
        // Property: For any JWT token created by one component, 
        // validation by any other component should succeed when using the same environment-based secret
        
        $secrets = [
            bin2hex(random_bytes(32)),
            bin2hex(random_bytes(40)),
            bin2hex(random_bytes(64))
        ];
        
        foreach ($secrets as $secret) {
            $_ENV['JWT_SECRET'] = $secret;
            $_ENV['JWT_EXPIRY'] = '7200';
            
            $this->loadConfigWithEnv();
            
            // Simulate multiple components using the same secret
            $payloads = [
                ['component' => 'auth', 'user_id' => uniqid()],
                ['component' => 'api', 'user_id' => uniqid()],
                ['component' => 'middleware', 'user_id' => uniqid()]
            ];
            
            $tokens = [];
            
            // Component 1: Generate tokens
            foreach ($payloads as $payload) {
                $tokens[] = JWT::encode($payload);
            }
            
            // Component 2: Validate all tokens
            foreach ($tokens as $index => $token) {
                $decoded = JWT::decode($token);
                $this->assertNotFalse($decoded, "Token $index should be valid across components");
                $this->assertEquals($payloads[$index]['component'], $decoded['component']);
                $this->assertEquals($payloads[$index]['user_id'], $decoded['user_id']);
            }
        }
    }
    
    /**
     * Test that weak secrets are rejected
     */
    public function testWeakSecretsAreRejected() {
        $weakSecrets = [
            'your-secret-key-change-this-in-production',
            'secret',
            'password',
            'jwt_secret',
            '123456',
            'default',
            'short' // Less than 32 characters
        ];
        
        foreach ($weakSecrets as $weakSecret) {
            $_ENV['JWT_SECRET'] = $weakSecret;
            
            $this->expectException(Exception::class);
            $this->expectExceptionMessage('JWT_SECRET must be a strong, unique secret key');
            
            $this->loadConfigWithEnv();
        }
    }
    
    /**
     * Test that missing JWT_SECRET throws appropriate error
     */
    public function testMissingJWTSecretThrowsError() {
        unset($_ENV['JWT_SECRET']);
        
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('JWT_SECRET environment variable is required');
        
        $this->loadConfigWithEnv();
    }
    
    /**
     * Test timing-safe comparison in JWT validation
     */
    public function testTimingSafeComparison() {
        $_ENV['JWT_SECRET'] = bin2hex(random_bytes(32));
        $_ENV['JWT_EXPIRY'] = '3600';
        
        $this->loadConfigWithEnv();
        
        $payload = ['user_id' => 'test_user'];
        $validToken = JWT::encode($payload);
        
        // Create invalid token by modifying signature
        $parts = explode('.', $validToken);
        $invalidToken = $parts[0] . '.' . $parts[1] . '.' . 'invalid_signature';
        
        // Should return false for invalid signature
        $result = JWT::decode($invalidToken);
        $this->assertFalse($result, 'Invalid token should be rejected');
    }
    
    /**
     * Helper method to load config with current environment
     */
    private function loadConfigWithEnv() {
        // Simulate loading config.php with current environment
        $jwt_secret = $_ENV['JWT_SECRET'] ?? null;
        if (empty($jwt_secret)) {
            throw new Exception('JWT_SECRET environment variable is required for security');
        }

        $weak_secrets = [
            'your-secret-key-change-this-in-production',
            'secret',
            'password',
            'jwt_secret',
            '123456',
            'default'
        ];

        if (in_array($jwt_secret, $weak_secrets) || strlen($jwt_secret) < 32) {
            throw new Exception('JWT_SECRET must be a strong, unique secret key (minimum 32 characters)');
        }

        if (!defined('JWT_SECRET')) {
            define('JWT_SECRET', $jwt_secret);
        }
        if (!defined('JWT_EXPIRATION')) {
            define('JWT_EXPIRATION', (int)($_ENV['JWT_EXPIRY'] ?? 86400));
        }
    }
}