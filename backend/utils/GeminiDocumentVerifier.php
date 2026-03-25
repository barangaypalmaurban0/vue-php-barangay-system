<?php

require_once __DIR__ . '/../config/database.php';

/**
 * GeminiDocumentVerifier - ID Document Verification using Gemini AI
 * Enhanced with multi-API key support for increased daily quota
 */
class GeminiDocumentVerifier {
    private $apiKeys;
    private $currentKeyIndex = 0;
    private $apiUrl;
    
    public function __construct() {
        // Load environment variables
        $envPath = __DIR__ . '/../.env';
        if (file_exists($envPath)) {
            $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            foreach ($lines as $line) {
                if (strpos($line, '=') !== false && !str_starts_with($line, '#')) {
                    list($key, $value) = explode('=', $line, 2);
                    $_ENV[trim($key)] = trim($value);
                }
            }
        }
        
        // Multiple API keys - primary from .env + hardcoded backups
        $this->apiKeys = [
            $_ENV['GEMINI_API_KEY'] ?? null,                    // Primary from .env
            'AIzaSyACK0D-7melpQZAk-cXLH-KcybBRbH7pFI',         // Backup key 1
            'AIzaSyAjH04xlc1j-_dClyaSImFr_0_PUFK2IME',         // Backup key 2
            'AIzaSyDKMTP4H8ohbdfZYkhUxhyPIYVlyigWTRY',         // Backup key 3
            'AIzaSyCdzxnKmvTME-HlW1EhJKMX1hvuMpAbxx8',         // Backup key 4
        ];
        
        // Remove empty/placeholder keys
        $this->apiKeys = array_filter($this->apiKeys, function($key) {
            return !empty($key) && strpos($key, 'XXXXX') === false;
        });
        
        // Re-index array after filtering
        $this->apiKeys = array_values($this->apiKeys);
        
        $this->apiUrl = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent';
        
        if (empty($this->apiKeys)) {
            throw new Exception('Gemini API key required for ID verification. Please set GEMINI_API_KEY in environment variables');
        }
        
        error_log("[GeminiDocumentVerifier] Initialized with " . count($this->apiKeys) . " API keys for enhanced quota");
    }
    
    /**
     * Verify document using Gemini AI with multi-key support
     * @param string $imageBase64 Base64 encoded image
     * @param string $userFullName Full name to verify against
     * @return array Verification result
     */
    public function verifyDocument($imageBase64, $userFullName) {
        error_log("[GeminiDocumentVerifier] Starting verification for user: $userFullName");
        
        $attempts = 0;
        $lastError = null;
        
        // Try each API key until one works
        while ($attempts < count($this->apiKeys)) {
            $currentKey = $this->apiKeys[$this->currentKeyIndex];
            $maskedKey = substr($currentKey, 0, 10) . "..." . substr($currentKey, -4);
            
            error_log("[GeminiDocumentVerifier] Attempt " . ($attempts + 1) . "/" . count($this->apiKeys) . " using key: $maskedKey");
            
            try {
                $result = $this->attemptVerification($imageBase64, $userFullName, $currentKey);
                
                if ($result) {
                    error_log("[GeminiDocumentVerifier] Success with key index: " . $this->currentKeyIndex);
                    return $result;
                }
                
            } catch (Exception $e) {
                $lastError = $e->getMessage();
                error_log("[GeminiDocumentVerifier] Key $maskedKey failed: " . $lastError);
                
                // Check if it's a quota/limit error
                if (strpos($lastError, 'quota') !== false || 
                    strpos($lastError, 'limit') !== false ||
                    strpos($lastError, '429') !== false ||
                    strpos($lastError, 'RESOURCE_EXHAUSTED') !== false) {
                    error_log("[GeminiDocumentVerifier] Quota exhausted for key $maskedKey, switching to next key...");
                    $this->switchToNextKey();
                } else {
                    error_log("[GeminiDocumentVerifier] Non-quota error: " . $lastError);
                    // For non-quota errors, still try next key but with shorter delay
                }
            }
            
            $attempts++;
            
            // Small delay between attempts to avoid rate limiting
            if ($attempts < count($this->apiKeys)) {
                sleep(1);
            }
        }
        
        error_log("[GeminiDocumentVerifier] All " . count($this->apiKeys) . " API keys exhausted. Last error: " . $lastError);
        
        // Return user-friendly error response
        $errorMessage = $this->getUserFriendlyError($lastError);
        
        return [
            "valid" => false,
            "idType" => null,
            "extractedName" => null,
            "registeredName" => $userFullName,
            "nameMatch" => false,
            "matchScore" => 0,
            "confidence" => 0,
            "reason" => $errorMessage,
            "error" => true,
            "errorType" => "service_error",
            "provider" => "gemini_multi_key"
        ];
    }
    
    /**
     * Attempt verification with a specific API key
     */
    private function attemptVerification($imageBase64, $userFullName, $apiKey) {
        // Check image size
        $imageSize = strlen($imageBase64);
        error_log("[GeminiDocumentVerifier] Base64 size: " . number_format($imageSize) . " characters");
        
        // Gemini size limits
        $maxSize = 15 * 1024 * 1024;
        if ($imageSize > $maxSize) {
            throw new Exception("Image too large. Please use a smaller image.");
        }
        
        $prompt = $this->buildVerificationPrompt($userFullName);
        $payload = $this->buildAPIPayload($imageBase64, $prompt);
        
        $startTime = microtime(true);
        $response = $this->callAPI($payload, $apiKey);
        $result = $this->processAPIResponse($response);
        
        $duration = round((microtime(true) - $startTime) * 1000, 2);
        error_log("[GeminiDocumentVerifier] API call completed in {$duration}ms");
        
        return $result;
    }
    
    /**
     * Switch to next available API key
     */
    private function switchToNextKey() {
        $this->currentKeyIndex = ($this->currentKeyIndex + 1) % count($this->apiKeys);
        error_log("[GeminiDocumentVerifier] Switched to key index: " . $this->currentKeyIndex);
    }
    
    /**
     * Convert technical errors to user-friendly messages
     */
    private function getUserFriendlyError($errorMessage) {
        if (strpos($errorMessage, "timeout") !== false) {
            return "Service is slow, retrying automatically...";
        } elseif (strpos($errorMessage, "quota") !== false || strpos($errorMessage, "limit") !== false) {
            return "Daily verification limit reached across all services, please try again tomorrow";
        } elseif (strpos($errorMessage, "Connection issue") !== false || strpos($errorMessage, "network") !== false) {
            return "Connection issue, please check internet";
        } elseif (strpos($errorMessage, "API key") !== false) {
            return "ID verification service configuration error. Please contact support.";
        } elseif (strpos($errorMessage, "too large") !== false) {
            return "Image file is too large. Please use a smaller image file.";
        } else {
            return "Service temporarily unavailable, please try again";
        }
    }
    
    /**
     * Build verification prompt (same as before)
     */
    private function buildVerificationPrompt($userFullName) {
        $acceptedIds = [
            "National ID", "Philippine Passport", "Driver's License", 
            "SSS Card", "UMID Card", "Postal ID", "Senior Citizen's ID Card",
            "Student ID"
        ];
        
        if (!empty($userFullName)) {
            return "You are a Philippine ID document validator with name verification.

TASK: Validate if this is a genuine Philippine government-issued ID and verify name ownership.

ACCEPTED ID TYPES: " . implode(", ", $acceptedIds) . "

USER'S REGISTERED NAME: $userFullName

CRITICAL: You MUST respond with valid JSON only. Do NOT add any text before or after the JSON.

SUCCESS EXAMPLE (names match):
{
    \"valid\": true,
    \"idType\": \"National ID\",
    \"extractedName\": \"RONAMIE OLPINDO FRIGILLANA\",
    \"registeredName\": \"$userFullName\",
    \"nameMatch\": true,
    \"matchScore\": 95,
    \"confidence\": 90,
    \"reason\": \"ID verified successfully. Names match.\"
}

FAILURE EXAMPLE (names don't match):
{
    \"valid\": false,
    \"idType\": \"National ID\",
    \"extractedName\": \"JUAN SANTOS DELA CRUZ\",
    \"registeredName\": \"$userFullName\",
    \"nameMatch\": false,
    \"matchScore\": 0,
    \"confidence\": 90,
    \"reason\": \"The name on the ID 'JUAN SANTOS DELA CRUZ' does not match your registered name '$userFullName'. Please ensure you upload your own government ID.\"
}

NAME MATCHING RULES:
- Extract FULL NAME exactly as written on the ID (all caps, with middle name)
- Be FORGIVING with name matching - handle typos, OCR errors, variations
- Example: \"RONAMIE OLINDO FRIGILLANA\" should match \"Ronamie Olpindo Frigillana\" (60%+ similarity is OK)
- Handle variations: middle name/initial, nicknames, suffixes (Jr., Sr., III), spacing
- matchScore: 0-100 based on similarity (100 = exact, 60-99 = acceptable, 0-59 = no match)
- nameMatch: true if matchScore >= 60 (be lenient!)
- confidence: 0-100 based on image/text clarity (how clear is the ID photo)

VALIDATION RULES:
- Be LENIENT: accept government IDs even if slightly blurry or worn
- ALWAYS extract the name from the ID, even if it doesn't match perfectly
- ALWAYS identify the ID type if it's a valid government ID
- Set valid=true if: (1) it's a government ID AND (2) names are similar (matchScore >= 60)
- Set valid=false ONLY if: (1) clearly not a government ID OR (2) names are completely different (matchScore < 60)
- When in doubt about name similarity, be generous with the matchScore";
        } else {
            return "You are a Philippine ID document validator.

TASK: Validate if this is a genuine Philippine government-issued ID.

ACCEPTED ID TYPES: " . implode(", ", $acceptedIds) . "

CRITICAL: You MUST respond with valid JSON only. Do NOT add any text before or after the JSON.

SUCCESS EXAMPLE:
{
    \"valid\": true,
    \"idType\": \"National ID\",
    \"extractedName\": \"JUAN SANTOS DELA CRUZ\",
    \"registeredName\": \"Sample User\",
    \"nameMatch\": true,
    \"matchScore\": 100,
    \"confidence\": 90,
    \"reason\": \"Valid government ID detected. Login to verify name ownership.\"
}

RULES:
- Be strict: reject selfies, screenshots, blurry IDs, non-government documents
- Extract FULL NAME exactly as written on the ID
- For non-logged-in users, set nameMatch=true and matchScore=100 if ID is valid
- confidence: 0-100 based on image/text clarity";
        }
    }
    
    /**
     * Build API payload for Gemini
     */
    private function buildAPIPayload($imageBase64, $prompt) {
        // Remove data URL prefix if present
        if (strpos($imageBase64, 'data:image') === 0) {
            $imageBase64 = substr($imageBase64, strpos($imageBase64, ',') + 1);
        }
        
        return [
            "contents" => [
                [
                    "parts" => [
                        [
                            "text" => $prompt
                        ],
                        [
                            "inline_data" => [
                                "mime_type" => "image/jpeg",
                                "data" => $imageBase64
                            ]
                        ]
                    ]
                ]
            ],
            "generationConfig" => [
                "temperature" => 0.1,
                "topK" => 32,
                "topP" => 1,
                "maxOutputTokens" => 8192
            ],
            "safetySettings" => [
                [
                    "category" => "HARM_CATEGORY_HARASSMENT",
                    "threshold" => "BLOCK_MEDIUM_AND_ABOVE"
                ],
                [
                    "category" => "HARM_CATEGORY_HATE_SPEECH",
                    "threshold" => "BLOCK_MEDIUM_AND_ABOVE"
                ],
                [
                    "category" => "HARM_CATEGORY_SEXUALLY_EXPLICIT",
                    "threshold" => "BLOCK_MEDIUM_AND_ABOVE"
                ],
                [
                    "category" => "HARM_CATEGORY_DANGEROUS_CONTENT",
                    "threshold" => "BLOCK_MEDIUM_AND_ABOVE"
                ]
            ]
        ];
    }
    
    /**
     * Call Gemini API with specific key
     */
    private function callAPI($payload, $apiKey) {
        $url = $this->apiUrl . '?key=' . $apiKey;
        
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => false
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        
        if ($curlError) {
            throw new Exception("cURL Error: $curlError");
        }
        
        if ($httpCode !== 200) {
            $errorData = json_decode($response, true);
            $errorMsg = $errorData['error']['message'] ?? "HTTP $httpCode error";
            
            // Add HTTP code to error for better quota detection
            if ($httpCode == 429) {
                $errorMsg = "429 RESOURCE_EXHAUSTED: " . $errorMsg;
            }
            
            throw new Exception("Gemini API Error: $errorMsg");
        }
        
        return json_decode($response, true);
    }
    
    /**
     * Process API response
     */
    private function processAPIResponse($response) {
        if (!isset($response['candidates'][0]['content']['parts'][0]['text'])) {
            throw new Exception('Invalid Gemini API response format');
        }
        
        $content = trim($response['candidates'][0]['content']['parts'][0]['text']);
        
        // Extract JSON from response
        $jsonStart = strpos($content, '{');
        $jsonEnd = strrpos($content, '}');
        
        if ($jsonStart === false || $jsonEnd === false) {
            throw new Exception('No JSON found in API response');
        }
        
        $jsonContent = substr($content, $jsonStart, $jsonEnd - $jsonStart + 1);
        $aiResult = json_decode($jsonContent, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception('Invalid JSON in API response: ' . json_last_error_msg());
        }
        
        // Validate and return result
        $result = [
            "valid" => $aiResult['valid'] ?? false,
            "idType" => $aiResult['idType'] ?? null,
            "extractedName" => $aiResult['extractedName'] ?? null,
            "registeredName" => $aiResult['registeredName'] ?? null,
            "nameMatch" => $aiResult['nameMatch'] ?? false,
            "matchScore" => max(0, min(100, (int)($aiResult['matchScore'] ?? 0))),
            "confidence" => max(0, min(100, (int)($aiResult['confidence'] ?? 0))),
            "reason" => $aiResult['reason'] ?? 'Verification completed',
            "provider" => "gemini_multi_key"
        ];
        
        error_log("[GeminiDocumentVerifier] Verification result: " . json_encode($result));
        
        return $result;
    }
}