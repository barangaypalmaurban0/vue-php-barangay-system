<?php
class Logger {
    private static $logFile = __DIR__ . '/../logs/app.log';
    private static $requestLogFile = __DIR__ . '/../logs/requests.log';
    
    public static function init() {
        $logDir = __DIR__ . '/../logs';
        if (!file_exists($logDir)) {
            mkdir($logDir, 0777, true);
        }
    }
    
    public static function logRequest($method, $endpoint, $data = []) {
        self::init();
        $timestamp = date('Y-m-d H:i:s');
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
        
        $logEntry = [
            'timestamp' => $timestamp,
            'method' => $method,
            'endpoint' => $endpoint,
            'ip' => $ip,
            'user_agent' => substr($userAgent, 0, 100) // Limit length
        ];
        
        // Only log data if it's small
        if (!empty($data) && json_encode($data) && strlen(json_encode($data)) < 1000) {
            $logEntry['data'] = $data;
        }
        
        $logLine = json_encode($logEntry, JSON_UNESCAPED_SLASHES) . PHP_EOL;
        @file_put_contents(self::$requestLogFile, $logLine, FILE_APPEND | LOCK_EX);
        
        // Also output to console for real-time monitoring
        error_log("REQUEST: $method $endpoint from $ip");
    }
    
    public static function logResponse($endpoint, $statusCode, $duration) {
        self::init();
        $timestamp = date('Y-m-d H:i:s');
        
        $logEntry = [
            'timestamp' => $timestamp,
            'endpoint' => $endpoint,
            'status' => $statusCode,
            'duration_ms' => round($duration * 1000, 2)
        ];
        
        $logLine = json_encode($logEntry, JSON_UNESCAPED_SLASHES) . PHP_EOL;
        @file_put_contents(self::$requestLogFile, $logLine, FILE_APPEND | LOCK_EX);
        
        error_log("RESPONSE: $endpoint - $statusCode ({$logEntry['duration_ms']}ms)");
    }
    
    public static function logError($message, $context = []) {
        self::init();
        $timestamp = date('Y-m-d H:i:s');
        
        $logEntry = [
            'timestamp' => $timestamp,
            'level' => 'ERROR',
            'message' => $message,
            'context' => $context,
            'trace' => debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 5)
        ];
        
        $logLine = json_encode($logEntry) . PHP_EOL;
        file_put_contents(self::$logFile, $logLine, FILE_APPEND);
        
        error_log("ERROR: $message");
    }
    
    public static function logInfo($message, $context = []) {
        self::init();
        $timestamp = date('Y-m-d H:i:s');
        
        $logEntry = [
            'timestamp' => $timestamp,
            'level' => 'INFO',
            'message' => $message,
            'context' => $context
        ];
        
        $logLine = json_encode($logEntry) . PHP_EOL;
        file_put_contents(self::$logFile, $logLine, FILE_APPEND);
        
        error_log("INFO: $message");
    }
    
    public static function getTailLogs($lines = 50) {
        self::init();
        
        $logs = [];
        
        if (file_exists(self::$requestLogFile)) {
            $requestLogs = self::tail(self::$requestLogFile, $lines);
            foreach ($requestLogs as $log) {
                $logs[] = json_decode($log, true);
            }
        }
        
        usort($logs, function($a, $b) {
            return strtotime($b['timestamp']) - strtotime($a['timestamp']);
        });
        
        return array_slice($logs, 0, $lines);
    }
    
    private static function tail($file, $lines = 50) {
        $handle = fopen($file, "r");
        $linecounter = $lines;
        $pos = -2;
        $beginning = false;
        $text = [];
        
        while ($linecounter > 0) {
            $t = " ";
            while ($t != "\n") {
                if (fseek($handle, $pos, SEEK_END) == -1) {
                    $beginning = true;
                    break;
                }
                $t = fgetc($handle);
                $pos--;
            }
            $linecounter--;
            if ($beginning) {
                rewind($handle);
            }
            $text[$lines - $linecounter - 1] = fgets($handle);
            if ($beginning) break;
        }
        fclose($handle);
        return array_reverse($text);
    }
}
