<?php

require_once __DIR__ . '/../middleware/Auth.php';
require_once __DIR__ . '/../models/Request.php';
require_once __DIR__ . '/../models/ActivityLog.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../utils/Response.php';

class DashboardController {
    
    /**
     * Get dashboard statistics
     * GET /dashboard/stats
     */
    public function stats() {
        try {
            // Verify authentication
            $user = Auth::check();
            
            if ($user['role'] === 'admin') {
                // Admin sees all stats
                error_log('[Dashboard] Fetching stats for admin...');
                $startTime = microtime(true);
                
                $requestModel = new Request();
                
                // 🔥 AUTO-CLEANUP EXPIRED CLAIMS (No cron job needed!)
                $deletedCount = $requestModel->deleteExpiredClaims();
                if ($deletedCount > 0) {
                    error_log("[Dashboard] ✅ Auto-deleted {$deletedCount} expired claims");
                }
                
                // Fetch only minimal fields for counting (much faster!)
                $allRequests = $requestModel->getAllMinimal();
                
                $fetchTime = round((microtime(true) - $startTime) * 1000, 2);
                error_log("[Dashboard] Fetched " . count($allRequests) . " requests in {$fetchTime}ms");
                
                // Count by status and date
                $pending = 0;
                $approved = 0;
                $denied = 0;
                $approvedToday = 0;
                
                // Get today's date for comparison
                $today = date('Y-m-d');
                
                // Count by certificate type
                $typeStats = [
                    'clearance' => 0,
                    'soloparent' => 0,
                    'lowincome' => 0,
                    'residency' => 0,
                    'oath' => 0
                ];
                
                // Monthly trends - 6 months starting from January
                $monthlyTrends = [];
                $monthCounts = [];
                
                // Get current year
                $currentYear = date('Y');
                
                // Initialize 6 months (January to June)
                for ($month = 1; $month <= 6; $month++) {
                    $date = sprintf('%s-%02d', $currentYear, $month);
                    $monthLabel = date('M Y', strtotime($date . '-01'));
                    $monthCounts[$date] = [
                        'month' => $monthLabel,
                        'requests' => 0
                    ];
                }
                
                // Process all requests
                foreach ($allRequests as $request) {
                    // Count by status
                    $status = strtolower($request['status']);
                    if ($status === 'pending') $pending++;
                    if ($status === 'approved') {
                        $approved++;
                        // Check if approved today
                        $approvedDate = date('Y-m-d', strtotime($request['updated_at'] ?? $request['created_at']));
                        if ($approvedDate === $today) {
                            $approvedToday++;
                        }
                    }
                    if ($status === 'denied') $denied++;
                    
                    // Count by type
                    $type = $request['certificate_type'];
                    if (stripos($type, 'Clearance') !== false) {
                        $typeStats['clearance']++;
                    } elseif (stripos($type, 'Solo Parent') !== false) {
                        $typeStats['soloparent']++;
                    } elseif (stripos($type, 'Low Income') !== false) {
                        $typeStats['lowincome']++;
                    } elseif (stripos($type, 'Residency') !== false) {
                        $typeStats['residency']++;
                    } elseif (stripos($type, 'Oath') !== false || stripos($type, 'Undertaking') !== false) {
                        $typeStats['oath']++;
                    }
                    
                    // Count by month (only current year)
                    $createdDate = date('Y-m', strtotime($request['created_at']));
                    $createdYear = date('Y', strtotime($request['created_at']));
                    
                    // Only count requests from current year
                    if ($createdYear === $currentYear && isset($monthCounts[$createdDate])) {
                        $monthCounts[$createdDate]['requests']++;
                    }
                }
                
                $monthlyTrends = array_values($monthCounts);
                
                // Get resident count
                $residentCount = User::getResidentCount();
                
                $totalTime = round((microtime(true) - $startTime) * 1000, 2);
                error_log("[Dashboard] ✅ Stats computed in {$totalTime}ms");
                
                $stats = [
                    'stats' => [
                        'pending' => $pending,
                        'approved_today' => $approvedToday,
                        'total_residents' => $residentCount,
                        'total_certificates' => $approved
                    ],
                    'by_status' => [
                        'pending' => $pending,
                        'approved' => $approved,
                        'denied' => $denied
                    ],
                    'by_type' => $typeStats,
                    'monthly_trends' => $monthlyTrends
                ];
            } else {
                // Resident sees only their own stats
                $requestModel = new Request();
                $userRequests = $requestModel->getAll(['resident_id' => $user['user_id']]);
                
                $pending = 0;
                $approved = 0;
                $denied = 0;
                $total = count($userRequests);
                
                foreach ($userRequests as $request) {
                    $status = strtolower($request['status']);
                    if ($status === 'pending') $pending++;
                    if ($status === 'approved') $approved++;
                    if ($status === 'denied') $denied++;
                }
                
                $stats = [
                    'stats' => [
                        'pending' => $pending,
                        'approved' => $approved,
                        'denied' => $denied,
                        'total_requests' => $total
                    ],
                    'by_status' => [
                        'pending' => $pending,
                        'approved' => $approved,
                        'denied' => $denied
                    ]
                ];
            }
            
            Response::success($stats);
            
        } catch (Exception $e) {
            error_log('Dashboard stats error: ' . $e->getMessage());
            Response::error('Failed to fetch dashboard statistics', 500);
        }
    }

    /**
     * Get recent activity logs for dashboard
     * GET /dashboard/recent-activity?page=1&limit=5
     */
    public function getRecentActivity() {
        // Set Philippines timezone
        date_default_timezone_set('Asia/Manila');
        try {
            Auth::requireAdmin();
            
            // Get pagination parameters from query string
            $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
            $limit = isset($_GET['limit']) ? max(1, min(100, (int)$_GET['limit'])) : 5;
            
            // Calculate offset
            $offset = ($page - 1) * $limit;
            
            $activityLog = new ActivityLog();
            
            // Get activities with pagination
            $activities = $activityLog->getAll([
                'limit' => $limit,
                'offset' => $offset
            ]);
            
            Response::success($activities, 'Recent activity retrieved successfully');
            
        } catch (Exception $e) {
            error_log('Dashboard getRecentActivity error: ' . $e->getMessage());
            Response::error('Failed to fetch recent activity', 500);
        }
    }
}
