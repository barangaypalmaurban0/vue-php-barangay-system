<?php
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/ActivityLog.php';
require_once __DIR__ . '/../utils/Response.php';
require_once __DIR__ . '/../middleware/Auth.php';

class AdminController {
    private $userModel;
    
    public function __construct() {
        $this->userModel = new User();
    }
    
    /**
     * Create a new admin user
     */
    public function createAdmin() {
        Auth::requireAdmin();
        
        $data = json_decode(file_get_contents("php://input"), true);
        
        // Validation
        $required = ['email', 'password', 'first_name', 'last_name', 'contact', 'address'];
        foreach ($required as $field) {
            if (!isset($data[$field]) || empty($data[$field])) {
                Response::error("Field $field is required", 400);
            }
        }
        
        // Email validation
        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            Response::error('Invalid email format', 400);
        }
        
        // Contact validation
        if (!preg_match('/^09[0-9]{9}$/', $data['contact'])) {
            Response::error('Contact number must be 09 followed by 9 digits', 400);
        }
        
        // Password validation
        if (strlen($data['password']) < 6) {
            Response::error('Password must be at least 6 characters', 400);
        }
        
        // Check if email already exists
        if ($this->userModel->findByEmail($data['email'])) {
            Response::error('Email already exists', 409);
        }
        
        try {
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
            $supabaseServiceKey = getenv('SUPABASE_SERVICE_KEY');
            
            if (!$supabaseUrl || !$supabaseServiceKey) {
                Response::error('Supabase configuration missing', 500);
            }
            
            // Step 1: Create user in Supabase Auth
            $authData = [
                'email' => $data['email'],
                'password' => $data['password'],
                'email_confirm' => true, // Auto-confirm admin users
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
            curl_close($ch);

            if ($httpCode !== 200) {
                error_log("Supabase Auth creation failed: HTTP $httpCode - $response");
                Response::error('Failed to create admin account', 500);
            }

            $authUser = json_decode($response, true);
            $supabaseUserId = $authUser['id'];
            
            // Step 2: Create profile in database
            $profileData = [
                'user_id' => $supabaseUserId,
                'email' => $data['email'],
                'password_hash' => password_hash($data['password'], PASSWORD_BCRYPT),
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'middle_name' => $data['middle_name'] ?? '',
                'age' => $data['age'] ?? 30,
                'address' => $data['address'],
                'contact' => $data['contact'],
                'status' => 'Active'
            ];
            
            $userId = $this->userModel->create($profileData);
            
            if (!$userId) {
                Response::error('Failed to create admin profile', 500);
            }
            
            // Step 3: Add admin role
            $this->userModel->addRole($supabaseUserId, 'admin');
            
            // Log admin creation activity
            $authUser = Auth::check();
            ActivityLog::log(
                $authUser['user_id'],
                'create_admin',
                'user',
                $supabaseUserId,
                [
                    'email' => $data['email'],
                    'name' => $data['first_name'] . ' ' . $data['last_name']
                ]
            );
            
            Response::created([
                'user_id' => $supabaseUserId,
                'email' => $data['email'],
                'name' => $data['first_name'] . ' ' . $data['last_name']
            ], 'Admin created successfully');
            
        } catch (Exception $e) {
            error_log("Admin creation error: " . $e->getMessage());
            Response::error('Failed to create admin: ' . $e->getMessage(), 500);
        }
    }
    
    /**
     * Get list of all admins
     */
    public function index() {
        Auth::requireAdmin();
        
        try {
            // Get all users with admin role
            $admins = $this->userModel->getAdmins();
            
            // Remove sensitive data
            foreach ($admins as &$admin) {
                unset($admin['password_hash']);
            }
            
            Response::success($admins, 'Admins retrieved successfully');
            
        } catch (Exception $e) {
            error_log("Get admins error: " . $e->getMessage());
            Response::error('Failed to retrieve admins', 500);
        }
    }
}
?>