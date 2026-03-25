<?php

require_once __DIR__ . '/../middleware/Auth.php';
require_once __DIR__ . '/../models/Request.php';
require_once __DIR__ . '/../utils/Response.php';

class ClaimController {
    private $requestModel;
    
    public function __construct() {
        $this->requestModel = new Request();
    }
    
    /**
     * Mark request as claimed at barangay hall
     * POST /claims/:id/mark-claimed
     */
    public function markAsClaimed($id) {
        error_log("🎯 [CLAIM] markAsClaimed called with ID: $id");
        
        try {
            $authUser = Auth::requireAdmin();
            error_log("✅ [CLAIM] Admin authentication successful: " . json_encode($authUser));
        } catch (Exception $e) {
            error_log("❌ [CLAIM] Admin authentication failed: " . $e->getMessage());
            Response::error('Authentication required', 401);
            return;
        }
        
        error_log("🔍 [CLAIM] Finding request by ID: $id");
        $request = $this->requestModel->findById($id);
        
        if (!$request) {
            error_log("❌ [CLAIM] Request not found: $id");
            Response::error('Request not found', 404);
            return;
        }
        
        error_log("✅ [CLAIM] Request found: " . json_encode([
            'id' => $request['id'],
            'status' => $request['status'],
            'claim_status' => $request['claim_status'] ?? 'null',
            'resident_id' => $request['resident_id'],
            'certificate_type' => $request['certificate_type']
        ]));
        
        if ($request['status'] !== 'Approved') {
            error_log("❌ [CLAIM] Request status is not Approved: " . $request['status']);
            Response::error('Only approved requests can be marked as claimed', 400);
            return;
        }
        
        if ($request['claim_status'] === 'claimed') {
            error_log("❌ [CLAIM] Request already claimed");
            Response::error('Request already marked as claimed', 400);
            return;
        }
        
        error_log("🔄 [CLAIM] Calling requestModel->markAsClaimed($id)");
        $result = $this->requestModel->markAsClaimed($id);
        
        error_log("📊 [CLAIM] markAsClaimed result: " . ($result ? 'SUCCESS' : 'FAILED'));
        
        if (!$result) {
            error_log("❌ [CLAIM] Failed to mark request as claimed in database");
            Response::error('Failed to mark request as claimed', 500);
            return;
        }
        
        // Verify the update
        error_log("🔍 [CLAIM] Verifying update by re-fetching request");
        $updatedRequest = $this->requestModel->findById($id);
        
        if ($updatedRequest) {
            error_log("✅ [CLAIM] Updated request verification: " . json_encode([
                'id' => $updatedRequest['id'],
                'claim_status' => $updatedRequest['claim_status'] ?? 'null',
                'claimed_at' => $updatedRequest['claimed_at'] ?? 'null'
            ]));
        } else {
            error_log("❌ [CLAIM] Could not re-fetch request for verification");
        }
        
        // Simple activity logging to error log (no external ActivityLog class needed)
        error_log("📝 [CLAIM] Activity: User {$authUser['user_id']} marked request $id as claimed");
        
        error_log("🎉 [CLAIM] Sending success response");
        Response::success(null, 'Request marked as claimed successfully');
    }
    
    /**
     * Get expired claims (for admin review)
     * GET /claims/expired
     */
    public function getExpired() {
        Auth::requireAdmin();
        
        $expired = $this->requestModel->getExpiredClaims();
        
        Response::success([
            'expired_claims' => $expired,
            'count' => count($expired)
        ]);
    }
    
    /**
     * Auto-delete expired claims (cron job endpoint)
     * POST /claims/cleanup-expired
     */
    public function cleanupExpired() {
        // This should be called by a cron job
        // For security, you might want to add API key authentication here
        
        $deletedCount = $this->requestModel->deleteExpiredClaims();
        
        error_log("Claim cleanup: Deleted {$deletedCount} expired claims");
        
        Response::success([
            'deleted_count' => $deletedCount,
            'message' => "Deleted {$deletedCount} expired claims"
        ]);
    }
}
