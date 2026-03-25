<?php
/**
 * FileHandler Unit Tests
 * 
 * Tests for file validation, saving, and deletion functionality
 * Requirements: 2.1, 2.2, 3.2, 3.3
 */

require_once __DIR__ . '/../utils/FileHandler.php';

class FileHandlerTest {
    private static $testResults = [];
    
    public static function runTests() {
        echo "Running FileHandler Tests...\n\n";
        
        self::testValidateImageType();
        self::testValidateImageSize();
        self::testValidateDocumentType();
        self::testValidateDocumentSize();
        self::testSanitizeFilename();
        self::testGetExtension();
        self::testIsImage();
        
        self::printResults();
    }
    
    /**
     * Test image type validation (Requirement 2.1)
     */
    private static function testValidateImageType() {
        $testName = "Image Type Validation";
        
        // Test valid image types
        $validTypes = ['image/jpeg', 'image/png', 'image/gif'];
        foreach ($validTypes as $type) {
            $mockFile = [
                'tmp_name' => tempnam(sys_get_temp_dir(), 'test'),
                'error' => UPLOAD_ERR_OK,
                'type' => $type,
                'size' => 1024 * 1024, // 1MB
                'name' => 'test.jpg'
            ];
            
            // Create a temporary file
            file_put_contents($mockFile['tmp_name'], 'test content');
            
            try {
                // Note: This will fail on actual MIME validation, but tests the type check logic
                $result = FileHandler::validate($mockFile, 'image');
                self::$testResults[$testName . " - $type"] = "PASS (type accepted)";
            } catch (Exception $e) {
                // Expected to fail on content validation in real scenario
                if (strpos($e->getMessage(), 'File content does not match') !== false) {
                    self::$testResults[$testName . " - $type"] = "PASS (content validation working)";
                } else {
                    self::$testResults[$testName . " - $type"] = "FAIL: " . $e->getMessage();
                }
            }
            
            unlink($mockFile['tmp_name']);
        }
        
        // Test invalid image type
        $invalidFile = [
            'tmp_name' => tempnam(sys_get_temp_dir(), 'test'),
            'error' => UPLOAD_ERR_OK,
            'type' => 'application/exe',
            'size' => 1024,
            'name' => 'test.exe'
        ];
        
        file_put_contents($invalidFile['tmp_name'], 'test');
        
        try {
            FileHandler::validate($invalidFile, 'image');
            self::$testResults[$testName . " - Invalid Type"] = "FAIL (should reject invalid type)";
        } catch (Exception $e) {
            self::$testResults[$testName . " - Invalid Type"] = "PASS (rejected: " . $e->getMessage() . ")";
        }
        
        unlink($invalidFile['tmp_name']);
    }
    
    /**
     * Test image size validation (Requirement 2.2)
     */
    private static function testValidateImageSize() {
        $testName = "Image Size Validation";
        
        // Test file exceeding 5MB limit
        $largeFile = [
            'tmp_name' => tempnam(sys_get_temp_dir(), 'test'),
            'error' => UPLOAD_ERR_OK,
            'type' => 'image/jpeg',
            'size' => 6 * 1024 * 1024, // 6MB
            'name' => 'large.jpg'
        ];
        
        file_put_contents($largeFile['tmp_name'], 'test');
        
        try {
            FileHandler::validate($largeFile, 'image');
            self::$testResults[$testName . " - Oversized"] = "FAIL (should reject files > 5MB)";
        } catch (Exception $e) {
            if (strpos($e->getMessage(), 'exceeds maximum') !== false) {
                self::$testResults[$testName . " - Oversized"] = "PASS (rejected: " . $e->getMessage() . ")";
            } else {
                self::$testResults[$testName . " - Oversized"] = "PARTIAL (rejected but wrong reason)";
            }
        }
        
        unlink($largeFile['tmp_name']);
        
        // Test file within limit
        $validFile = [
            'tmp_name' => tempnam(sys_get_temp_dir(), 'test'),
            'error' => UPLOAD_ERR_OK,
            'type' => 'image/jpeg',
            'size' => 2 * 1024 * 1024, // 2MB
            'name' => 'valid.jpg'
        ];
        
        file_put_contents($validFile['tmp_name'], 'test');
        
        try {
            FileHandler::validate($validFile, 'image');
            self::$testResults[$testName . " - Valid Size"] = "PASS (size accepted)";
        } catch (Exception $e) {
            // Expected to fail on content validation
            if (strpos($e->getMessage(), 'File content does not match') !== false) {
                self::$testResults[$testName . " - Valid Size"] = "PASS (size check passed, content validation working)";
            } else {
                self::$testResults[$testName . " - Valid Size"] = "FAIL: " . $e->getMessage();
            }
        }
        
        unlink($validFile['tmp_name']);
    }
    
    /**
     * Test document type validation (Requirement 3.2)
     */
    private static function testValidateDocumentType() {
        $testName = "Document Type Validation";
        
        // Test valid document types
        $validTypes = ['application/pdf', 'image/jpeg', 'image/png'];
        foreach ($validTypes as $type) {
            $mockFile = [
                'tmp_name' => tempnam(sys_get_temp_dir(), 'test'),
                'error' => UPLOAD_ERR_OK,
                'type' => $type,
                'size' => 1024 * 1024, // 1MB
                'name' => 'test.pdf'
            ];
            
            file_put_contents($mockFile['tmp_name'], 'test content');
            
            try {
                FileHandler::validate($mockFile, 'document');
                self::$testResults[$testName . " - $type"] = "PASS (type accepted)";
            } catch (Exception $e) {
                if (strpos($e->getMessage(), 'File content does not match') !== false) {
                    self::$testResults[$testName . " - $type"] = "PASS (content validation working)";
                } else {
                    self::$testResults[$testName . " - $type"] = "FAIL: " . $e->getMessage();
                }
            }
            
            unlink($mockFile['tmp_name']);
        }
    }
    
    /**
     * Test document size validation (Requirement 3.3)
     */
    private static function testValidateDocumentSize() {
        $testName = "Document Size Validation";
        
        // Test file exceeding 10MB limit
        $largeFile = [
            'tmp_name' => tempnam(sys_get_temp_dir(), 'test'),
            'error' => UPLOAD_ERR_OK,
            'type' => 'application/pdf',
            'size' => 11 * 1024 * 1024, // 11MB
            'name' => 'large.pdf'
        ];
        
        file_put_contents($largeFile['tmp_name'], 'test');
        
        try {
            FileHandler::validate($largeFile, 'document');
            self::$testResults[$testName . " - Oversized"] = "FAIL (should reject files > 10MB)";
        } catch (Exception $e) {
            if (strpos($e->getMessage(), 'exceeds maximum') !== false) {
                self::$testResults[$testName . " - Oversized"] = "PASS (rejected: " . $e->getMessage() . ")";
            } else {
                self::$testResults[$testName . " - Oversized"] = "PARTIAL (rejected but wrong reason)";
            }
        }
        
        unlink($largeFile['tmp_name']);
    }
    
    /**
     * Test filename sanitization
     */
    private static function testSanitizeFilename() {
        $testName = "Filename Sanitization";
        
        $testCases = [
            ['input' => '../../../etc/passwd', 'expected' => 'passwd'],
            ['input' => 'test file.jpg', 'expected' => 'test_file.jpg'],
            ['input' => 'file<script>.jpg', 'expected' => 'file_script_.jpg'],
            ['input' => 'normal-file_123.pdf', 'expected' => 'normal-file_123.pdf']
        ];
        
        foreach ($testCases as $case) {
            $result = FileHandler::sanitizeFilename($case['input']);
            if ($result === $case['expected']) {
                self::$testResults[$testName . " - " . $case['input']] = "PASS";
            } else {
                self::$testResults[$testName . " - " . $case['input']] = "FAIL (got: $result, expected: {$case['expected']})";
            }
        }
    }
    
    /**
     * Test file extension extraction
     */
    private static function testGetExtension() {
        $testName = "Get Extension";
        
        $testCases = [
            ['input' => 'file.jpg', 'expected' => 'jpg'],
            ['input' => 'document.PDF', 'expected' => 'pdf'],
            ['input' => 'archive.tar.gz', 'expected' => 'gz'],
            ['input' => 'noextension', 'expected' => '']
        ];
        
        foreach ($testCases as $case) {
            $result = FileHandler::getExtension($case['input']);
            if ($result === $case['expected']) {
                self::$testResults[$testName . " - " . $case['input']] = "PASS";
            } else {
                self::$testResults[$testName . " - " . $case['input']] = "FAIL (got: $result, expected: {$case['expected']})";
            }
        }
    }
    
    /**
     * Test image type detection
     */
    private static function testIsImage() {
        $testName = "Is Image Detection";
        
        $testCases = [
            ['type' => 'image/jpeg', 'expected' => true],
            ['type' => 'image/png', 'expected' => true],
            ['type' => 'image/gif', 'expected' => true],
            ['type' => 'application/pdf', 'expected' => false],
            ['type' => 'text/plain', 'expected' => false]
        ];
        
        foreach ($testCases as $case) {
            $result = FileHandler::isImage($case['type']);
            if ($result === $case['expected']) {
                self::$testResults[$testName . " - " . $case['type']] = "PASS";
            } else {
                self::$testResults[$testName . " - " . $case['type']] = "FAIL (got: " . ($result ? 'true' : 'false') . ", expected: " . ($case['expected'] ? 'true' : 'false') . ")";
            }
        }
    }
    
    /**
     * Print test results
     */
    private static function printResults() {
        echo "\n" . str_repeat("=", 80) . "\n";
        echo "TEST RESULTS\n";
        echo str_repeat("=", 80) . "\n\n";
        
        $passed = 0;
        $failed = 0;
        
        foreach (self::$testResults as $test => $result) {
            $status = strpos($result, 'PASS') === 0 ? '✓' : '✗';
            echo "[$status] $test: $result\n";
            
            if (strpos($result, 'PASS') === 0) {
                $passed++;
            } else {
                $failed++;
            }
        }
        
        echo "\n" . str_repeat("=", 80) . "\n";
        echo "Total: " . ($passed + $failed) . " | Passed: $passed | Failed: $failed\n";
        echo str_repeat("=", 80) . "\n";
    }
}

// Run tests if executed directly
if (php_sapi_name() === 'cli') {
    FileHandlerTest::runTests();
}
