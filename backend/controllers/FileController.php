<?php

require_once __DIR__ . '/../models/File.php';
require_once __DIR__ . '/../utils/SupabaseFileHandler.php';
require_once __DIR__ . '/../utils/Response.php';
require_once __DIR__ . '/../middleware/Auth.php';

class FileController {
    private $fileModel;
    private $fileHandler;
    
    public function __construct() {
        $this->fileModel = new File();
        $this->fileHandler = new SupabaseFileHandler();
    }
    
    /**
     * Upload avatar image
     */
    public function uploadAvatar() {
        try {
            error_log("[FileController] 📸 Avatar upload started");
            
            // Check authentication
            $userId = Auth::getUserId();
            if (!$userId) {
                error_log("[FileController] ❌ Unauthorized - no user ID");
                Response::error('Unauthorized', 401);
            }
            
            error_log("[FileController] 👤 User ID: {$userId}");
            
            // Check if file was uploaded
            if (!isset($_FILES['file'])) {
                error_log("[FileController] ❌ No file in request");
                Response::error('No file uploaded', 400);
            }
            
            $file = $_FILES['file'];
            error_log("[FileController] 📁 File received: {$file['name']} ({$file['size']} bytes)");
            
            // Get current user profile to check for old avatar
            require_once __DIR__ . '/../models/User.php';
            $userModel = new User();
            $currentUser = $userModel->findById($userId);
            
            // Delete old avatar from Supabase Storage if exists
            if (!empty($currentUser['avatar_url'])) {
                error_log("[FileController] 🗑️ Found old avatar URL: {$currentUser['avatar_url']}");
                
                // Only delete if it's a Supabase URL (not local path)
                if (strpos($currentUser['avatar_url'], 'supabase.co') !== false) {
                    // Extract filename from URL
                    // URL format: https://xxx.supabase.co/storage/v1/object/public/avatars/filename.jpg
                    $urlParts = parse_url($currentUser['avatar_url']);
                    $path = $urlParts['path'];
                    // Remove /storage/v1/object/public/ prefix
                    $filePath = str_replace('/storage/v1/object/public/', '', $path);
                    $pathParts = explode('/', $filePath, 2);
                    
                    if (count($pathParts) === 2) {
                        try {
                            error_log("[FileController] 🗑️ Deleting from Supabase: {$pathParts[0]}/{$pathParts[1]}");
                            $this->fileHandler->delete($pathParts[0], $pathParts[1]);
                            error_log("[FileController] ✅ Old avatar deleted");
                        } catch (Exception $e) {
                            // Ignore delete errors (file might not exist)
                            error_log("[FileController] ⚠️ Delete failed (ignoring): " . $e->getMessage());
                        }
                    }
                } else {
                    error_log("[FileController] ⚠️ Old avatar is local path, skipping delete");
                }
            }
            
            // Upload to Supabase Storage
            error_log("[FileController] ☁️ Uploading to Supabase Storage...");
            $result = $this->fileHandler->upload($file, 'avatars');
            error_log("[FileController] ✅ Upload successful: {$result['url']}");
            
            // Update user profile with new avatar URL
            $userModel->update($userId, ['avatar_url' => $result['url']]);
            error_log("[FileController] 💾 Updated user profile with avatar URL");
            
            Response::success([
                'url' => $result['url'],
                'filename' => $result['filename']
            ], 'Avatar uploaded successfully');
            
        } catch (Exception $e) {
            error_log("[FileController] ❌ Error: {$e->getMessage()}");
            Response::error($e->getMessage(), 400);
        }
    }
    
    /**
     * Upload document
     */
    public function uploadDocument() {
        try {
            error_log("[FileController] 📄 Document upload started");
            
            // Check authentication
            $userId = Auth::getUserId();
            if (!$userId) {
                Response::error('Unauthorized', 401);
            }
            
            // Check if file was uploaded
            if (!isset($_FILES['file'])) {
                Response::error('No file uploaded', 400);
            }
            
            $file = $_FILES['file'];
            
            // Get related_id from request (optional)
            $relatedId = $_POST['related_id'] ?? null;
            
            // Upload to Supabase Storage
            $result = $this->fileHandler->upload($file, 'documents');
            error_log("[FileController] ✅ Document uploaded: {$result['url']}");
            
            // Save to database
            $fileId = $this->fileModel->create([
                'user_id' => $userId,
                'request_id' => $relatedId,
                'filename' => $result['filename'],
                'original_filename' => $result['original_filename'],
                'file_path' => $result['path'],
                'file_size' => $result['size'],
                'mime_type' => $result['mime_type'],
                'upload_type' => 'document',
                'related_id' => $relatedId
            ]);
            
            // Get the created record
            $record = $this->fileModel->findById($fileId);
            
            Response::success([
                'file' => $record,
                'url' => $result['url']
            ], 'Document uploaded successfully');
            
        } catch (Exception $e) {
            error_log("[FileController] ❌ Error: {$e->getMessage()}");
            Response::error($e->getMessage(), 400);
        }
    }
    
    /**
     * Download/view file
     */
    public function download($fileId) {
        try {
            // Check authentication
            $userId = Auth::getUserId();
            if (!$userId) {
                Response::error('Unauthorized', 401);
            }
            
            // Get file record
            $file = $this->fileModel->findById($fileId);
            if (!$file) {
                Response::error('File not found', 404);
            }
            
            // Check permissions (user can only download their own files or admin can download any)
            $userRole = Auth::getUserRole();
            if ($file['user_id'] !== $userId && $userRole !== 'admin') {
                Response::error('Forbidden', 403);
            }
            
            // Get file path
            $filePath = __DIR__ . '/../uploads/' . $file['file_path'];
            
            if (!file_exists($filePath)) {
                Response::error('File not found on server', 404);
            }
            
            // Set headers for download
            header('Content-Type: ' . $file['mime_type']);
            header('Content-Disposition: attachment; filename="' . $file['original_filename'] . '"');
            header('Content-Length: ' . filesize($filePath));
            header('Cache-Control: no-cache');
            
            // Output file
            readfile($filePath);
            exit;
            
        } catch (Exception $e) {
            Response::error($e->getMessage(), 400);
        }
    }
    
    /**
     * Delete file
     */
    public function delete($fileId) {
        try {
            // Check authentication
            $userId = Auth::getUserId();
            if (!$userId) {
                Response::error('Unauthorized', 401);
            }
            
            // Get file record
            $file = $this->fileModel->findById($fileId);
            if (!$file) {
                Response::error('File not found', 404);
            }
            
            // Check permissions
            $userRole = Auth::getUserRole();
            if ($file['user_id'] !== $userId && $userRole !== 'admin') {
                Response::error('Forbidden', 403);
            }
            
            // Delete file from Supabase Storage
            // Parse bucket and filename from path (e.g., "avatars/filename.jpg")
            $pathParts = explode('/', $file['file_path'], 2);
            if (count($pathParts) === 2) {
                $this->fileHandler->delete($pathParts[0], $pathParts[1]);
            }
            
            // Delete from database
            $this->fileModel->delete($fileId);
            
            Response::success(null, 'File deleted successfully');
            
        } catch (Exception $e) {
            Response::error($e->getMessage(), 400);
        }
    }
    
    /**
     * Get user files
     */
    public function getUserFiles() {
        try {
            // Check authentication
            $userId = Auth::getUserId();
            if (!$userId) {
                Response::error('Unauthorized', 401);
            }
            
            // Get files
            $files = $this->fileModel->getByUserId($userId);
            
            // Add Supabase URLs
            foreach ($files as &$file) {
                $file['url'] = $this->fileHandler->getPublicUrl($file['file_path']);
            }
            
            Response::success($files);
            
        } catch (Exception $e) {
            Response::error($e->getMessage(), 400);
        }
    }
}
