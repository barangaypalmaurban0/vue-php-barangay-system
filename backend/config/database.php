<?php
class Database {
    private $supabase_url;
    private $supabase_anon_key;
    private $supabase_service_key;
    private $host;
    private $db_name;
    private $username;
    private $password;
    private $port;
    private $conn;
    
    public function __construct() {
        // Load all configuration from environment variables with validation
        $this->validateAndLoadEnvironmentConfig();
    }
    
    /**
     * Validate and load all database configuration from environment variables
     */
    private function validateAndLoadEnvironmentConfig() {
        // Supabase Configuration - Required
        $this->supabase_url = $_ENV['SUPABASE_URL'] ?? null;
        $this->supabase_anon_key = $_ENV['SUPABASE_ANON_KEY'] ?? null;
        $this->supabase_service_key = $_ENV['SUPABASE_SERVICE_KEY'] ?? null;
        
        if (empty($this->supabase_url)) {
            throw new Exception('SUPABASE_URL environment variable is required');
        }
        
        if (empty($this->supabase_anon_key)) {
            throw new Exception('SUPABASE_ANON_KEY environment variable is required');
        }
        
        if (empty($this->supabase_service_key)) {
            throw new Exception('SUPABASE_SERVICE_KEY environment variable is required');
        }
        
        // PostgreSQL Configuration - Optional (for direct database access)
        $this->host = $_ENV['DB_HOST'] ?? 'localhost';
        $this->db_name = $_ENV['DB_NAME'] ?? 'barangay_system';
        $this->username = $_ENV['DB_USER'] ?? 'postgres';
        $this->password = $_ENV['DB_PASSWORD'] ?? null;
        $this->port = $_ENV['DB_PORT'] ?? '5432';
        
        // Log configuration status
        error_log('Database configuration loaded from environment variables');
    }
    
    // Get Supabase REST API URL
    public function getSupabaseUrl() {
        return $this->supabase_url;
    }
    
    // Get Supabase Anon Key (for client-side)
    public function getSupabaseAnonKey() {
        return $this->supabase_anon_key;
    }
    
    // Get Supabase Service Key (for server-side admin operations)
    public function getSupabaseServiceKey() {
        return $this->supabase_service_key;
    }
    
    // Traditional PDO Connection (for direct database access if needed)
    public function getConnection() {
        if ($this->conn !== null) {
            return $this->conn;
        }
        
        if (empty($this->password)) {
            throw new Exception('DB_PASSWORD environment variable is required for direct database connections');
        }
        
        try {
            $dsn = "pgsql:host={$this->host};port={$this->port};dbname={$this->db_name}";
            $this->conn = new PDO($dsn, $this->username, $this->password);
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            
            error_log('Direct database connection established successfully');
        } catch(PDOException $e) {
            error_log("Database connection error: " . $e->getMessage());
            throw new Exception("Database connection failed: " . $e->getMessage());
        }
        
        return $this->conn;
    }
    
    /**
     * Get database configuration for debugging (without sensitive data)
     */
    public function getConfigStatus() {
        return [
            'supabase_url_set' => !empty($this->supabase_url),
            'supabase_anon_key_set' => !empty($this->supabase_anon_key),
            'supabase_service_key_set' => !empty($this->supabase_service_key),
            'db_host' => $this->host,
            'db_name' => $this->db_name,
            'db_user' => $this->username,
            'db_password_set' => !empty($this->password),
            'db_port' => $this->port
        ];
    }
}
