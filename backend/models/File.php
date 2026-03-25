<?php
require_once __DIR__ . '/../utils/SupabaseClient.php';

class File {
    private $supabase;
    private $table = 'file_uploads';
    
    public function __construct() {
        $this->supabase = new SupabaseClient();
    }
    
    /**
     * Create a new file record
     * @param array $data File data
     * @return string File ID
     */
    public function create($data) {
        try {
            error_log('[File] ========== CREATE START ==========');
            error_log('[File] Input data: ' . json_encode($data));
            
            $fileData = [
                'user_id' => $data['user_id'],
                'request_id' => $data['request_id'] ?? null,
                'filename' => $data['filename'],
                'original_filename' => $data['original_filename'],
                'file_path' => $data['file_path'],
                'file_size' => $data['file_size'],
                'mime_type' => $data['mime_type'],
                'upload_type' => $data['upload_type'],
                'related_id' => $data['related_id'] ?? null,
                // ID verification specific fields
                'verification_status' => $data['verification_status'] ?? null,
                'extracted_name' => $data['extracted_name'] ?? null,
                'name_match_score' => $data['name_match_score'] ?? null,
                'ai_confidence' => $data['ai_confidence'] ?? null,
                'verification_reason' => $data['verification_reason'] ?? null,
                'verified_at' => $data['verified_at'] ?? null
            ];
            
            error_log('[File] Prepared data for insert: ' . json_encode($fileData));
            error_log('[File] Calling SupabaseClient::insert()...');
            
            $result = $this->supabase->insert($this->table, $fileData);
            
            error_log('[File] Insert result type: ' . gettype($result));
            error_log('[File] Insert result: ' . json_encode($result));
            
            if (!empty($result) && isset($result[0]['id'])) {
                error_log('[File] ✅ Created file record with ID: ' . $result[0]['id']);
                return $result[0]['id'];
            } else {
                error_log('[File] ❌ Insert returned no ID');
                error_log('[File] Result is empty: ' . (empty($result) ? 'YES' : 'NO'));
                error_log('[File] Result has [0]: ' . (isset($result[0]) ? 'YES' : 'NO'));
                if (isset($result[0])) {
                    error_log('[File] Result[0] has id: ' . (isset($result[0]['id']) ? 'YES' : 'NO'));
                    error_log('[File] Result[0] keys: ' . json_encode(array_keys($result[0])));
                }
                return null;
            }
        } catch (Exception $e) {
            error_log('[File] ❌ Create exception: ' . $e->getMessage());
            error_log('[File] Exception file: ' . $e->getFile() . ':' . $e->getLine());
            error_log('[File] Exception trace: ' . $e->getTraceAsString());
            return null;
        }
    }
    
    /**
     * Get file by ID
     * @param string $id File ID
     * @return array|null File data
     */
    public function findById($id) {
        try {
            $files = $this->supabase->select($this->table, '*', [
                'id' => $id
            ], 1);
            
            return !empty($files) ? $files[0] : null;
        } catch (Exception $e) {
            error_log('File findById error: ' . $e->getMessage());
            return null;
        }
    }
    
    /**
     * Get files by user ID
     * @param string $userId User ID
     * @param string $uploadType Optional upload type filter
     * @return array Files
     */
    public function getByUserId($userId, $uploadType = null) {
        try {
            $filters = ['user_id' => $userId];
            
            if ($uploadType) {
                $filters['upload_type'] = $uploadType;
            }
            
            return $this->supabase->select($this->table, '*', $filters);
        } catch (Exception $e) {
            error_log('File getByUserId error: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Get files by request ID
     * @param string $requestId Request ID
     * @return array Files
     */
    public function getByRequestId($requestId) {
        try {
            return $this->supabase->select($this->table, '*', [
                'request_id' => $requestId
            ]);
        } catch (Exception $e) {
            error_log('File getByRequestId error: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Get all files with optional filters
     * @param array $filters Optional filters
     * @return array Files
     */
    public function getAll($filters = []) {
        try {
            $supabaseFilters = [];
            
            // Add filters if provided
            if (isset($filters['user_id'])) {
                $supabaseFilters['user_id'] = $filters['user_id'];
            }
            
            if (isset($filters['upload_type'])) {
                $supabaseFilters['upload_type'] = $filters['upload_type'];
            }
            
            if (isset($filters['request_id'])) {
                $supabaseFilters['request_id'] = $filters['request_id'];
            }
            
            return $this->supabase->select($this->table, '*', $supabaseFilters);
        } catch (Exception $e) {
            error_log('File getAll error: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Delete file record
     * @param string $id File ID
     * @return bool Success
     */
    public function delete($id) {
        try {
            $result = $this->supabase->delete($this->table, [
                'id' => $id
            ]);
            
            return !empty($result);
        } catch (Exception $e) {
            error_log('File delete error: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Update file record
     * @param string $id File ID
     * @param array $data Update data
     * @return bool Success
     */
    public function update($id, $data) {
        try {
            $result = $this->supabase->update($this->table, $data, [
                'id' => $id
            ]);
            
            return !empty($result);
        } catch (Exception $e) {
            error_log('File update error: ' . $e->getMessage());
            return false;
        }
    }
}