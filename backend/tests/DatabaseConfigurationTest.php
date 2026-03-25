<?php
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../utils/SupabaseClient.php';

use PHPUnit\Framework\TestCase;

/**
 * **Feature: comprehensive-bug-fixes, Property 3: Database Configuration Environment Usage**
 * **Feature: comprehensive-bug-fixes, Property 4: Supabase Environment Configuration**
 * 
 * Property-based tests for database configuration security improvements
 */
class DatabaseConfigurationTest extends TestCase {
    
    private $originalEnv;
    
    protected function setUp(): void {
        // Backup original environment
        $this->originalEnv = $_ENV;
    }
    
    protected function tearDown(): void {
        // Restore original environment
        $_ENV = $this->originalEnv;
    }
    
    /**
     * **Feature: comprehensive-bug-fixes, Property 3: Database Configuration Environment Usage**
     * Test that database configuration uses environment variables
     */
    public function testDatabaseConfigurationUsesEnvironmentVariables() {
        // Property: For any database connection attempt, 
        // all connection parameters should be sourced from environment variables
        
        $testConfigs = [
            [
                'SUPABASE_URL' => 'https://test1.supabase.co',
                'SUPABASE_ANON_KEY' => 'test_anon_key_' . bin2hex(random_bytes(16)),
                'SUPABASE_SERVICE_KEY' => 'test_service_key_' . bin2hex(random_bytes(16)),
                'DB_HOST' => 'test-host-1.com',
                'DB_NAME' => 'test_db_1',
                'DB_USER' => 'test_user_1',
                'DB_PASSWORD' => 'test_password_' . bin2hex(random_bytes(8)),
                'DB_PORT' => '5432'
            ],
            [
                'SUPABASE_URL' => 'https://test2.supabase.co',
                'SUPABASE_ANON_KEY' => 'test_anon_key_' . bin2hex(random_bytes(20)),
                'SUPABASE_SERVICE_KEY' => 'test_service_key_' . bin2hex(random_bytes(20)),
                'DB_HOST' => 'test-host-2.com',
                'DB_NAME' => 'test_db_2',
                'DB_USER' => 'test_user_2',
                'DB_PASSWORD' => 'test_password_' . bin2hex(random_bytes(12)),
                'DB_PORT' => '5433'
            ]
        ];
        
        foreach ($testConfigs as $config) {
            // Set environment variables
            foreach ($config as $key => $value) {
                $_ENV[$key] = $value;
            }
            
            // Create database instance
            $database = new Database();
            
            // Verify configuration is loaded from environment
            $this->assertEquals($config['SUPABASE_URL'], $database->getSupabaseUrl());
            $this->assertEquals($config['SUPABASE_ANON_KEY'], $database->getSupabaseAnonKey());
            $this->assertEquals($config['SUPABASE_SERVICE_KEY'], $database->getSupabaseServiceKey());
            
            // Verify configuration status
            $status = $database->getConfigStatus();
            $this->assertTrue($status['supabase_url_set']);
            $this->assertTrue($status['supabase_anon_key_set']);
            $this->assertTrue($status['supabase_service_key_set']);
            $this->assertEquals($config['DB_HOST'], $status['db_host']);
            $this->assertEquals($config['DB_NAME'], $status['db_name']);
            $this->assertEquals($config['DB_USER'], $status['db_user']);
            $this->assertTrue($status['db_password_set']);
            $this->assertEquals($config['DB_PORT'], $status['db_port']);
        }
    }
    
    /**
     * **Feature: comprehensive-bug-fixes, Property 4: Supabase Environment Configuration**
     * Test that Supabase client uses environment variables
     */
    public function testSupabaseClientUsesEnvironmentVariables() {
        // Property: For any Supabase client initialization, 
        // all API keys and URLs should be sourced from environment variables
        
        $testConfigs = [
            [
                'SUPABASE_URL' => 'https://project1.supabase.co',
                'SUPABASE_ANON_KEY' => 'anon_key_' . bin2hex(random_bytes(24)),
                'SUPABASE_SERVICE_KEY' => 'service_key_' . bin2hex(random_bytes(24))
            ],
            [
                'SUPABASE_URL' => 'https://project2.supabase.co',
                'SUPABASE_ANON_KEY' => 'anon_key_' . bin2hex(random_bytes(32)),
                'SUPABASE_SERVICE_KEY' => 'service_key_' . bin2hex(random_bytes(32))
            ]
        ];
        
        foreach ($testConfigs as $config) {
            // Set environment variables
            $_ENV['SUPABASE_URL'] = $config['SUPABASE_URL'];
            $_ENV['SUPABASE_ANON_KEY'] = $config['SUPABASE_ANON_KEY'];
            $_ENV['SUPABASE_SERVICE_KEY'] = $config['SUPABASE_SERVICE_KEY'];
            
            // Create Supabase client
            $client = new SupabaseClient();
            
            // Verify configuration status
            $status = $client->getConfigStatus();
            $this->assertTrue($status['url_set'], 'URL should be set from environment');
            $this->assertTrue($status['anon_key_set'], 'Anon key should be set from environment');
            $this->assertTrue($status['service_key_set'], 'Service key should be set from environment');
            
            // Verify URL domain matches
            $expectedDomain = parse_url($config['SUPABASE_URL'], PHP_URL_HOST);
            $this->assertEquals($expectedDomain, $status['url_domain']);
        }
    }
    
    /**
     * Test that missing required environment variables throw appropriate errors
     */
    public function testMissingEnvironmentVariablesThrowErrors() {
        $requiredVars = ['SUPABASE_URL', 'SUPABASE_ANON_KEY', 'SUPABASE_SERVICE_KEY'];
        
        foreach ($requiredVars as $missingVar) {
            // Set all variables except the one we're testing
            $_ENV['SUPABASE_URL'] = 'https://test.supabase.co';
            $_ENV['SUPABASE_ANON_KEY'] = 'test_anon_key';
            $_ENV['SUPABASE_SERVICE_KEY'] = 'test_service_key';
            
            // Remove the variable we're testing
            unset($_ENV[$missingVar]);
            
            $this->expectException(Exception::class);
            $this->expectExceptionMessage($missingVar);
            
            if ($missingVar === 'SUPABASE_URL' || $missingVar === 'SUPABASE_ANON_KEY' || $missingVar === 'SUPABASE_SERVICE_KEY') {
                if (in_array($missingVar, ['SUPABASE_URL', 'SUPABASE_ANON_KEY', 'SUPABASE_SERVICE_KEY'])) {
                    // Test Database class
                    new Database();
                }
            }
        }
    }
    
    /**
     * Test that missing Supabase environment variables throw errors for SupabaseClient
     */
    public function testMissingSupabaseEnvironmentVariablesThrowErrors() {
        $requiredVars = ['SUPABASE_URL', 'SUPABASE_ANON_KEY', 'SUPABASE_SERVICE_KEY'];
        
        foreach ($requiredVars as $missingVar) {
            // Set all variables except the one we're testing
            $_ENV['SUPABASE_URL'] = 'https://test.supabase.co';
            $_ENV['SUPABASE_ANON_KEY'] = 'test_anon_key';
            $_ENV['SUPABASE_SERVICE_KEY'] = 'test_service_key';
            
            // Remove the variable we're testing
            unset($_ENV[$missingVar]);
            
            $this->expectException(Exception::class);
            $this->expectExceptionMessage($missingVar);
            
            new SupabaseClient();
        }
    }
    
    /**
     * Test that invalid URL format is rejected
     */
    public function testInvalidUrlFormatIsRejected() {
        $_ENV['SUPABASE_URL'] = 'not-a-valid-url';
        $_ENV['SUPABASE_ANON_KEY'] = 'test_anon_key';
        $_ENV['SUPABASE_SERVICE_KEY'] = 'test_service_key';
        
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('SUPABASE_URL must be a valid URL');
        
        new SupabaseClient();
    }
    
    /**
     * Test configuration consistency across multiple instances
     */
    public function testConfigurationConsistencyAcrossInstances() {
        // Set environment variables
        $_ENV['SUPABASE_URL'] = 'https://consistent.supabase.co';
        $_ENV['SUPABASE_ANON_KEY'] = 'consistent_anon_key';
        $_ENV['SUPABASE_SERVICE_KEY'] = 'consistent_service_key';
        $_ENV['DB_HOST'] = 'consistent-host.com';
        $_ENV['DB_NAME'] = 'consistent_db';
        $_ENV['DB_USER'] = 'consistent_user';
        $_ENV['DB_PASSWORD'] = 'consistent_password';
        $_ENV['DB_PORT'] = '5432';
        
        // Create multiple instances
        $database1 = new Database();
        $database2 = new Database();
        $client1 = new SupabaseClient();
        $client2 = new SupabaseClient();
        
        // Verify all instances have consistent configuration
        $this->assertEquals($database1->getSupabaseUrl(), $database2->getSupabaseUrl());
        $this->assertEquals($database1->getSupabaseAnonKey(), $database2->getSupabaseAnonKey());
        $this->assertEquals($database1->getSupabaseServiceKey(), $database2->getSupabaseServiceKey());
        
        $status1 = $client1->getConfigStatus();
        $status2 = $client2->getConfigStatus();
        $this->assertEquals($status1['url_domain'], $status2['url_domain']);
        $this->assertEquals($status1['url_set'], $status2['url_set']);
        $this->assertEquals($status1['anon_key_set'], $status2['anon_key_set']);
        $this->assertEquals($status1['service_key_set'], $status2['service_key_set']);
    }
}