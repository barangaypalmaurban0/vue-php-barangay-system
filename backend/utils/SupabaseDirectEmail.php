<?php
/**
 * Supabase Direct Email Service - No Magic Link, Direct Email Sending
 */
class SupabaseDirectEmail {
    private $enabled;
    private $supabaseUrl;
    private $supabaseKey;
    
    public function __construct() {
        // Load environment
        $this->loadEnvironment();
        
        $this->supabaseUrl = getenv("SUPABASE_URL");
        $this->supabaseKey = getenv("SUPABASE_ANON_KEY");
        $this->enabled = getenv("EMAIL_ENABLED") === "true";
        
        error_log("SupabaseDirectEmail: Initialized - Enabled: " . ($this->enabled ? "YES" : "NO"));
        error_log("SupabaseDirectEmail: URL: " . ($this->supabaseUrl ? "SET" : "NOT SET"));
    }
    
    private function loadEnvironment() {
        $envPaths = [
            __DIR__ . "/../.env",
            __DIR__ . "/../../.env",
            __DIR__ . "/../../../.env"
        ];
        
        foreach ($envPaths as $envPath) {
            if (file_exists($envPath)) {
                $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
                
                foreach ($lines as $line) {
                    if (strpos($line, "=") !== false && strpos($line, "#") !== 0) {
                        list($key, $value) = explode("=", $line, 2);
                        $key = trim($key);
                        $value = trim($value);
                        putenv("$key=$value");
                        $_ENV[$key] = $value;
                    }
                }
                
                error_log("SupabaseDirectEmail: Environment loaded from $envPath");
                return true;
            }
        }
        
        return false;
    }
    
    public function sendApprovalEmail($userEmail, $requestData) {
        if (!$this->enabled) {
            error_log("SupabaseDirectEmail: Email disabled");
            return ["success" => false, "message" => "Email disabled"];
        }
        
        $subject = "Certificate Approved - " . ($requestData["certificate_type"] ?? "Certificate");
        $htmlContent = $this->createApprovalEmailHTML($requestData);
        
        return $this->sendDirectEmail($userEmail, $subject, $htmlContent);
    }
    
    private function createApprovalEmailHTML($requestData) {
        $certificateType = $requestData["certificate_type"] ?? "Certificate";
        $purpose = $requestData["purpose"] ?? "General purpose";
        $currentDate = date("F j, Y \a\t g:i A");
        
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset=\"UTF-8\">
            <title>Certificate Approved</title>
        </head>
        <body style=\"margin: 0; padding: 0; font-family: Arial, sans-serif;\">
            <div style=\"max-width: 600px; margin: 0 auto; border: 1px solid #ddd; border-radius: 8px; overflow: hidden;\">
                <!-- Blue Header -->
                <div style=\"background: #2196F3; color: white; padding: 20px; text-align: center;\">
                    <h2 style=\"margin: 0; font-size: 24px;\">✅ Certificate Approved!</h2>
                    <p style=\"margin: 5px 0 0 0; font-size: 14px;\">Your certificate is ready for download</p>
                </div>
                
                <!-- Content -->
                <div style=\"padding: 30px 20px; background: #f9f9f9;\">
                    <p style=\"font-size: 16px; margin-bottom: 20px;\">Dear Resident,</p>
                    
                    <p style=\"font-size: 16px; line-height: 1.6; margin-bottom: 25px;\">
                        Great news! Your certificate request has been <strong>approved</strong> by Palma-Urbano Barangay.
                    </p>
                    
                    <!-- Certificate Details -->
                    <div style=\"background: white; padding: 20px; border-left: 4px solid #2196F3; margin: 25px 0; border-radius: 4px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);\">
                        <h3 style=\"margin: 0 0 15px 0; color: #333; font-size: 18px;\">📋 Certificate Details:</h3>
                        <table style=\"width: 100%; border-collapse: collapse;\">
                            <tr>
                                <td style=\"padding: 8px 0; font-weight: bold; color: #555; width: 40%;\">Certificate Type:</td>
                                <td style=\"padding: 8px 0; color: #333;\">$certificateType</td>
                            </tr>
                            <tr>
                                <td style=\"padding: 8px 0; font-weight: bold; color: #555;\">Purpose:</td>
                                <td style=\"padding: 8px 0; color: #333;\">$purpose</td>
                            </tr>
                            <tr>
                                <td style=\"padding: 8px 0; font-weight: bold; color: #555;\">Status:</td>
                                <td style=\"padding: 8px 0; color: #333; font-weight: bold;\">✅ Approved</td>
                            </tr>
                            <tr>
                                <td style=\"padding: 8px 0; font-weight: bold; color: #555;\">Approved Date:</td>
                                <td style=\"padding: 8px 0; color: #333;\">$currentDate</td>
                            </tr>
                        </table>
                    </div>
                    
                    <!-- Download Instructions -->
                    <div style=\"background: #e3f2fd; padding: 20px; border-radius: 4px; margin: 25px 0;\">
                        <h3 style=\"margin: 0 0 15px 0; color: #1976d2; font-size: 18px;\">📥 Download Your Certificate</h3>
                        <p style=\"margin: 0; line-height: 1.6; color: #333;\">
                            You can now download your certificate by:
                        </p>
                        <ol style=\"margin: 10px 0 0 20px; color: #333;\">
                            <li>Logging into your account at <strong>localhost:3000</strong></li>
                            <li>Going to <strong>My Requests</strong></li>
                            <li>Clicking the <strong>Download</strong> button</li>
                        </ol>
                    </div>
                    
                    <p style=\"font-size: 16px; line-height: 1.6; margin-top: 25px;\">
                        Thank you for using our online service!
                    </p>
                </div>
                
                <!-- Footer -->
                <div style=\"background: #f5f5f5; padding: 20px; text-align: center; border-top: 1px solid #ddd;\">
                    <p style=\"margin: 0; color: #666; font-size: 12px; line-height: 1.5;\">
                        This is an automated message from <strong>Palma-Urbano Barangay Management System</strong><br>
                        📧 barangaypalmaurban0@gmail.com | 📞 Tel. No. 429-4085<br>
                        Sofia V. Reyes Alley, Yandoc St., Baguio City
                    </p>
                </div>
            </div>
        </body>
        </html>";
    }
    
    private function sendDirectEmail($to, $subject, $htmlContent) {
        try {
            error_log("SupabaseDirectEmail: Sending direct email to $to");
            
            // Use Supabase Edge Function or direct SMTP via Supabase
            // For now, use a simple approach with Supabase REST API
            $ch = curl_init();
            
            // Use Supabase REST API to trigger email
            curl_setopt($ch, CURLOPT_URL, $this->supabaseUrl . "/rest/v1/rpc/send_email");
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
                "recipient_email" => $to,
                "email_subject" => $subject,
                "email_content" => $htmlContent,
                "email_type" => "approval_notification"
            ]));
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                "Content-Type: application/json",
                "Authorization: Bearer " . $this->supabaseKey,
                "apikey: " . $this->supabaseKey
            ]);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode == 200 || $httpCode == 201) {
                error_log("SupabaseDirectEmail: Email sent successfully to $to");
                return [
                    "success" => true,
                    "message" => "Approval email sent successfully via Supabase",
                    "recipient" => $to,
                    "subject" => $subject,
                    "method" => "supabase_direct_email"
                ];
            } else {
                // Fallback to PHP mail() if Supabase fails
                error_log("SupabaseDirectEmail: Supabase failed (HTTP $httpCode), trying PHP mail()");
                return $this->fallbackToPhpMail($to, $subject, $htmlContent);
            }
            
        } catch (Exception $e) {
            error_log("SupabaseDirectEmail: Exception - " . $e->getMessage());
            // Fallback to PHP mail()
            return $this->fallbackToPhpMail($to, $subject, $htmlContent);
        }
    }
    
    private function fallbackToPhpMail($to, $subject, $htmlContent) {
        try {
            error_log("SupabaseDirectEmail: Using PHP mail() fallback");
            
            $headers = [
                "MIME-Version: 1.0",
                "Content-Type: text/html; charset=UTF-8",
                "From: Palma-Urbano Barangay <barangaypalmaurban0@gmail.com>",
                "Reply-To: barangaypalmaurban0@gmail.com"
            ];
            
            $result = mail($to, $subject, $htmlContent, implode("\r\n", $headers));
            
            if ($result) {
                error_log("SupabaseDirectEmail: PHP mail() sent successfully to $to");
                return [
                    "success" => true,
                    "message" => "Approval email sent successfully via PHP mail()",
                    "recipient" => $to,
                    "subject" => $subject,
                    "method" => "php_mail_fallback"
                ];
            } else {
                error_log("SupabaseDirectEmail: PHP mail() also failed");
                return [
                    "success" => false,
                    "message" => "Failed to send email via both Supabase and PHP mail()"
                ];
            }
            
        } catch (Exception $e) {
            error_log("SupabaseDirectEmail: Fallback exception - " . $e->getMessage());
            return [
                "success" => false,
                "message" => "Email system error: " . $e->getMessage()
            ];
        }
    }
}
?>