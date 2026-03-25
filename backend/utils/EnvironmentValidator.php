<?php
/**
 * Environment Variable Validation Utility
 * Provides comprehensive validation for all required environment variables
 */
class EnvironmentValidator {
    
    private static $requiredVariables = [
        'JWT_SECRET' => [
            'type' => 'string',
            'min_length' => 32,
            'description' => 'JWT signing secret key'
        ],
        'JWT_EXPIRY' => [
            'type' => 'integer',
            'min_value' => 300,
            'max_value' => 86400,
            'description' => 'JWT token expiration time in seconds'
        ],
        'SUPABASE_URL' => [
            'type' => 'url',
            'description' => 'Supabase project URL'
        ],
        'SUPABASE_ANON_KEY' => [
            'type' => 'string',
            'min_length' => 20,
            'description' => 'Supabase anonymous key'
        ],
        'SUPABASE_SERVICE_KEY' => [
            'type' => 'string',
            'min_length' => 20,
            'description' => 'Supabase service role key'
        ],
        'DB_HOST' => [
            'type' => 'string',
            'required' => false,
            'description' => 'Database host (optional for direct connections)'
        ],
        'DB_NAME' => [
            'type' => 'string',
            'required' => false,
            'description' => 'Database name (optional for direct connections)'
        ],
        'DB_USER' => [
            'type' => 'string',
            'required' => false,
            'description' => 'Database username (optional for direct connections)'
        ],
        'DB_PASSWORD' => [
            'type' => 'string',
            'required' => false,
            'description' => 'Database password (optional for direct connections)'
        ],
        'DB_PORT' => [
            'type' => 'integer',
            'required' => false,
            'min_value' => 1,
            'max_value' => 65535,
            'description' => 'Database port (optional for direct connections)'
        ],
        'APP_ENV' => [
            'type' => 'enum',
            'values' => ['development', 'staging', 'production'],
            'required' => false,
            'description' => 'Application environment'
        ],
        'APP_DEBUG' => [
            'type' => 'boolean',
            'required' => false,
            'description' => 'Debug mode flag'
        ]
    ];
    
    private static $weakSecrets = [
        'your-secret-key-change-this-in-production',
        'secret',
        'password',
        'jwt_secret',
        '123456',
        'default',
        'test',
        'example',
        'changeme'
    ];
    
    /**
     * Validate all environment variables
     * @return array Validation result with errors and warnings
     */
    public static function validateAll() {
        $errors = [];
        $warnings = [];
        $validatedVars = [];
        
        foreach (self::$requiredVariables as $varName => $config) {
            $value = $_ENV[$varName] ?? null;
            $isRequired = $config['required'] ?? true;
            
            // Check if required variable is missing
            if ($isRequired && empty($value)) {
                $errors[] = "Missing required environment variable: {$varName} ({$config['description']})";
                continue;
            }
            
            // Skip validation for optional missing variables
            if (!$isRequired && empty($value)) {
                continue;
            }
            
            // Validate the variable
            $validation = self::validateVariable($varName, $value, $config);
            
            if (!$validation['valid']) {
                $errors = array_merge($errors, $validation['errors']);
            }
            
            if (!empty($validation['warnings'])) {
                $warnings = array_merge($warnings, $validation['warnings']);
            }
            
            $validatedVars[$varName] = $validation['value'];
        }
        
        return [
            'valid' => empty($errors),
            'errors' => $errors,
            'warnings' => $warnings,
            'variables' => $validatedVars
        ];
    }
    
    /**
     * Validate a single environment variable
     * @param string $name Variable name
     * @param mixed $value Variable value
     * @param array $config Validation configuration
     * @return array Validation result
     */
    private static function validateVariable($name, $value, $config) {
        $errors = [];
        $warnings = [];
        $processedValue = $value;
        
        switch ($config['type']) {
            case 'string':
                if (!is_string($value)) {
                    $errors[] = "{$name} must be a string";
                    break;
                }
                
                if (isset($config['min_length']) && strlen($value) < $config['min_length']) {
                    $errors[] = "{$name} must be at least {$config['min_length']} characters long";
                }
                
                if (isset($config['max_length']) && strlen($value) > $config['max_length']) {
                    $errors[] = "{$name} must be no more than {$config['max_length']} characters long";
                }
                
                // Check for weak secrets
                if ($name === 'JWT_SECRET') {
                    if (in_array(strtolower($value), array_map('strtolower', self::$weakSecrets))) {
                        $errors[] = "{$name} is using a weak or default value. Use a strong, unique secret.";
                    }
                    
                    if (preg_match('/^[a-zA-Z0-9]{1,20}$/', $value)) {
                        $warnings[] = "{$name} appears to be too simple. Consider using a more complex secret.";
                    }
                }
                break;
                
            case 'integer':
                $intValue = filter_var($value, FILTER_VALIDATE_INT);
                if ($intValue === false) {
                    $errors[] = "{$name} must be a valid integer";
                    break;
                }
                
                if (isset($config['min_value']) && $intValue < $config['min_value']) {
                    $errors[] = "{$name} must be at least {$config['min_value']}";
                }
                
                if (isset($config['max_value']) && $intValue > $config['max_value']) {
                    $errors[] = "{$name} must be no more than {$config['max_value']}";
                }
                
                $processedValue = $intValue;
                break;
                
            case 'boolean':
                $boolValue = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($boolValue === null) {
                    $errors[] = "{$name} must be a valid boolean (true/false, 1/0, yes/no)";
                    break;
                }
                $processedValue = $boolValue;
                break;
                
            case 'url':
                if (!filter_var($value, FILTER_VALIDATE_URL)) {
                    $errors[] = "{$name} must be a valid URL";
                    break;
                }
                
                $parsedUrl = parse_url($value);
                if (!in_array($parsedUrl['scheme'], ['http', 'https'])) {
                    $errors[] = "{$name} must use HTTP or HTTPS protocol";
                }
                
                if ($parsedUrl['scheme'] === 'http' && $name === 'SUPABASE_URL') {
                    $warnings[] = "{$name} is using HTTP instead of HTTPS. This may be insecure in production.";
                }
                break;
                
            case 'enum':
                if (!in_array($value, $config['values'])) {
                    $allowedValues = implode(', ', $config['values']);
                    $errors[] = "{$name} must be one of: {$allowedValues}";
                }
                break;
        }
        
        return [
            'valid' => empty($errors),
            'errors' => $errors,
            'warnings' => $warnings,
            'value' => $processedValue
        ];
    }
    
    /**
     * Get validation status for debugging
     * @return array Status information without sensitive data
     */
    public static function getValidationStatus() {
        $validation = self::validateAll();
        
        $status = [
            'valid' => $validation['valid'],
            'error_count' => count($validation['errors']),
            'warning_count' => count($validation['warnings']),
            'variables_checked' => count(self::$requiredVariables),
            'variables_set' => 0,
            'timestamp' => date('Y-m-d H:i:s')
        ];
        
        foreach (self::$requiredVariables as $varName => $config) {
            if (!empty($_ENV[$varName])) {
                $status['variables_set']++;
            }
        }
        
        return $status;
    }
    
    /**
     * Initialize and validate environment on startup
     * @throws Exception If validation fails
     */
    public static function initialize() {
        $validation = self::validateAll();
        
        if (!$validation['valid']) {
            $errorMessage = "Environment validation failed:\n" . implode("\n", $validation['errors']);
            error_log("CRITICAL: " . $errorMessage);
            throw new Exception("Environment configuration errors detected. Check logs for details.");
        }
        
        if (!empty($validation['warnings'])) {
            foreach ($validation['warnings'] as $warning) {
                error_log("WARNING: " . $warning);
            }
        }
        
        error_log("Environment validation passed successfully");
        return $validation;
    }
    
    /**
     * Get list of all required environment variables with descriptions
     * @return array List of variables and their descriptions
     */
    public static function getRequiredVariables() {
        $variables = [];
        foreach (self::$requiredVariables as $name => $config) {
            $variables[$name] = [
                'description' => $config['description'],
                'required' => $config['required'] ?? true,
                'type' => $config['type']
            ];
        }
        return $variables;
    }
}