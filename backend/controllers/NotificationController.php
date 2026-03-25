<?php
require_once __DIR__ . '/../models/Notification.php';
require_once __DIR__ . '/../utils/Response.php';
require_once __DIR__ . '/../middleware/Auth.php';

class NotificationController {
    private $notificationModel;
    
    public function __construct() {
        $this->notificationModel = new Notification();
    }
    
    /**
     * Get notifications for the authenticated user
     * GET /notifications
     */
    public function index() {
        $authUser = Auth::check();
        
        // Auto-check claim reminders when user views notifications (no cron needed!)
        try {
            if ($authUser['role'] === 'resident') {
                Notification::checkUserClaimReminders($authUser['user_id']);
            }
        } catch (Exception $e) {
            error_log('Notification view claim reminder check failed: ' . $e->getMessage());
            // Don't fail notification loading if reminder check fails
        }
        
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
        $unreadOnly = isset($_GET['unread_only']) && $_GET['unread_only'] === 'true';
        
        $notifications = $this->notificationModel->getByUserId(
            $authUser['user_id'],
            $limit,
            $unreadOnly
        );
        
        Response::success($notifications, 'Notifications retrieved successfully');
    }
    
    /**
     * Get unread count for the authenticated user
     * GET /notifications/unread-count
     */
    public function getUnreadCount() {
        $authUser = Auth::check();
        
        $count = $this->notificationModel->getUnreadCount($authUser['user_id']);
        
        Response::success(['count' => $count]);
    }
    
    /**
     * Mark a notification as read
     * POST /notifications/{id}/read
     */
    public function markAsRead($id) {
        $authUser = Auth::check();
        
        // Verify notification belongs to user
        $notifications = $this->notificationModel->getByUserId($authUser['user_id'], 1000);
        $notification = array_filter($notifications, function($n) use ($id) {
            return $n['id'] === $id;
        });
        
        if (empty($notification)) {
            Response::error('Notification not found', 404);
        }
        
        $result = $this->notificationModel->markAsRead($id);
        
        if ($result) {
            Response::success(null, 'Notification marked as read');
        } else {
            Response::error('Failed to mark notification as read', 500);
        }
    }
    
    /**
     * Mark all notifications as read
     * POST /notifications/mark-all-read
     */
    public function markAllAsRead() {
        $authUser = Auth::check();
        
        $result = $this->notificationModel->markAllAsRead($authUser['user_id']);
        
        if ($result) {
            Response::success(null, 'All notifications marked as read');
        } else {
            Response::error('Failed to mark notifications as read', 500);
        }
    }
    
    /**
     * Delete a notification
     * DELETE /notifications/{id}
     */
    public function delete($id) {
        $authUser = Auth::check();
        
        // Verify notification belongs to user
        $notifications = $this->notificationModel->getByUserId($authUser['user_id'], 1000);
        $notification = array_filter($notifications, function($n) use ($id) {
            return $n['id'] === $id;
        });
        
        if (empty($notification)) {
            Response::error('Notification not found', 404);
        }
        
        $result = $this->notificationModel->delete($id);
        
        if ($result) {
            Response::success(null, 'Notification deleted');
        } else {
            Response::error('Failed to delete notification', 500);
        }
    }
    
    /**
     * Send claim reminders (manual trigger or cron job)
     */
    public function sendClaimReminders() {
        // Only allow admin to trigger this
        Auth::requireAdmin();
        
        try {
            require_once __DIR__ . '/../models/Notification.php';
            $summary = Notification::sendClaimReminders();
            
            Response::success($summary, 'Claim reminders processed successfully');
        } catch (Exception $e) {
            error_log('NotificationController: sendClaimReminders error - ' . $e->getMessage());
            Response::error('Failed to send claim reminders: ' . $e->getMessage(), 500);
        }
    }
}
