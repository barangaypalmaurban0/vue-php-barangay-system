<?php
// JWT Configuration - Use environment variables with validation
$jwt_secret = $_ENV['JWT_SECRET'] ?? null;
if (empty($jwt_secret)) {
    error_log('CRITICAL: JWT_SECRET environment variable is not set');
    throw new Exception('JWT_SECRET environment variable is required for security');
}

// Validate that JWT_SECRET is not using default/weak values
$weak_secrets = [
    'your-secret-key-change-this-in-production',
    'secret',
    'password',
    'jwt_secret',
    '123456',
    'default'
];

if (in_array($jwt_secret, $weak_secrets) || strlen($jwt_secret) < 32) {
    error_log('CRITICAL: JWT_SECRET is using a weak or default value');
    throw new Exception('JWT_SECRET must be a strong, unique secret key (minimum 32 characters)');
}

define('JWT_SECRET', $jwt_secret);
define('JWT_EXPIRATION', (int)($_ENV['JWT_EXPIRY'] ?? 86400)); // 24 hours default

define('UPLOAD_PATH', __DIR__ . '/../uploads/');
define('MAX_FILE_SIZE', 5242880); // 5MB

date_default_timezone_set('Asia/Manila');
