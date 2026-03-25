<?php

/**
 * Enhanced CSRF Protection with improved security features
 */
class CSRF {
    
    // Token configuration
    private static $tokenLength = 32; // bytes
    private static $tokenLifetime = 3600; // 1 hour (reduced from 24 hours for better security)
    private static $maxTokensPerSession = 5; // Limit number of tokens per session
    
    /**
     * Generate a cryptographically secure CSRF token
     * 
     * @return string The generated CSRF token
     */
    public static function generateToken() {
        self::initializeSession();
        
        // Clean up expired tokens first
        self::cleanupExpiredTokens();
        
        // Generate new token with enhanced entropy
        $token = self::generateSecureToken();
        $tokenId = uniqid('csrf_', true);
        
        // Store token with metadata
        if (!isset($_SESSION['csrf_tokens'])) {
            $_SESSION['csrf_tokens'] = [];
        }
        
        // Limit number of tokens per session
        if (count($_SESSION['csrf_tokens']) >= self::$maxTokensPerSession) {
            // Remove oldest token
            $oldestKey = array_key_first($_SESSION['csrf_tokens']);
            unset($_SESSION['csrf_tokens'][$oldestKey]);
        }
        
        $_SESSION['csrf_tokens'][$tokenId] = [
            'token' => $token,
            'created_at' => time(),
            'used' => false,
            'ip_address' => self::getClientIP(),
            'user_agent_hash' => hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '')
        ];
        
        // Keep backward compatibility with single token
        $_SESSION['csrf_token'] = $token;
        $_SESSION['csrf_token_time'] = time();
        
        self::logTokenGeneration($tokenId);
        
        return $token;
    }
    
    /**
     * Generate a cryptographically secure token
     * 
     * @return string Secure random token
     */
    private static function generateSecureToken() {
        // Use multiple entropy sources for enhanced security
        $entropy = random_bytes(self::$tokenLength);
        $entropy .= hash('sha256', microtime(true) . getmypid() . $_SERVER['REQUEST_TIME_FLOAT'] ?? time());
        
        return bin2hex(hash('sha256', $entropy, true));
    }
    
    /**
     * Validate a CSRF token with enhanced security checks
     * 
     * @param string $token The token to validate
     * @param bool $singleUse Whether token should be invalidated after use
     * @return bool True if valid, false otherwise
     */
    public static function validateToken($token, $singleUse = false) {
        self::initializeSession();
        
        if (empty($token)) {
            self::logValidationFailure('empty_token');
            return false;
        }
        
        // Clean up expired tokens
        self::cleanupExpiredTokens();
        
        // Check against all valid tokens
        $isValid = false;
        $tokenId = null;
        
        if (isset($_SESSION['csrf_tokens'])) {
            foreach ($_SESSION['csrf_tokens'] as $id => $tokenData) {
                if (hash_equals($tokenData['token'], $token)) {
                    // Additional security checks
                    if (self::validateTokenContext($tokenData)) {
                        $isValid = true;
                        $tokenId = $id;
                        break;
                    }
                }
            }
        }
        
        // Backward compatibility check
        if (!$isValid && isset($_SESSION['csrf_token'])) {
            if (hash_equals($_SESSION['csrf_token'], $token)) {
                // Check expiration for backward compatibility
                if (isset($_SESSION['csrf_token_time'])) {
                    $tokenAge = time() - $_SESSION['csrf_token_time'];
                    if ($tokenAge <= self::$tokenLifetime) {
                        $isValid = true;
                    }
                }
            }
        }
        
        if ($isValid) {
            self::logValidationSuccess($tokenId);
            
            // Mark token as used or remove it for single-use
            if ($singleUse && $tokenId) {
                unset($_SESSION['csrf_tokens'][$tokenId]);
            } elseif ($tokenId) {
                $_SESSION['csrf_tokens'][$tokenId]['used'] = true;
                $_SESSION['csrf_tokens'][$tokenId]['last_used'] = time();
            }
        } else {
            self::logValidationFailure('invalid_token', $token);
        }
        
        return $isValid;
    }
    
    /**
     * Validate token context (IP, User-Agent, etc.)
     * 
     * @param array $tokenData Token metadata
     * @return bool True if context is valid
     */
    private static function validateTokenContext($tokenData) {
        // Check if token has expired
        if (time() - $tokenData['created_at'] > self::$tokenLifetime) {
            return false;
        }
        
        // Optional: Check IP address (can be disabled for mobile users)
        $strictIPCheck = ($_ENV['CSRF_STRICT_IP'] ?? 'false') === 'true';
        if ($strictIPCheck && $tokenData['ip_address'] !== self::getClientIP()) {
            self::logValidationFailure('ip_mismatch');
            return false;
        }
        
        // Check User-Agent hash (helps prevent token theft)
        $currentUserAgentHash = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
        if ($tokenData['user_agent_hash'] !== $currentUserAgentHash) {
            self::logValidationFailure('user_agent_mismatch');
            return false;
        }
        
        return true;
    }
    
    /**
     * Get the current CSRF token (generates if doesn't exist)
     * 
     * @return string The CSRF token
     */
    public static function getToken() {
        self::initializeSession();
        
        // Return existing valid token if available
        if (isset($_SESSION['csrf_token']) && isset($_SESSION['csrf_token_time'])) {
            $tokenAge = time() - $_SESSION['csrf_token_time'];
            if ($tokenAge <= self::$tokenLifetime) {
                return $_SESSION['csrf_token'];
            }
        }
        
        // Generate new token if none exists or expired
        return self::generateToken();
    }
    
    /**
     * Enhanced CSRF middleware with better error handling and logging
     */
    public static function check() {
        $method = $_SERVER['REQUEST_METHOD'];
        
        // Only check CSRF on state-changing methods
        if (!in_array($method, ['POST', 'PUT', 'DELETE', 'PATCH'])) {
            return;
        }
        
        // Get token from various sources
        $token = self::extractToken();
        
        // Validate token
        if (!$token) {
            self::handleCSRFFailure('missing_token');
        }
        
        if (!self::validateToken($token)) {
            self::handleCSRFFailure('invalid_token');
        }
        
        // Token is valid, continue processing
        self::logCSRFSuccess();
    }
    
    /**
     * Extract CSRF token from request
     * 
     * @return string|null The extracted token
     */
    private static function extractToken() {
        // Priority order: Header -> POST -> JSON body
        
        // Check X-CSRF-Token header first (most secure)
        if (isset($_SERVER['HTTP_X_CSRF_TOKEN'])) {
            return $_SERVER['HTTP_X_CSRF_TOKEN'];
        }
        
        // Check custom header variations
        $headerVariations = [
            'HTTP_X_XSRF_TOKEN',
            'HTTP_X_CSRF_TOKEN',
            'HTTP_CSRF_TOKEN'
        ];
        
        foreach ($headerVariations as $header) {
            if (isset($_SERVER[$header])) {
                return $_SERVER[$header];
            }
        }
        
        // Fallback to POST data
        if (isset($_POST['csrf_token'])) {
            return $_POST['csrf_token'];
        }
        
        // Check JSON body
        $input = json_decode(file_get_contents('php://input'), true);
        if (is_array($input) && isset($input['csrf_token'])) {
            return $input['csrf_token'];
        }
        
        return null;
    }
    
    /**
     * Handle CSRF validation failure
     * 
     * @param string $reason Failure reason
     */
    private static function handleCSRFFailure($reason) {
        self::logCSRFFailure($reason);
        
        // Rate limiting for CSRF failures (simple implementation)
        self::incrementFailureCount();
        
        if (class_exists('Response')) {
            Response::forbidden('CSRF token validation failed');
        } else {
            // Fallback response
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'message' => 'CSRF token validation failed',
                'error' => 'CSRF_TOKEN_INVALID',
                'reason' => $reason
            ]);
            exit;
        }
    }
    
    /**
     * Refresh the CSRF token (useful after expiration)
     * 
     * @return string The new CSRF token
     */
    public static function refreshToken() {
        self::initializeSession();
        
        // Clear existing tokens
        unset($_SESSION['csrf_token']);
        unset($_SESSION['csrf_token_time']);
        unset($_SESSION['csrf_tokens']);
        
        return self::generateToken();
    }
    
    /**
     * Clean up expired tokens from session
     */
    private static function cleanupExpiredTokens() {
        if (!isset($_SESSION['csrf_tokens'])) {
            return;
        }
        
        $currentTime = time();
        foreach ($_SESSION['csrf_tokens'] as $id => $tokenData) {
            if ($currentTime - $tokenData['created_at'] > self::$tokenLifetime) {
                unset($_SESSION['csrf_tokens'][$id]);
            }
        }
    }
    
    /**
     * Initialize secure session
     */
    private static function initializeSession() {
        if (session_status() === PHP_SESSION_NONE) {
            // Configure secure session settings
            ini_set('session.cookie_httponly', 1);
            ini_set('session.cookie_secure', isset($_SERVER['HTTPS']));
            ini_set('session.cookie_samesite', 'Strict');
            ini_set('session.use_strict_mode', 1);
            
            session_start();
            
            // Regenerate session ID periodically for security
            if (!isset($_SESSION['csrf_session_created'])) {
                session_regenerate_id(true);
                $_SESSION['csrf_session_created'] = time();
            } elseif (time() - $_SESSION['csrf_session_created'] > 1800) { // 30 minutes
                session_regenerate_id(true);
                $_SESSION['csrf_session_created'] = time();
            }
        }
    }
    
    /**
     * Get client IP address
     * 
     * @return string Client IP address
     */
    private static function getClientIP() {
        $headers = [
            'HTTP_CF_CONNECTING_IP',     // Cloudflare
            'HTTP_CLIENT_IP',            // Proxy
            'HTTP_X_FORWARDED_FOR',      // Load balancer/proxy
            'HTTP_X_FORWARDED',          // Proxy
            'HTTP_X_CLUSTER_CLIENT_IP',  // Cluster
            'HTTP_FORWARDED_FOR',        // Proxy
            'HTTP_FORWARDED',            // Proxy
            'REMOTE_ADDR'                // Standard
        ];
        
        foreach ($headers as $header) {
            if (isset($_SERVER[$header]) && !empty($_SERVER[$header])) {
                $ip = $_SERVER[$header];
                // Handle comma-separated IPs (take first one)
                if (strpos($ip, ',') !== false) {
                    $ip = trim(explode(',', $ip)[0]);
                }
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return $ip;
                }
            }
        }
        
        return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    }
    
    /**
     * Increment CSRF failure count for rate limiting
     */
    private static function incrementFailureCount() {
        if (!isset($_SESSION['csrf_failures'])) {
            $_SESSION['csrf_failures'] = 0;
        }
        $_SESSION['csrf_failures']++;
        
        // Reset counter after 1 hour
        if (!isset($_SESSION['csrf_failures_reset'])) {
            $_SESSION['csrf_failures_reset'] = time() + 3600;
        } elseif (time() > $_SESSION['csrf_failures_reset']) {
            $_SESSION['csrf_failures'] = 1;
            $_SESSION['csrf_failures_reset'] = time() + 3600;
        }
    }
    
    /**
     * Logging methods for security monitoring
     */
    private static function logTokenGeneration($tokenId) {
        error_log("CSRF: Token generated - ID: {$tokenId}, IP: " . self::getClientIP());
    }
    
    private static function logValidationSuccess($tokenId) {
        error_log("CSRF: Token validation successful - ID: {$tokenId}, IP: " . self::getClientIP());
    }
    
    private static function logValidationFailure($reason, $token = null) {
        $tokenHash = $token ? hash('sha256', $token) : 'none';
        error_log("CSRF: Token validation failed - Reason: {$reason}, Token hash: {$tokenHash}, IP: " . self::getClientIP());
    }
    
    private static function logCSRFSuccess() {
        error_log("CSRF: Request validation successful - IP: " . self::getClientIP());
    }
    
    private static function logCSRFFailure($reason) {
        error_log("CSRF: Request validation failed - Reason: {$reason}, IP: " . self::getClientIP() . ", URI: " . ($_SERVER['REQUEST_URI'] ?? 'unknown'));
    }
    
    /**
     * Get CSRF protection statistics
     * 
     * @return array Statistics
     */
    public static function getStats() {
        self::initializeSession();
        
        return [
            'tokens_active' => isset($_SESSION['csrf_tokens']) ? count($_SESSION['csrf_tokens']) : 0,
            'failures_count' => $_SESSION['csrf_failures'] ?? 0,
            'session_age' => isset($_SESSION['csrf_session_created']) ? time() - $_SESSION['csrf_session_created'] : 0,
            'token_lifetime' => self::$tokenLifetime,
            'max_tokens' => self::$maxTokensPerSession
        ];
    }
}
