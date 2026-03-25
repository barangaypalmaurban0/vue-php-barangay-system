<?php
class SupabaseClient {
    private $url;
    private $serviceKey;
    private $anonKey;
    
    public function __construct() {
        $this->validateAndLoadEnvironmentConfig();
    }
    
    /**
     * Validate and load Supabase configuration from environment variables
     */
    private function validateAndLoadEnvironmentConfig() {
        $this->url = $_ENV['SUPABASE_URL'] ?? null;
        $this->serviceKey = $_ENV['SUPABASE_SERVICE_KEY'] ?? null;
        $this->anonKey = $_ENV['SUPABASE_ANON_KEY'] ?? null;
        
        // Validate required environment variables
        $missing = [];
        if (empty($this->url)) {
            $missing[] = 'SUPABASE_URL';
        }
        if (empty($this->serviceKey)) {
            $missing[] = 'SUPABASE_SERVICE_KEY';
        }
        if (empty($this->anonKey)) {
            $missing[] = 'SUPABASE_ANON_KEY';
        }
        
        if (!empty($missing)) {
            $missingVars = implode(', ', $missing);
            error_log("Missing required Supabase environment variables: {$missingVars}");
            throw new Exception("Missing required environment variables: {$missingVars}");
        }
        
        // Validate URL format
        if (!filter_var($this->url, FILTER_VALIDATE_URL)) {
            throw new Exception('SUPABASE_URL must be a valid URL');
        }
        
        error_log('Supabase client configuration loaded from environment variables');
    }
    
    public function select($table, $columns = '*', $filters = [], $limit = null, $order = null, $offset = null) {
        $url = "{$this->url}/rest/v1/{$table}?select={$columns}";
        
        // Add filters
        foreach ($filters as $key => $value) {
            if (is_array($value)) {
                $operator = $value['operator'] ?? 'eq';
                $val = $value['value'];
                $url .= "&{$key}={$operator}." . urlencode($val);
            } else {
                $url .= "&{$key}=eq." . urlencode($value);
            }
        }
        
        // Add ordering (e.g., 'created_at.desc' or 'name.asc')
        if ($order) {
            $url .= "&order={$order}";
        }
        
        // Add limit
        if ($limit) {
            $url .= "&limit={$limit}";
        }
        
        // Add offset for pagination
        if ($offset !== null && $offset > 0) {
            $url .= "&offset={$offset}";
        }
        
        return $this->makeRequest('GET', $url);
    }
    
    public function insert($table, $data) {
        error_log("[SupabaseClient] ========== INSERT START ==========");
        error_log("[SupabaseClient] Table: $table");
        error_log("[SupabaseClient] Data: " . json_encode($data));
        
        $url = "{$this->url}/rest/v1/{$table}?select=*";
        error_log("[SupabaseClient] URL: $url");
        
        $result = $this->makeRequest('POST', $url, $data);
        
        error_log("[SupabaseClient] Result type: " . gettype($result));
        error_log("[SupabaseClient] Result: " . json_encode($result));
        error_log("[SupabaseClient] ========== INSERT END ==========");
        
        return $result;
    }
    
    public function update($table, $data, $filters = []) {
        $url = "{$this->url}/rest/v1/{$table}";
        
        // Add filters
        $filterParams = [];
        foreach ($filters as $key => $value) {
            if (is_array($value)) {
                $operator = $value['operator'] ?? 'eq';
                $val = $value['value'];
                $filterParams[] = "{$key}={$operator}." . urlencode($val);
            } else {
                $filterParams[] = "{$key}=eq." . urlencode($value);
            }
        }
        
        if (!empty($filterParams)) {
            $url .= '?' . implode('&', $filterParams);
        }
        
        return $this->makeRequest('PATCH', $url, $data);
    }
    
    public function delete($table, $filters = []) {
        $url = "{$this->url}/rest/v1/{$table}";
        
        // Add filters
        $filterParams = [];
        foreach ($filters as $key => $value) {
            if (is_array($value)) {
                $operator = $value['operator'] ?? 'eq';
                $val = $value['value'];
                $filterParams[] = "{$key}={$operator}." . urlencode($val);
            } else {
                $filterParams[] = "{$key}=eq." . urlencode($value);
            }
        }
        
        if (!empty($filterParams)) {
            $url .= '?' . implode('&', $filterParams);
        }
        
        return $this->makeRequest('DELETE', $url);
    }
    
    private function makeRequest($method, $url, $data = null, $retryCount = 0) {
        $maxRetries = 3;
        
        $headers = [
            "apikey: {$this->serviceKey}",
            "Authorization: Bearer {$this->serviceKey}",
            'Content-Type: application/json',
            'Prefer: return=representation'
        ];
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30); // Increased from 15 to 30 seconds
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10); // Increased from 5 to 10 seconds
        curl_setopt($ch, CURLOPT_FORBID_REUSE, false); // Allow connection reuse
        curl_setopt($ch, CURLOPT_FRESH_CONNECT, false); // Reuse existing connections
        
        if ($data && in_array($method, ['POST', 'PATCH', 'PUT'])) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        }
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        
        // Note: curl_close() is deprecated in PHP 8.5+
        // PHP automatically closes cURL handles when they go out of scope
        // Keeping it for PHP < 8.5 compatibility
        if (PHP_VERSION_ID < 80500) {
            curl_close($ch);
        }
        
        if ($error) {
            // Retry on timeout errors
            if (strpos($error, 'timed out') !== false && $retryCount < $maxRetries) {
                error_log("[SupabaseClient] ⏱️ Timeout on attempt " . ($retryCount + 1) . " of $maxRetries, retrying...");
                sleep(1); // Wait 1 second before retry
                return $this->makeRequest($method, $url, $data, $retryCount + 1);
            }
            
            error_log("Supabase request error: {$error}");
            throw new Exception("Curl error: {$error}");
        }
        
        if ($httpCode >= 400) {
            // Retry on 5xx server errors
            if ($httpCode >= 500 && $retryCount < $maxRetries) {
                error_log("[SupabaseClient] 🔄 Server error $httpCode on attempt " . ($retryCount + 1) . " of $maxRetries, retrying...");
                sleep(1);
                return $this->makeRequest($method, $url, $data, $retryCount + 1);
            }
            
            $errorData = json_decode($response, true);
            $message = $errorData['message'] ?? "HTTP Error {$httpCode}";
            error_log("Supabase API error: {$message} (HTTP {$httpCode})");
            throw new Exception($message, $httpCode);
        }
        
        if ($retryCount > 0) {
            error_log("[SupabaseClient] ✅ Request succeeded on attempt " . ($retryCount + 1));
        }
        
        return json_decode($response, true);
    }
    
    /**
     * Get configuration status for debugging (without sensitive data)
     */
    public function getConfigStatus() {
        return [
            'url_set' => !empty($this->url),
            'service_key_set' => !empty($this->serviceKey),
            'anon_key_set' => !empty($this->anonKey),
            'url_domain' => $this->url ? parse_url($this->url, PHP_URL_HOST) : null
        ];
    }
    
    /**
     * Upload file to Supabase Storage
     */
    public function uploadFile($bucket, $filename, $fileContent, $contentType) {
        error_log("[SupabaseClient] 📤 Uploading to storage: {$bucket}/{$filename}");
        
        $url = "{$this->url}/storage/v1/object/{$bucket}/{$filename}";
        
        $headers = [
            "apikey: {$this->serviceKey}",
            "Authorization: Bearer {$this->serviceKey}",
            "Content-Type: {$contentType}",
            'x-upsert: true' // Overwrite if exists
        ];
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
        curl_setopt($ch, CURLOPT_POSTFIELDS, $fileContent);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            error_log("[SupabaseClient] ❌ cURL error: {$error}");
            throw new Exception("Storage upload failed: {$error}");
        }
        
        if ($httpCode !== 200 && $httpCode !== 201) {
            error_log("[SupabaseClient] ❌ HTTP {$httpCode}: {$response}");
            throw new Exception("Storage upload failed with HTTP {$httpCode}: {$response}");
        }
        
        error_log("[SupabaseClient] ✅ Upload successful");
        return json_decode($response, true);
    }
    
    /**
     * Delete file from Supabase Storage
     */
    public function deleteFile($bucket, $filename) {
        error_log("[SupabaseClient] 🗑️ Deleting from storage: {$bucket}/{$filename}");
        
        $url = "{$this->url}/storage/v1/object/{$bucket}/{$filename}";
        
        $headers = [
            "apikey: {$this->serviceKey}",
            "Authorization: Bearer {$this->serviceKey}"
        ];
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            error_log("[SupabaseClient] ❌ cURL error: {$error}");
            throw new Exception("Storage delete failed: {$error}");
        }
        
        if ($httpCode !== 200 && $httpCode !== 204) {
            error_log("[SupabaseClient] ❌ HTTP {$httpCode}: {$response}");
            throw new Exception("Storage delete failed with HTTP {$httpCode}");
        }
        
        error_log("[SupabaseClient] ✅ Delete successful");
        return true;
    }
    
    /**
     * Get public URL for file in Supabase Storage
     */
    public function getPublicUrl($bucket, $filename) {
        $url = "{$this->url}/storage/v1/object/public/{$bucket}/{$filename}";
        error_log("[SupabaseClient] 🔗 Public URL: {$url}");
        return $url;
    }
}
