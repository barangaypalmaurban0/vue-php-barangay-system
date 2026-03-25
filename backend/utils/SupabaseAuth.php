<?php

require_once __DIR__ . '/Response.php';

class SupabaseAuth {
    private $supabaseUrl;
    private $supabaseAnonKey;
    private $supabaseServiceKey;
    private $enabled;
    
    public function __construct() {
        $this->loadEnvVariables();
        $this->supabaseUrl = getenv('SUPABASE_URL');
        $this->supabaseAnonKey = getenv('SUPABASE_ANON_KEY');
        $this->supabaseServiceKey = getenv('SUPABASE_SERVICE_KEY');
        $this->enabled = getenv('OTP_ENABLED') === 'true';
        
        error_log("SupabaseAuth: Initialized - OTP Enabled: " . ($this->enabled ? 'YES' : 'NO'));
    }
    
    /**
     * Load environment variables from .env file
     */
    private function loadEnvVariables() {
        $envFile = __DIR__ . '/../.env';
        if (file_exists($envFile)) {
            $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            foreach ($lines as $line) {
                if (strpos(trim($line), '#') === 0) continue;
                if (strpos($line, '=') !== false) {
                    list($name, $value) = explode('=', $line, 2);
                    $name = trim($name);
                    $value = trim($value);
                    $_ENV[$name] = $value;
                    putenv("$name=$value");
                }
            }
        }
    }
    
    /**
     * Send 8-digit OTP email for admin 2FA
     * Uses Magic Link template WITHOUT purpose field
     * Template checks: {{ if not .Data.purpose }} = Admin 2FA section
     */
    public function sendAdmin2FAOTP($email) {
        try {
            error_log("🔐 [Admin 2FA] Sending OTP via Magic Link (no purpose)");
            error_log("📧 Email: {$email}");
            
            $supabaseUrl = getenv('SUPABASE_URL');
            $supabaseAnonKey = getenv('SUPABASE_ANON_KEY');
            
            if (!$supabaseUrl || !$supabaseAnonKey) {
                throw new Exception('Supabase configuration missing');
            }
            
            // Send OTP WITH purpose='admin_2fa' = Admin 2FA
            $otpData = [
                'email' => $email,
                'create_user' => false,
                'data' => [
                    'purpose' => 'admin_2fa'  // ✅ Explicitly set purpose for Admin 2FA
                ]
            ];
            
            error_log("🎯 Using /auth/v1/otp WITHOUT purpose field");
            error_log("📋 Template will show Admin 2FA section (BLUE)");
            
            $ch = curl_init($supabaseUrl . '/auth/v1/otp');
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($otpData));
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json',
                'apikey: ' . $supabaseAnonKey
            ]);
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);
            
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            curl_close($ch);
            
            if ($curlError) {
                throw new Exception('Network error: ' . $curlError);
            }
            
            if ($httpCode === 200) {
                error_log("✅ [Admin 2FA] OTP sent successfully");
                return [
                    'success' => true,
                    'message' => 'Verification code sent to your email'
                ];
            } else {
                error_log("❌ [Admin 2FA] Failed - HTTP {$httpCode}: {$response}");
                return [
                    'success' => false,
                    'message' => 'Failed to send verification code'
                ];
            }
            
        } catch (Exception $e) {
            error_log('❌ [Admin 2FA] Exception: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * Verify 8-digit OTP code for admin 2FA
     * Validates the code sent to admin's email
     */
    public function verifyAdmin2FAOTP($email, $code) {
        error_log("🔐 [SupabaseAuth] ========== VERIFY ADMIN 2FA OTP START ==========");
        
        try {
            // Step 1: Log input parameters
            error_log("🔐 [SupabaseAuth] Step 1: Input parameters");
            error_log("🔐 [SupabaseAuth] Email: " . $email);
            error_log("🔐 [SupabaseAuth] Code: " . $code);
            error_log("🔐 [SupabaseAuth] Code length: " . strlen($code));
            
            // Step 2: Get Supabase configuration
            error_log("🔐 [SupabaseAuth] Step 2: Loading Supabase configuration...");
            $supabaseUrl = getenv('SUPABASE_URL');
            $supabaseAnonKey = getenv('SUPABASE_ANON_KEY');
            
            error_log("🔐 [SupabaseAuth] SUPABASE_URL: " . ($supabaseUrl ? 'SET' : 'NOT SET'));
            error_log("🔐 [SupabaseAuth] SUPABASE_ANON_KEY: " . ($supabaseAnonKey ? 'SET (length: ' . strlen($supabaseAnonKey) . ')' : 'NOT SET'));
            
            if (!$supabaseUrl || !$supabaseAnonKey) {
                error_log("❌ [SupabaseAuth] Missing Supabase configuration");
                throw new Exception('Supabase configuration missing');
            }
            error_log("✅ [SupabaseAuth] Supabase configuration loaded");
            
            // Step 3: Prepare verification request
            error_log("🔐 [SupabaseAuth] Step 3: Preparing verification request...");
            $verifyData = [
                'email' => $email,
                'token' => $code,
                'type' => 'email'  // ✅ FIXED: Use 'email' type for OTP verification
            ];
            error_log("🔐 [SupabaseAuth] Request data: " . json_encode($verifyData));
            
            $endpoint = $supabaseUrl . '/auth/v1/verify';
            error_log("🔐 [SupabaseAuth] Endpoint: " . $endpoint);
            
            // Step 4: Initialize cURL
            error_log("🔐 [SupabaseAuth] Step 4: Initializing cURL...");
            $ch = curl_init($endpoint);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($verifyData));
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json',
                'apikey: ' . $supabaseAnonKey
            ]);
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);
            error_log("✅ [SupabaseAuth] cURL initialized");
            
            // Step 5: Execute request
            error_log("🔐 [SupabaseAuth] Step 5: Sending request to Supabase...");
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            curl_close($ch);
            
            error_log("🔐 [SupabaseAuth] Response received");
            error_log("🔐 [SupabaseAuth] HTTP Code: " . $httpCode);
            error_log("🔐 [SupabaseAuth] cURL Error: " . ($curlError ?: 'None'));
            error_log("🔐 [SupabaseAuth] Response body: " . $response);
            
            // Step 6: Check for cURL errors
            if ($curlError) {
                error_log("❌ [SupabaseAuth] cURL error occurred");
                throw new Exception('Network error: ' . $curlError);
            }
            error_log("✅ [SupabaseAuth] No cURL errors");
            
            // Step 7: Process response
            error_log("🔐 [SupabaseAuth] Step 7: Processing response...");
            if ($httpCode === 200) {
                error_log("✅ [SupabaseAuth] HTTP 200 - Verification SUCCESS");
                error_log("🔐 [SupabaseAuth] ========== VERIFY ADMIN 2FA OTP SUCCESS ==========");
                return [
                    'success' => true,
                    'message' => 'Verification code is valid'
                ];
            } else {
                error_log("❌ [SupabaseAuth] HTTP " . $httpCode . " - Verification FAILED");
                $errorData = json_decode($response, true);
                error_log("🔐 [SupabaseAuth] Error data: " . json_encode($errorData));
                
                $errorMsg = $errorData['msg'] ?? $errorData['message'] ?? 'Invalid or expired code';
                error_log("🔐 [SupabaseAuth] Error message: " . $errorMsg);
                error_log("🔐 [SupabaseAuth] ========== VERIFY ADMIN 2FA OTP FAILED ==========");
                
                return [
                    'success' => false,
                    'message' => $errorMsg
                ];
            }
            
        } catch (Exception $e) {
            error_log("💥 [SupabaseAuth] ========== EXCEPTION CAUGHT ==========");
            error_log("💥 [SupabaseAuth] Exception type: " . get_class($e));
            error_log("💥 [SupabaseAuth] Exception message: " . $e->getMessage());
            error_log("💥 [SupabaseAuth] Exception trace: " . $e->getTraceAsString());
            error_log("💥 [SupabaseAuth] ========== VERIFY ADMIN 2FA OTP EXCEPTION ==========");
            
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Send OTP to email for login
     */
    public function sendLoginOTP($email) {
        if (!$this->enabled) {
            error_log("SupabaseAuth: OTP disabled, skipping");
            return ['success' => false, 'message' => 'OTP disabled'];
        }
        
        error_log("SupabaseAuth: Sending OTP to {$email}");
        
        $url = $this->supabaseUrl . '/auth/v1/otp';
        
        $data = [
            'email' => $email,
            'create_user' => false,
            'data' => [
                'purpose' => 'login'
            ]
        ];
        
        $response = $this->makeRequest($url, 'POST', $data, $this->supabaseAnonKey);
        
        if ($response['success']) {
            error_log("SupabaseAuth: OTP sent successfully to {$email}");
            return [
                'success' => true,
                'message' => 'OTP sent to your email',
                'email' => $email
            ];
        } else {
            error_log("SupabaseAuth: Failed to send OTP - " . json_encode($response));
            return [
                'success' => false,
                'message' => 'Failed to send OTP: ' . ($response['data']['message'] ?? 'Unknown error')
            ];
        }
    }

    /**
     * Verify OTP token
     */
    public function verifyOTP($email, $token) {
        if (!$this->enabled) {
            return ['success' => false, 'message' => 'OTP disabled'];
        }
        
        error_log("SupabaseAuth: Verifying OTP for {$email}");
        
        $url = $this->supabaseUrl . '/auth/v1/verify';
        
        $data = [
            'email' => $email,
            'token' => $token,
            'type' => 'email'
        ];
        
        $response = $this->makeRequest($url, 'POST', $data, $this->supabaseAnonKey);
        
        if ($response['success']) {
            error_log("SupabaseAuth: OTP verified successfully for {$email}");
            return [
                'success' => true,
                'message' => 'OTP verified successfully',
                'user_data' => $response['data']['user'] ?? null
            ];
        } else {
            error_log("SupabaseAuth: OTP verification failed - " . json_encode($response));
            return [
                'success' => false,
                'message' => 'Invalid or expired OTP'
            ];
        }
    }
    
    /**
     * Verify OTP token for login (alias for verifyOTP)
     */
    public function verifyLoginOTP($email, $token) {
        return $this->verifyOTP($email, $token);
    }
    
    /**
     * Create user in Supabase Auth
     */
    public function createUser($email, $password) {
        error_log("SupabaseAuth: Creating user {$email}");
        
        $url = $this->supabaseUrl . '/auth/v1/signup';
        
        $data = [
            'email' => $email,
            'password' => $password
        ];
        
        $response = $this->makeRequest($url, 'POST', $data, $this->supabaseAnonKey);
        
        if ($response['success']) {
            error_log("SupabaseAuth: User created successfully: {$email}");
            return [
                'success' => true,
                'message' => 'User created successfully',
                'user_data' => $response['data']['user'] ?? null
            ];
        } else {
            error_log("SupabaseAuth: User creation failed - " . json_encode($response));
            return [
                'success' => false,
                'message' => $response['data']['message'] ?? 'User creation failed'
            ];
        }
    }
    
    /**
     * Send password reset OTP
     */
    public function sendPasswordResetOTP($email) {
        error_log("SupabaseAuth: Sending password reset OTP to {$email}");
        
        $url = $this->supabaseUrl . '/auth/v1/recover';
        
        $data = [
            'email' => $email
        ];
        
        $response = $this->makeRequest($url, 'POST', $data, $this->supabaseAnonKey);
        
        if ($response['success']) {
            error_log("SupabaseAuth: Password reset OTP sent to {$email}");
            return [
                'success' => true,
                'message' => 'Password reset instructions sent'
            ];
        } else {
            error_log("SupabaseAuth: Password reset failed - " . json_encode($response));
            return [
                'success' => false,
                'message' => 'Failed to send password reset instructions'
            ];
        }
    }
    
    /**
     * Verify password against Supabase
     */
    public function verifyPassword($email, $password) {
        error_log("SupabaseAuth: Verifying password for {$email}");
        
        $url = $this->supabaseUrl . '/auth/v1/token?grant_type=password';
        
        $data = [
            'email' => $email,
            'password' => $password
        ];
        
        $response = $this->makeRequest($url, 'POST', $data, $this->supabaseAnonKey);
        
        return $response['success'];
    }
    
    /**
     * Make HTTP request to Supabase
     */
    private function makeRequest($url, $method, $data, $apiKey) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'apikey: ' . $apiKey
        ]);
        
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        }
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        
        if ($curlError) {
            return [
                'success' => false,
                'data' => ['message' => 'Network error: ' . $curlError]
            ];
        }
        
        $responseData = json_decode($response, true);
        
        return [
            'success' => $httpCode >= 200 && $httpCode < 300,
            'data' => $responseData,
            'http_code' => $httpCode
        ];
    }
    
    /**
     * Test OTP functionality (for development)
     */
    public function testOTP($email) {
        if (getenv('APP_ENV') !== 'development') {
            return ['success' => false, 'message' => 'Test only available in development'];
        }
        
        error_log("SupabaseAuth: Testing OTP with {$email}");
        
        // Test sending OTP
        $sendResult = $this->sendLoginOTP($email);
        
        return [
            'success' => true,
            'send_result' => $sendResult,
            'message' => 'OTP test completed - check logs for details'
        ];
    }
}






































































