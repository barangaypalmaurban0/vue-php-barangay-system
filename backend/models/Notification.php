<?php
require_once __DIR__ . '/../utils/SupabaseClient.php';

class Notification {
    private $supabase;
    private $table = 'notifications';
    
    public function __construct() {
        $this->supabase = new SupabaseClient();
    }
    
    /**
     * Create a new notification
     * 
     * @param array $data Notification data
     * @return string|false The ID of the created notification or false on failure
     */
    public function create($data) {
        try {
            $notificationData = [
                'user_id' => $data['user_id'],
                'title' => $data['title'],
                'message' => $data['message'],
                'type' => $data['type'] ?? 'info',
                'related_id' => $data['related_id'] ?? null,
                'related_type' => $data['related_type'] ?? null
            ];
            
            $result = $this->supabase->insert($this->table, $notificationData);
            
            return !empty($result) ? $result[0]['id'] : false;
        } catch (Exception $e) {
            error_log('Notification create error: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get notifications for a user
     * 
     * @param string $userId User ID
     * @param int $limit Number of notifications to retrieve
     * @param bool $unreadOnly Only get unread notifications
     * @return array Array of notifications
     */
    public function getByUserId($userId, $limit = 10, $unreadOnly = false) {
        try {
            $filters = ['user_id' => $userId];
            
            if ($unreadOnly) {
                $filters['read_at'] = ['operator' => 'is', 'value' => 'null'];
            }
            
            $notifications = $this->supabase->select(
                $this->table,
                '*',
                $filters,
                $limit,
                'created_at.desc'  // Fixed: should be string, not array
            );
            
            return $notifications;
        } catch (Exception $e) {
            error_log('Notification getByUserId error: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Mark notification as read
     * 
     * @param string $id Notification ID
     * @return bool Success status
     */
    public function markAsRead($id) {
        try {
            $result = $this->supabase->update(
                $this->table,
                ['read_at' => date('Y-m-d H:i:s')],
                ['id' => $id]
            );
            
            return !empty($result);
        } catch (Exception $e) {
            error_log('Notification markAsRead error: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Mark all notifications as read for a user
     * 
     * @param string $userId User ID
     * @return bool Success status
     */
    public function markAllAsRead($userId) {
        try {
            $result = $this->supabase->update(
                $this->table,
                ['read_at' => date('Y-m-d H:i:s')],
                [
                    'user_id' => $userId,
                    'read_at' => ['operator' => 'is', 'value' => 'null']
                ]
            );
            
            return true;
        } catch (Exception $e) {
            error_log('Notification markAllAsRead error: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get unread count for a user
     * 
     * @param string $userId User ID
     * @return int Count of unread notifications
     */
    public function getUnreadCount($userId) {
        try {
            $notifications = $this->supabase->select(
                $this->table,
                'id',
                [
                    'user_id' => $userId,
                    'read_at' => ['operator' => 'is', 'value' => 'null']
                ],
                null,
                null
            );
            
            return count($notifications);
        } catch (Exception $e) {
            error_log('Notification getUnreadCount error: ' . $e->getMessage());
            return 0;
        }
    }
    
    /**
     * Delete a notification
     * 
     * @param string $id Notification ID
     * @return bool Success status
     */
    public function delete($id) {
        try {
            $result = $this->supabase->delete($this->table, ['id' => $id]);
            return true;
        } catch (Exception $e) {
            error_log('Notification delete error: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Helper method to create a request notification
     * 
     * @param string $userId User ID to notify
     * @param string $requestId Request ID
     * @param string $status Request status (approved/denied/processing)
     * @param string $certificateType Certificate type
     * @param string|null $denialReason Denial reason if denied
     * @return string|false Notification ID or false
     */
    public static function createRequestNotification($userId, $requestId, $status, $certificateType, $denialReason = null) {
        $notification = new self();
        
        $data = [
            'user_id' => $userId,
            'related_id' => $requestId,
            'related_type' => 'request'
        ];
        
        if ($status === 'approved') {
            $data['title'] = 'Request Approved';
            $data['message'] = "Your request for {$certificateType} has been approved! You can now download your certificate.";
            $data['type'] = 'success';
        } elseif ($status === 'denied') {
            $data['title'] = 'Request Denied';
            $data['message'] = "Your request for {$certificateType} has been denied. Reason: {$denialReason}";
            $data['type'] = 'error';
        } elseif ($status === 'processing') {
            $data['title'] = 'Request Under Review';
            $data['message'] = "Your request for {$certificateType} is now being processed by our staff. We'll notify you once it's ready.";
            $data['type'] = 'info';
        } else {
            $data['title'] = 'Request Status Update';
            $data['message'] = "Your request for {$certificateType} status has been updated to: {$status}";
            $data['type'] = 'info';
        }
        
        return $notification->create($data);
    }
    
    /**
     * Helper method to create a claim reminder notification
     * 
     * @param string $userId User ID to notify
     * @param string $requestId Request ID
     * @param string $certificateType Certificate type
     * @param string $claimDeadline Claim deadline date
     * @param int $daysLeft Days left to claim
     * @return string|false Notification ID or false
     */
    public static function createClaimReminder($userId, $requestId, $certificateType, $claimDeadline, $daysLeft) {
        $notification = new self();
        
        $data = [
            'user_id' => $userId,
            'related_id' => $requestId,
            'related_type' => 'claim_reminder'
        ];
        
        if ($daysLeft <= 0) {
            $data['title'] = 'Certificate Claim Expired';
            $data['message'] = "Your {$certificateType} certificate claim has expired. Please contact the barangay office to request a new certificate.";
            $data['type'] = 'error';
        } elseif ($daysLeft == 1) {
            $data['title'] = 'Last Day to Claim Certificate';
            $data['message'] = "This is your last day to claim your {$certificateType} certificate! Please visit the barangay office before end of business today.";
            $data['type'] = 'warning';
        } else {
            $data['title'] = 'Certificate Ready for Pickup';
            $data['message'] = "Your {$certificateType} certificate is ready for pickup! You have {$daysLeft} days left to claim it. Deadline: " . date('M j, Y', strtotime($claimDeadline));
            $data['type'] = 'info';
        }
        
        return $notification->create($data);
    }
    
    /**
     * Helper method to create an account update notification
     * 
     * @param string $userId User ID to notify
     * @param string $updateType Type of update (profile/password/status)
     * @param string $details Additional details about the update
     * @return string|false Notification ID or false
     */
    public static function createAccountNotification($userId, $updateType, $details = null) {
        $notification = new self();
        
        $data = [
            'user_id' => $userId,
            'related_id' => $userId,
            'related_type' => 'account'
        ];
        
        switch ($updateType) {
            case 'profile_updated':
                $data['title'] = 'Profile Updated';
                $data['message'] = 'Your profile information has been successfully updated.';
                $data['type'] = 'success';
                break;
                
            case 'password_changed':
                $data['title'] = 'Password Changed';
                $data['message'] = 'Your password has been successfully changed. If you did not make this change, please contact the barangay office immediately.';
                $data['type'] = 'warning';
                break;
                
            case 'account_approved':
                $data['title'] = 'Account Approved';
                $data['message'] = 'Congratulations! Your resident account has been approved. You can now submit certificate requests.';
                $data['type'] = 'success';
                break;
                
            case 'account_suspended':
                $data['title'] = 'Account Suspended';
                $data['message'] = 'Your account has been temporarily suspended. Please contact the barangay office for more information.';
                $data['type'] = 'error';
                break;
                
            case 'avatar_updated':
                $data['title'] = 'Profile Picture Updated';
                $data['message'] = 'Your profile picture has been successfully updated.';
                $data['type'] = 'success';
                break;
                
            default:
                $data['title'] = 'Account Update';
                $data['message'] = $details ?: 'Your account information has been updated.';
                $data['type'] = 'info';
                break;
        }
        
        // Add details if provided
        if ($details && $updateType !== 'default') {
            $data['message'] .= ' ' . $details;
        }
        
        return $notification->create($data);
    }
    
    /**
     * Send claim reminders for approved requests nearing deadline
     * This method should be called daily (via cron job or manual trigger)
     * 
     * @return array Summary of reminders sent
     */
    public static function sendClaimReminders() {
        try {
            $supabase = new SupabaseClient();
            $summary = [
                'reminders_sent' => 0,
                'expired_found' => 0,
                'errors' => []
            ];
            
            // Get approved requests with claim deadlines
            $requests = $supabase->select(
                'certificate_requests',
                'id,resident_id,certificate_type,claim_deadline,approved_at',
                [
                    'status' => 'Approved',
                    'claim_status' => 'pending_claim',
                    'deleted_at' => ['operator' => 'is', 'value' => 'null']
                ],
                null,
                'claim_deadline.asc'
            );
            
            $now = new DateTime();
            
            foreach ($requests as $request) {
                if (!$request['claim_deadline']) continue;
                
                $deadline = new DateTime($request['claim_deadline']);
                $daysLeft = $now->diff($deadline)->days;
                $isExpired = $now > $deadline;
                
                // Check if we already sent a reminder for this request recently
                $existingReminders = $supabase->select(
                    'notifications',
                    'id,created_at',
                    [
                        'user_id' => $request['resident_id'],
                        'related_id' => $request['id'],
                        'related_type' => 'claim_reminder'
                    ],
                    1,
                    'created_at.desc'
                );
                
                $shouldSendReminder = false;
                
                if (empty($existingReminders)) {
                    // No reminder sent yet
                    $shouldSendReminder = true;
                } else {
                    // Check if last reminder was sent more than 24 hours ago
                    $lastReminder = new DateTime($existingReminders[0]['created_at']);
                    $hoursSinceLastReminder = $now->diff($lastReminder)->h + ($now->diff($lastReminder)->days * 24);
                    
                    if ($hoursSinceLastReminder >= 24) {
                        $shouldSendReminder = true;
                    }
                }
                
                if ($shouldSendReminder) {
                    if ($isExpired) {
                        // Send expiration notice
                        $notifId = self::createClaimReminder(
                            $request['resident_id'],
                            $request['id'],
                            $request['certificate_type'],
                            $request['claim_deadline'],
                            0
                        );
                        
                        if ($notifId) {
                            $summary['expired_found']++;
                        }
                    } elseif ($daysLeft <= 3) {
                        // Send reminder for requests expiring in 3 days or less
                        $notifId = self::createClaimReminder(
                            $request['resident_id'],
                            $request['id'],
                            $request['certificate_type'],
                            $request['claim_deadline'],
                            $daysLeft
                        );
                        
                        if ($notifId) {
                            $summary['reminders_sent']++;
                        }
                    }
                }
            }
            
            error_log("Claim reminders summary: " . json_encode($summary));
            return $summary;
            
        } catch (Exception $e) {
            error_log('Claim reminders error: ' . $e->getMessage());
            return [
                'reminders_sent' => 0,
                'expired_found' => 0,
                'errors' => [$e->getMessage()]
            ];
        }
    }
    
    /**
     * Check claim reminders for a specific user (triggered by user activity)
     * 
     * @param string $userId User ID to check
     * @return array Summary of reminders sent
     */
    public static function checkUserClaimReminders($userId) {
        try {
            $supabase = new SupabaseClient();
            $summary = ['reminders_sent' => 0, 'expired_found' => 0];
            
            // Check if we already checked this user recently (within 1 hour)
            $lastCheck = $supabase->select(
                'notifications',
                'created_at',
                [
                    'user_id' => $userId,
                    'related_type' => 'claim_reminder'
                ],
                1,
                'created_at.desc'
            );
            
            if (!empty($lastCheck)) {
                $lastCheckTime = new DateTime($lastCheck[0]['created_at']);
                $now = new DateTime();
                $hoursSinceLastCheck = $now->diff($lastCheckTime)->h + ($now->diff($lastCheckTime)->days * 24);
                
                // Skip if checked within last hour
                if ($hoursSinceLastCheck < 1) {
                    return $summary;
                }
            }
            
            // Get this user's approved requests with claim deadlines
            $requests = $supabase->select(
                'certificate_requests',
                'id,resident_id,certificate_type,claim_deadline,approved_at',
                [
                    'resident_id' => $userId,
                    'status' => 'Approved',
                    'claim_status' => 'pending_claim',
                    'deleted_at' => ['operator' => 'is', 'value' => 'null']
                ],
                10, // Limit to 10 requests per user
                'claim_deadline.asc'
            );
            
            $now = new DateTime();
            
            foreach ($requests as $request) {
                if (!$request['claim_deadline']) continue;
                
                $deadline = new DateTime($request['claim_deadline']);
                $daysLeft = $now->diff($deadline)->days;
                $isExpired = $now > $deadline;
                
                if ($isExpired || $daysLeft <= 3) {
                    $notifId = self::createClaimReminder(
                        $request['resident_id'],
                        $request['id'],
                        $request['certificate_type'],
                        $request['claim_deadline'],
                        $isExpired ? 0 : $daysLeft
                    );
                    
                    if ($notifId) {
                        if ($isExpired) {
                            $summary['expired_found']++;
                        } else {
                            $summary['reminders_sent']++;
                        }
                    }
                }
            }
            
            return $summary;
            
        } catch (Exception $e) {
            error_log('User claim reminders error: ' . $e->getMessage());
            return ['reminders_sent' => 0, 'expired_found' => 0];
        }
    }
    
    /**
     * Check claim reminders for all users (triggered by admin activity)
     * 
     * @param int $limit Limit number of requests to check (prevent slowdown)
     * @return array Summary of reminders sent
     */
    public static function checkAllClaimReminders($limit = 50) {
        try {
            // Use session to prevent multiple checks within same hour
            if (session_status() == PHP_SESSION_NONE) {
                session_start();
            }
            
            $lastGlobalCheck = $_SESSION['last_claim_check'] ?? 0;
            $now = time();
            
            // Skip if checked within last hour (3600 seconds)
            if (($now - $lastGlobalCheck) < 3600) {
                return ['reminders_sent' => 0, 'expired_found' => 0, 'skipped' => true];
            }
            
            // Update last check time
            $_SESSION['last_claim_check'] = $now;
            
            // Run the full claim reminder check with limit
            $summary = self::sendClaimReminders();
            $summary['triggered_by'] = 'admin_activity';
            
            return $summary;
            
        } catch (Exception $e) {
            error_log('Global claim reminders error: ' . $e->getMessage());
            return ['reminders_sent' => 0, 'expired_found' => 0];
        }
    }
}
