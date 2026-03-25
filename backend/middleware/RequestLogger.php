<?php
require_once __DIR__ . '/../utils/Logger.php';

class RequestLogger {
    private $startTime;
    
    public function handle($request, $next) {
        $this->startTime = microtime(true);
        
        // Log incoming request
        $method = $_SERVER['REQUEST_METHOD'];
        $endpoint = $_SERVER['REQUEST_URI'];
        $data = [
            'query' => $_GET,
            'body_size' => strlen(file_get_contents('php://input'))
        ];
        
        Logger::logRequest($method, $endpoint, $data);
        
        // Continue to next middleware/controller
        $response = $next($request);
        
        // Log response
        $duration = microtime(true) - $this->startTime;
        $statusCode = http_response_code();
        Logger::logResponse($endpoint, $statusCode, $duration);
        
        return $response;
    }
}
