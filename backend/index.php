<?php
// Force CORS headers for all requests
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Credentials: true');
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Enhanced startup sequence with comprehensive error handling
try {
    // Load environment variables from .env file
    if (file_exists(__DIR__ . '/.env')) {
        $lines = file(__DIR__ . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            if (strpos(trim($line), '#') === 0) {
                continue;
            }
            [$name, $value] = explode('=', $line, 2);
            $name = trim($name);
            $value = trim($value);
            $_ENV[$name] = $value;
            putenv("$name=$value"); // Also set for getenv()
        }
    } else {
        error_log('WARNING: .env file not found. Using system environment variables only.');
    }
    
    // Load core utilities first
    require_once __DIR__ . '/utils/Response.php';
    require_once __DIR__ . '/utils/EnvironmentValidator.php';
    
    // Initialize response handler
    Response::initialize();
    
    // Validate environment configuration
    try {
        EnvironmentValidator::initialize();
    } catch (Exception $e) {
        $requiredVars = EnvironmentValidator::getRequiredVariables();
        $missingVars = [];
        foreach ($requiredVars as $varName => $config) {
            if ($config['required'] && empty($_ENV[$varName])) {
                $missingVars[] = $varName . ' (' . $config['description'] . ')';
            }
        }
        Response::configurationError($e->getMessage(), $missingVars);
    }
    
    // Load remaining configuration and dependencies
    require_once __DIR__ . '/config/database.php';
    require_once __DIR__ . '/config/config.php';
    require_once __DIR__ . '/middleware/Auth.php';
    require_once __DIR__ . '/middleware/RateLimit.php';
    require_once __DIR__ . '/utils/Logger.php';
    
    // Test database connectivity on startup
    try {
        $database = new Database();
        $status = $database->getConfigStatus();
        if (!$status['supabase_url_set']) {
            throw new Exception('Database configuration incomplete');
        }
    } catch (Exception $e) {
        error_log('Database initialization warning: ' . $e->getMessage());
        // Continue anyway - some endpoints might not need database
    }
    
} catch (Exception $e) {
    // Critical startup error
    error_log('CRITICAL: Application startup failed - ' . $e->getMessage());
    
    if (class_exists('Response')) {
        Response::serverError('Application startup failed', $e);
    } else {
        // Fallback response if Response class isn't loaded
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'error' => 'Application startup failed',
            'message' => 'Critical configuration error. Check server logs.',
            'timestamp' => date('c')
        ]);
        exit;
    }
}

// Simple router with enhanced error handling
$requestUri = $_SERVER['REQUEST_URI'];
$requestMethod = $_SERVER['REQUEST_METHOD'];

// Log incoming request
Logger::logRequest($requestMethod, $requestUri);

// Remove base path and query string
$path = parse_url($requestUri, PHP_URL_PATH);

// HOSTINGER DEPLOYMENT: Handle path prefixes properly
// ORDER IS IMPORTANT: More specific patterns first!
$path = preg_replace('#^/barangay-backend/api/v1#', '', $path);
$path = preg_replace('#^/barangay-backend#', '', $path);
$path = preg_replace('#^/backend/api/v1#', '', $path);
$path = preg_replace('#^/backend#', '', $path);
$path = preg_replace('#^/api/v1#', '', $path);
$path = preg_replace('#^/api#', '', $path); // ← CRITICAL FIX: was missing in bag-o

// If path is empty, set to root
if (empty($path)) {
    $path = '/';
}

// Route handling with comprehensive error catching
try {
    switch (true) {
        // Health check endpoint
        case $path === '/health' && $requestMethod === 'GET':
            $healthStatus = [
                'status' => 'healthy',
                'timestamp' => date('c'),
                'environment' => EnvironmentValidator::getValidationStatus(),
                'response_stats' => Response::getStats()
            ];
            Response::success($healthStatus, 'Application is healthy');
            break;
            

        // Auth routes (stricter rate limiting)
        case $path === '/auth/login' && $requestMethod === 'POST':
            RateLimit::check('auth');
            require __DIR__ . '/controllers/AuthController.php';
            $controller = new AuthController();
            $controller->login();
            break;
            
        case $path === '/auth/register' && $requestMethod === 'POST':
            RateLimit::check('auth');
            require __DIR__ . '/controllers/AuthController.php';
            $controller = new AuthController();
            $controller->register();
            break;
            
        case $path === '/auth/me' && $requestMethod === 'GET':
            RateLimit::check('default');
            require __DIR__ . '/controllers/AuthController.php';
            $controller = new AuthController();
            $controller->me();
            break;
            
        case $path === '/auth/logout' && $requestMethod === 'POST':
            RateLimit::check('default');
            require __DIR__ . '/controllers/AuthController.php';
            $controller = new AuthController();
            $controller->logout();
            break;
            
        case $path === '/auth/profile' && $requestMethod === 'PUT':
            RateLimit::check('default');
            require __DIR__ . '/controllers/AuthController.php';
            $controller = new AuthController();
            $controller->updateProfile();
            break;
            
        // Residents routes
        case $path === '/residents' && $requestMethod === 'GET':
            RateLimit::check('default');
            require __DIR__ . '/controllers/ResidentController.php';
            $controller = new ResidentController();
            $controller->index();
            break;
            
        case $path === '/residents' && $requestMethod === 'POST':
            RateLimit::check('default');
            require __DIR__ . '/controllers/ResidentController.php';
            $controller = new ResidentController();
            $controller->store();
            break;
            
        case preg_match('/^\/residents\/([a-f0-9-]+)$/', $path, $matches) && $requestMethod === 'GET':
            RateLimit::check('default');
            require __DIR__ . '/controllers/ResidentController.php';
            $controller = new ResidentController();
            $controller->show($matches[1]);
            break;
            
        case preg_match('/^\/residents\/([a-f0-9-]+)$/', $path, $matches) && $requestMethod === 'PUT':
            RateLimit::check('default');
            require __DIR__ . '/controllers/ResidentController.php';
            $controller = new ResidentController();
            $controller->update($matches[1]);
            break;
            
        case preg_match('/^\/residents\/([a-f0-9-]+)$/', $path, $matches) && $requestMethod === 'DELETE':
            RateLimit::check('default');
            require __DIR__ . '/controllers/ResidentController.php';
            $controller = new ResidentController();
            $controller->destroy($matches[1]);
            break;
            
        case preg_match('/^\/residents\/([a-f0-9-]+)\/approve$/', $path, $matches) && $requestMethod === 'POST':
            RateLimit::check('default');
            require __DIR__ . '/controllers/ResidentController.php';
            $controller = new ResidentController();
            $controller->approve($matches[1]);
            break;
            
        // Requests routes
        case $path === '/requests' && $requestMethod === 'GET':
            RateLimit::check('default');
            require __DIR__ . '/controllers/RequestController.php';
            $controller = new RequestController();
            $controller->index();
            break;
            
        case $path === '/requests' && $requestMethod === 'POST':
            RateLimit::check('default');
            require __DIR__ . '/controllers/RequestController.php';
            $controller = new RequestController();
            $controller->store();
            break;
            
        case preg_match('/^\/requests\/([a-f0-9-]+)$/', $path, $matches) && $requestMethod === 'GET':
            RateLimit::check('default');
            require __DIR__ . '/controllers/RequestController.php';
            $controller = new RequestController();
            $controller->show($matches[1]);
            break;
            
        case preg_match('/^\/requests\/([a-f0-9-]+)\/approve$/', $path, $matches) && $requestMethod === 'POST':
            RateLimit::check('default');
            require __DIR__ . '/controllers/RequestController.php';
            $controller = new RequestController();
            $controller->approve($matches[1]);
            break;
            
        case preg_match('/^\/requests\/([a-f0-9-]+)\/deny$/', $path, $matches) && $requestMethod === 'POST':
            RateLimit::check('default');
            require __DIR__ . '/controllers/RequestController.php';
            $controller = new RequestController();
            $controller->deny($matches[1]);
            break;
            
        case preg_match('/^\/requests\/([a-f0-9-]+)\/certificate$/', $path, $matches) && $requestMethod === 'GET':
            RateLimit::check('default');
            require __DIR__ . '/controllers/RequestController.php';
            $controller = new RequestController();
            $controller->downloadCertificate($matches[1]);
            break;
            
        case preg_match('/^\/requests\/([a-f0-9-]+)\/documents$/', $path, $matches) && $requestMethod === 'POST':
            RateLimit::check('file'); // Use file rate limit for document uploads
            require __DIR__ . '/controllers/RequestController.php';
            $controller = new RequestController();
            $controller->uploadDocuments($matches[1]);
            break;
            
        // Preview routes (OPTIONAL AUTHENTICATION - works with or without login)
        case $path === '/requests/preview' && $requestMethod === 'POST':
            RateLimit::check('default');
            require __DIR__ . '/controllers/RequestController.php';
            $controller = new RequestController();
            $controller->generatePreview();
            break;
            
        case preg_match('/^\/requests\/preview\/(.+)$/', $path, $matches) && $requestMethod === 'GET':
            RateLimit::check('default');
            require __DIR__ . '/controllers/RequestController.php';
            $controller = new RequestController();
            $controller->viewPreview($matches[1]);
            break;
            
        // Claim routes
        case preg_match('/^\/claims\/([a-f0-9-]+)\/mark-claimed$/', $path, $matches) && $requestMethod === 'POST':
            RateLimit::check('default');
            require __DIR__ . '/controllers/ClaimController.php';
            $controller = new ClaimController();
            $controller->markAsClaimed($matches[1]);
            break;
            
        // File routes (special rate limiting for uploads)
        case $path === '/files/avatar' && $requestMethod === 'POST':
            RateLimit::check('file');
            require __DIR__ . '/controllers/FileController.php';
            $controller = new FileController();
            $controller->uploadAvatar();
            break;
            
        case $path === '/files/document' && $requestMethod === 'POST':
            RateLimit::check('file');
            require __DIR__ . '/controllers/FileController.php';
            $controller = new FileController();
            $controller->uploadDocument();
            break;
            
        case $path === '/files/user' && $requestMethod === 'GET':
            RateLimit::check('default');
            require __DIR__ . '/controllers/FileController.php';
            $controller = new FileController();
            $controller->getUserFiles();
            break;
            
        case preg_match('/^\/files\/([a-f0-9-]+)$/', $path, $matches) && $requestMethod === 'GET':
            RateLimit::check('default');
            require __DIR__ . '/controllers/FileController.php';
            $controller = new FileController();
            $controller->download($matches[1]);
            break;
            
        case preg_match('/^\/files\/([a-f0-9-]+)$/', $path, $matches) && $requestMethod === 'DELETE':
            RateLimit::check('default');
            require __DIR__ . '/controllers/FileController.php';
            $controller = new FileController();
            $controller->delete($matches[1]);
            break;
            
        // NEW: ID Verification routes (SAFE ADDITION - does not affect existing functionality)
        case $path === '/id-verification/verify' && $requestMethod === 'POST':
            RateLimit::check('file'); // Use file rate limit for image uploads
            require __DIR__ . '/controllers/IDVerificationController.php';
            $controller = new IDVerificationController();
            $controller->verifyID();
            break;
            
        case $path === '/id-verification/status' && $requestMethod === 'GET':
            RateLimit::check('default');
            require __DIR__ . '/controllers/IDVerificationController.php';
            $controller = new IDVerificationController();
            $controller->getVerificationStatus();
            break;
            
        // Dashboard routes
        case $path === '/dashboard/stats' && $requestMethod === 'GET':
            RateLimit::check('default');
            require __DIR__ . '/controllers/DashboardController.php';
            $controller = new DashboardController();
            $controller->stats();
            break;
            
        
        case $path === '/dashboard/recent-activity' && $requestMethod === 'GET':
            RateLimit::check('default');
            require __DIR__ . '/controllers/DashboardController.php';
            $controller = new DashboardController();
            $controller->getRecentActivity();
            break;
            // Report routes
        case $path === '/reports/activity-logs' && $requestMethod === 'GET':
            RateLimit::check('default');
            require __DIR__ . '/controllers/ReportController.php';
            $controller = new ReportController();
            $controller->getActivityLogs();
            break;
            
        case $path === '/reports/actions' && $requestMethod === 'GET':
            RateLimit::check('default');
            require __DIR__ . '/controllers/ReportController.php';
            $controller = new ReportController();
            $controller->getActions();
            break;
            
        case $path === '/reports/entity-types' && $requestMethod === 'GET':
            RateLimit::check('default');
            require __DIR__ . '/controllers/ReportController.php';
            $controller = new ReportController();
            $controller->getEntityTypes();
            break;
            
        case $path === '/reports/export-pdf' && $requestMethod === 'POST':
            RateLimit::check('default');
            require __DIR__ . '/controllers/ReportController.php';
            $controller = new ReportController();
            $controller->exportPDF();
            break;
            
        case $path === '/reports/export-excel' && $requestMethod === 'POST':
            RateLimit::check('default');
            require __DIR__ . '/controllers/ReportController.php';
            $controller = new ReportController();
            $controller->exportExcel();
            break;
            
        // Log routes
        case $path === '/logs' && $requestMethod === 'GET':
            require __DIR__ . '/controllers/LogController.php';
            $controller = new LogController();
            $controller->getLogs();
            break;
            
        case $path === '/logs/stream' && $requestMethod === 'GET':
            require __DIR__ . '/controllers/LogController.php';
            $controller = new LogController();
            $controller->streamLogs();
            break;
            
        // Undo routes
        case preg_match('/^\/undo\/approve\/([a-f0-9-]+)$/', $path, $matches) && $requestMethod === 'POST':
            RateLimit::check('default');
            require __DIR__ . '/controllers/UndoController.php';
            $controller = new UndoController();
            $result = $controller->undoApprove($matches[1]);
            if ($result['success']) {
                Response::success($result['data'] ?? null, $result['message']);
            } else {
                Response::error($result['message'], 400);
            }
            break;
            
        case preg_match('/^\/undo\/deny\/([a-f0-9-]+)$/', $path, $matches) && $requestMethod === 'POST':
            RateLimit::check('default');
            require __DIR__ . '/controllers/UndoController.php';
            $controller = new UndoController();
            $result = $controller->undoDeny($matches[1]);
            if ($result['success']) {
                Response::success($result['data'] ?? null, $result['message']);
            } else {
                Response::error($result['message'], 400);
            }
            break;
            
        case preg_match('/^\/undo\/claim\/([a-f0-9-]+)$/', $path, $matches) && $requestMethod === 'POST':
            RateLimit::check('default');
            require __DIR__ . '/controllers/UndoController.php';
            $controller = new UndoController();
            $result = $controller->undoMarkClaimed($matches[1]);
            if ($result['success']) {
                Response::success($result['data'] ?? null, $result['message']);
            } else {
                Response::error($result['message'], 400);
            }
            break;
            
        // Notification routes
        case $path === '/notifications' && $requestMethod === 'GET':
            RateLimit::check('default');
            require __DIR__ . '/controllers/NotificationController.php';
            $controller = new NotificationController();
            $controller->index();
            break;
            
        case $path === '/notifications/unread-count' && $requestMethod === 'GET':
            RateLimit::check('default');
            require __DIR__ . '/controllers/NotificationController.php';
            $controller = new NotificationController();
            $controller->getUnreadCount();
            break;
            
        case preg_match('/^\/notifications\/([a-f0-9-]+)\/read$/', $path, $matches) && $requestMethod === 'POST':
            RateLimit::check('default');
            require __DIR__ . '/controllers/NotificationController.php';
            $controller = new NotificationController();
            $controller->markAsRead($matches[1]);
            break;
            
        case $path === '/notifications/mark-all-read' && $requestMethod === 'POST':
            RateLimit::check('default');
            require __DIR__ . '/controllers/NotificationController.php';
            $controller = new NotificationController();
            $controller->markAllAsRead();
            break;
            
        case preg_match('/^\/notifications\/([a-f0-9-]+)$/', $path, $matches) && $requestMethod === 'DELETE':
            RateLimit::check('default');
            require __DIR__ . '/controllers/NotificationController.php';
            $controller = new NotificationController();
            $controller->delete($matches[1]);
            break;
            
        case $path === '/notifications/send-claim-reminders' && $requestMethod === 'POST':
            RateLimit::check('default');
            require __DIR__ . '/controllers/NotificationController.php';
            $controller = new NotificationController();
            $controller->sendClaimReminders();
            break;
            
    
        // Admin routes
        case $path === '/admin/create' && $requestMethod === 'POST':
            RateLimit::check('auth');
            require __DIR__ . '/controllers/AdminController.php';
            $controller = new AdminController();
            $controller->createAdmin();
            break;
            
        case $path === '/admin' && $requestMethod === 'GET':
            RateLimit::check('default');
            require __DIR__ . '/controllers/AdminController.php';
            $controller = new AdminController();
            $controller->index();
            break;
            
        // Admin 2FA routes
        case $path === '/auth/admin/verify-2fa' && $requestMethod === 'POST':
            RateLimit::check('auth');
            require __DIR__ . '/controllers/AuthController.php';
            $controller = new AuthController();
            $controller->verifyAdmin2FA();
            break;
            
        default:
            Response::notFound("Route not found: {$requestMethod} {$path}");
    }
    
} catch (PDOException $e) {
    // Database-specific errors
    Response::databaseError('Database operation failed', $e);
} catch (Exception $e) {
    // General application errors
    Response::serverError('An unexpected error occurred', $e);
} catch (Error $e) {
    // PHP fatal errors
    error_log('FATAL ERROR: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    Response::serverError('A critical error occurred');
}
