<?php
require_once __DIR__ . '/../utils/Logger.php';
require_once __DIR__ . '/../utils/Response.php';

class LogController {
    
    public function getLogs() {
        try {
            $lines = $_GET['lines'] ?? 100;
            $logs = Logger::getTailLogs($lines);
            
            Response::json([
                'success' => true,
                'logs' => $logs,
                'count' => count($logs)
            ]);
        } catch (Exception $e) {
            Response::error('Failed to fetch logs: ' . $e->getMessage(), 500);
        }
    }
    
    public function streamLogs() {
        header('Content-Type: text/event-stream');
        header('Cache-Control: no-cache');
        header('Connection: keep-alive');
        
        $logFile = __DIR__ . '/../logs/requests.log';
        $lastSize = file_exists($logFile) ? filesize($logFile) : 0;
        
        while (true) {
            if (file_exists($logFile)) {
                clearstatcache();
                $currentSize = filesize($logFile);
                
                if ($currentSize > $lastSize) {
                    $handle = fopen($logFile, 'r');
                    fseek($handle, $lastSize);
                    
                    while (!feof($handle)) {
                        $line = fgets($handle);
                        if ($line) {
                            echo "data: " . trim($line) . "\n\n";
                            ob_flush();
                            flush();
                        }
                    }
                    
                    fclose($handle);
                    $lastSize = $currentSize;
                }
            }
            
            sleep(1);
            
            if (connection_aborted()) {
                break;
            }
        }
    }
}
