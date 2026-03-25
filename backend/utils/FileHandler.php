<?php

class FileHandler {
    private static $uploadDir = __DIR__ . '/../uploads/';
    
    // Allowed file types
    private static $allowedImageTypes = ['image/jpeg', 'image/png', 'image/gif'];
    private static $allowedDocumentTypes = ['application/pdf', 'image/jpeg', 'image/png'];
    
    // Max file sizes (in bytes)
    private static $maxImageSize = 5 * 1024 * 1024; // 5MB
    private static $maxDocumentSize = 10 * 1024 * 1024; // 10MB
    
    /**
     * Validate uploaded file
     */
    public static function validate($file, $type = 'image') {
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
        
        return true;
    }
    
    /**
     * Save uploaded file
     */
    public static function save($file, $uploadType = 'documents') {
        // Create upload directory if it doesn't exist
        $targetDir = self::$uploadDir . $uploadType . '/';
        if (!file_exists($targetDir)) {
            mkdir($targetDir, 0755, true);
        }
        
        // Generate unique filename
        $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $filename = uniqid() . '_' . time() . '.' . $extension;
        $targetPath = $targetDir . $filename;
        
        // Move uploaded file
        if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
            throw new Exception('Failed to save uploaded file');
        }
        
        // Optimize images after upload
        if (self::isImage($file['type'])) {
            self::optimizeImage($targetPath, $file['type']);
        }
        
        return [
            'filename' => $filename,
            'original_filename' => $file['name'],
            'file_path' => $uploadType . '/' . $filename,
            'file_size' => filesize($targetPath), // Get actual size after optimization
            'mime_type' => $file['type']
        ];
    }
    
    /**
     * Optimize uploaded images
     */
    private static function optimizeImage($filePath, $mimeType) {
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
                    return; // Skip optimization for unsupported types
            }
            
            if (!$image) {
                return; // Skip if image creation failed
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
                
                // Save optimized image
                switch ($mimeType) {
                    case 'image/jpeg':
                        imagejpeg($resized, $filePath, 85); // 85% quality
                        break;
                    case 'image/png':
                        imagepng($resized, $filePath, 8); // Compression level 8
                        break;
                    case 'image/gif':
                        imagegif($resized, $filePath);
                        break;
                }
                
                imagedestroy($resized);
            } else {
                // Just re-save with compression even if not resizing
                switch ($mimeType) {
                    case 'image/jpeg':
                        imagejpeg($image, $filePath, 85);
                        break;
                    case 'image/png':
                        imagepng($image, $filePath, 8);
                        break;
                }
            }
            
            imagedestroy($image);
        } catch (Exception $e) {
            // Log error but don't fail the upload
            error_log('Image optimization failed: ' . $e->getMessage());
        }
    }
    
    /**
     * Delete file from filesystem
     */
    public static function delete($filePath) {
        $fullPath = self::$uploadDir . $filePath;
        
        if (file_exists($fullPath)) {
            if (!unlink($fullPath)) {
                throw new Exception('Failed to delete file');
            }
            return true;
        }
        
        return false;
    }
    
    /**
     * Get file URL
     */
    public static function getUrl($filePath) {
        return '/uploads/' . $filePath;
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
     * Sanitize filename
     */
    public static function sanitizeFilename($filename) {
        // Remove any path information
        $filename = basename($filename);
        
        // Remove special characters
        $filename = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename);
        
        return $filename;
    }
    
    /**
     * Get file extension
     */
    public static function getExtension($filename) {
        return strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    }
    
    /**
     * Check if file is image
     */
    public static function isImage($mimeType) {
        return in_array($mimeType, self::$allowedImageTypes);
    }
}
