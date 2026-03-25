<?php
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/ActivityLog.php';
require_once __DIR__ . '/../utils/Response.php';
require_once __DIR__ . '/../middleware/Auth.php';

class ResidentController {
    private $userModel;
    
    public function __construct() {
        $this->userModel = new User();
    }
    
    public function index() {
        Auth::requireAdmin();
        
        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 20;
        $offset = ($page - 1) * $limit;
        
        $filters = [
            'search' => $_GET['search'] ?? null,
            'status' => $_GET['status'] ?? null,
            'limit' => $limit,
            'offset' => $offset
        ];
        
        $residents = $this->userModel->getAll($filters);
        $total = $this->userModel->count($filters);
        
        // Remove sensitive data
        foreach ($residents as &$resident) {
            unset($resident['password_hash']);
        }
        
        $pagination = [
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'totalPages' => ceil($total / $limit)
        ];
        
        Response::success($residents, 'Residents retrieved successfully', $pagination);
    }
    
    public function show($id) {
        $authUser = Auth::check();
        
        // Allow residents to view their own profile
        if ($authUser['role'] === 'resident' && $authUser['user_id'] !== $id) {
            Response::error('Unauthorized', 403);
        }
        
        // Admins can view any profile
        if ($authUser['role'] !== 'admin' && $authUser['user_id'] !== $id) {
            Response::error('Unauthorized', 403);
        }
        
        $resident = $this->userModel->findById($id);
        
        if (!$resident) {
            Response::error('Resident not found', 404);
        }
        
        unset($resident['password_hash']);
        
        Response::success($resident);
    }
    
    public function store() {
        Auth::requireAdmin();
        
        $data = json_decode(file_get_contents("php://input"), true);
        
        // Validation - same fields as registration
        $required = ['email', 'password', 'first_name', 'last_name', 'age', 'contact', 'address', 'gender'];
        foreach ($required as $field) {
            if (!isset($data[$field]) || empty($data[$field])) {
                Response::error("Field $field is required", 400);
            }
        }
        
        // Email validation
        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            Response::error('Invalid email format', 400);
        }
        
        // Contact validation (10-11 digits - same as registration)
        if (!preg_match('/^[0-9]{10,11}$/', $data['contact'])) {
            Response::error('Contact number must be 10-11 digits', 400);
        }
        
        // Age validation
        if ($data['age'] < 1 || $data['age'] > 150) {
            Response::error('Age must be between 1 and 150', 400);
        }
        
        // Password validation
        if (strlen($data['password']) < 8) {
            Response::error('Password must be at least 8 characters', 400);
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
            
            // Step 1: Create user in Supabase Auth (same pattern as registration and admin creation)
            error_log("ResidentController: Creating user in Supabase Auth for " . $data['email']);
            
            $supabaseUrl = getenv('SUPABASE_URL');
            $supabaseServiceKey = getenv('SUPABASE_SERVICE_KEY');
            
            if (!$supabaseUrl || !$supabaseServiceKey) {
                error_log("ResidentController: Missing Supabase configuration");
                Response::error('Supabase configuration missing', 500);
            }
            
            $authData = [
                'email' => $data['email'],
                'password' => $data['password'],
                'email_confirm' => false, // Don't require email confirmation for admin-created residents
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
            
            if ($curlError) {
                error_log("ResidentController: cURL error - $curlError");
                Response::error('Network connection failed: ' . $curlError, 500);
            }
            
            if ($httpCode !== 200) {
                error_log("ResidentController: Failed to create Supabase Auth user - HTTP $httpCode: $response");
                Response::error('Failed to create user account', 500);
            }
            
            $authUser = json_decode($response, true);
            $supabaseUserId = $authUser['id'];
            
            error_log("ResidentController: Supabase Auth user created with ID: $supabaseUserId");
            
            // Step 2: Create profile in our database with Supabase user ID
            $data['user_id'] = $supabaseUserId; // Use Supabase Auth user ID
            $data['password_hash'] = password_hash($data['password'], PASSWORD_BCRYPT);
            $data['role'] = 'resident'; // Ensure role is resident
            $data['status'] = 'Active'; // Admin-created residents are automatically active
            unset($data['password']);
            
            $userId = $this->userModel->create($data);
            
            if (!$userId) {
                error_log("ResidentController: Failed to create profile in database");
                Response::error('Failed to create user profile', 500);
            }
            
            error_log("ResidentController: Profile created successfully for user $supabaseUserId");
            
            // Log resident creation activity
            $authUser = Auth::check();
            ActivityLog::log(
                $authUser['user_id'],
                'create_resident',
                'resident',
                $supabaseUserId,
                [
                    'email' => $data['email'],
                    'name' => $data['first_name'] . ' ' . $data['last_name']
                ]
            );
            
            Response::created([
                'user_id' => $supabaseUserId,
                'message' => 'Resident created successfully with login access.',
                'note' => 'Resident can now login immediately with the provided credentials.'
            ], 'Resident created successfully');
            
        } catch (Exception $e) {
            error_log("ResidentController: Exception - " . $e->getMessage());
            Response::error('Resident creation failed: ' . $e->getMessage(), 500);
        }
    }
    
    public function update($id) {
        $authUser = Auth::check();
        
        // Allow residents to update their own profile
        if ($authUser['role'] === 'resident' && $authUser['user_id'] !== $id) {
            Response::error('Unauthorized', 403);
        }
        
        // Admins can update any profile
        if ($authUser['role'] !== 'admin' && $authUser['user_id'] !== $id) {
            Response::error('Unauthorized', 403);
        }
        
        $data = json_decode(file_get_contents("php://input"), true);
        
        $resident = $this->userModel->findById($id);
        if (!$resident) {
            Response::error('Resident not found', 404);
        }
        
        // Email validation if provided
        if (isset($data['email']) && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            Response::error('Invalid email format', 400);
        }
        
        // Contact validation if provided
        if (isset($data['contact']) && !preg_match('/^09[0-9]{9}$/', $data['contact'])) {
            Response::error('Contact number must be 09 followed by 9 digits', 400);
        }
        
        // Check if email already exists for another user
        if (isset($data['email']) && $data['email'] !== $resident['email']) {
            if ($this->userModel->findByEmail($data['email'])) {
                Response::error('Email already exists', 409);
            }
        }
        
        // Residents can't change their own role or status
        if ($authUser['role'] === 'resident') {
            unset($data['role']);
            unset($data['status']);
        }
        
        // Don't allow password update through this endpoint
        unset($data['password']);
        unset($data['password_hash']);
        
        $this->userModel->update($id, $data);
        
        // Log resident update activity
        ActivityLog::log(
            $authUser['user_id'],
            'update_resident',
            'resident',
            $id,
            ['updated_fields' => array_keys($data)]
        );
        
        Response::success(['id' => $id], 'Profile updated successfully');
    }
    
    public function approve($id) {
        Auth::requireAdmin();
        
        $resident = $this->userModel->findById($id);
        if (!$resident) {
            Response::error('Resident not found', 404);
        }
        
        $this->userModel->approve($id);
        
        // Create account approval notification
        try {
            require_once __DIR__ . '/../models/Notification.php';
            Notification::createAccountNotification(
                $id,
                'account_approved'
            );
            error_log("ResidentController: Account approval notification created for user $id");
        } catch (Exception $e) {
            error_log("ResidentController: Account approval notification failed - " . $e->getMessage());
            // Don't fail the approval if notification fails
        }

        // Log resident approval activity
        $authUser = Auth::check();
        ActivityLog::log(
            $authUser['user_id'],
            'approve_resident',
            'resident',
            $id,
            ['email' => $resident['email']]
        );
        
        Response::success(null, 'Resident approved successfully');
    }
    
    public function destroy($id) {
        Auth::requireAdmin();
        
        $resident = $this->userModel->findById($id);
        if (!$resident) {
            Response::error('Resident not found', 404);
        }
        
        $this->userModel->softDelete($id);
        
        // Log resident deletion activity
        $authUser = Auth::check();
        ActivityLog::log(
            $authUser['user_id'],
            'delete_resident',
            'resident',
            $id,
            ['email' => $resident['email']]
        );
        
        Response::success(null, 'Resident moved to trash');
    }
}
