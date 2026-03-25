<?php
/**
 * Database Migration Runner
 * 
 * This script applies database migrations in order.
 * Usage: php migrate.php [migration_file]
 * 
 * If no migration file is specified, it will apply all pending migrations.
 */

require_once __DIR__ . '/../config/database.php';

class MigrationRunner {
    private $db;
    private $migrationsPath;
    
    public function __construct($db) {
        $this->db = $db;
        $this->migrationsPath = __DIR__ . '/migrations/';
    }
    
    /**
     * Create migrations tracking table if it doesn't exist
     */
    private function ensureMigrationsTable() {
        $sql = "
            CREATE TABLE IF NOT EXISTS migrations (
                id SERIAL PRIMARY KEY,
                migration_name VARCHAR(255) UNIQUE NOT NULL,
                applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ";
        
        try {
            $this->db->exec($sql);
            echo "✓ Migrations table ready\n";
        } catch (PDOException $e) {
            die("Error creating migrations table: " . $e->getMessage() . "\n");
        }
    }
    
    /**
     * Get list of applied migrations
     */
    private function getAppliedMigrations() {
        try {
            $stmt = $this->db->query("SELECT migration_name FROM migrations ORDER BY id");
            return $stmt->fetchAll(PDO::FETCH_COLUMN);
        } catch (PDOException $e) {
            return [];
        }
    }
    
    /**
     * Get list of migration files
     */
    private function getMigrationFiles() {
        if (!is_dir($this->migrationsPath)) {
            return [];
        }
        
        $files = scandir($this->migrationsPath);
        $migrations = [];
        
        foreach ($files as $file) {
            if (preg_match('/^\d+_.*\.sql$/', $file)) {
                $migrations[] = $file;
            }
        }
        
        sort($migrations);
        return $migrations;
    }
    
    /**
     * Apply a single migration
     */
    private function applyMigration($filename) {
        $filepath = $this->migrationsPath . $filename;
        
        if (!file_exists($filepath)) {
            echo "✗ Migration file not found: $filename\n";
            return false;
        }
        
        $sql = file_get_contents($filepath);
        
        try {
            $this->db->beginTransaction();
            
            // Execute the migration SQL
            $this->db->exec($sql);
            
            // Record the migration
            $stmt = $this->db->prepare("INSERT INTO migrations (migration_name) VALUES (?)");
            $stmt->execute([$filename]);
            
            $this->db->commit();
            
            echo "✓ Applied migration: $filename\n";
            return true;
        } catch (PDOException $e) {
            $this->db->rollBack();
            echo "✗ Error applying migration $filename: " . $e->getMessage() . "\n";
            return false;
        }
    }
    
    /**
     * Run all pending migrations
     */
    public function runAll() {
        $this->ensureMigrationsTable();
        
        $applied = $this->getAppliedMigrations();
        $available = $this->getMigrationFiles();
        
        $pending = array_diff($available, $applied);
        
        if (empty($pending)) {
            echo "✓ No pending migrations\n";
            return;
        }
        
        echo "Found " . count($pending) . " pending migration(s)\n\n";
        
        foreach ($pending as $migration) {
            if (!$this->applyMigration($migration)) {
                echo "\n✗ Migration failed. Stopping.\n";
                return;
            }
        }
        
        echo "\n✓ All migrations applied successfully\n";
    }
    
    /**
     * Run a specific migration
     */
    public function runOne($filename) {
        $this->ensureMigrationsTable();
        
        $applied = $this->getAppliedMigrations();
        
        if (in_array($filename, $applied)) {
            echo "✓ Migration already applied: $filename\n";
            return;
        }
        
        $this->applyMigration($filename);
    }
    
    /**
     * List all migrations and their status
     */
    public function listMigrations() {
        $this->ensureMigrationsTable();
        
        $applied = $this->getAppliedMigrations();
        $available = $this->getMigrationFiles();
        
        echo "Migration Status:\n";
        echo str_repeat("-", 60) . "\n";
        
        foreach ($available as $migration) {
            $status = in_array($migration, $applied) ? "✓ Applied" : "○ Pending";
            echo "$status  $migration\n";
        }
        
        echo str_repeat("-", 60) . "\n";
        echo "Total: " . count($available) . " migrations\n";
        echo "Applied: " . count($applied) . "\n";
        echo "Pending: " . (count($available) - count($applied)) . "\n";
    }
}

// Main execution
if (php_sapi_name() !== 'cli') {
    die("This script must be run from the command line\n");
}

try {
    $db = Database::getInstance()->getConnection();
    $runner = new MigrationRunner($db);
    
    if ($argc > 1) {
        $command = $argv[1];
        
        switch ($command) {
            case 'list':
                $runner->listMigrations();
                break;
            case 'run':
                if (isset($argv[2])) {
                    $runner->runOne($argv[2]);
                } else {
                    $runner->runAll();
                }
                break;
            default:
                echo "Usage:\n";
                echo "  php migrate.php list              - List all migrations\n";
                echo "  php migrate.php run               - Run all pending migrations\n";
                echo "  php migrate.php run <filename>    - Run specific migration\n";
        }
    } else {
        $runner->runAll();
    }
} catch (Exception $e) {
    die("Error: " . $e->getMessage() . "\n");
}
