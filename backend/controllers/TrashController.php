<?php

require_once __DIR__ . '/../middleware/Auth.php';
require_once __DIR__ . '/../models/Request.php';
require_once __DIR__ . '/../utils/Response.php';

class TrashController {
    private $requestModel;
    
    public function __construct() {
        $this->requestModel = new Request();
    }
    
    /**
     * Get all deleted requests (trash bin)
     * GET /trash
     */
    public function index() {
        error_log("🗑️ [TRASH] index() called - fetching deleted requests");
        
        try {
            Auth::requireAdmin();
            error_log("✅ [TRASH] Admin authentication successful");
        } catch (Exception $e) {
            error_log("❌ [TRASH] Admin authentication failed: " . $e->getMessage());
            Response::error('Authentication required', 401);
            return;
        }
        
        try {
            $deleted = $this->requestModel->getDeleted();
            error_log("✅ [TRASH] Found " . count($deleted) . " deleted requests");
            
            Response::success([
                'requests' => $deleted,
                'count' => count($deleted)
            ]);
        } catch (Exception $e) {
            error_log("❌ [TRASH] Error fetching deleted requests: " . $e->getMessage());
            Response::error('Failed to fetch deleted requests', 500);
        }
    }
    
    /**
     * Restore deleted request (undo)
     * POST /trash/:id/restore
     */
    public function restore($id) {
        error_log("🔄 [TRASH] restore() called with ID: $id");
        
        try {
            $authUser = Auth::requireAdmin();
            error_log("✅ [TRASH] Admin authentication successful");
        } catch (Exception $e) {
            error_log("❌ [TRASH] Admin authentication failed: " . $e->getMessage());
            Response::error('Authentication required', 401);
            return;
        }
        
        try {
            $result = $this->requestModel->restore($id);
            error_log("📊 [TRASH] Restore result: " . ($result ? 'SUCCESS' : 'FAILED'));
            
            if (!$result) {
                error_log("❌ [TRASH] Failed to restore request in database");
                Response::error('Failed to restore request', 500);
                return;
            }
            
            // Simple activity logging to error log
            error_log("📝 [TRASH] Activity: User {$authUser['user_id']} restored request $id from trash");
            
            error_log("🎉 [TRASH] Sending success response");
            Response::success(null, 'Request restored successfully');
            
        } catch (Exception $e) {
            error_log("❌ [TRASH] Error restoring request: " . $e->getMessage());
            Response::error('Failed to restore request', 500);
        }
    }
    
    /**
     * Soft delete request (move to trash)
     * DELETE /requests/:id (soft delete)
     */
    public function softDelete($id) {
        error_log("🗑️ [TRASH] softDelete() called with ID: $id");
        
        try {
            $authUser = Auth::requireAdmin();
            error_log("✅ [TRASH] Admin authentication successful");
        } catch (Exception $e) {
            error_log("❌ [TRASH] Admin authentication failed: " . $e->getMessage());
            Response::error('Authentication required', 401);
            return;
        }
        
        try {
            $request = $this->requestModel->findById($id);
            
            if (!$request) {
                error_log("❌ [TRASH] Request not found: $id");
                Response::error('Request not found', 404);
                return;
            }
            
            error_log("✅ [TRASH] Request found: " . json_encode([
                'id' => $request['id'],
                'certificate_type' => $request['certificate_type'],
                'status' => $request['status']
            ]));
            
            $result = $this->requestModel->softDelete($id, $authUser['user_id']);
            error_log("📊 [TRASH] Soft delete result: " . ($result ? 'SUCCESS' : 'FAILED'));
            
            if (!$result) {
                error_log("❌ [TRASH] Failed to soft delete request in database");
                Response::error('Failed to delete request', 500);
                return;
            }
            
            // Simple activity logging to error log
            error_log("📝 [TRASH] Activity: User {$authUser['user_id']} moved request $id to trash");
            
            error_log("🎉 [TRASH] Sending success response");
            Response::success(null, 'Request moved to trash successfully');
            
        } catch (Exception $e) {
            error_log("❌ [TRASH] Error soft deleting request: " . $e->getMessage());
            Response::error('Failed to delete request', 500);
        }
    }
}
