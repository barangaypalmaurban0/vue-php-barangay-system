<?php
require_once __DIR__ . '/../models/Request.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/ActivityLog.php';
require_once __DIR__ . '/../models/File.php';
require_once __DIR__ . '/../utils/Response.php';
require_once __DIR__ . '/../utils/PDFGenerator.php';
require_once __DIR__ . '/../utils/ImageBasedPDFGenerator.php';
require_once __DIR__ . '/../utils/EmailService.php';
require_once __DIR__ . '/../utils/SupabaseClient.php';
require_once __DIR__ . '/../middleware/Auth.php';

class RequestController {
    private $requestModel;
    private $userModel;
    
    public function __construct() {
        $this->requestModel = new Request();
        $this->userModel = new User();
    }
    
    public function index() {
        $authUser = Auth::check();
        
        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 20;
        $offset = ($page - 1) * $limit;
        
        $filters = [
            'search' => $_GET['search'] ?? null,
            'status' => $_GET['status'] ?? null,
            'certificate_type' => $_GET['certificate_type'] ?? null,
            'date_from' => $_GET['date_from'] ?? null,
            'date_to' => $_GET['date_to'] ?? null,
            'limit' => $limit,
            'offset' => $offset
        ];
        
        // If resident, only show their requests
        if ($authUser['role'] === 'resident') {
            $filters['resident_id'] = $authUser['user_id'];
        }
        
        $requests = $this->requestModel->getAll($filters);
        $total = $this->requestModel->count($filters);
        
        $pagination = [
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'totalPages' => ceil($total / $limit)
        ];
        
        Response::success($requests, 'Requests retrieved successfully', $pagination);
    }
    
    public function show($id) {
        $authUser = Auth::check();
        
        $request = $this->requestModel->findById($id);
        
        if (!$request) {
            Response::error('Request not found', 404);
        }
        
        // Check if resident can access this request
        if ($authUser['role'] === 'resident' && $request['resident_id'] !== $authUser['user_id']) {
            Response::error('Unauthorized access', 403);
        }
        
        // If resident is viewing their own request, add their profile data
        if ($authUser['role'] === 'resident') {
            $userData = $this->userModel->findById($authUser['user_id']);
            if ($userData) {
                $request['first_name'] = $userData['first_name'] ?? 'Unknown';
                $request['last_name'] = $userData['last_name'] ?? 'Resident';
                $request['email'] = $userData['email'] ?? 'N/A';
                $request['contact'] = $userData['contact'] ?? null;
                $request['address'] = $userData['address'] ?? null;
                $request['avatar_url'] = $userData['avatar_url'] ?? null;
            }
        }
        
        // Note: verified_id is already fetched by Request::findById() - same pattern as avatar_url
        
        error_log('Request details for ID ' . $id . ': ' . json_encode($request));
        
        Response::success($request);
    }
    
    public function store() {
        $authUser = Auth::check();
        
        // Check if this is a FormData request (new approach) or JSON request (old approach)
        $isFormData = isset($_FILES) && !empty($_FILES);
        
        if ($isFormData) {
            // New approach: Handle FormData with file uploads
            $data = $_POST;
            
            // Validation
            $required = ['certificate_type', 'purpose'];
            foreach ($required as $field) {
                if (!isset($data[$field]) || empty($data[$field])) {
                    Response::error("Field $field is required", 400);
                }
            }
            
            if (strlen($data['purpose']) < 10) {
                Response::error('Purpose must be at least 10 characters', 400);
            }
            
            // Set resident_id from authenticated user
            if ($authUser['role'] === 'resident') {
                $data['resident_id'] = $authUser['user_id'];
            } elseif ($authUser['role'] === 'admin') {
                // Admin must provide resident_id
                if (!isset($data['resident_id']) || empty($data['resident_id'])) {
                    Response::error('Field resident_id is required for admin', 400);
                }
            }
            
            // Set default status
            if (!isset($data['status'])) {
                $data['status'] = 'Pending';
            }
            
            // Extract children data for Solo Parent certificates - pass to model for dedicated column storage
            $childrenData = null;
            if (isset($data['children']) && !empty($data['children'])) {
                $childrenData = json_decode($data['children'], true);
                $data['children'] = $childrenData; // Pass to model for dedicated column storage
                error_log("[Request] Children data extracted: " . json_encode($childrenData));
            }
            
            // Extract solo parent category for Solo Parent certificates - pass to model for dedicated column storage
            $soloParentCategory = null;
            if (isset($data['soloParentCategory']) && !empty($data['soloParentCategory'])) {
                $soloParentCategory = $data['soloParentCategory'];
                // Data is already in correct format for model
                error_log("[Request] Solo parent category extracted: " . $soloParentCategory);
            }
            
            $requestId = $this->requestModel->create($data);
            
            // No ID verification during request submission - ID is already verified separately
            // The verified ID exists in user_verified_ids table, request exists in certificate_requests table
            // They don't need to be linked - this is the original working approach
            
            // Handle additional documents upload
            if (isset($_FILES['additional_documents']) && is_array($_FILES['additional_documents']['name'])) {
                error_log("[Request] Processing additional documents upload for request: $requestId");
                try {
                    $this->uploadAdditionalDocuments($requestId, $authUser['user_id'], $_FILES['additional_documents']);
                    error_log("[Request] ✅ Additional documents upload completed successfully");
                } catch (Exception $e) {
                    // Log error but don't fail the request submission
                    error_log("[Request] ⚠️ Additional documents upload failed (non-fatal): " . $e->getMessage());
                }
            }
            
        } else {
            // Old approach: Handle JSON request (backward compatibility)
            $data = json_decode(file_get_contents("php://input"), true);
            
            // Validation
            $required = ['certificate_type', 'purpose'];
            foreach ($required as $field) {
                if (!isset($data[$field]) || empty($data[$field])) {
                    Response::error("Field $field is required", 400);
                }
            }
            
            if (strlen($data['purpose']) < 10) {
                Response::error('Purpose must be at least 10 characters', 400);
            }
            
            // Set resident_id from authenticated user
            if ($authUser['role'] === 'resident') {
                $data['resident_id'] = $authUser['user_id'];
            } elseif ($authUser['role'] === 'admin') {
                // Admin must provide resident_id
                if (!isset($data['resident_id']) || empty($data['resident_id'])) {
                    Response::error('Field resident_id is required for admin', 400);
                }
            }
            
            // Set default status
            if (!isset($data['status'])) {
                $data['status'] = 'Pending';
            }
            
            // Extract children data for Solo Parent certificates - pass to model for dedicated column storage
            $childrenData = null;
            if (isset($data['children']) && !empty($data['children'])) {
                // For JSON approach, children data is already an array
                $childrenData = $data['children'];
                // Data is already in correct format for model
                error_log("[Request] Children data extracted (JSON): " . json_encode($childrenData));
            }
            
            // Extract solo parent category for Solo Parent certificates - pass to model for dedicated column storage
            $soloParentCategory = null;
            if (isset($data['soloParentCategory']) && !empty($data['soloParentCategory'])) {
                $soloParentCategory = $data['soloParentCategory'];
                // Data is already in correct format for model
                error_log("[Request] Solo parent category extracted (JSON): " . $soloParentCategory);
            }
            
            $requestId = $this->requestModel->create($data);
            
            // Handle verified ID upload (if provided) - old approach
            if (isset($data['verified_id']) && !empty($data['verified_id'])) {
                error_log("[Request] Uploading verified ID for request: $requestId");
                try {
                    $this->uploadVerifiedID($requestId, $authUser['user_id'], $data['verified_id']);
                    error_log("[Request] ✅ Verified ID upload completed successfully");
                } catch (Exception $e) {
                    // Log error but don't fail the request submission
                    error_log("[Request] ⚠️ Verified ID upload failed (non-fatal): " . $e->getMessage());
                    error_log("[Request] Request submission will continue despite ID upload failure");
                }
            }
        }
        
        // Get the created request to return full data
        $createdRequest = $this->requestModel->findById($requestId);
        
        // Email notifications disabled for submission - only approval emails are sent
        
        // Log request submission activity
        ActivityLog::log(
            $authUser['user_id'],
            'submit_request',
            'request',
            $requestId,
            [
                'certificate_type' => $data['certificate_type'],
                'purpose' => $data['purpose']
            ]
        );
        
        Response::created($createdRequest, 'Request submitted successfully');
    }
    
    public function approve($id) {
        $authUser = Auth::requireAdmin();
        
        error_log("=== APPROVE REQUEST START === ID: $id");
        
        $request = $this->requestModel->findById($id);
        
        if (!$request) {
            error_log("ERROR: Request not found - ID: $id");
            Response::error('Request not found', 404);
        }
        
        error_log("Request found: " . json_encode($request));
        
        if ($request['status'] !== 'Pending') {
            error_log("ERROR: Request status is not Pending - Status: " . $request['status']);
            Response::error('Only pending requests can be approved', 400);
        }
        
        try {
            // Create "processing" notification first
            try {
                require_once __DIR__ . '/../models/Notification.php';
                Notification::createRequestNotification(
                    $request['resident_id'],
                    $id,
                    'processing',
                    $request['certificate_type']
                );
                error_log("RequestController: Processing notification created");
            } catch (Exception $e) {
                error_log("RequestController: Processing notification creation failed - " . $e->getMessage());
                // Don't fail the approval if notification fails
            }
            
            // Get user data for PDF generation
            error_log("Fetching resident details for user_id: " . $request['resident_id']);
            $userData = $this->userModel->findById($request['resident_id']);
            
            if (!$userData) {
                error_log("ERROR: Resident not found - ID: " . $request['resident_id']);
                Response::error('Resident not found', 404);
            }
            
            error_log("Resident query result: " . json_encode($userData));
            
            // Extract children data for Solo Parent certificates from dedicated columns
            $childrenData = null;
            if ($request['certificate_type'] === 'Affidavit for Solo Parent') {
                // Check if children data was stored in dedicated column during request submission
                if (isset($request['children']) && !empty($request['children'])) {
                    if (is_string($request['children'])) {
                        $childrenData = json_decode($request['children'], true);
                    } else {
                        $childrenData = $request['children'];
                    }
                    error_log("Children data found for Solo Parent certificate from dedicated column: " . json_encode($childrenData));
                } else {
                    error_log("No children data found for Solo Parent certificate - will use placeholder");
                }
                
                // Add children data to request data for PDF generation
                if ($childrenData) {
                    $request['children'] = $childrenData;
                }
                
                // Add solo parent category to request data for PDF generation from dedicated column
                if (isset($request['soloParentCategory']) && !empty($request['soloParentCategory'])) {
                    // Solo parent category is already in the request data from findById (dedicated column)
                    error_log("Solo parent category found for PDF generation from dedicated column: " . $request['soloParentCategory']);
                } else {
                    error_log("No solo parent category found - will use placeholder");
                }
            }
            
            // Generate PDF certificate
            error_log("Starting PDF generation...");
            $pdfGenerator = new ImageBasedPDFGenerator();
            $certificateFilename = $pdfGenerator->generateCertificate($request, $userData);
            error_log("PDF generated successfully: $certificateFilename");
            
            // Update request with approval details
            error_log("Updating request in database...");
            $updateResult = $this->requestModel->approve($id, $authUser['user_id'], $certificateFilename);
            error_log("Database update result: " . ($updateResult ? 'SUCCESS' : 'FAILED'));
            
            // Log request approval activity
            error_log("Logging activity...");
            ActivityLog::log(
                $authUser['user_id'],
                'approve_request',
                'request',
                $id,
                [
                    'certificate_type' => $request['certificate_type'],
                    'resident_id' => $request['resident_id'],
                    'certificate_path' => $certificateFilename
                ]
            );
            
            // Send email notification for request approval
            try {
                error_log("Sending approval email notification...");
                $emailService = new EmailService(); // For all email notifications (uses Invite endpoint)
                
                if ($userData && !empty($userData['email'])) {
                    error_log("RequestController: Sending approval email to " . $userData['email']);
                    $emailResult = $emailService->sendRequestNotification(
                        $userData['email'],
                        $request,
                        'approved'
                    );
                    error_log("RequestController: Approval email result - " . json_encode($emailResult));
                } else {
                    error_log("RequestController: No email found for user ID " . $request['resident_id']);
                }
            } catch (Exception $e) {
                error_log("RequestController: Approval email sending failed - " . $e->getMessage());
                // Don't fail the approval if email fails
            }
            
            // Create in-app notification for resident
            try {
                require_once __DIR__ . '/../models/Notification.php';
                Notification::createRequestNotification(
                    $request['resident_id'],
                    $id,
                    'approved',
                    $request['certificate_type']
                );
                error_log("RequestController: In-app notification created for approval");
            } catch (Exception $e) {
                error_log("RequestController: In-app notification creation failed - " . $e->getMessage());
                // Don't fail the approval if notification fails
            }
            
            error_log("=== APPROVE REQUEST SUCCESS ===");
            Response::success([
                'certificate_path' => $certificateFilename
            ], 'Request approved successfully');
            
        } catch (Exception $e) {
            error_log('=== APPROVE REQUEST FAILED ===');
            error_log('Exception: ' . $e->getMessage());
            error_log('File: ' . $e->getFile() . ':' . $e->getLine());
            error_log('Trace: ' . $e->getTraceAsString());
            Response::error('Failed to generate certificate: ' . $e->getMessage(), 500);
        } catch (Error $e) {
            error_log('=== APPROVE REQUEST FATAL ERROR ===');
            error_log('Error: ' . $e->getMessage());
            error_log('File: ' . $e->getFile() . ':' . $e->getLine());
            error_log('Trace: ' . $e->getTraceAsString());
            Response::error('A critical error occurred', 500);
        }
    }
    
    public function deny($id) {
        try {
            $authUser = Auth::requireAdmin();
            error_log("🚫 [DENY] Starting deny process for request: $id by user: " . $authUser['user_id']);
        } catch (Exception $e) {
            error_log("❌ [DENY] Authentication failed: " . $e->getMessage());
            Response::error('Authentication required', 401);
            return;
        }
        
        $input = json_decode(file_get_contents('php://input'), true);
        $denialReason = $input['denial_reason'] ?? null;
        
        if (!$denialReason || strlen(trim($denialReason)) < 10) {
            error_log("❌ [DENY] Invalid denial reason provided");
            Response::error('Denial reason must be at least 10 characters', 400);
            return;
        }
        
        try {
            $request = $this->requestModel->findById($id);
            
            if (!$request) {
                error_log("❌ [DENY] Request not found: $id");
                Response::error('Request not found', 404);
                return;
            }
            
            // Allow moving any status to trash (Pending, Approved, etc.)
            error_log("✅ [DENY] Request found, current status: " . $request['status']);
            
            // Update request status to denied AND move to trash
            $result = $this->requestModel->denyAndTrash($id, $denialReason, $authUser['user_id']);
            
            if (!$result) {
                error_log("❌ [DENY] Failed to deny and trash request");
                Response::error('Failed to deny request', 500);
                return;
            }
            
            error_log("✅ [DENY] Request denied successfully");
            
            // Create in-app notification for resident
            try {
                require_once __DIR__ . '/../models/Notification.php';
                Notification::createRequestNotification(
                    $request['resident_id'],
                    $id,
                    'denied',
                    $request['certificate_type'],
                    $denialReason
                );
                error_log("✅ [DENY] In-app notification created");
            } catch (Exception $e) {
                error_log("❌ [DENY] In-app notification creation failed - " . $e->getMessage());
                // Don't fail the denial if notification fails
            }
            
            Response::success(null, 'Request denied successfully');
            
        } catch (Exception $e) {
            error_log("❌ [DENY] Exception: " . $e->getMessage());
            Response::error('Failed to deny request', 500);
        }
    }
    
    public function downloadCertificate($id) {
        error_log("=== DOWNLOAD CERTIFICATE START === ID: $id");
        
        try {
            $authUser = Auth::check();
            error_log("Download: Auth user role: " . $authUser['role']);
            
            error_log("Download: Fetching request from database...");
            $request = $this->requestModel->findById($id);
            
            if (!$request) {
                error_log("Download ERROR: Request not found - ID: $id");
                Response::error('Request not found', 404);
            }
            
            error_log("Download: Request found, status: " . $request['status']);
            error_log("Download: Certificate path: " . ($request['certificate_path'] ?? 'NULL'));
            
            // Check if resident can access this certificate
            if ($authUser['role'] === 'resident' && $request['resident_id'] !== $authUser['user_id']) {
                error_log("Download ERROR: Unauthorized access");
                Response::error('Unauthorized access', 403);
            }
            
            if ($request['status'] !== 'Approved') {
                error_log("Download ERROR: Request not approved");
                Response::error('Certificate not available. Request must be approved first.', 400);
            }
            
            if (empty($request['certificate_path'])) {
                error_log("Download ERROR: Certificate path is empty");
                Response::error('Certificate file not found', 404);
            }
            
            $filepath = __DIR__ . '/../uploads/certificates/' . $request['certificate_path'];
            error_log("Download: Full file path: $filepath");
            
            if (!file_exists($filepath)) {
                error_log("Download ERROR: File does not exist at path: $filepath");
                Response::error('Certificate file does not exist', 404);
            }
            
            error_log("Download: File exists, size: " . filesize($filepath) . " bytes");
            error_log("Download: Sending file to browser...");
            
            // Set headers for PDF download
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . basename($request['certificate_path']) . '"');
            header('Content-Length: ' . filesize($filepath));
            header('Cache-Control: private, max-age=0, must-revalidate');
            header('Pragma: public');
            
            // Output file
            readfile($filepath);
            error_log("=== DOWNLOAD CERTIFICATE SUCCESS ===");
            exit;
        } catch (Exception $e) {
            error_log("=== DOWNLOAD CERTIFICATE FAILED ===");
            error_log("Exception: " . $e->getMessage());
            error_log("File: " . $e->getFile() . ":" . $e->getLine());
            Response::error('Failed to download certificate: ' . $e->getMessage(), 500);
        }
    }
    
    public function generatePreview() {
        // Get authenticated user data for REAL preview (optional authentication)
        $authUser = Auth::checkOptional();
        
        if ($authUser) {
            error_log("Preview: Authenticated user found - " . $authUser['user_id']);
        } else {
            error_log("Preview: No authentication - using sample data");
        }
        
        $data = json_decode(file_get_contents("php://input"), true);
        
        // Basic validation
        if (!isset($data['certificate_type']) || empty($data['certificate_type'])) {
            Response::error("Certificate type is required", 400);
        }
        
        if (!isset($data['purpose']) || strlen($data['purpose']) < 10) {
            Response::error('Purpose must be at least 10 characters', 400);
        }
        
        try {
            // Get REAL user data if authenticated, otherwise use sample
            if ($authUser && $authUser['user_id']) {
                error_log("Preview: Fetching real user data for user_id: " . $authUser['user_id']);
                $userData = $this->userModel->findById($authUser['user_id']);
                
                if ($userData) {
                    error_log("Preview: Real user data found - " . $userData['first_name'] . " " . $userData['last_name']);
                    // Use actual user data
                    $previewUserData = [
                        'first_name' => $userData['first_name'] ?? 'Unknown',
                        'middle_name' => $userData['middle_name'] ?? '',
                        'last_name' => $userData['last_name'] ?? 'User',
                        'address' => $userData['address'] ?? 'Address not provided',
                        'email' => $userData['email'] ?? 'email@example.com',
                        'contact' => $userData['contact'] ?? 'Contact not provided'
                    ];
                } else {
                    error_log("Preview: User data not found, using sample data");
                    $previewUserData = $this->getSampleUserData();
                }
            } else {
                error_log("Preview: No authenticated user, using sample data");
                $previewUserData = $this->getSampleUserData();
            }
            
            // Create request data with actual purpose
            $sampleRequestData = [
                'id' => 'preview_' . time() . '_' . rand(1000, 9999),
                'certificate_type' => $data['certificate_type'],
                'purpose' => $data['purpose'], // Use actual purpose from user input
                'created_at' => date('Y-m-d H:i:s')
            ];
            
            // Add children data for Solo Parent certificates
            if ($data['certificate_type'] === 'Affidavit for Solo Parent' && isset($data['children']) && !empty($data['children'])) {
                $sampleRequestData['children'] = $data['children'];
                error_log("Preview: Children data included - " . json_encode($data['children']));
            }
            
            // Add solo parent category for Solo Parent certificates
            if ($data['certificate_type'] === 'Affidavit for Solo Parent' && isset($data['soloParentCategory']) && !empty($data['soloParentCategory'])) {
                $sampleRequestData['soloParentCategory'] = $data['soloParentCategory'];
                error_log("Preview: Solo parent category included - " . $data['soloParentCategory']);
            }
            
            error_log("Preview: Generating PDF with data - Name: " . $previewUserData['first_name'] . " " . $previewUserData['last_name'] . ", Purpose: " . $data['purpose']);
            
            // Generate preview PDF with real or sample data
            $pdfGenerator = new ImageBasedPDFGenerator();
            $previewFilename = $pdfGenerator->generatePreviewPDF($sampleRequestData, $previewUserData);
            
            $message = $authUser ? 'Preview generated with your actual information' : 'Preview generated with sample data - login to see your actual info';
            
            Response::success([
                'preview_path' => $previewFilename,
                'message' => $message,
                'user_authenticated' => $authUser ? true : false
            ], 'Preview generated successfully');
            
        } catch (Exception $e) {
            error_log('Preview generation failed: ' . $e->getMessage());
            Response::error('Failed to generate preview: ' . $e->getMessage(), 500);
        }
    }
    
    private function getSampleUserData() {
        return [
            'first_name' => 'Juan',
            'middle_name' => 'Santos',
            'last_name' => 'Dela Cruz',
            'address' => '123 Sample Street, Purok 1, Barangay Sample',
            'email' => 'juan.delacruz@sample.com',
            'contact' => '09123456789'
        ];
    }
    
    public function viewPreview($filename) {
        // NO AUTHENTICATION REQUIRED - Anyone can view preview files
        try {
            $filepath = __DIR__ . '/../uploads/previews/' . $filename;
            
            if (!file_exists($filepath)) {
                Response::error('Preview file not found', 404);
            }
            
            // Set headers for PDF viewing (not download)
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="preview.pdf"');
            header('Content-Length: ' . filesize($filepath));
            header('X-Frame-Options: SAMEORIGIN'); // ALLOW iframe embedding from same origin
            header('Cache-Control: private, max-age=0, must-revalidate');
            header('Pragma: public');
            
            // Output file
            readfile($filepath);
            exit;
            
        } catch (Exception $e) {
            error_log('Preview viewing failed: ' . $e->getMessage());
            Response::error('Failed to view preview: ' . $e->getMessage(), 500);
        }
    }
    
    /**
     * Upload documents for a request
     * POST /requests/{id}/documents
     */
    public function uploadDocuments($id) {
        try {
            $authUser = Auth::check();
            error_log("[UploadDocuments] ========== START ==========");
            error_log("[UploadDocuments] Request ID: $id");
            error_log("[UploadDocuments] User ID: " . $authUser['user_id']);
            
            // Verify request exists and user has access
            $request = $this->requestModel->findById($id);
            if (!$request) {
                Response::error('Request not found', 404);
            }
            
            // Check if resident can access this request
            if ($authUser['role'] === 'resident' && $request['resident_id'] !== $authUser['user_id']) {
                Response::error('Unauthorized access', 403);
            }
            
            // Check if files were uploaded
            if (empty($_FILES) || !isset($_FILES['documents'])) {
                error_log("[UploadDocuments] No files uploaded");
                Response::error('No files uploaded', 400);
            }
            
            $files = $_FILES['documents'];
            $uploadedDocuments = [];
            
            // Handle multiple files
            $fileCount = is_array($files['name']) ? count($files['name']) : 1;
            error_log("[UploadDocuments] Processing $fileCount file(s)");
            
            for ($i = 0; $i < $fileCount; $i++) {
                // Get file data
                $fileName = is_array($files['name']) ? $files['name'][$i] : $files['name'];
                $fileTmpName = is_array($files['tmp_name']) ? $files['tmp_name'][$i] : $files['tmp_name'];
                $fileSize = is_array($files['size']) ? $files['size'][$i] : $files['size'];
                $fileError = is_array($files['error']) ? $files['error'][$i] : $files['error'];
                
                error_log("[UploadDocuments] File $i: $fileName, Size: $fileSize bytes");
                
                // Check for upload errors
                if ($fileError !== UPLOAD_ERR_OK) {
                    error_log("[UploadDocuments] Upload error for file $fileName: $fileError");
                    continue;
                }
                
                // Validate file type
                $allowedTypes = ['application/pdf', 'image/jpeg', 'image/jpg', 'image/png'];
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mimeType = finfo_file($finfo, $fileTmpName);
                finfo_close($finfo);
                
                if (!in_array($mimeType, $allowedTypes)) {
                    error_log("[UploadDocuments] Invalid file type: $mimeType");
                    Response::error("Invalid file type for $fileName. Only PDF, JPG, and PNG are allowed.", 400);
                }
                
                // Validate file size (max 10MB)
                if ($fileSize > 10 * 1024 * 1024) {
                    error_log("[UploadDocuments] File too large: $fileSize bytes");
                    Response::error("File $fileName is too large. Maximum size is 10MB.", 400);
                }
                
                // Read file data
                $fileData = file_get_contents($fileTmpName);
                
                // Upload to Supabase Storage
                $uniqueFilename = 'document_' . uniqid() . '_' . time() . '_' . $fileName;
                error_log("[UploadDocuments] Uploading to Supabase: $uniqueFilename");
                
                $supabase = new SupabaseClient();
                $supabase->uploadFile('documents', $uniqueFilename, $fileData, $mimeType);
                $publicUrl = $supabase->getPublicUrl('documents', $uniqueFilename);
                
                error_log("[UploadDocuments] ✅ Uploaded to Supabase: $publicUrl");
                
                // Create file_uploads record
                $fileModel = new File();
                $fileRecord = [
                    'user_id' => $authUser['user_id'],
                    'request_id' => $id,
                    'filename' => $uniqueFilename,
                    'original_filename' => $fileName,
                    'file_path' => $uniqueFilename,
                    'file_size' => $fileSize,
                    'mime_type' => $mimeType,
                    'upload_type' => 'required_document',
                    'created_at' => date('Y-m-d H:i:s')
                ];
                
                $fileId = $fileModel->create($fileRecord);
                
                if ($fileId) {
                    error_log("[UploadDocuments] ✅ Created file_uploads record: $fileId");
                    $uploadedDocuments[] = [
                        'id' => $fileId,
                        'filename' => $fileName,
                        'file_url' => $publicUrl,
                        'file_size' => $fileSize,
                        'mime_type' => $mimeType,
                        'uploaded_at' => $fileRecord['created_at']
                    ];
                } else {
                    error_log("[UploadDocuments] ❌ Failed to create file_uploads record");
                }
            }
            
            if (empty($uploadedDocuments)) {
                error_log("[UploadDocuments] No documents were uploaded successfully");
                Response::error('Failed to upload documents', 500);
            }
            
            error_log("[UploadDocuments] ✅ ========== SUCCESS ==========");
            error_log("[UploadDocuments] Uploaded " . count($uploadedDocuments) . " document(s)");
            
            Response::success([
                'documents' => $uploadedDocuments,
                'count' => count($uploadedDocuments)
            ], 'Documents uploaded successfully');
            
        } catch (Exception $e) {
            error_log("[UploadDocuments] ❌ ========== FAILED ==========");
            error_log("[UploadDocuments] Exception: " . $e->getMessage());
            error_log("[UploadDocuments] File: " . $e->getFile() . ":" . $e->getLine());
            Response::error('Failed to upload documents: ' . $e->getMessage(), 500);
        }
    }
    
    /**
     * Upload verified ID image to Supabase Storage
     * Called during request submission if ID was verified
     */
    private function uploadVerifiedID($requestId, $userId, $verifiedIdData) {
        try {
            error_log("[UploadVerifiedID] ========== START ==========");
            error_log("[UploadVerifiedID] Request ID: $requestId");
            error_log("[UploadVerifiedID] User ID: $userId");
            error_log("[UploadVerifiedID] Verified ID Data: " . json_encode($verifiedIdData));
            
            // 1. Decode base64 image
            error_log("[UploadVerifiedID] Step 1: Decoding base64 image...");
            $imageBase64 = $verifiedIdData['imageBase64'];
            if (strpos($imageBase64, 'data:image/') === 0) {
                $imageBase64 = explode(',', $imageBase64, 2)[1];
            }
            $imageData = base64_decode($imageBase64);
            error_log("[UploadVerifiedID] Image decoded, size: " . strlen($imageData) . " bytes");
            
            // 2. Upload to Supabase Storage (documents bucket)
            error_log("[UploadVerifiedID] Step 2: Uploading to Supabase Storage...");
            $filename = 'verified_id_' . uniqid() . '_' . time() . '.jpg';
            error_log("[UploadVerifiedID] Filename: $filename");
            
            $supabase = new SupabaseClient();
            $supabase->uploadFile('documents', $filename, $imageData, 'image/jpeg');
            $publicUrl = $supabase->getPublicUrl('documents', $filename);
            
            error_log("[UploadVerifiedID] ✅ Uploaded to Supabase: $publicUrl");
            
            // 3. Create file_uploads record
            error_log("[UploadVerifiedID] Step 3: Creating file_uploads record...");
            $fileData = [
                'user_id' => $userId,
                'request_id' => $requestId,
                'filename' => $filename,
                'original_filename' => 'verified_id.jpg',
                'file_path' => $filename,
                'file_size' => strlen($imageData),
                'mime_type' => 'image/jpeg',
                'upload_type' => 'valid_id',
                'verification_status' => 'verified',
                'extracted_name' => $verifiedIdData['extractedName'] ?? null,
                'name_match_score' => $verifiedIdData['matchScore'] ?? null,
                'ai_confidence' => $verifiedIdData['confidence'] ?? null,
                'created_at' => date('Y-m-d H:i:s')
            ];
            error_log("[UploadVerifiedID] File data to insert: " . json_encode($fileData));
            
            $fileModel = new File();
            $fileId = $fileModel->create($fileData);
            
            if ($fileId) {
                error_log("[UploadVerifiedID] ✅ Created file_uploads record: $fileId");
            } else {
                error_log("[UploadVerifiedID] ❌ Failed to create file_uploads record - returned NULL");
                throw new Exception("File::create() returned NULL");
            }
            
            // 4. Create user_verified_ids record
            error_log("[UploadVerifiedID] Step 4: Creating user_verified_ids record...");
            $userVerifiedData = [
                'user_id' => $userId,
                'file_id' => $fileId,
                'id_type' => $verifiedIdData['idType'] ?? 'Unknown',
                'extracted_name' => $verifiedIdData['extractedName'] ?? null,
                'match_score' => $verifiedIdData['matchScore'] ?? 0,
                'confidence' => $verifiedIdData['confidence'] ?? 0,
                'status' => 'active'
            ];
            error_log("[UploadVerifiedID] User verified data to insert: " . json_encode($userVerifiedData));
            
            // Check if user already has active verified ID

            
            $existingVerified = $supabase->select('user_verified_ids', '*', [

            
                'user_id' => $userId,

            
                'status' => 'active'

            
            ], 1);


            
            if (empty($existingVerified)) {

            
                // Only create if no active verified ID exists

            
                $result = $supabase->insert('user_verified_ids', $userVerifiedData);

            
                error_log("[UploadVerifiedID] user_verified_ids insert result: " . json_encode($result));

            
            } else {

            
                error_log("[UploadVerifiedID] User already has active verified ID, skipping user_verified_ids creation");

            
                $result = $existingVerified; // Use existing record

            
            }
            error_log("[UploadVerifiedID] user_verified_ids insert result: " . json_encode($result));
            
            error_log("[UploadVerifiedID] ✅ ========== SUCCESS ==========");
            
        } catch (Exception $e) {
            error_log("[UploadVerifiedID] ❌ ========== FAILED ==========");
            error_log("[UploadVerifiedID] Exception: " . $e->getMessage());
            error_log("[UploadVerifiedID] File: " . $e->getFile() . ":" . $e->getLine());
            error_log("[UploadVerifiedID] Trace: " . $e->getTraceAsString());
            // Don't fail the request submission if ID upload fails
            // Just log the error
        }
    }
    
    /**
     * Upload and verify ID document from file upload (new FormData approach)
     * Called during request submission when ID document is uploaded via FormData
     */
    private function uploadAndVerifyIDDocument($requestId, $userId, $uploadedFile) {
        try {
            error_log("[UploadAndVerifyID] ========== START ==========");
            error_log("[UploadAndVerifyID] Request ID: $requestId");
            error_log("[UploadAndVerifyID] User ID: $userId");
            error_log("[UploadAndVerifyID] File: " . json_encode([
                'name' => $uploadedFile['name'],
                'type' => $uploadedFile['type'],
                'size' => $uploadedFile['size']
            ]));
            
            // 1. Validate file
            $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'image/gif'];
            if (!in_array($uploadedFile['type'], $allowedTypes)) {
                throw new Exception("Invalid file type. Only JPG, PNG, WEBP, GIF are allowed.");
            }
            
            if ($uploadedFile['size'] > 5 * 1024 * 1024) { // 5MB limit
                throw new Exception("File too large. Maximum size is 5MB.");
            }
            
            // 2. Read file data
            $imageData = file_get_contents($uploadedFile['tmp_name']);
            if (!$imageData) {
                throw new Exception("Failed to read uploaded file.");
            }
            
            error_log("[UploadAndVerifyID] File read successfully, size: " . strlen($imageData) . " bytes");
            
            // 3. Upload to Supabase Storage (documents bucket)
            error_log("[UploadAndVerifyID] Step 3: Uploading to Supabase Storage...");
            
            $filename = 'verified_id_' . uniqid() . '_' . time() . '.jpg';
            error_log("[UploadAndVerifyID] Filename: $filename");
            
            $supabase = new SupabaseClient();
            $uploadResult = $supabase->uploadFile('documents', $filename, $imageData, $uploadedFile['type']);
            $publicUrl = $supabase->getPublicUrl('documents', $filename);
            
            error_log("[UploadAndVerifyID] ✅ Uploaded to Supabase: $publicUrl");
            
            // 4. Verify ID with AI (optional - can be done later)
            $verificationResult = null;
            try {
                error_log("[UploadAndVerifyID] Step 4: Verifying ID with AI...");
                require_once __DIR__ . '/../utils/GeminiDocumentVerifier.php';
                
                $verifier = new GeminiDocumentVerifier();
                $imageBase64 = base64_encode($imageData);
                
                // Get user data for name comparison
                $userModel = new User();
                $userData = $userModel->findById($userId);
                $userFullName = 'Unknown User';
                
                if ($userData) {
                    $userFullName = trim(
                        ($userData['first_name'] ?? '') . ' ' . 
                        ($userData['middle_name'] ?? '') . ' ' . 
                        ($userData['last_name'] ?? '')
                    );
                }
                
                $verificationResult = $verifier->verifyDocument($imageBase64, $userFullName);
                
                if ($verificationResult['valid']) {
                    error_log("[UploadAndVerifyID] ✅ AI verification successful: " . $verificationResult['reason']);
                } else {
                    error_log("[UploadAndVerifyID] ⚠️ AI verification failed: " . $verificationResult['reason']);
                    // Continue with upload even if verification fails
                }
            } catch (Exception $e) {
                error_log("[UploadAndVerifyID] ⚠️ AI verification error (non-fatal): " . $e->getMessage());
                // Continue with upload even if verification fails
            }
            
            // 5. Create file_uploads record
            error_log("[UploadAndVerifyID] Step 5: Creating file_uploads record...");
            
            $fileData = [
                'user_id' => $userId,
                'request_id' => $requestId,
                'original_name' => $uploadedFile['name'],
                'file_path' => $publicUrl,
                'file_size' => $uploadedFile['size'],
                'mime_type' => $uploadedFile['type'],
                'upload_type' => 'valid_id',
                'verification_status' => $verificationResult && $verificationResult['valid'] ? 'verified' : 'pending',
                'ai_confidence' => $verificationResult['confidence'] ?? null,
                'extracted_name' => $verificationResult['extractedName'] ?? null,
                'id_type' => $verificationResult['idType'] ?? null,
                'created_at' => date('Y-m-d H:i:s')
            ];
            error_log("[UploadAndVerifyID] File data to insert: " . json_encode($fileData));
            
            $fileModel = new File();
            $fileId = $fileModel->create($fileData);
            
            if ($fileId) {
                error_log("[UploadAndVerifyID] ✅ Created file_uploads record: $fileId");
            } else {
                error_log("[UploadAndVerifyID] ❌ Failed to create file_uploads record - returned NULL");
                throw new Exception("File::create() returned NULL");
            }
            
            // 6. Create user_verified_ids record (if verification was successful)
            if ($verificationResult && $verificationResult['valid']) {
                error_log("[UploadAndVerifyID] Step 6: Creating user_verified_ids record...");
                
                $userVerifiedData = [
                    'user_id' => $userId,
                    'file_id' => $fileId,
                    'verification_method' => 'ai_gemini',
                    'confidence_score' => $verificationResult['confidence'],
                    'extracted_name' => $verificationResult['extractedName'],
                    'id_type' => $verificationResult['idType'],
                    'status' => 'active'
                ];
                error_log("[UploadAndVerifyID] User verified data to insert: " . json_encode($userVerifiedData));
                
                // Check if user already has active verified ID using SupabaseClient
                $supabase = new SupabaseClient();
                $existingVerified = $supabase->select('user_verified_ids', '*', [
                    'user_id' => $userId,
                    'status' => 'active'
                ], 1);
                
                if (empty($existingVerified)) {
                    // Create new user_verified_ids record
                    $userVerifiedInsertData = [
                        'user_id' => $userVerifiedData['user_id'],
                        'file_id' => $userVerifiedData['file_id'],
                        'id_type' => $userVerifiedData['id_type'],
                        'extracted_name' => $userVerifiedData['extracted_name'],
                        'match_score' => $userVerifiedData['confidence_score'],
                        'confidence' => $userVerifiedData['confidence_score'],
                        'status' => $userVerifiedData['status']
                    ];
                    
                    $result = $supabase->insert('user_verified_ids', $userVerifiedInsertData);
                    error_log("[UploadAndVerifyID] user_verified_ids insert result: " . json_encode($result));
                } else {
                    error_log("[UploadAndVerifyID] User already has active verified ID, skipping user_verified_ids creation");
                }
            }
            
            error_log("[UploadAndVerifyID] ✅ ========== SUCCESS ==========");
            
        } catch (Exception $e) {
            error_log("[UploadAndVerifyID] ❌ ========== FAILED ==========");
            error_log("[UploadAndVerifyID] Exception: " . $e->getMessage());
            error_log("[UploadAndVerifyID] File: " . $e->getFile() . ":" . $e->getLine());
            error_log("[UploadAndVerifyID] Trace: " . $e->getTraceAsString());
            
            // Don't fail the request submission if ID upload fails
            // Just log the error
            throw $e; // Re-throw to be caught by caller
        }
    }
    
    /**
     * Upload additional documents from file upload array
     * Called during request submission when additional documents are uploaded
     */
    private function uploadAdditionalDocuments($requestId, $userId, $uploadedFiles) {
        try {
            error_log("[UploadAdditionalDocs] ========== START ==========");
            error_log("[UploadAdditionalDocs] Request ID: $requestId");
            error_log("[UploadAdditionalDocs] User ID: $userId");
            error_log("[UploadAdditionalDocs] Files count: " . count($uploadedFiles['name']));
            
            $supabase = new SupabaseClient();
            $fileModel = new File();
            $uploadedCount = 0;
            
            // Handle multiple files
            for ($i = 0; $i < count($uploadedFiles['name']); $i++) {
                if ($uploadedFiles['error'][$i] !== UPLOAD_ERR_OK) {
                    error_log("[UploadAdditionalDocs] Skipping file $i due to upload error: " . $uploadedFiles['error'][$i]);
                    continue;
                }
                
                $fileName = $uploadedFiles['name'][$i];
                $fileType = $uploadedFiles['type'][$i];
                $fileSize = $uploadedFiles['size'][$i];
                $tmpName = $uploadedFiles['tmp_name'][$i];
                
                error_log("[UploadAdditionalDocs] Processing file $i: $fileName");
                
                // Validate file
                $allowedTypes = ['application/pdf', 'image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'image/gif'];
                if (!in_array($fileType, $allowedTypes)) {
                    error_log("[UploadAdditionalDocs] Skipping file $i: invalid type $fileType");
                    continue;
                }
                
                if ($fileSize > 10 * 1024 * 1024) { // 10MB limit
                    error_log("[UploadAdditionalDocs] Skipping file $i: too large ($fileSize bytes)");
                    continue;
                }
                
                // Read file data
                $fileData = file_get_contents($tmpName);
                if (!$fileData) {
                    error_log("[UploadAdditionalDocs] Skipping file $i: failed to read");
                    continue;
                }
                
                // Upload to Supabase
                $storageFileName = 'additional_doc_' . uniqid() . '_' . time() . '_' . $fileName;
                $uploadResult = $supabase->uploadFile('documents', $storageFileName, $fileData, $fileType);
                $publicUrl = $supabase->getPublicUrl('documents', $storageFileName);
                
                // Create file_uploads record
                $fileRecord = [
                    'user_id' => $userId,
                    'request_id' => $requestId,
                    'original_name' => $fileName,
                    'file_path' => $publicUrl,
                    'file_size' => $fileSize,
                    'mime_type' => $fileType,
                    'upload_type' => 'additional_document',
                    'verification_status' => 'pending',
                    'created_at' => date('Y-m-d H:i:s')
                ];
                
                $fileId = $fileModel->create($fileRecord);
                if ($fileId) {
                    $uploadedCount++;
                    error_log("[UploadAdditionalDocs] ✅ Uploaded file $i: $fileName (ID: $fileId)");
                } else {
                    error_log("[UploadAdditionalDocs] ❌ Failed to create record for file $i: $fileName");
                }
            }
            
            error_log("[UploadAdditionalDocs] ✅ ========== SUCCESS: $uploadedCount files uploaded ==========");
            
        } catch (Exception $e) {
            error_log("[UploadAdditionalDocs] ❌ ========== FAILED ==========");
            error_log("[UploadAdditionalDocs] Exception: " . $e->getMessage());
            error_log("[UploadAdditionalDocs] File: " . $e->getFile() . ":" . $e->getLine());
            
            // Don't fail the request submission if additional docs upload fails
            // Just log the error
            throw $e; // Re-throw to be caught by caller
        }
    }
    
    /**
     * Link existing verified ID to request (no double verification)
     * Called during request submission when user already has verified ID
     */
    private function linkExistingVerifiedID($requestId, $userId) {
        try {
            error_log("[LinkVerifiedID] ========== START ==========");
            error_log("[LinkVerifiedID] Request ID: $requestId");
            error_log("[LinkVerifiedID] User ID: $userId");
            
            // 1. Check if user has active verified ID
            $supabase = new SupabaseClient();
            $existingVerified = $supabase->select('user_verified_ids', '*', [
                'user_id' => $userId,
                'status' => 'active'
            ], 1);
            
            if (empty($existingVerified)) {
                error_log("[LinkVerifiedID] ❌ No active verified ID found for user");
                throw new Exception("User does not have verified ID. Please verify ID first.");
            }
            
            $verifiedRecord = $existingVerified[0];
            error_log("[LinkVerifiedID] ✅ Found active verified ID: " . $verifiedRecord['id']);
            
            // 2. Get the file record
            $fileRecord = $supabase->select('file_uploads', '*', [
                'id' => $verifiedRecord['file_id']
            ], 1);
            
            if (empty($fileRecord)) {
                error_log("[LinkVerifiedID] ❌ File record not found for file_id: " . $verifiedRecord['file_id']);
                throw new Exception("Verified ID file not found.");
            }
            
            $file = $fileRecord[0];
            error_log("[LinkVerifiedID] ✅ Found file record: " . $file['id']);
            
            // 3. Update the request with verified ID file path
            $updateData = [
                'valid_id_file' => $file['file_path']
            ];
            
            $updateResult = $supabase->update('certificate_requests', $updateData, [
                'id' => $requestId
            ]);
            
            if ($updateResult) {
                error_log("[LinkVerifiedID] ✅ Request updated with verified ID file path");
            } else {
                error_log("[LinkVerifiedID] ❌ Failed to update request with verified ID");
                throw new Exception("Failed to link verified ID to request.");
            }
            
            error_log("[LinkVerifiedID] ✅ ========== SUCCESS ==========");
            
        } catch (Exception $e) {
            error_log("[LinkVerifiedID] ❌ ========== FAILED ==========");
            error_log("[LinkVerifiedID] Exception: " . $e->getMessage());
            error_log("[LinkVerifiedID] File: " . $e->getFile() . ":" . $e->getLine());
            throw $e; // Re-throw to be caught by caller
        }
    }
}
