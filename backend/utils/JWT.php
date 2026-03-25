<?php
class JWT {
    /**
     * Validate JWT configuration before use
     */
    private static function validateConfig() {
        if (!defined('JWT_SECRET')) {
            throw new Exception('JWT_SECRET constant is not defined. Check configuration.');
        }
        
        if (!defined('JWT_EXPIRATION')) {
            throw new Exception('JWT_EXPIRATION constant is not defined. Check configuration.');
        }
        
        if (empty(JWT_SECRET)) {
            throw new Exception('JWT_SECRET cannot be empty');
        }
    }
    
    public static function encode($payload) {
        self::validateConfig();
        
        $header = json_encode(['typ' => 'JWT', 'alg' => 'HS256']);
        $payload['exp'] = time() + JWT_EXPIRATION;
        $payload = json_encode($payload);
        
        $base64UrlHeader = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($header));
        $base64UrlPayload = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($payload));
        
        $signature = hash_hmac('sha256', "{$base64UrlHeader}.{$base64UrlPayload}", JWT_SECRET, true);
        $base64UrlSignature = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($signature));
        
        return "{$base64UrlHeader}.{$base64UrlPayload}.{$base64UrlSignature}";
    }
    
    public static function decode($jwt) {
        self::validateConfig();
        
        if (empty($jwt)) {
            return false;
        }
        
        $tokenParts = explode('.', $jwt);
        
        if (count($tokenParts) !== 3) {
            return false;
        }
        
        $header = base64_decode($tokenParts[0]);
        $payload = base64_decode($tokenParts[1]);
        $signatureProvided = $tokenParts[2];
        
        // Validate header and payload were decoded successfully
        if ($header === false || $payload === false) {
            return false;
        }
        
        $base64UrlHeader = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($header));
        $base64UrlPayload = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($payload));
        
        $signature = hash_hmac('sha256', "{$base64UrlHeader}.{$base64UrlPayload}", JWT_SECRET, true);
        $base64UrlSignature = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($signature));
        
        // Use timing-safe comparison to prevent timing attacks
        if (!hash_equals($base64UrlSignature, $signatureProvided)) {
            return false;
        }
        
        $payload = json_decode($payload, true);
        
        // Validate payload was decoded successfully
        if ($payload === null) {
            return false;
        }
        
        // Check expiration
        if (isset($payload['exp']) && $payload['exp'] < time()) {
            return false;
        }
        
        return $payload;
    }
}
