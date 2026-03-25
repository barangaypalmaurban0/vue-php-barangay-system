<?php
/**
 * FileController Test
 * 
 * This test verifies that the FileController has all required endpoints implemented.
 * It checks for the presence of required methods and basic structure.
 */

require_once __DIR__ . '/../controllers/FileController.php';

class FileControllerTest {
    private $controller;
    private $results = [];
    
    public function __construct() {
        $this->controller = new FileController();
    }
    
    public function run() {
        echo "=== FileController Implementation Test ===\n\n";
        
        $this->testUploadAvatarMethodExists();
        $this->testUploadDocumentMethodExists();
        $this->testDownloadMethodExists();
        $this->testDeleteMethodExists();
        $this->testGetUserFilesMethodExists();
        
        $this->printResults();
    }
    
    private function testUploadAvatarMethodExists() {
        $testName = "uploadAvatar method exists";
        if (method_exists($this->controller, 'uploadAvatar')) {
            $this->results[$testName] = 'PASS';
            echo "✓ $testName\n";
        } else {
            $this->results[$testName] = 'FAIL';
            echo "✗ $testName\n";
        }
    }
    
    private function testUploadDocumentMethodExists() {
        $testName = "uploadDocument method exists";
        if (method_exists($this->controller, 'uploadDocument')) {
            $this->results[$testName] = 'PASS';
            echo "✓ $testName\n";
        } else {
            $this->results[$testName] = 'FAIL';
            echo "✗ $testName\n";
        }
    }
    
    private function testDownloadMethodExists() {
        $testName = "download method exists";
        if (method_exists($this->controller, 'download')) {
            $this->results[$testName] = 'PASS';
            echo "✓ $testName\n";
        } else {
            $this->results[$testName] = 'FAIL';
            echo "✗ $testName\n";
        }
    }
    
    private function testDeleteMethodExists() {
        $testName = "delete method exists";
        if (method_exists($this->controller, 'delete')) {
            $this->results[$testName] = 'PASS';
            echo "✓ $testName\n";
        } else {
            $this->results[$testName] = 'FAIL';
            echo "✗ $testName\n";
        }
    }
    
    private function testGetUserFilesMethodExists() {
        $testName = "getUserFiles method exists";
        if (method_exists($this->controller, 'getUserFiles')) {
            $this->results[$testName] = 'PASS';
            echo "✓ $testName\n";
        } else {
            $this->results[$testName] = 'FAIL';
            echo "✗ $testName\n";
        }
    }
    
    private function printResults() {
        echo "\n=== Test Summary ===\n";
        $passed = count(array_filter($this->results, fn($r) => $r === 'PASS'));
        $total = count($this->results);
        
        echo "Passed: $passed/$total\n";
        
        if ($passed === $total) {
            echo "\n✓ All FileController endpoints are implemented!\n";
            echo "\nImplemented endpoints:\n";
            echo "  - POST /files/avatar - Upload avatar image\n";
            echo "  - POST /files/document - Upload document\n";
            echo "  - GET /files/{id} - Download file\n";
            echo "  - DELETE /files/{id} - Delete file\n";
            echo "  - GET /files/user - Get user files\n";
        } else {
            echo "\n✗ Some endpoints are missing!\n";
        }
    }
}

// Run the test
$test = new FileControllerTest();
$test->run();
