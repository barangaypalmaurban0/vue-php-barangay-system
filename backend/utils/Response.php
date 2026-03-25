<?php
/**
 * Enhanced Response Utility with comprehensive error handling and logging
 */
class Response {
    
    private static $logErrors = true;
    private static $debugMode = false;
    
    /**
     * Initialize response handler with environment settings
     */
    public static function initialize() {
        self::$debugMode = ($_ENV['APP_DEBUG'] ?? 'false') === 'true';
        self::$logErrors = true;
        
        // Set error reporting based on environment
        if (self::$debugMode) {
            error_reporting(E_ALL);
            ini_set('display_errors', 1);
        } else {
            error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
            ini_set('display_errors', 0);
        }
    }
    
    /**
     * Send successful response
     * @param mixed $data Response data
     * @param string $message Success message
     * @param array $pagination Pagination information
     * @param int $code HTTP status code
     */
    public static function success($data = null, $message = 'Success', $pagination = null, $code = 200) {
        $response = [
            'success' => true,
            'data' => $data,
            'message' => $message,
            'timestamp' => date('c')
        ];
        
        if ($pagination) {
            $response['pagination'] = $pagination;
        }
        
        if (self::$debugMode) {
            $response['debug'] = [
                'memory_usage' => memory_get_usage(true),
                'execution_time' => microtime(true) - $_SERVER['REQUEST_TIME_FLOAT']
            ];
        }
        
        self::sendResponse($response, $code);
    }
    
    /**
     * Send error response with enhanced logging and debugging
     * @param string $message Error message
     * @param int $code HTTP status code
     * @param mixed $details Additional error details
     * @param Exception $exception Original exception (optional)
     */
    public static function error($message = 'Error', $code = 400, $details = null, $exception = null) {
        $errorId = uniqid('err_');
        
        $response = [
            'success' => false,
            'error' => $message,
            'error_id' => $errorId,
            'code' => 'ERROR_' . $code,
            'timestamp' => date('c')
        ];
        
        // Add details if provided
        if ($details) {
            $response['details'] = $details;
        }
        
        // Add debug information in debug mode
        if (self::$debugMode && $exception) {
            $response['debug'] = [
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
                'trace' => $exception->getTraceAsString()
            ];
        }
        
        // Log error details
        if (self::$logErrors) {
            $logMessage = "Error {$errorId}: {$message} (HTTP {$code})";
            if ($exception) {
                $logMessage .= " - File: {$exception->getFile()}:{$exception->getLine()}";
            }
            if ($details) {
                $logMessage .= " - Details: " . json_encode($details);
            }
            error_log($logMessage);
        }
        
        self::sendResponse($response, $code);
    }
    
    /**
     * Send created response
     * @param mixed $data Created resource data
     * @param string $message Success message
     */
    public static function created($data = null, $message = 'Created successfully') {
        self::success($data, $message, null, 201);
    }
    
    /**
     * Send validation error response
     * @param array $errors Validation errors
     * @param string $message General error message
     */
    public static function validationError($errors, $message = 'Validation failed') {
        self::error($message, 422, ['validation_errors' => $errors]);
    }
    
    /**
     * Send unauthorized response
     * @param string $message Error message
     */
    public static function unauthorized($message = 'Unauthorized') {
        self::error($message, 401);
    }
    
    /**
     * Send forbidden response
     * @param string $message Error message
     */
    public static function forbidden($message = 'Forbidden') {
        self::error($message, 403);
    }
    
    /**
     * Send not found response
     * @param string $message Error message
     */
    public static function notFound($message = 'Resource not found') {
        self::error($message, 404);
    }
    
    /**
     * Send internal server error response
     * @param string $message Error message
     * @param Exception $exception Original exception
     */
    public static function serverError($message = 'Internal server error', $exception = null) {
        self::error($message, 500, null, $exception);
    }
    
    /**
     * Handle configuration errors
     * @param string $message Configuration error message
     * @param array $missingVars Missing environment variables
     */
    public static function configurationError($message, $missingVars = []) {
        $details = [];
        if (!empty($missingVars)) {
            $details['missing_variables'] = $missingVars;
            $details['help'] = 'Please check your .env file and ensure all required variables are set';
        }
        
        self::error($message, 500, $details);
    }
    
    /**
     * Handle database connection errors
     * @param string $message Database error message
     * @param Exception $exception Database exception
     */
    public static function databaseError($message = 'Database connection failed', $exception = null) {
        $details = null;
        if (self::$debugMode && $exception) {
            $details = [
                'database_error' => $exception->getMessage(),
                'help' => 'Check database configuration and connectivity'
            ];
        }
        
        self::error($message, 500, $details, $exception);
    }
    
    /**
     * Send the actual HTTP response
     * @param array $response Response data
     * @param int $code HTTP status code
     */
    private static function sendResponse($response, $code) {
        // Ensure we haven't already sent headers
        if (!headers_sent()) {
            http_response_code($code);
            header('Content-Type: application/json; charset=utf-8');
            
            // Add security headers
            header('X-Content-Type-Options: nosniff');
            header('X-Frame-Options: DENY');
            header('X-XSS-Protection: 1; mode=block');
            
            // Add cache control for error responses
            if (!$response['success']) {
                header('Cache-Control: no-cache, no-store, must-revalidate');
                header('Pragma: no-cache');
                header('Expires: 0');
            }
        }
        
        echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }
    
    /**
     * Get response statistics for monitoring
     * @return array Response statistics
     */
    public static function getStats() {
        return [
            'debug_mode' => self::$debugMode,
            'log_errors' => self::$logErrors,
            'memory_usage' => memory_get_usage(true),
            'peak_memory' => memory_get_peak_usage(true)
        ];
    }
}
