<?php
require_once __DIR__ . '/../utils/SupabaseClient.php';

class User {
    private $supabase;
    private $table = 'profiles';
    
    public function __construct() {
        $this->supabase = new SupabaseClient();
    }
    
    public function findByEmail($email) {
        try {
            // First get the profile
            $profiles = $this->supabase->select($this->table, '*', [
                'email' => $email,
                'deleted_at' => ['operator' => 'is', 'value' => 'null']
            ], 1, null);
            
            if (empty($profiles)) {
                return null;
            }
            
            $profile = $profiles[0];
            
            // Get the user role
            $roles = $this->supabase->select('user_roles', 'role', [
                'user_id' => $profile['user_id']
            ], 1, null);
            
            $profile['role'] = !empty($roles) ? $roles[0]['role'] : 'resident';
            
            return $profile;
        } catch (Exception $e) {
            error_log('User findByEmail error: ' . $e->getMessage());
            return null;
        }
    }
    
    public function findById($userId) {
        try {
            // First get the profile
            $profiles = $this->supabase->select($this->table, '*', [
                'user_id' => $userId,
                'deleted_at' => ['operator' => 'is', 'value' => 'null']
            ], 1, null);
            
            if (empty($profiles)) {
                return null;
            }
            
            $profile = $profiles[0];
            
            // Get the user role
            $roles = $this->supabase->select('user_roles', 'role', [
                'user_id' => $profile['user_id']
            ], 1, null);
            
            $profile['role'] = !empty($roles) ? $roles[0]['role'] : 'resident';
            
            return $profile;
        } catch (Exception $e) {
            error_log('User findById error: ' . $e->getMessage());
            return null;
        }
    }
    
    public function create($data) {
        try {
            $profileData = [
                'email' => $data['email'],
                'password_hash' => $data['password_hash'],
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'middle_name' => $data['middle_name'] ?? null,
                'age' => $data['age'],
                'address' => $data['address'],
                'contact' => $data['contact'],
                'status' => $data['status'] ?? 'Pending Approval'
            ];
            
            // If user_id is provided (from Supabase Auth), use it
            if (isset($data['user_id'])) {
                $profileData['user_id'] = $data['user_id'];
            }
            
            $result = $this->supabase->insert($this->table, $profileData);
            
            if (empty($result)) {
                return null;
            }
            
            $userId = $result[0]['user_id'];
            
            // Don't assign default role if user_id was provided (admin creation case)
            if (!isset($data['user_id'])) {
                // Assign default role for regular registration
                $this->supabase->insert('user_roles', [
                    'user_id' => $userId,
                    'role' => 'resident'
                ]);
            }
            
            return $userId;
        } catch (Exception $e) {
            error_log('User create error: ' . $e->getMessage());
            return null;
        }
    }
    
    public function update($userId, $data) {
        try {
            $result = $this->supabase->update($this->table, $data, [
                'user_id' => $userId
            ]);
            
            return !empty($result);
        } catch (Exception $e) {
            error_log('User update error: ' . $e->getMessage());
            return false;
        }
    }
    
    public function approve($userId) {
        try {
            $result = $this->supabase->update($this->table, [
                'status' => 'Active'
            ], [
                'user_id' => $userId
            ]);
            
            return !empty($result);
        } catch (Exception $e) {
            error_log('User approve error: ' . $e->getMessage());
            return false;
        }
    }
    
    public function softDelete($userId) {
        try {
            $result = $this->supabase->update($this->table, [
                'deleted_at' => date('Y-m-d H:i:s')
            ], [
                'user_id' => $userId
            ]);
            
            return !empty($result);
        } catch (Exception $e) {
            error_log('User delete error: ' . $e->getMessage());
            return false;
        }
    }
    
    public function getAll($filters = []) {
        try {
            error_log('[User Model] getAll called with filters: ' . json_encode($filters));
            $startTime = microtime(true);
            
            $supabaseFilters = ['deleted_at' => ['operator' => 'is', 'value' => 'null']];
            
            // Add additional filters
            if (isset($filters['status']) && !empty($filters['status'])) {
                $supabaseFilters['status'] = $filters['status'];
            }
            
            $profiles = $this->supabase->select(
                $this->table, 
                '*', 
                $supabaseFilters, 
                null, 
                'created_at.desc' // Order by created_at descending (newest first)
            );
            
            $fetchTime = round((microtime(true) - $startTime) * 1000, 2);
            error_log("[User Model] Fetched " . count($profiles) . " profiles in {$fetchTime}ms");
            
            if (empty($profiles)) {
                error_log('[User Model] No profiles found');
                return [];
            }
            
            // Fetch ALL roles in ONE query (much faster!)
            $rolesFetchStart = microtime(true);
            $allRoles = $this->supabase->select('user_roles', 'user_id,role', [], null, null);
            
            // Create a map of user_id => role for fast lookup
            $rolesMap = [];
            foreach ($allRoles as $roleRow) {
                $rolesMap[$roleRow['user_id']] = $roleRow['role'];
            }
            
            $rolesFetchTime = round((microtime(true) - $rolesFetchStart) * 1000, 2);
            error_log("[User Model] Fetched " . count($allRoles) . " roles in {$rolesFetchTime}ms");
            
            // Assign roles to profiles
            foreach ($profiles as &$profile) {
                $profile['role'] = $rolesMap[$profile['user_id']] ?? 'resident';
            }
            
            $totalTime = round((microtime(true) - $startTime) * 1000, 2);
            error_log("[User Model] ✅ Total getAll time: {$totalTime}ms for " . count($profiles) . " profiles");
            
            return $profiles;
        } catch (Exception $e) {
            error_log('[User Model] ❌ getAll error: ' . $e->getMessage());
            return [];
        }
    }
    
    public function count($filters = []) {
        try {
            $profiles = $this->getAll($filters);
            return count($profiles);
        } catch (Exception $e) {
            error_log('User count error: ' . $e->getMessage());
            return 0;
        }
    }
    
    /**
     * Get count of residents (users with resident role)
     */
    public static function getResidentCount() {
        try {
            $user = new self();
            $profiles = $user->getAll();
            
            $residentCount = 0;
            foreach ($profiles as $profile) {
                if ($profile['role'] === 'resident') {
                    $residentCount++;
                }
            }
            
            return $residentCount;
        } catch (Exception $e) {
            error_log('User getResidentCount error: ' . $e->getMessage());
            return 0;
        }
    }
    
    /**
     * Add a role to a user
     */
    public function addRole($userId, $role) {
        try {
            // Check if role already exists
            $existingRole = $this->supabase->select('user_roles', 'role', [
                'user_id' => $userId,
                'role' => $role
            ], 1, null);
            
            if (!empty($existingRole)) {
                return true; // Role already exists
            }
            
            // Insert new role
            $result = $this->supabase->insert('user_roles', [
                'user_id' => $userId,
                'role' => $role
            ]);
            
            return !empty($result);
        } catch (Exception $e) {
            error_log('User addRole error: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get count of admin users
     */
    public function getAdminCount() {
        try {
            $adminRoles = $this->supabase->select('user_roles', 'user_id', [
                'role' => 'admin'
            ], null, null);
            
            return count($adminRoles);
        } catch (Exception $e) {
            error_log('User getAdminCount error: ' . $e->getMessage());
            return 0;
        }
    }
    
    /**
     * Get all admin users
     */
    public function getAdmins() {
        try {
            // Get all admin roles
            $adminRoles = $this->supabase->select('user_roles', 'user_id', [
                'role' => 'admin'
            ], null, null);
            
            if (empty($adminRoles)) {
                return [];
            }
            
            $adminUserIds = array_column($adminRoles, 'user_id');
            
            // Get profiles for admin users
            $admins = [];
            foreach ($adminUserIds as $userId) {
                $profile = $this->findById($userId);
                if ($profile) {
                    $admins[] = $profile;
                }
            }
            
            return $admins;
        } catch (Exception $e) {
            error_log('User getAdmins error: ' . $e->getMessage());
            return [];
        }
    }
}