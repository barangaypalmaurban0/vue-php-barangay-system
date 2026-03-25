<?php
/**
 * Simple .env loader for EmailService
 */
function loadEnvFile($envPath) {
    if (!file_exists($envPath)) {
        return false;
    }
    
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    
    foreach ($lines as $line) {
        if (strpos($line, "=") !== false && strpos($line, "#") !== 0) {
            list($key, $value) = explode("=", $line, 2);
            $key = trim($key);
            $value = trim($value);
            putenv("$key=$value");
            $_ENV[$key] = $value;
        }
    }
    
    return true;
}

// Auto-load .env file
$envPaths = [
    __DIR__ . "/../.env",
    __DIR__ . "/../../.env",
    __DIR__ . "/../../../.env"
];

foreach ($envPaths as $envPath) {
    if (loadEnvFile($envPath)) {
        error_log("EnvLoader: Loaded .env from $envPath");
        break;
    }
}
?>