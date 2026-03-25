<?php
require_once __DIR__ . '/../models/ActivityLog.php';
require_once __DIR__ . '/../utils/Response.php';
require_once __DIR__ . '/../middleware/Auth.php';

class ReportController {
    private $activityLogModel;
    
    public function __construct() {
        $this->activityLogModel = new ActivityLog();
    }
    
    /**
     * Get activity logs with filtering
     * GET /reports/activity-logs
     */
    public function getActivityLogs() {
        // Set Philippines timezone
        date_default_timezone_set('Asia/Manila');
        $authUser = Auth::check();
        
        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 50;
        $offset = ($page - 1) * $limit;
        
        $filters = [
            'user_id' => $_GET['user_id'] ?? null,
            'action' => $_GET['action'] ?? null,
            'entity_type' => $_GET['entity_type'] ?? null,
            'start_date' => $_GET['start_date'] ?? null,
            'end_date' => $_GET['end_date'] ?? null,
            'search' => $_GET['search'] ?? null,
            'limit' => $limit,
            'offset' => $offset
        ];
        
        // Residents can only see their own activity logs
        if ($authUser['role'] === 'resident') {
            $filters['user_id'] = $authUser['user_id'];
        }
        
        $logs = $this->activityLogModel->getAll($filters);
        $total = $this->activityLogModel->count($filters);
        
        $pagination = [
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'totalPages' => ceil($total / $limit)
        ];
        
        Response::success($logs, 'Activity logs retrieved successfully', $pagination);
    }
    
    /**
     * Get unique actions for filtering
     * GET /reports/actions
     */
    public function getActions() {
        Auth::requireAdmin();
        
        $actions = $this->activityLogModel->getUniqueActions();
        
        Response::success($actions);
    }
    
    /**
     * Get unique entity types for filtering
     * GET /reports/entity-types
     */
    public function getEntityTypes() {
        Auth::requireAdmin();
        
        $entityTypes = $this->activityLogModel->getUniqueEntityTypes();
        
        Response::success($entityTypes);
    }
    
    /**
     * Export activity logs to PDF
     * POST /reports/export-pdf
     */
    public function exportPDF() {
        Auth::requireAdmin();
        
        $data = json_decode(file_get_contents("php://input"), true);
        
        $filters = [
            'user_id' => $data['user_id'] ?? null,
            'action' => $data['action'] ?? null,
            'entity_type' => $data['entity_type'] ?? null,
            'start_date' => $data['start_date'] ?? null,
            'end_date' => $data['end_date'] ?? null,
            'search' => $data['search'] ?? null
        ];
        
        $logs = $this->activityLogModel->getAll($filters);
        
        // Check if TCPDF is available
        if (!class_exists('TCPDF')) {
            // Fallback: return data for client-side PDF generation
            Response::success([
                'logs' => $logs,
                'filters' => $filters,
                'generated_at' => date('Y-m-d H:i:s')
            ], 'Data ready for PDF generation');
            return;
        }
        
        try {
            // Generate PDF using TCPDF
            $pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
            
            // Set document information
            $pdf->SetCreator('Barangay Management System');
            $pdf->SetAuthor('Barangay Admin');
            $pdf->SetTitle('Activity Logs Report');
            $pdf->SetSubject('Activity Logs');
            
            // Remove default header/footer
            $pdf->setPrintHeader(false);
            $pdf->setPrintFooter(false);
            
            // Set margins
            $pdf->SetMargins(15, 15, 15);
            $pdf->SetAutoPageBreak(TRUE, 15);
            
            // Add a page
            $pdf->AddPage();
            
            // Set font
            $pdf->SetFont('helvetica', 'B', 16);
            $pdf->Cell(0, 10, 'Activity Logs Report', 0, 1, 'C');
            
            $pdf->SetFont('helvetica', '', 10);
            $pdf->Cell(0, 5, 'Generated: ' . date('Y-m-d H:i:s'), 0, 1, 'C');
            $pdf->Ln(5);
            
            // Add filters info
            if (!empty($filters['start_date']) || !empty($filters['end_date'])) {
                $pdf->SetFont('helvetica', 'B', 10);
                $pdf->Cell(0, 5, 'Filters:', 0, 1);
                $pdf->SetFont('helvetica', '', 9);
                
                if (!empty($filters['start_date'])) {
                    $pdf->Cell(0, 5, 'From: ' . $filters['start_date'], 0, 1);
                }
                if (!empty($filters['end_date'])) {
                    $pdf->Cell(0, 5, 'To: ' . $filters['end_date'], 0, 1);
                }
                if (!empty($filters['action'])) {
                    $pdf->Cell(0, 5, 'Action: ' . $filters['action'], 0, 1);
                }
                if (!empty($filters['entity_type'])) {
                    $pdf->Cell(0, 5, 'Entity Type: ' . $filters['entity_type'], 0, 1);
                }
                $pdf->Ln(5);
            }
            
            // Table header
            $pdf->SetFont('helvetica', 'B', 9);
            $pdf->SetFillColor(240, 240, 240);
            $pdf->Cell(35, 7, 'Date/Time', 1, 0, 'L', true);
            $pdf->Cell(40, 7, 'User', 1, 0, 'L', true);
            $pdf->Cell(30, 7, 'Action', 1, 0, 'L', true);
            $pdf->Cell(30, 7, 'Entity Type', 1, 0, 'L', true);
            $pdf->Cell(45, 7, 'Details', 1, 1, 'L', true);
            
            // Table data
            $pdf->SetFont('helvetica', '', 8);
            foreach ($logs as $log) {
                $userName = ($log['first_name'] ?? '') . ' ' . ($log['last_name'] ?? '');
                if (empty(trim($userName))) {
                    $userName = $log['email'] ?? 'Unknown';
                }
                
                $details = '';
                if (!empty($log['details'])) {
                    $detailsArray = is_array($log['details']) ? $log['details'] : json_decode($log['details'], true);
                    if (is_array($detailsArray)) {
                        $details = implode(', ', array_map(
                            function($k, $v) { return "$k: $v"; },
                            array_keys($detailsArray),
                            array_values($detailsArray)
                        ));
                    }
                }
                
                $pdf->Cell(35, 6, date('Y-m-d H:i', strtotime($log['created_at'])), 1, 0, 'L');
                $pdf->Cell(40, 6, substr($userName, 0, 25), 1, 0, 'L');
                $pdf->Cell(30, 6, $log['action'], 1, 0, 'L');
                $pdf->Cell(30, 6, $log['entity_type'], 1, 0, 'L');
                $pdf->Cell(45, 6, substr($details, 0, 30), 1, 1, 'L');
            }
            
            // Output PDF
            $filename = 'activity_logs_' . date('Y-m-d_His') . '.pdf';
            $pdf->Output($filename, 'D');
            exit;
            
        } catch (Exception $e) {
            error_log('PDF Export Error: ' . $e->getMessage());
            Response::error('Failed to generate PDF: ' . $e->getMessage(), 500);
        }
    }
    
    /**
     * Export activity logs to Excel (CSV format)
     * POST /reports/export-excel
     */
    public function exportExcel() {
        Auth::requireAdmin();
        
        $data = json_decode(file_get_contents("php://input"), true);
        
        $filters = [
            'user_id' => $data['user_id'] ?? null,
            'action' => $data['action'] ?? null,
            'entity_type' => $data['entity_type'] ?? null,
            'start_date' => $data['start_date'] ?? null,
            'end_date' => $data['end_date'] ?? null,
            'search' => $data['search'] ?? null
        ];
        
        $logs = $this->activityLogModel->getAll($filters);
        
        // Return data for client-side Excel generation
        Response::success([
            'logs' => $logs,
            'filters' => $filters,
            'generated_at' => date('Y-m-d H:i:s')
        ], 'Data ready for Excel generation');
    }
}
