<?php
require_once __DIR__ . '/../models/ActivityLog.php';

class UndoController {
    private $requestModel;
    
    public function __construct() {
        require_once __DIR__ . '/../models/Request.php';
        $this->requestModel = new Request();
    }
    
    /**
     * Undo approve action - revert approved request back to pending
     */
    public function undoApprove($requestId) {
        try {
            error_log("[UNDO] Starting undo approve for request: $requestId");
            
            // Get current request
            $request = $this->requestModel->findById($requestId);
            
            if (!$request) {
                error_log("[UNDO] Request not found: $requestId");
                return ['success' => false, 'message' => 'Request not found'];
            }
            
            if ($request['status'] !== 'Approved') {
                error_log("[UNDO] Request is not approved, current status: " . $request['status']);
                
                // If already pending, consider it already undone (success)
                if ($request['status'] === 'Pending') {
                    error_log("[UNDO] Request already in pending status - considering as already undone");
                    return [
                        'success' => true, 
                        'message' => 'Request was already undone',
                        'data' => [
                            'id' => $requestId,
                            'old_status' => 'Approved',
                            'new_status' => 'Pending',
                            'already_undone' => true
                        ]
                    ];
                }
                
                return ['success' => false, 'message' => "Request is not in approved status (current: {$request['status']})"];
            }
            
            // Check if already claimed - cannot undo if claimed
            if ($request['claim_status'] === 'claimed') {
                error_log("[UNDO] Cannot undo - certificate already claimed");
                return ['success' => false, 'message' => 'Cannot undo - certificate has been claimed'];
            }
            
            // Revert to pending status using Request model
            $success = $this->requestModel->undoApprove($requestId);
            
            if ($success) {
                error_log("[UNDO] Successfully reverted request $requestId to pending");
                
                // Log undo approve activity (get current user from auth)
                try {
                    require_once __DIR__ . '/../middleware/Auth.php';
                    $authUser = Auth::getCurrentUser();
                    if ($authUser) {
                        ActivityLog::log(
                            $authUser['user_id'],
                            'undo_approve',
                            'request',
                            $requestId,
                            ['previous_status' => 'Approved', 'new_status' => 'Pending']
                        );
                    }
                } catch (Exception $e) {
                    error_log("[UNDO] Failed to log activity: " . $e->getMessage());
                }
                return [
                    'success' => true, 
                    'message' => 'Request reverted to pending status',
                    'data' => [
                        'id' => $requestId,
                        'old_status' => 'Approved',
                        'new_status' => 'Pending'
                    ]
                ];
            } else {
                error_log("[UNDO] Database update failed for request: $requestId");
                return ['success' => false, 'message' => 'Failed to update request status'];
            }
            
        } catch (Exception $e) {
            error_log("[UNDO] Exception in undoApprove: " . $e->getMessage());
            return ['success' => false, 'message' => 'Server error occurred'];
        }
    }
    
    /**
     * Undo deny action - revert denied request back to its original status before denial
     */
    public function undoDeny($requestId) {
        try {
            error_log("[UNDO] Starting undo deny for request: $requestId");
            
            // Get current request
            $request = $this->requestModel->findById($requestId);
            
            if (!$request) {
                error_log("[UNDO] Request not found: $requestId");
                return ['success' => false, 'message' => 'Request not found'];
            }
            
            if ($request['status'] !== 'Denied') {
                error_log("[UNDO] Request is not denied, current status: " . $request['status']);
                
                // If already pending, consider it already undone (success)
                if ($request['status'] === 'Pending') {
                    error_log("[UNDO] Request already in pending status - considering as already undone");
                    return [
                        'success' => true, 
                        'message' => 'Request was already undone',
                        'data' => [
                            'id' => $requestId,
                            'old_status' => 'Denied',
                            'new_status' => 'Pending',
                            'already_undone' => true
                        ]
                    ];
                }
                
                return ['success' => false, 'message' => "Request is not in denied status (current: {$request['status']})"];
            }
            
            // Determine original status before denial
            // If request has approved_at timestamp, it was previously approved
            // Otherwise, it was pending
            $originalStatus = 'Pending'; // Default assumption
            if (!empty($request['approved_at'])) {
                $originalStatus = 'Approved';
                error_log("[UNDO] Request was previously approved (has approved_at), restoring to Approved");
            } else {
                error_log("[UNDO] Request was never approved (no approved_at), restoring to Pending");
            }
            
            // Revert to original status using Request model
            $success = $this->requestModel->undoDeny($requestId, $originalStatus);
            
            if ($success) {
                error_log("[UNDO] Successfully restored request $requestId to $originalStatus");
                
                // Log undo deny activity (get current user from auth)
                try {
                    require_once __DIR__ . '/../middleware/Auth.php';
                    $authUser = Auth::getCurrentUser();
                    if ($authUser) {
                        ActivityLog::log(
                            $authUser['user_id'],
                            'undo_deny',
                            'request',
                            $requestId,
                            ['previous_status' => 'Denied', 'new_status' => $originalStatus]
                        );
                    }
                } catch (Exception $e) {
                    error_log("[UNDO] Failed to log activity: " . $e->getMessage());
                }
                return [
                    'success' => true, 
                    'message' => "Request restored to $originalStatus status",
                    'data' => [
                        'id' => $requestId,
                        'old_status' => 'Denied',
                        'new_status' => $originalStatus
                    ]
                ];
            } else {
                error_log("[UNDO] Database update failed for request: $requestId");
                return ['success' => false, 'message' => 'Failed to restore request'];
            }
            
        } catch (Exception $e) {
            error_log("[UNDO] Exception in undoDeny: " . $e->getMessage());
            return ['success' => false, 'message' => 'Server error occurred'];
        }
    }
    
    /**
     * Undo mark as claimed - revert claimed status back to pending claim
     */
    public function undoMarkClaimed($requestId) {
        try {
            error_log("[UNDO] Starting undo mark claimed for request: $requestId");
            
            // Get current request
            $request = $this->requestModel->findById($requestId);
            
            if (!$request) {
                error_log("[UNDO] Request not found: $requestId");
                return ['success' => false, 'message' => 'Request not found'];
            }
            
            if ($request['claim_status'] !== 'claimed') {
                error_log("[UNDO] Request is not claimed, current claim_status: " . $request['claim_status']);
                return ['success' => false, 'message' => 'Request is not in claimed status'];
            }
            
            // Revert to pending claim status using Request model
            $success = $this->requestModel->undoMarkClaimed($requestId);
            
            if ($success) {
                error_log("[UNDO] Successfully reverted request $requestId claim status");
                return [
                    'success' => true, 
                    'message' => 'Claim status reverted to pending',
                    'data' => [
                        'id' => $requestId,
                        'old_claim_status' => 'claimed',
                        'new_claim_status' => 'pending_claim'
                    ]
                ];
            } else {
                error_log("[UNDO] Database update failed for request: $requestId");
                return ['success' => false, 'message' => 'Failed to update claim status'];
            }
            
        } catch (Exception $e) {
            error_log("[UNDO] Exception in undoMarkClaimed: " . $e->getMessage());
            return ['success' => false, 'message' => 'Server error occurred'];
        }
    }
}
