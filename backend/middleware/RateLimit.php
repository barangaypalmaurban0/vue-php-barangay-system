<?php
require_once __DIR__ . '/../utils/Response.php';
require_once __DIR__ . '/../models/ActivityLog.php';

class RateLimit {
    // Rate limit configurations
    private static $limits = [
        'default' => ['requests' => 100, 'window' => 60], // 100 requests per minute
        'auth' => ['requests' => 10, 'window' => 60],     // 10 requests per minute for auth
        'file' => ['requests' => 20, 'window' => 60],     // 20 requests per minute for file uploads
    ];
    
    /**
     * Check rate limit for the current request
     * 
     * @param string $key The rate limit key (default, auth, file)
     * @return void
     */
    public static function check($key = 'default') {
        // Check if APCu is available
        if (!function_exists('apcu_fetch')) {
            // If APCu is not available, log warning and skip rate limiting
            error_log('APCu extension not available. Rate limiting disabled.');
            return;
        }
        
        $ip = self::getClientIp();
        $endpoint = $_SERVER['REQUEST_URI'];
        $cacheKey = "rate_limit:{$key}:{$ip}";
        
        // Fetch current rate limit data
        $data = apcu_fetch($cacheKey);
        
        if ($data === false) {
            // First request in this window
            $data = [
                'count' => 0,
                'reset' => time() + self::$limits[$key]['window']
            ];
        }
        
        // Check if the window has expired
        if (time() > $data['reset']) {
            // Reset the counter
            $data = [
                'count' => 0,
                'reset' => time() + self::$limits[$key]['window']
            ];
        }
        
        // Increment the counter
        $data['count']++;
        
        // Check if limit is exceeded
        if ($data['count'] > self::$limits[$key]['requests']) {
            // Log the rate limit violation
            self::logViolation($ip, $endpoint, $key);
            
            // Set Retry-After header
            $retryAfter = $data['reset'] - time();
            header('Retry-After: ' . $retryAfter);
            
            Response::error('Too many requests. Please try again later.', 429);
        }
        
        // Store updated data
        apcu_store($cacheKey, $data, self::$limits[$key]['window']);
    }
    
    /**
     * Get the client IP address
     * 
     * @return string
     */
    private static function getClientIp() {
        // Check for proxy headers
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ip = $_SERVER['HTTP_X_FORWARDED_FOR'];
            // X-Forwarded-For can contain multiple IPs, get the first one
            $ips = explode(',', $ip);
            $ip = trim($ips[0]);
        } elseif (!empty($_SERVER['HTTP_X_REAL_IP'])) {
            $ip = $_SERVER['HTTP_X_REAL_IP'];
        } else {
            $ip = $_SERVER['REMOTE_ADDR'];
        }
        
        return $ip;
    }
    
    /**
     * Log rate limit violation
     * 
     * @param string $ip The client IP address
     * @param string $endpoint The endpoint that was accessed
     * @param string $limitType The type of rate limit that was exceeded
     * @return void
     */
    private static function logViolation($ip, $endpoint, $limitType) {
        try {
            // Log to activity logs if available
            if (class_exists('ActivityLog')) {
                ActivityLog::create([
                    'user_id' => null, // No user ID for rate limit violations
                    'action' => 'rate_limit_exceeded',
                    'entity_type' => 'rate_limit',
                    'entity_id' => null,
                    'details' => json_encode([
                        'ip_address' => $ip,
                        'endpoint' => $endpoint,
                        'limit_type' => $limitType,
                        'limit' => self::$limits[$limitType]['requests'],
                        'window' => self::$limits[$limitType]['window']
                    ]),
                    'ip_address' => $ip,
                    'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null
                ]);
            }
            
            // Also log to error log
            error_log(sprintf(
                'Rate limit exceeded: IP=%s, Endpoint=%s, LimitType=%s',
                $ip,
                $endpoint,
                $limitType
            ));
        } catch (Exception $e) {
            // If logging fails, just log to error log
            error_log('Failed to log rate limit violation: ' . $e->getMessage());
        }
    }
    
    /**
     * Get current rate limit status for debugging
     * 
     * @param string $key The rate limit key
     * @return array|null
     */
    public static function getStatus($key = 'default') {
        if (!function_exists('apcu_fetch')) {
            return null;
        }
        
        $ip = self::getClientIp();
        $cacheKey = "rate_limit:{$key}:{$ip}";
        
        $data = apcu_fetch($cacheKey);
        
        if ($data === false) {
            return [
                'requests_made' => 0,
                'requests_limit' => self::$limits[$key]['requests'],
                'window_seconds' => self::$limits[$key]['window'],
                'reset_at' => time() + self::$limits[$key]['window']
            ];
        }
        
        return [
            'requests_made' => $data['count'],
            'requests_limit' => self::$limits[$key]['requests'],
            'requests_remaining' => max(0, self::$limits[$key]['requests'] - $data['count']),
            'window_seconds' => self::$limits[$key]['window'],
            'reset_at' => $data['reset']
        ];
    }
}
