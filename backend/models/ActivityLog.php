<?php
require_once __DIR__ . '/../utils/SupabaseClient.php';

class ActivityLog {
    private $supabase;
    private $table = 'activity_logs';
    
    public function __construct() {
        // Set Philippines timezone for accurate timestamps
        date_default_timezone_set('Asia/Manila');
        $this->supabase = new SupabaseClient();
    }
    
    /**
     * Create a new activity log entry
     * 
     * @param array $data Activity log data
     * @return string|false The ID of the created log or false on failure
     */
    public function create($data) {
        try {
            $logData = [
                'user_id' => $data['user_id'],
                'action' => $data['action'],
                'entity_type' => $data['entity_type'] ?? null,
                'entity_id' => $data['entity_id'] ?? null,
                'details' => $data['details'] ?? [],
                'ip_address' => $data['ip_address'] ?? $this->getClientIP(),
                'user_agent' => $data['user_agent'] ?? $_SERVER['HTTP_USER_AGENT'] ?? null
            ];
            
            $result = $this->supabase->insert($this->table, $logData);
            
            return !empty($result) ? $result[0]['id'] : false;
        } catch (Exception $e) {
            error_log('ActivityLog create error: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Log an activity with automatic IP and user agent detection
     * 
     * @param string $userId User ID performing the action
     * @param string $action Action performed
     * @param string $entityType Type of entity affected
     * @param string|null $entityId ID of the affected entity
     * @param array|null $details Additional details
     * @return string|false The ID of the created log or false on failure
     */
    public static function log($userId, $action, $entityType, $entityId = null, $details = null) {
        // Ensure Philippines timezone for accurate logging
        date_default_timezone_set('Asia/Manila');
        $activityLog = new self();
        
        $data = [
            'user_id' => $userId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'details' => $details,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null
        ];
        
        return $activityLog->create($data);
    }
    
    /**
     * Get activity logs with filtering
     * 
     * @param array $filters Filtering options
     * @return array Array of activity logs
     */
    public function getAll($filters = []) {
        try {
            $supabaseFilters = [];
            
            // Filter by user
            if (isset($filters['user_id']) && !empty($filters['user_id'])) {
                $supabaseFilters['user_id'] = $filters['user_id'];
            }
            
            // Filter by action
            if (isset($filters['action']) && !empty($filters['action'])) {
                $supabaseFilters['action'] = $filters['action'];
            }
            
            // Filter by entity type
            if (isset($filters['entity_type']) && !empty($filters['entity_type'])) {
                $supabaseFilters['entity_type'] = $filters['entity_type'];
            }
            
            // Filter by date range (simplified for now)
            if (isset($filters['date_from']) && !empty($filters['date_from'])) {
                $supabaseFilters['created_at'] = [
                    'operator' => 'gte',
                    'value' => $filters['date_from']
                ];
            }
            
            // Apply limit (default to 50 to prevent performance issues)
            $limit = isset($filters['limit']) ? (int)$filters['limit'] : 50;
            
            // Apply offset for pagination
            $offset = isset($filters['offset']) ? (int)$filters['offset'] : 0;
            
            $logs = $this->supabase->select($this->table, '*', $supabaseFilters, $limit, 'created_at.desc', $offset);
            
            // Get unique user IDs from logs
            $userIds = array_unique(array_column($logs, 'user_id'));
            
            // Batch fetch all user details at once (much faster than N+1 queries)
            $userDetailsMap = [];
            if (!empty($userIds)) {
                try {
                    // Fetch all users in one query
                    $users = $this->supabase->select('profiles', 'user_id,first_name,last_name,email', [
                        'user_id' => ['operator' => 'in', 'value' => '(' . implode(',', $userIds) . ')']
                    ], null, null);
                    
                    // Create a map for quick lookup
                    foreach ($users as $user) {
                        $userDetailsMap[$user['user_id']] = $user;
                    }
                } catch (Exception $e) {
                    error_log('Failed to batch fetch user details: ' . $e->getMessage());
                }
            }
            
            // Attach user details to logs
            foreach ($logs as &$log) {
                if (isset($userDetailsMap[$log['user_id']])) {
                    $user = $userDetailsMap[$log['user_id']];
                    $log['first_name'] = $user['first_name'];
                    $log['last_name'] = $user['last_name'];
                    $log['email'] = $user['email'];
                }
            }
            
            return $logs;
        } catch (Exception $e) {
            error_log('ActivityLog getAll error: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Count activity logs with filtering
     * 
     * @param array $filters Filtering options
     * @return int Count of activity logs
     */
    public function count($filters = []) {
        try {
            $supabaseFilters = [];
            
            // Filter by user
            if (isset($filters['user_id']) && !empty($filters['user_id'])) {
                $supabaseFilters['user_id'] = $filters['user_id'];
            }
            
            // Filter by action
            if (isset($filters['action']) && !empty($filters['action'])) {
                $supabaseFilters['action'] = $filters['action'];
            }
            
            // Filter by entity type
            if (isset($filters['entity_type']) && !empty($filters['entity_type'])) {
                $supabaseFilters['entity_type'] = $filters['entity_type'];
            }
            
            // Filter by date range
            if (isset($filters['date_from']) && !empty($filters['date_from'])) {
                $supabaseFilters['created_at'] = [
                    'operator' => 'gte',
                    'value' => $filters['date_from']
                ];
            }
            
            // Get all matching logs (Supabase REST API doesn't have a direct count)
            $logs = $this->supabase->select($this->table, 'id', $supabaseFilters, null, null);
            
            return count($logs);
        } catch (Exception $e) {
            error_log('ActivityLog count error: ' . $e->getMessage());
            return 0;
        }
    }
    
    /**
     * Get distinct actions
     * 
     * @return array Array of distinct actions
     */
    public function getDistinctActions() {
        try {
            // Note: Supabase doesn't have a direct DISTINCT query via REST API
            // We'll get all logs and extract unique actions
            $logs = $this->supabase->select($this->table, 'action', [], null, null);
            $actions = array_unique(array_column($logs, 'action'));
            return array_values($actions);
        } catch (Exception $e) {
            error_log('ActivityLog getDistinctActions error: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Get distinct entity types
     * 
     * @return array Array of distinct entity types
     */
    public function getDistinctEntityTypes() {
        try {
            $logs = $this->supabase->select($this->table, 'entity_type', [], null, null);
            $entityTypes = array_unique(array_filter(array_column($logs, 'entity_type')));
            return array_values($entityTypes);
        } catch (Exception $e) {
            error_log('ActivityLog getDistinctEntityTypes error: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Get unique actions for filtering
     * 
     * @return array Array of unique actions
     */
    public function getUniqueActions() {
        return $this->getDistinctActions();
    }
    
    /**
     * Get unique entity types for filtering
     * 
     * @return array Array of unique entity types
     */
    public function getUniqueEntityTypes() {
        return $this->getDistinctEntityTypes();
    }

    /**
     * Get the real client IP address
     * 
     * @return string|null Client IP address
     */
    private function getClientIP() {
        // Check for various headers that might contain the real IP
        $ipHeaders = [
            'HTTP_CF_CONNECTING_IP',     // Cloudflare
            'HTTP_CLIENT_IP',            // Proxy
            'HTTP_X_FORWARDED_FOR',      // Load balancer/proxy
            'HTTP_X_FORWARDED',          // Proxy
            'HTTP_X_CLUSTER_CLIENT_IP',  // Cluster
            'HTTP_FORWARDED_FOR',        // Proxy
            'HTTP_FORWARDED',            // Proxy
            'REMOTE_ADDR'                // Standard
        ];
        
        foreach ($ipHeaders as $header) {
            if (!empty($_SERVER[$header])) {
                $ips = explode(',', $_SERVER[$header]);
                $ip = trim($ips[0]);
                
                // Validate IP address
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return $ip;
                } elseif (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }
        
        return null;
    }
}
