<?php
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/ActivityLog.php';
require_once __DIR__ . '/../utils/JWT.php';
require_once __DIR__ . '/../utils/Response.php';
require_once __DIR__ . '/../utils/SupabaseAuth.php';
require_once __DIR__ . '/../middleware/Auth.php';

class AuthController {
    private $userModel;
    
    public function __construct() {
        $this->userModel = new User();
    }
    
        public function login() {
        $data = json_decode(file_get_contents("php://input"), true);
        
        if (!isset($data['email']) || !isset($data['password'])) {
            Response::error('Email and password are required', 400);
        }
        
        // Validate reCAPTCHA
        if (!isset($data['recaptcha_token']) || empty($data['recaptcha_token'])) {
            Response::error('reCAPTCHA verification required', 400);
        }
        
        // Verify reCAPTCHA with Google
        $recaptchaSecret = $_ENV['RECAPTCHA_SECRET_KEY'];
        $recaptchaToken = $data['recaptcha_token'];
        
        $recaptchaUrl = 'https://www.google.com/recaptcha/api/siteverify';
        $recaptchaData = [
            'secret' => $recaptchaSecret,
            'response' => $recaptchaToken
        ];
        
        // Use cURL for better error handling
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $recaptchaUrl);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($recaptchaData));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        
        $recaptchaResponse = curl_exec($ch);
        $curlError = curl_error($ch);
        curl_close($ch);
        
        if ($curlError) {
            error_log('reCAPTCHA cURL error: ' . $curlError);
            Response::error('reCAPTCHA verification failed. Please try again.', 500);
        }
        
        $recaptchaResult = json_decode($recaptchaResponse, true);
        
        if (!$recaptchaResult || !isset($recaptchaResult['success']) || !$recaptchaResult['success']) {
            error_log('reCAPTCHA verification failed: ' . json_encode($recaptchaResult));
            Response::error('reCAPTCHA verification failed. Please try again.', 400);
        }
        
        $user = $this->userModel->findByEmail($data['email']);
        
        if (!$user) {
            Response::error('Invalid email or password. Please check your credentials and try again.', 401);
        }
        
        // 🔧 ENHANCED PASSWORD VERIFICATION WITH SUPABASE SYNC
        $passwordValid = false;
        $needsSync = false;
        
        // First, try PHP database password
        if (password_verify($data['password'], $user['password_hash'])) {
            $passwordValid = true;
            error_log("Login: PHP database password verified for {$data['email']}");
        } else {
            // If PHP password fails, try Supabase Auth
            error_log("Login: PHP password failed, checking Supabase Auth for {$data['email']}");
            
            try {
                $supabaseValid = $this->verifySupabasePassword($data['email'], $data['password']);
                
                if ($supabaseValid) {
                    $passwordValid = true;
                    $needsSync = true;
                    error_log("Login: Supabase password verified, will sync to PHP database");
                }
            } catch (Exception $e) {
                error_log("Login: Supabase password verification failed: " . $e->getMessage());
            }
        }
        
        if (!$passwordValid) {
            Response::error('Invalid email or password. Please check your credentials and try again.', 401);
        }
        
        // Sync password from Supabase to PHP database if needed
        if ($needsSync) {
            try {
                $this->syncPasswordToPhpDatabase($user['user_id'], $data['password']);
                error_log("Login: Password synced successfully for {$data['email']}");
            } catch (Exception $e) {
                error_log("Login: Password sync failed: " . $e->getMessage());
                // Don't fail login if sync fails, just log it
            }
        }
        
        if ($user['status'] !== 'Active') {
            $statusMessages = [
                'Pending' => 'Your account is pending approval. Please wait for an administrator to approve your registration.',
                'Inactive' => 'Your account has been deactivated. Please contact the administrator for assistance.',
                'Rejected' => 'Your account registration was rejected. Please contact the administrator for more information.'
            ];
            
            $message = $statusMessages[$user['status']] ?? 'Your account is not active. Please contact the administrator.';
            Response::error($message, 403);
        }
        
        // 🔐 ADMIN 2FA CHECK - Require 8-digit OTP for admin users
        if ($user['role'] === 'admin') {
            error_log("Login: Admin user detected, sending 8-digit OTP to {$data['email']}");
            
            try {
                $supabaseAuth = new SupabaseAuth();
                $result = $supabaseAuth->sendAdmin2FAOTP($data['email']);
                
                if ($result['success']) {
                    // Return 2FA required response
                    Response::success([
                        'requires_2fa' => true,
                        'method' => 'email_otp',
                        'user_id' => $user['user_id'],
                        'email' => $user['email'],
                        'message' => 'Enter the 8-digit code sent to your email'
                    ], 'Admin 2FA verification required');
                } else {
                    error_log("Login: Failed to send 2FA OTP: " . $result['message']);
                    Response::error('Failed to send verification code. Please try again.', 500);
                }
            } catch (Exception $e) {
                error_log("Login: 2FA error: " . $e->getMessage());
                Response::error('2FA system error. Please try again.', 500);
            }
        }
        
        // Regular login for residents (no 2FA)
        $token = JWT::encode([
            'user_id' => $user['user_id'],
            'email' => $user['email'],
            'role' => $user['role']
        ]);
        
        // Log login activity
        ActivityLog::log(
            $user['user_id'],
            'login',
            'user',
            $user['user_id'],
            ['email' => $user['email'], 'role' => $user['role']]
        );
        
        // Auto-check claim reminders on login (no cron needed!)
        try {
            require_once __DIR__ . '/../models/Notification.php';
            if ($user['role'] === 'resident') {
                // Check only this user's claims
                Notification::checkUserClaimReminders($user['user_id']);
            } elseif ($user['role'] === 'admin') {
                // Check all claims (limited to prevent slowdown)
                Notification::checkAllClaimReminders(50);
            }
        } catch (Exception $e) {
            error_log('Login claim reminder check failed: ' . $e->getMessage());
            // Don't fail login if reminder check fails
        }

        unset($user['password_hash']);
        
        Response::success([
            'token' => $token,
            'user' => $user
        ], 'Login successful');
    }
    
    /**
     * Verify password against Supabase Auth
     */
    private function verifySupabasePassword($email, $password) {
        // Load environment variables
        $envFile = __DIR__ . '/../.env';
        if (file_exists($envFile)) {
            $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            foreach ($lines as $line) {
                if (strpos(trim($line), '#') === 0) continue;
                if (strpos($line, '=') !== false) {
                    list($name, $value) = explode('=', $line, 2);
                    putenv(trim($name) . '=' . trim($value));
                }
            }
        }
        
        $supabaseUrl = getenv('SUPABASE_URL');
        $supabaseAnonKey = getenv('SUPABASE_ANON_KEY');
        
        if (!$supabaseUrl || !$supabaseAnonKey) {
            throw new Exception('Supabase configuration missing');
        }
        
        // Try to sign in with Supabase Auth
        $authData = [
            'email' => $email,
            'password' => $password
        ];
        
        $ch = curl_init($supabaseUrl . '/auth/v1/token?grant_type=password');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($authData));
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
            throw new Exception('Supabase connection error: ' . $curlError);
        }
        
        if ($httpCode === 200) {
            $result = json_decode($response, true);
            return isset($result['access_token']);
        }
        
        return false;
    }
    
    /**
     * Sync password from Supabase to PHP database
     */
    private function syncPasswordToPhpDatabase($userId, $plainPassword) {
        $hashedPassword = password_hash($plainPassword, PASSWORD_BCRYPT);
        
        $success = $this->userModel->update($userId, [
            'password_hash' => $hashedPassword
        ]);
        
        if (!$success) {
            throw new Exception('Failed to sync password to PHP database');
        }
        
        // Log password sync activity
        ActivityLog::log(
            $userId,
            'password_sync',
            'user',
            $userId,
            ['source' => 'supabase', 'target' => 'php_database']
        );
        
        return true;
    }

    public function register() {
            $data = json_decode(file_get_contents("php://input"), true);

            // Validation
            $required = ['email', 'password', 'first_name', 'last_name', 'age', 'address', 'contact'];
            foreach ($required as $field) {
                if (!isset($data[$field]) || empty($data[$field])) {
                    Response::error("Field $field is required", 400);
                }
            }

            // Validate email
            if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
                Response::error('Invalid email format', 400);
            }

            // Validate contact
            if (!preg_match('/^09[0-9]{9}$/', $data['contact'])) {
                Response::error('Invalid contact number format', 400);
            }

            // Validate age
            if ($data['age'] < 1 || $data['age'] > 150) {
                Response::error('Age must be between 1 and 150', 400);
            }

            // Check if email exists in our database
            if ($this->userModel->findByEmail($data['email'])) {
                Response::error('Email already exists', 409);
            }

            try {
                // FORCE LOAD ENVIRONMENT VARIABLES
                $envFile = __DIR__ . '/../.env';
                if (file_exists($envFile)) {
                    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
                    foreach ($lines as $line) {
                        if (strpos(trim($line), '#') === 0) continue;
                        if (strpos($line, '=') !== false) {
                            list($name, $value) = explode('=', $line, 2);
                            putenv(trim($name) . '=' . trim($value));
                        }
                    }
                }

                // Step 1: Create user in Supabase Auth
                error_log("Registration: Creating user in Supabase Auth for " . $data['email']);

                $supabaseUrl = getenv('SUPABASE_URL');
                $supabaseServiceKey = getenv('SUPABASE_SERVICE_KEY');

                // Debug logging
                error_log("Registration: SUPABASE_URL = " . ($supabaseUrl ?: 'NOT SET'));
                error_log("Registration: SUPABASE_SERVICE_KEY = " . ($supabaseServiceKey ? 'SET' : 'NOT SET'));

                if (!$supabaseUrl || !$supabaseServiceKey) {
                    error_log("Registration: Missing Supabase configuration");
                    Response::error('Supabase configuration missing', 500);
                }

                $authData = [
                    'email' => $data['email'],
                    'password' => $data['password'],
                    'email_confirm' => false, // Don't require email confirmation for now
                    'user_metadata' => [
                        'first_name' => $data['first_name'],
                        'last_name' => $data['last_name']
                    ]
                ];

                $ch = curl_init($supabaseUrl . '/auth/v1/admin/users');
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($authData));
                curl_setopt($ch, CURLOPT_HTTPHEADER, [
                    'Content-Type: application/json',
                    'apikey: ' . $supabaseServiceKey,
                    'Authorization: Bearer ' . $supabaseServiceKey
                ]);
                curl_setopt($ch, CURLOPT_TIMEOUT, 30);

                $response = curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $curlError = curl_error($ch);
                curl_close($ch);

                // Enhanced error logging
                error_log("Registration: Supabase response - HTTP $httpCode, cURL error: " . ($curlError ?: 'None'));

                if ($curlError) {
                    error_log("Registration: cURL error - $curlError");
                    Response::error('Network connection failed: ' . $curlError, 500);
                }

                if ($httpCode === 0) {
                    error_log("Registration: HTTP 0 - Connection failed to Supabase");
                    Response::error('Failed to connect to authentication service', 500);
                }

                if ($httpCode !== 200) {
                    error_log("Registration: Failed to create Supabase Auth user - HTTP $httpCode: $response");
                    Response::error('Failed to create user account', 500);
                }

                $authUser = json_decode($response, true);
                $supabaseUserId = $authUser['id'];

                error_log("Registration: Supabase Auth user created with ID: $supabaseUserId");

                // Step 2: Create profile in our database with Supabase user ID
                $data['user_id'] = $supabaseUserId; // Use Supabase Auth user ID
                $data['password_hash'] = password_hash($data['password'], PASSWORD_BCRYPT);
                unset($data['password']);
                unset($data['confirm_password']);

                $userId = $this->userModel->create($data);

                if (!$userId) {
                    error_log("Registration: Failed to create profile in database");
                    Response::error('Failed to create user profile', 500);
                }

                error_log("Registration: Profile created successfully for user $supabaseUserId");

                // Log registration activity
                ActivityLog::log(
                    $supabaseUserId,
                    'register',
                    'user',
                    $supabaseUserId,
                    ['email' => $data['email']]
                );

                Response::created([
                    'user_id' => $supabaseUserId,
                    'message' => 'Registration successful. Please wait for admin approval.',
                    'note' => 'You can now use password reset and email verification features.'
                ]);

            } catch (Exception $e) {
                error_log("Registration: Exception - " . $e->getMessage());
                Response::error('Registration failed: ' . $e->getMessage(), 500);
            }
        }

    
    public function me() {
        $authUser = Auth::check();
        
        $user = $this->userModel->findById($authUser['user_id']);
        
        if (!$user) {
            Response::error('User not found', 404);
        }
        
        unset($user['password_hash']);
        
        Response::success($user);
    }
    
    public function logout() {
        $authUser = Auth::check();
        
        // Log logout activity
        ActivityLog::log(
            $authUser['user_id'],
            'logout',
            'user',
            $authUser['user_id']
        );
        
        Response::success(null, 'Logged out successfully');
    }

    public function updateProfile() {
        $authUser = Auth::check();

        $data = json_decode(file_get_contents("php://input"), true);
        
        error_log("[AuthController] 📝 Profile update request");
        error_log("[AuthController] 👤 User ID: {$authUser['user_id']}");
        error_log("[AuthController] 📦 Data received: " . json_encode($data));

        // Only allow updating specific fields
        $allowedFields = ['first_name', 'last_name', 'middle_name', 'age', 'address', 'contact', 'avatar_url'];
        $updateData = [];

        foreach ($allowedFields as $field) {
            if (isset($data[$field])) {
                $updateData[$field] = $data[$field];
            }
        }
        
        error_log("[AuthController] ✅ Fields to update: " . json_encode($updateData));

        // Validate if any data provided
        if (empty($updateData)) {
            Response::error('No data to update', 400);
        }

        // Validate contact if provided
        if (isset($updateData['contact']) && !preg_match('/^09[0-9]{9}$/', $updateData['contact'])) {
            Response::error('Invalid contact number format', 400);
        }

        // Validate age if provided
        if (isset($updateData['age']) && ($updateData['age'] < 1 || $updateData['age'] > 150)) {
            Response::error('Age must be between 1 and 150', 400);
        }

        // Update user
        $success = $this->userModel->update($authUser['user_id'], $updateData);

        if (!$success) {
            error_log("[AuthController] ❌ Update failed");
            Response::error('Failed to update profile', 500);
        }
        
        error_log("[AuthController] ✅ Profile updated successfully");

        // Create account update notification
        try {
            require_once __DIR__ . '/../models/Notification.php';
            Notification::createAccountNotification(
                $authUser['user_id'],
                'profile_updated'
            );
            error_log("[AuthController] ✅ Profile update notification created");
        } catch (Exception $e) {
            error_log("[AuthController] ❌ Profile update notification failed - " . $e->getMessage());
            // Don't fail the update if notification fails
        }

        // Log profile update activity
        ActivityLog::log(
            $authUser['user_id'],
            'update',
            'user',
            $authUser['user_id'],
            ['updated_fields' => array_keys($updateData)]
        );

        // Get updated user
        $user = $this->userModel->findById($authUser['user_id']);
        unset($user['password_hash']);

        Response::success($user, 'Profile updated successfully');
    }
    
    /**
     * Send OTP to email for login
     */
    public function sendLoginOTP() {
        $data = json_decode(file_get_contents("php://input"), true);
        
        if (!isset($data['email']) || empty($data['email'])) {
            Response::error('Email is required', 400);
        }
        
        // Validate email format
        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            Response::error('Invalid email format', 400);
        }
        
        error_log("AuthController: OTP login request for {$data['email']}");
        
        // Check if user exists
        $user = $this->userModel->findByEmail($data['email']);
        if (!$user) {
            Response::error('User not found', 404);
        }
        
        // Check if user is active
        if ($user['status'] !== 'Active') {
            Response::error('Account is not active', 403);
        }
        
        // Send OTP via Supabase
        $supabaseAuth = new SupabaseAuth();
        $result = $supabaseAuth->sendLoginOTP($data['email']);
        
        if ($result['success']) {
            // Log OTP request activity
            ActivityLog::log(
                $user['user_id'],
                'otp_request',
                'user',
                $user['user_id'],
                ['email' => $data['email'], 'type' => 'login']
            );
            
            Response::success([
                'email' => $data['email'],
                'message' => $result['message']
            ], 'OTP sent successfully');
        } else {
            error_log("AuthController: OTP send failed - " . $result['message']);
            Response::error($result['message'], 500);
        }
    }
    
    /**
     * Verify OTP and login
     */
    public function verifyOTPLogin() {
        $data = json_decode(file_get_contents("php://input"), true);
        
        if (!isset($data['email']) || !isset($data['otp'])) {
            Response::error('Email and OTP are required', 400);
        }
        
        error_log("AuthController: OTP verification for {$data['email']}");
        
        // Get user data
        $user = $this->userModel->findByEmail($data['email']);
        if (!$user) {
            Response::error('User not found', 404);
        }
        
        // Check if user is active
        if ($user['status'] !== 'Active') {
            Response::error('Account is not active', 403);
        }
        
        // Verify OTP with Supabase
        $supabaseAuth = new SupabaseAuth();
        $result = $supabaseAuth->verifyLoginOTP($data['email'], $data['otp']);
        
        if ($result['success']) {
            // Generate JWT token
            $token = JWT::encode([
                'user_id' => $user['user_id'],
                'email' => $user['email'],
                'role' => $user['role']
            ]);
            
            // Log successful OTP login
            ActivityLog::log(
                $user['user_id'],
                'otp_login',
                'user',
                $user['user_id'],
                ['email' => $user['email'], 'role' => $user['role']]
            );
            
            unset($user['password_hash']);
            
            Response::success([
                'token' => $token,
                'user' => $user
            ], 'Login successful');
        } else {
            error_log("AuthController: OTP verification failed - " . $result['message']);
            Response::error($result['message'], 401);
        }
    }
    
    /**
     * Send password reset OTP
     */
    public function sendPasswordResetOTP() {
        $data = json_decode(file_get_contents("php://input"), true);
        
        if (!isset($data['email']) || empty($data['email'])) {
            Response::error('Email is required', 400);
        }
        
        // Validate email format
        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            Response::error('Invalid email format', 400);
        }
        
        error_log("AuthController: Password reset OTP request for {$data['email']}");
        
        // Check if user exists
        $user = $this->userModel->findByEmail($data['email']);
        if (!$user) {
            // Don't reveal if email exists or not for security
            Response::success([
                'email' => $data['email'],
                'message' => 'If this email exists, you will receive password reset instructions'
            ], 'Password reset instructions sent');
        }
        
        // Send password reset OTP
        $supabaseAuth = new SupabaseAuth();
        $result = $supabaseAuth->sendPasswordResetOTP($data['email']);
        
        // Log password reset request
        ActivityLog::log(
            $user['user_id'],
            'password_reset_request',
            'user',
            $user['user_id'],
            ['email' => $data['email']]
        );
        
        // Always return success for security (don't reveal if email exists)
        Response::success([
            'email' => $data['email'],
            'message' => 'If this email exists, you will receive password reset instructions'
        ], 'Password reset instructions sent');
    }
    
    /**
     * Test OTP functionality (for development)
     */
    public function testOTP() {
        if (getenv('APP_ENV') !== 'development') {
            Response::error('Test endpoint only available in development', 403);
        }
        
        $data = json_decode(file_get_contents("php://input"), true);
        $testEmail = $data['email'] ?? 'test@example.com';
        
        error_log("AuthController: Testing OTP functionality with {$testEmail}");
        
        $supabaseAuth = new SupabaseAuth();
        $result = $supabaseAuth->testOTP($testEmail);
        
        Response::success($result, 'OTP test completed');
    }
    
    /**
     * Complete admin 2FA by verifying 8-digit OTP code
     */
    public function verifyAdmin2FA() {
        error_log("🔐 [AuthController] ========== ADMIN 2FA VERIFICATION START ==========");
        
        // Step 1: Get request data
        error_log("🔐 [AuthController] Step 1: Reading request body...");
        $rawInput = file_get_contents("php://input");
        error_log("🔐 [AuthController] Raw input: " . $rawInput);
        
        $data = json_decode($rawInput, true);
        error_log("🔐 [AuthController] Parsed data: " . json_encode($data));
        
        // Step 2: Validate required fields
        error_log("🔐 [AuthController] Step 2: Validating required fields...");
        if (!isset($data['user_id'])) {
            error_log("❌ [AuthController] Missing user_id");
            Response::error('User ID is required', 400);
        }
        if (!isset($data['code'])) {
            error_log("❌ [AuthController] Missing code");
            Response::error('Verification code is required', 400);
        }
        if (!isset($data['email'])) {
            error_log("❌ [AuthController] Missing email");
            Response::error('Email is required', 400);
        }
        
        error_log("✅ [AuthController] All required fields present");
        error_log("🔐 [AuthController] user_id: " . $data['user_id']);
        error_log("🔐 [AuthController] email: " . $data['email']);
        error_log("🔐 [AuthController] code length: " . strlen($data['code']));
        
        try {
            // Step 3: Initialize Supabase Auth
            error_log("🔐 [AuthController] Step 3: Initializing SupabaseAuth...");
            $supabaseAuth = new SupabaseAuth();
            error_log("✅ [AuthController] SupabaseAuth initialized");
            
            // Step 4: Verify OTP with Supabase
            error_log("🔐 [AuthController] Step 4: Calling verifyAdmin2FAOTP...");
            error_log("🔐 [AuthController] Verifying code for email: " . $data['email']);
            $verifyResult = $supabaseAuth->verifyAdmin2FAOTP($data['email'], $data['code']);
            
            error_log("🔐 [AuthController] Verification result: " . json_encode($verifyResult));
            
            if (!$verifyResult['success']) {
                error_log("❌ [AuthController] OTP verification FAILED");
                error_log("❌ [AuthController] Reason: " . $verifyResult['message']);
                Response::error($verifyResult['message'], 401);
            }
            
            error_log("✅ [AuthController] OTP verification SUCCESS");
            
            // Step 5: Get user data from database
            error_log("🔐 [AuthController] Step 5: Fetching user from database...");
            error_log("🔐 [AuthController] Looking for user_id: " . $data['user_id']);
            $user = $this->userModel->findById($data['user_id']);
            
            if (!$user) {
                error_log("❌ [AuthController] User not found in database");
                Response::error('User not found', 404);
            }
            
            error_log("✅ [AuthController] User found: " . json_encode([
                'user_id' => $user['user_id'],
                'email' => $user['email'],
                'role' => $user['role']
            ]));
            
            // Step 6: Verify user is admin
            error_log("🔐 [AuthController] Step 6: Checking user role...");
            if ($user['role'] !== 'admin') {
                error_log("❌ [AuthController] User is not admin, role: " . $user['role']);
                Response::error('Admin user not found', 404);
            }
            error_log("✅ [AuthController] User is admin");
            
            // Step 7: Verify email matches
            error_log("🔐 [AuthController] Step 7: Verifying email match...");
            error_log("🔐 [AuthController] Request email: " . $data['email']);
            error_log("🔐 [AuthController] User email: " . $user['email']);
            if ($user['email'] !== $data['email']) {
                error_log("❌ [AuthController] Email mismatch!");
                Response::error('Email mismatch', 400);
            }
            error_log("✅ [AuthController] Email matches");
            
            // Step 8: Generate JWT token
            error_log("🔐 [AuthController] Step 8: Generating JWT token...");
            $tokenPayload = [
                'user_id' => $user['user_id'],
                'email' => $user['email'],
                'role' => $user['role'],
                '2fa_verified' => true,
                'verified_at' => time()
            ];
            error_log("🔐 [AuthController] Token payload: " . json_encode($tokenPayload));
            
            $token = JWT::encode($tokenPayload);
            error_log("✅ [AuthController] JWT token generated");
            
            // Step 9: Log activity
            error_log("🔐 [AuthController] Step 9: Logging activity...");
            ActivityLog::log(
                $user['user_id'],
                'admin_2fa_completed',
                'user',
                $user['user_id'],
                ['email' => $user['email'], 'method' => 'email_otp']
            );
            error_log("✅ [AuthController] Activity logged");
            
            // Step 10: Check claim reminders
            error_log("🔐 [AuthController] Step 10: Checking claim reminders...");
            try {
                require_once __DIR__ . '/../models/Notification.php';
                Notification::checkAllClaimReminders(50);
                error_log("✅ [AuthController] Claim reminders checked");
            } catch (Exception $e) {
                error_log("⚠️ [AuthController] Claim reminder check failed: " . $e->getMessage());
            }
            
            // Step 11: Prepare response
            error_log("🔐 [AuthController] Step 11: Preparing success response...");
            unset($user['password_hash']);
            
            $responseData = [
                'token' => $token,
                'user' => $user,
                '2fa_verified' => true
            ];
            
            error_log("✅ [AuthController] Response data prepared");
            error_log("🔐 [AuthController] ========== ADMIN 2FA VERIFICATION SUCCESS ==========");
            
            Response::success($responseData, 'Admin 2FA login completed successfully');
            
        } catch (Exception $e) {
            error_log("💥 [AuthController] ========== EXCEPTION CAUGHT ==========");
            error_log("💥 [AuthController] Exception type: " . get_class($e));
            error_log("💥 [AuthController] Exception message: " . $e->getMessage());
            error_log("💥 [AuthController] Exception trace: " . $e->getTraceAsString());
            error_log("💥 [AuthController] ========== ADMIN 2FA VERIFICATION FAILED ==========");
            Response::error('2FA verification failed', 500);
        }
    }
}
