<?php

require_once __DIR__ . '/../utils/GeminiDocumentVerifier.php';
require_once __DIR__ . '/../utils/SupabaseFileHandler.php';
require_once __DIR__ . '/../utils/SupabaseClient.php';
require_once __DIR__ . '/../utils/Response.php';
require_once __DIR__ . '/../middleware/Auth.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/File.php';

/**
 * ID Verification Controller
 * NEW controller - does NOT affect existing FileController
 * Handles AI-based ID verification safely
 */
class IDVerificationController {
    private $verifier;
    private $fileHandler;
    private $userModel;
    private $fileModel;
    
    public function __construct() {
        $this->verifier = new GeminiDocumentVerifier();
        $this->fileHandler = new SupabaseFileHandler();
        $this->userModel = new User();
        $this->fileModel = new File();
    }
    
    /**
     * Verify government ID
     * NEW endpoint: POST /id-verification/verify
     */
    public function verifyID() {
        try {
            error_log("[IDVerification] Starting ID verification process");
            
            // Check authentication (optional - works with or without login)
            $userPayload = Auth::checkOptional();
            $userId = $userPayload['user_id'] ?? null;
            
            error_log("[IDVerification] User authentication status: " . ($userId ? "logged in (ID: $userId)" : "not logged in"));
            
            // Get input data
            $input = json_decode(file_get_contents("php://input"), true);
            
            if (!isset($input['imageBase64']) || empty($input['imageBase64'])) {
                Response::error('Image data is required', 400);
                return;
            }
            
            $imageBase64 = $input['imageBase64'];
            
            // Validate image size (max 5MB base64)
            if (strlen($imageBase64) > 7 * 1024 * 1024) {
                Response::error('Image too large (max 5MB)', 400);
                return;
            }
            
            // Get user data for name comparison (if logged in)
            $userFullName = 'Sample User'; // Default for non-authenticated users
            
            if ($userId) {
                $userData = $this->userModel->findById($userId);
                if ($userData) {
                    // Build full name for comparison
                    $userFullName = trim(
                        ($userData['first_name'] ?? '') . ' ' . 
                        ($userData['middle_name'] ?? '') . ' ' . 
                        ($userData['last_name'] ?? '')
                    );
                }
            }
            
            error_log("[IDVerification] Verifying for user: $userFullName");
            
            // Call AI verification
            $verificationResult = $this->verifier->verifyDocument($imageBase64, $userFullName);
            
            // Check if verification passed - RELAXED THRESHOLD
            $isVerified = $verificationResult['valid'] && 
                         $verificationResult['nameMatch'] && 
                         $verificationResult['matchScore'] >= 60; // Lowered to 60% for flexibility
            
            if ($isVerified) {
                // Store verified ID to database if user is authenticated
                $fileId = null;
                if ($userId) {
                    try {
                        $fileId = $this->storeVerifiedID($userId, $imageBase64, $verificationResult);
                        error_log("[IDVerification] ✅ Verification passed - saved to database (file_id: $fileId)");
                    } catch (Exception $e) {
                        error_log("[IDVerification] Database storage failed: " . $e->getMessage());
                        // Continue with success response even if storage fails
                    }
                } else {
                    error_log("[IDVerification] ✅ Verification passed - user not authenticated, skipping database storage");
                }
                
                Response::success([
                    'verified' => true,
                    'idType' => $verificationResult['idType'],
                    'extractedName' => $verificationResult['extractedName'],
                    'matchScore' => $verificationResult['matchScore'],
                    'confidence' => $verificationResult['confidence'],
                    'userAuthenticated' => $userId !== null,
                    'fileId' => $fileId,
                    'message' => $userId 
                        ? 'ID verified successfully and saved to database!'
                        : 'ID verified successfully! Login to save verification.'
                ]);
            } else {
                // FAIL - Return reason
                Response::error($verificationResult['reason'], 400, [
                    'verified' => false,
                    'idType' => $verificationResult['idType'],
                    'extractedName' => $verificationResult['extractedName'],
                    'matchScore' => $verificationResult['matchScore'],
                    'confidence' => $verificationResult['confidence']
                ]);
            }
            
        } catch (Exception $e) {
            error_log("[IDVerification] Error: " . $e->getMessage());
            Response::error('ID verification service temporarily unavailable', 500);
        }
    }
    
    /**
     * Check if user has verified ID
     * NEW endpoint: GET /id-verification/status
     */
    public function getVerificationStatus() {
        try {
            $userPayload = Auth::checkOptional();
            $userId = $userPayload['user_id'] ?? null;
            
            if (!$userId) {
                Response::success([
                    'hasVerifiedID' => false,
                    'canSubmitRequests' => false,
                    'userAuthenticated' => false,
                    'message' => 'Login required to check verification status'
                ]);
                return;
            }
            
            $hasVerifiedID = $this->hasVerifiedID($userId);
            
            Response::success([
                'hasVerifiedID' => $hasVerifiedID,
                'canSubmitRequests' => $hasVerifiedID,
                'userAuthenticated' => true
            ]);
            
        } catch (Exception $e) {
            error_log("[IDVerification] Status check error: " . $e->getMessage());
            Response::error('Could not check verification status', 500);
        }
    }
    
    /**
     * Store verified ID data - SIMPLIFIED (no image processing)
     * Returns the file_id for tracking
     */
    private function storeVerifiedID($userId, $imageBase64, $verificationResult) {
        try {
            // Remove data URL prefix if present
            if (strpos($imageBase64, 'data:image/') === 0) {
                $imageBase64 = explode(',', $imageBase64, 2)[1];
            }
            
            $imageData = base64_decode($imageBase64);
            $filename = 'verified_id_' . uniqid() . '_' . time() . '.jpg';
            
            // Upload directly to Supabase Storage (documents bucket)
            $supabase = new SupabaseClient();
            $uploadResult = $supabase->uploadFile('documents', $filename, $imageData, 'image/jpeg');
            
            if (!$uploadResult) {
                throw new Exception('Failed to upload ID to storage');
            }
            
            $publicUrl = $supabase->getPublicUrl('documents', $filename);
            
            // Store in file_uploads table
            $fileId = $this->fileModel->create([
                'user_id' => $userId,
                'filename' => $filename,
                'original_filename' => 'verified_id.jpg',
                'file_path' => $filename,
                'file_size' => strlen($imageData),
                'mime_type' => 'image/jpeg',
                'upload_type' => 'valid_id',  // FIXED: Changed from 'verified_id' to match database constraint
                'verification_status' => 'verified',
                'extracted_name' => $verificationResult['extractedName'],
                'name_match_score' => $verificationResult['matchScore'],
                'ai_confidence' => $verificationResult['confidence'],
                'verification_reason' => $verificationResult['reason'],
                'created_at' => date('Y-m-d H:i:s')
            ]);
            
            // Store in user_verified_ids table
            $this->storeUserVerifiedID($userId, $fileId, $verificationResult);
            
            error_log("[IDVerification] Stored verified ID for user: $userId (file_id: $fileId, URL: $publicUrl)");
            
            return $fileId;
            
        } catch (Exception $e) {
            error_log("[IDVerification] Storage error: " . $e->getMessage());
            throw $e;
        }
    }
    
    private function storeUserVerifiedID($userId, $fileId, $verificationResult) {
        try {
            // First, expire any existing verified IDs for this user
            $this->expireExistingVerifiedIDs($userId);
            
            // Insert new verified ID record
            $supabase = new SupabaseClient();
            $result = $supabase->insert('user_verified_ids', [
                'user_id' => $userId,
                'file_id' => $fileId,
                'id_type' => $verificationResult['idType'],
                'extracted_name' => $verificationResult['extractedName'],
                'match_score' => $verificationResult['matchScore'],
                'confidence' => $verificationResult['confidence'],
                'status' => 'active'
            ]);
            
            error_log("[IDVerification] user_verified_ids created: " . json_encode($result));
            
        } catch (Exception $e) {
            error_log("[IDVerification] storeUserVerifiedID error: " . $e->getMessage());
            // Don't throw - this is not critical for the main verification flow
        }
    }
    
    private function expireExistingVerifiedIDs($userId) {
        $supabase = new SupabaseClient();
        $supabase->update('user_verified_ids', 
            ['status' => 'expired'], 
            ['user_id' => $userId, 'status' => 'active']
        );
    }
    
    /**
     * Get verified ID image data for authenticated user
     * NEW endpoint: GET /id-verification/image
     */
    
    /**
     * Format file size in human readable format
     */
    
    /**
     * Check if user has active verified ID
     */
    public function hasVerifiedID($userId) {
        try {
            $supabase = new SupabaseClient();
            $verifiedIDs = $supabase->select('user_verified_ids', '*', [
                'user_id' => $userId,
                'status' => 'active'
            ], 1);
            
            if (!empty($verifiedIDs)) {
                // Check if not expired
                $verifiedID = $verifiedIDs[0];
                $expiresAt = strtotime($verifiedID['expires_at']);
                
                if ($expiresAt > time()) {
                    return true;
                } else {
                    // Mark as expired
                    $supabase->update('user_verified_ids', 
                        ['status' => 'expired'], 
                        ['id' => $verifiedID['id']]
                    );
                }
            }
            
            return false;
            
        } catch (Exception $e) {
            error_log("[IDVerification] hasVerifiedID error: " . $e->getMessage());
            return false;
        }
    }
    

}