<?php
require_once __DIR__ . '/../utils/JWT.php';
require_once __DIR__ . '/../utils/Response.php';

class Auth {
    public static function check() {
        // Handle getallheaders() not being available in CLI mode
        if (function_exists('getallheaders')) {
            $headers = getallheaders();
        } else {
            // Fallback for CLI mode - create headers from $_SERVER
            $headers = [];
            foreach ($_SERVER as $key => $value) {
                if (strpos($key, 'HTTP_') === 0) {
                    $header = str_replace('_', '-', substr($key, 5));
                    $headers[$header] = $value;
                }
            }
        }
        
        if (!isset($headers['Authorization'])) {
            Response::error('Unauthorized', 401);
        }
        
        $authHeader = $headers['Authorization'];
        $token = str_replace('Bearer ', '', $authHeader);
        
        $payload = JWT::decode($token);
        
        if (!$payload) {
            Response::error('Invalid or expired token', 401);
        }
        
        return $payload;
    }
    
    public static function requireAdmin() {
        $user = self::check();
        
        if ($user['role'] !== 'admin') {
            Response::error('Admin access required', 403);
        }
        
        return $user;
    }
    
    public static function checkOptional() {
        // Check authentication but don't throw error if not authenticated
        try {
            // Handle getallheaders() not being available in CLI mode
            if (function_exists('getallheaders')) {
                $headers = getallheaders();
            } else {
                // Fallback for CLI mode - create headers from $_SERVER
                $headers = [];
                foreach ($_SERVER as $key => $value) {
                    if (strpos($key, 'HTTP_') === 0) {
                        $header = str_replace('_', '-', substr($key, 5));
                        $headers[$header] = $value;
                    }
                }
            }
            
            if (!isset($headers['Authorization'])) {
                return null; // No authorization header
            }
            
            $authHeader = $headers['Authorization'];
            $token = str_replace('Bearer ', '', $authHeader);
            
            $payload = JWT::decode($token);
            
            if (!$payload) {
                return null; // Invalid or expired token
            }
            
            return $payload;
        } catch (Exception $e) {
            return null; // Any error, return null
        }
    }
    
    public static function getUserId() {
        $user = self::check();
        return $user['user_id'] ?? null;
    }
    
    public static function getUserRole() {
        $user = self::check();
        return $user['role'] ?? null;
    }
}
