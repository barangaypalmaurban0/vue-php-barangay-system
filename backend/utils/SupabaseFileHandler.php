<?php

require_once __DIR__ . '/SupabaseClient.php';

class SupabaseFileHandler {
    private $supabase;
    
    // Allowed file types
    private static $allowedImageTypes = ['image/jpeg', 'image/png', 'image/gif'];
    private static $allowedDocumentTypes = ['application/pdf', 'image/jpeg', 'image/png'];
    
    // Max file sizes (in bytes)
    private static $maxImageSize = 5 * 1024 * 1024; // 5MB
    private static $maxDocumentSize = 10 * 1024 * 1024; // 10MB
    
    public function __construct() {
        $this->supabase = new SupabaseClient();
    }
    
    /**
     * Validate uploaded file
     */
    public static function validate($file, $type = 'image') {
        error_log('[SupabaseFileHandler] Validating file...');
        
        // Check if file was uploaded
        if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            throw new Exception('No file was uploaded');
        }
        
        // Check for upload errors
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new Exception(self::getUploadErrorMessage($file['error']));
        }
        
        // Validate file type
        $allowedTypes = $type === 'image' ? self::$allowedImageTypes : self::$allowedDocumentTypes;
        if (!in_array($file['type'], $allowedTypes)) {
            throw new Exception('Invalid file type. Allowed types: ' . implode(', ', $allowedTypes));
        }
        
        // Validate file size
        $maxSize = $type === 'image' ? self::$maxImageSize : self::$maxDocumentSize;
        if ($file['size'] > $maxSize) {
            $maxSizeMB = $maxSize / (1024 * 1024);
            throw new Exception("File size exceeds maximum allowed size of {$maxSizeMB}MB");
        }
        
        // Validate actual file type (not just MIME type)
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $actualMimeType = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        
        if (!in_array($actualMimeType, $allowedTypes)) {
            throw new Exception('File content does not match declared type');
        }
        
        error_log('[SupabaseFileHandler] ✅ File validation passed');
        return true;
    }
    
    /**
     * Upload file to Supabase Storage
     */
    public function upload($file, $bucket = 'avatars') {
        error_log("[SupabaseFileHandler] 🚀 Starting upload to bucket: {$bucket}");
        
        try {
            // Generate unique filename
            $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
            $filename = uniqid() . '_' . time() . '.' . $extension;
            
            error_log("[SupabaseFileHandler] 📝 Generated filename: {$filename}");
            
            // Read file content
            $fileContent = file_get_contents($file['tmp_name']);
            if ($fileContent === false) {
                throw new Exception('Failed to read uploaded file');
            }
            
            error_log("[SupabaseFileHandler] 📦 File size: " . strlen($fileContent) . " bytes");
            
            // Optimize image if needed (only if GD extension is available)
            if (self::isImage($file['type']) && extension_loaded('gd')) {
                error_log("[SupabaseFileHandler] 🖼️ Optimizing image...");
                $fileContent = $this->optimizeImage($file['tmp_name'], $file['type']);
            } elseif (self::isImage($file['type'])) {
                error_log("[SupabaseFileHandler] ⚠️ GD extension not available, skipping optimization");
            }
            
            // Upload to Supabase Storage
            error_log("[SupabaseFileHandler] 📤 Uploading to Supabase...");
            $result = $this->supabase->uploadFile($bucket, $filename, $fileContent, $file['type']);
            
            if (!$result) {
                throw new Exception('Failed to upload file to Supabase Storage');
            }
            
            // Get public URL
            $publicUrl = $this->supabase->getPublicUrl($bucket, $filename);
            
            error_log("[SupabaseFileHandler] ✅ Upload successful!");
            error_log("[SupabaseFileHandler] 🔗 Public URL: {$publicUrl}");
            
            return [
                'filename' => $filename,
                'original_filename' => $file['name'],
                'file_path' => $filename, // Just the filename for Supabase
                'file_size' => strlen($fileContent),
                'mime_type' => $file['type'],
                'url' => $publicUrl,
                'bucket' => $bucket
            ];
            
        } catch (Exception $e) {
            error_log("[SupabaseFileHandler] ❌ Upload failed: " . $e->getMessage());
            throw $e;
        }
    }
    
    /**
     * Optimize image before upload
     */
    private function optimizeImage($filePath, $mimeType) {
        try {
            // Load image based on type
            switch ($mimeType) {
                case 'image/jpeg':
                    $image = imagecreatefromjpeg($filePath);
                    break;
                case 'image/png':
                    $image = imagecreatefrompng($filePath);
                    break;
                case 'image/gif':
                    $image = imagecreatefromgif($filePath);
                    break;
                default:
                    return file_get_contents($filePath);
            }
            
            if (!$image) {
                return file_get_contents($filePath);
            }
            
            // Get current dimensions
            $width = imagesx($image);
            $height = imagesy($image);
            
            // Maximum dimensions
            $maxWidth = 1200;
            $maxHeight = 1200;
            
            // Calculate new dimensions if image is too large
            if ($width > $maxWidth || $height > $maxHeight) {
                $ratio = min($maxWidth / $width, $maxHeight / $height);
                $newWidth = round($width * $ratio);
                $newHeight = round($height * $ratio);
                
                // Create resized image
                $resized = imagecreatetruecolor($newWidth, $newHeight);
                
                // Preserve transparency for PNG and GIF
                if ($mimeType === 'image/png' || $mimeType === 'image/gif') {
                    imagealphablending($resized, false);
                    imagesavealpha($resized, true);
                    $transparent = imagecolorallocatealpha($resized, 255, 255, 255, 127);
                    imagefilledrectangle($resized, 0, 0, $newWidth, $newHeight, $transparent);
                }
                
                // Resample image
                imagecopyresampled($resized, $image, 0, 0, 0, 0, 
                                  $newWidth, $newHeight, $width, $height);
                
                // Save to buffer
                ob_start();
                switch ($mimeType) {
                    case 'image/jpeg':
                        imagejpeg($resized, null, 85);
                        break;
                    case 'image/png':
                        imagepng($resized, null, 8);
                        break;
                    case 'image/gif':
                        imagegif($resized, null);
                        break;
                }
                $optimized = ob_get_clean();
                
                imagedestroy($resized);
                imagedestroy($image);
                
                error_log("[SupabaseFileHandler] ✅ Image optimized: {$width}x{$height} → {$newWidth}x{$newHeight}");
                return $optimized;
            } else {
                // Just compress without resizing
                ob_start();
                switch ($mimeType) {
                    case 'image/jpeg':
                        imagejpeg($image, null, 85);
                        break;
                    case 'image/png':
                        imagepng($image, null, 8);
                        break;
                    default:
                        imagedestroy($image);
                        return file_get_contents($filePath);
                }
                $optimized = ob_get_clean();
                
                imagedestroy($image);
                
                error_log("[SupabaseFileHandler] ✅ Image compressed");
                return $optimized;
            }
        } catch (Exception $e) {
            error_log('[SupabaseFileHandler] ⚠️ Image optimization failed: ' . $e->getMessage());
            return file_get_contents($filePath);
        }
    }
    
    /**
     * Delete file from Supabase Storage
     */
    public function delete($bucket, $filename) {
        error_log("[SupabaseFileHandler] 🗑️ Deleting file: {$bucket}/{$filename}");
        
        try {
            $result = $this->supabase->deleteFile($bucket, $filename);
            error_log("[SupabaseFileHandler] ✅ File deleted successfully");
            return $result;
        } catch (Exception $e) {
            error_log("[SupabaseFileHandler] ❌ Delete failed: " . $e->getMessage());
            throw $e;
        }
    }
    
    /**
     * Get public URL for file
     */
    public function getPublicUrl($bucket, $filename) {
        return $this->supabase->getPublicUrl($bucket, $filename);
    }
    
    /**
     * Get upload error message
     */
    private static function getUploadErrorMessage($errorCode) {
        switch ($errorCode) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                return 'File size exceeds maximum allowed size';
            case UPLOAD_ERR_PARTIAL:
                return 'File was only partially uploaded';
            case UPLOAD_ERR_NO_FILE:
                return 'No file was uploaded';
            case UPLOAD_ERR_NO_TMP_DIR:
                return 'Missing temporary folder';
            case UPLOAD_ERR_CANT_WRITE:
                return 'Failed to write file to disk';
            case UPLOAD_ERR_EXTENSION:
                return 'File upload stopped by extension';
            default:
                return 'Unknown upload error';
        }
    }
    
    /**
     * Check if file is image
     */
    public static function isImage($mimeType) {
        return in_array($mimeType, self::$allowedImageTypes);
    }
}
