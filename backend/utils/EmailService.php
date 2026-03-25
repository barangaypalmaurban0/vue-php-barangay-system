<?php
require_once __DIR__ . '/EnvLoader.php';
require_once __DIR__ . '/Response.php';

// Load PHPMailer via Composer autoload
if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
}

class EmailService {
    private $supabaseUrl;
    private $supabaseKey;
    private $enabled;
    
    public function __construct() {
        // Force load environment variables
        $this->loadEnvironment();
        
        $this->supabaseUrl = getenv('SUPABASE_URL');
        // Use ANON_KEY for magic link endpoint
        $this->supabaseKey = getenv('SUPABASE_ANON_KEY');
        $this->enabled = getenv('EMAIL_ENABLED') === 'true';
        
        error_log("EmailService: Initialized - Enabled: " . ($this->enabled ? 'YES' : 'NO'));
        error_log("EmailService: SUPABASE_URL: " . ($this->supabaseUrl ? 'SET' : 'NOT SET'));
        error_log("EmailService: EMAIL_ENABLED: " . getenv('EMAIL_ENABLED'));
    }
    
    private function loadEnvironment() {
        // Try multiple .env locations
        $envPaths = [
            __DIR__ . '/../.env',
            __DIR__ . '/../../.env',
            __DIR__ . '/../../../.env',
            dirname(__DIR__) . '/.env'
        ];
        
        foreach ($envPaths as $envPath) {
            if (file_exists($envPath)) {
                error_log("EmailService: Loading .env from $envPath");
                
                $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
                
                foreach ($lines as $line) {
                    if (strpos($line, '=') !== false && strpos($line, '#') !== 0) {
                        list($key, $value) = explode('=', $line, 2);
                        $key = trim($key);
                        $value = trim($value);
                        putenv("$key=$value");
                        $_ENV[$key] = $value;
                    }
                }
                
                error_log("EmailService: Environment loaded successfully");
                return true;
            }
        }
        
        error_log("EmailService: No .env file found in any location");
        return false;
    }
    
    /**
     * Send email notification for request status
     * Uses Supabase SMTP (configured in Supabase dashboard) - no template, direct HTML
     */
    public function sendRequestNotification($userEmail, $requestData, $status) {
            if (!$this->enabled) {
                error_log("EmailService: Email disabled, skipping notification");
                return ['success' => false, 'message' => 'Email disabled'];
            }

            error_log("EmailService: Sending {$status} notification to {$userEmail}");

            // For approval emails, send direct HTML via Supabase (no template)
            if ($status === 'approved') {
                error_log("EmailService: Sending approval email via Supabase SMTP (no template)");
                
                $subject = "✅ Certificate Approved - " . ($requestData['certificate_type'] ?? 'Certificate');
                $htmlContent = $this->createApprovalHTML($requestData);
                
                // Use Supabase's SMTP to send HTML email directly (bypasses template system)
                return $this->sendDirectHTMLEmail($userEmail, $subject, $htmlContent);
            }

            // For other statuses, no email configured yet
            error_log("EmailService: Status '$status' - no email configured");
            return ['success' => false, 'message' => 'Email not configured for this status'];
        }
    
    /**
     * Create approval email HTML (no template, direct HTML)
     */
    private function createApprovalHTML($requestData) {
        $certificateType = htmlspecialchars($requestData['certificate_type'] ?? 'Certificate');
        $purpose = htmlspecialchars($requestData['purpose'] ?? 'General purpose');
        $currentTime = date('F j, Y \a\t g:i A');
        
        // Get dashboard URL from environment or use default
        $dashboardUrl = getenv('FRONTEND_URL') ? getenv('FRONTEND_URL') . '/resident/dashboard' : 'http://localhost:5173/resident/dashboard';
        
        return '<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"></head>
<body style="margin:0;padding:0;font-family:Arial,sans-serif;background-color:#f5f5f5;">
<div style="max-width:600px;margin:0 auto;background-color:white;border-radius:8px;overflow:hidden;box-shadow:0 2px 10px rgba(0,0,0,0.1);">
<div style="background:linear-gradient(135deg,#11998e 0%,#38ef7d 100%);color:white;padding:40px 20px;text-align:center;">
<h1 style="margin:0;font-size:32px;font-weight:bold;">✅ Request Approved</h1>
<p style="margin:10px 0 0 0;font-size:18px;opacity:0.9;">Your certificate is ready</p>
</div>
<div style="padding:40px 30px;">
<p style="font-size:16px;color:#333;margin-bottom:20px;">Your certificate request has been approved.</p>
<div style="background:#f8f9fa;border-left:4px solid #11998e;padding:20px;margin:20px 0;border-radius:5px;">
<table style="width:100%;border-collapse:collapse;">
<tr><td style="padding:8px 0;color:#666;width:40%;">Certificate:</td><td style="padding:8px 0;color:#333;font-weight:500;">' . $certificateType . '</td></tr>
<tr><td style="padding:8px 0;color:#666;">Purpose:</td><td style="padding:8px 0;color:#333;">' . $purpose . '</td></tr>
<tr><td style="padding:8px 0;color:#666;">Status:</td><td style="padding:8px 0;color:#11998e;font-weight:bold;">✅ Approved</td></tr>
<tr><td style="padding:8px 0;color:#666;">Date:</td><td style="padding:8px 0;color:#333;">' . $currentTime . '</td></tr>
</table>
</div>
<div style="text-align:center;margin:30px 0;">
<a href="' . $dashboardUrl . '" style="display:inline-block;background:#11998e;color:white;padding:15px 40px;text-decoration:none;border-radius:5px;font-size:16px;font-weight:bold;">Download Certificate</a>
</div>
<div style="background:#fff3cd;border-left:4px solid #d32f2f;padding:20px;margin:20px 0;border-radius:5px;">
<p style="margin:0 0 10px 0;color:#d32f2f;font-weight:bold;">⏰ Claim within 3 days</p>
<p style="margin:0;color:#333;font-size:14px;">Visit Palma-Urbano Barangay Hall with a valid ID to claim your certificate. If not claimed within 3 days, your request will be deleted.</p>
</div>
<p style="font-size:14px;color:#666;margin-top:30px;">Palma-Urbano Barangay Office</p>
</div>
<div style="background:#f8f9fa;padding:20px;text-align:center;border-top:1px solid #e9ecef;">
<div style="color:#666;font-size:13px;">📧 barangaypalmaurban0@gmail.com | 📞 429-4085</div>
</div>
</div>
</body>
</html>';
    }
    
    /**
     * Send direct HTML email via Gmail SMTP using PHPMailer
     * Works on both XAMPP and Hostinger
     */
    private function sendDirectHTMLEmail($toEmail, $subject, $htmlBody) {
        try {
            error_log("EmailService: Sending email via PHPMailer (Gmail SMTP)");
            error_log("EmailService: To: $toEmail");
            error_log("EmailService: Subject: $subject");
            
            // Check if PHPMailer is available
            if (!class_exists('PHPMailer\PHPMailer\PHPMailer')) {
                error_log("EmailService: ❌ PHPMailer not found - run 'composer install'");
                return [
                    'success' => false,
                    'message' => 'PHPMailer not installed - run composer install'
                ];
            }
            
            // Get SMTP credentials from .env
            $smtpUser = getenv('SMTP_USER');
            $smtpPass = getenv('SMTP_PASS');
            
            if (!$smtpUser || !$smtpPass) {
                error_log("EmailService: ❌ SMTP credentials not found in .env");
                return [
                    'success' => false,
                    'message' => 'SMTP credentials not configured'
                ];
            }
            
            // Create PHPMailer instance
            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            
            // SMTP Configuration
            $mail->isSMTP();
            $mail->Host = 'smtp.gmail.com';
            $mail->SMTPAuth = true;
            $mail->Username = $smtpUser;
            $mail->Password = $smtpPass;
            $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = 587;
            
            // Email content
            $mail->setFrom($smtpUser, 'Palma-Urbano Barangay');
            $mail->addAddress($toEmail);
            $mail->Subject = $subject;
            $mail->Body = $htmlBody;
            $mail->isHTML(true);
            $mail->CharSet = 'UTF-8';
            
            // Send email
            $mail->send();
            
            error_log("EmailService: ✅ Email sent successfully via PHPMailer");
            return [
                'success' => true,
                'message' => 'Email sent successfully',
                'recipient' => $toEmail,
                'method' => 'phpmailer_gmail_smtp'
            ];
            
        } catch (\PHPMailer\PHPMailer\Exception $e) {
            error_log("EmailService: ❌ PHPMailer Exception - " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Email error: ' . $e->getMessage()
            ];
        } catch (Exception $e) {
            error_log("EmailService: ❌ Exception - " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Email error: ' . $e->getMessage()
            ];
        }
    }

    
    /**
     * Create complete HTML email content with timestamp
     */
    private function createCompleteEmailHTML($requestData, $status) {
        $certificateType = $requestData['certificate_type'] ?? 'Certificate';
        $purpose = $requestData['purpose'] ?? 'General purposes';
        $currentTime = date('F j, Y \a\t g:i A'); // March 10, 2026 at 3:20 PM
        $actionTime = $this->getActionTime($status); // When approved/denied
        
        // Header colors and messages based on status
        $headerConfig = $this->getHeaderConfig($status);
        
        $html = '
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Certificate Request Notification</title>
</head>
<body style="margin: 0; padding: 0; font-family: Arial, sans-serif; background-color: #f5f5f5;">
    <div style="max-width: 600px; margin: 0 auto; background-color: white; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 10px rgba(0,0,0,0.1);">
        
        <!-- Header -->
        <div style="background: ' . $headerConfig['color'] . '; color: white; padding: 30px 20px; text-align: center;">
            <h1 style="margin: 0; font-size: 28px; font-weight: bold;">' . $headerConfig['icon'] . ' ' . $headerConfig['title'] . '</h1>
            <p style="margin: 10px 0 0 0; font-size: 16px; opacity: 0.9;">' . $headerConfig['subtitle'] . '</p>
        </div>
        
        <!-- Content -->
        <div style="padding: 40px 30px;">
            <p style="font-size: 18px; color: #333; margin-bottom: 30px;">Dear Resident,</p>
            
            <p style="font-size: 16px; line-height: 1.6; color: #555; margin-bottom: 30px;">
                ' . $headerConfig['message'] . '
            </p>
            
            <!-- Request Details Box -->
            <div style="background: #f8f9fa; border-left: 5px solid ' . $headerConfig['color'] . '; padding: 25px; margin: 30px 0; border-radius: 5px;">
                <h3 style="margin: 0 0 20px 0; color: #333; font-size: 20px;">📋 Request Details</h3>
                
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="padding: 12px 0; font-weight: bold; color: #666; width: 35%; vertical-align: top;">Certificate Type:</td>
                        <td style="padding: 12px 0; color: #333; font-weight: 500;">' . htmlspecialchars($certificateType) . '</td>
                    </tr>
                    <tr>
                        <td style="padding: 12px 0; font-weight: bold; color: #666; vertical-align: top;">Purpose:</td>
                        <td style="padding: 12px 0; color: #333;">' . htmlspecialchars($purpose) . '</td>
                    </tr>
                    <tr>
                        <td style="padding: 12px 0; font-weight: bold; color: #666;">Status:</td>
                        <td style="padding: 12px 0; color: ' . $headerConfig['color'] . '; font-weight: bold; font-size: 16px;">' . $headerConfig['statusText'] . '</td>
                    </tr>
                    <tr>
                        <td style="padding: 12px 0; font-weight: bold; color: #666;">Request Date:</td>
                        <td style="padding: 12px 0; color: #333;">' . $currentTime . '</td>
                    </tr>
                    <tr>
                        <td style="padding: 12px 0; font-weight: bold; color: #666;">' . $this->getActionLabel($status) . ':</td>
                        <td style="padding: 12px 0; color: #333; font-weight: 500;">' . $actionTime . '</td>
                    </tr>
                </table>
            </div>
            
            <!-- Action Box -->
            <div style="background: ' . $headerConfig['actionBg'] . '; padding: 25px; border-radius: 5px; margin: 30px 0;">
                <h3 style="margin: 0 0 15px 0; color: ' . $headerConfig['actionColor'] . '; font-size: 18px;">' . $headerConfig['actionTitle'] . '</h3>
                ' . $headerConfig['actionContent'] . '
            </div>
            
            <p style="font-size: 16px; color: #555; margin-top: 30px;">
                Thank you for using our online certificate service.
            </p>
            
            <p style="font-size: 16px; color: #555; margin-top: 20px;">
                Best regards,<br>
                <strong>Palma-Urbano Barangay Office</strong>
            </p>
        </div>
        
        <!-- Footer -->
        <div style="background: #f8f9fa; padding: 30px; text-align: center; border-top: 1px solid #e9ecef;">
            <div style="margin-bottom: 15px;">
                <strong style="color: #333; font-size: 16px;">Palma-Urbano Barangay Management System</strong>
            </div>
            <div style="color: #666; font-size: 14px; line-height: 1.6;">
                📧 <strong>Email:</strong> barangaypalmaurban0@gmail.com<br>
                📞 <strong>Phone:</strong> Tel. No. 429-4085<br>
                📍 <strong>Address:</strong> Sofia V. Reyes Alley, Yandoc St., Baguio City
            </div>
            <div style="margin-top: 20px; padding-top: 20px; border-top: 1px solid #e9ecef; color: #999; font-size: 12px;">
                This is an automated message. Please do not reply to this email.
            </div>
        </div>
    </div>
</body>
</html>';
        
        return $html;
    }
    
    /**
     * Get header configuration based on status
     */
    private function getHeaderConfig($status) {
        switch ($status) {
            case 'approved':
                return [
                    'color' => '#2196F3',
                    'icon' => '✅',
                    'title' => 'Certificate Request Approved',
                    'subtitle' => 'Great news! Your certificate is ready for claim',
                    'message' => 'We are pleased to inform you that your certificate request has been <strong>approved</strong> by the Palma-Urbano Barangay Office.',
                    'statusText' => '✅ Approved',
                    'actionTitle' => '⚠️ IMPORTANT: Claim Within 3 Days',
                    'actionBg' => '#fff3cd',
                    'actionColor' => '#d32f2f',
                    'actionContent' => '<div style="margin: 0; padding: 15px; background: #ffebee; border-left: 4px solid #d32f2f; border-radius: 4px; margin-bottom: 15px;">
                                          <strong style="color: #d32f2f; font-size: 16px;">⏰ You have 3 DAYS to claim your certificate!</strong><br>
                                          <p style="margin: 10px 0 0 0; color: #333;">If not claimed within 3 days, your request will be automatically deleted and you will need to request again.</p>
                                      </div>
                                      <p style="margin: 15px 0 0 0; color: #333; line-height: 1.6;"><strong>How to claim:</strong></p>
                                      <ol style="margin: 10px 0 0 20px; color: #333; line-height: 1.8;">
                                          <li><strong>Visit</strong> Palma-Urbano Barangay Hall</li>
                                          <li><strong>Bring</strong> a valid ID</li>
                                          <li><strong>Present</strong> this email or your Request ID</li>
                                          <li><strong>Claim</strong> your certificate from the admin</li>
                                      </ol>
                                      <div style="margin-top: 15px; padding: 15px; background: white; border-radius: 4px;">
                                          <strong style="color: #1976d2;">Barangay Hall Location:</strong><br>
                                          📍 <strong>Address:</strong> Palma-Urbano, Iloilo City<br>
                                          📞 <strong>Phone:</strong> Tel. No. 429-4085<br>
                                          🕒 <strong>Office Hours:</strong> Monday - Friday, 8:00 AM - 5:00 PM
                                      </div>'
                ];
                
            case 'denied':
                return [
                    'color' => '#FF9800',
                    'icon' => '⚠️',
                    'title' => 'Certificate Request Update',
                    'subtitle' => 'Additional information needed for your request',
                    'message' => 'We have reviewed your certificate request. <strong>Additional information is needed</strong> before we can process your request further.',
                    'statusText' => '⚠️ Needs Attention',
                    'actionTitle' => '📝 What You Need To Do',
                    'actionBg' => '#fff3cd',
                    'actionColor' => '#f57c00',
                    'actionContent' => '<p style="margin: 0; color: #333; line-height: 1.6;">Please contact our barangay office or resubmit your request with the required information.</p>
                                      <div style="margin-top: 15px; padding: 15px; background: white; border-radius: 4px;">
                                          <strong style="color: #f57c00;">Contact Information:</strong><br>
                                          📞 <strong>Phone:</strong> Tel. No. 429-4085<br>
                                          📧 <strong>Email:</strong> barangaypalmaurban0@gmail.com<br>
                                          🕒 <strong>Office Hours:</strong> Monday - Friday, 8:00 AM - 5:00 PM
                                      </div>'
                ];
                
            case 'submitted':
            default:
                return [
                    'color' => '#4CAF50',
                    'icon' => '🎉',
                    'title' => 'Certificate Request Submitted',
                    'subtitle' => 'Your request has been received and is being processed',
                    'message' => 'Thank you for submitting your certificate request. We have received your application and it is now <strong>being reviewed</strong> by our barangay staff.',
                    'statusText' => '⏳ Under Review',
                    'actionTitle' => '⏰ What Happens Next',
                    'actionBg' => '#e8f5e8',
                    'actionColor' => '#2e7d32',
                    'actionContent' => '<p style="margin: 0; color: #333; line-height: 1.6;">Our barangay staff will review your request and notify you via email once it has been processed.</p>
                                      <div style="margin-top: 15px; padding: 15px; background: white; border-radius: 4px;">
                                          <strong style="color: #2e7d32;">Expected Processing Time:</strong><br>
                                          📅 <strong>1-3 business days</strong> for standard requests<br>
                                          📧 You will receive an email notification once processed
                                      </div>'
                ];
        }
    }
    
    /**
     * Get action time with timestamp (ADDED FEATURE)
     */
    private function getActionTime($status) {
        $currentTime = date('F j, Y \a\t g:i A');
        
        switch ($status) {
            case 'approved':
                return $currentTime . ' (Approved by Admin)';
            case 'denied':
                return $currentTime . ' (Reviewed by Admin)';
            case 'submitted':
            default:
                return $currentTime . ' (Submitted by Resident)';
        }
    }
    
    /**
     * Get action label based on status
     */
    private function getActionLabel($status) {
        switch ($status) {
            case 'approved':
                return 'Approved Date';
            case 'denied':
                return 'Review Date';
            case 'submitted':
            default:
                return 'Submitted Date';
        }
    }
    
    /**
     * Send approval notification via Supabase Admin API
     * Uses Admin API to correctly pass {{ .Data.purpose }} to template
     */
    private function sendCompleteHTMLEmail($userEmail, $subject, $htmlContent, $requestData = null, $status = null) {
        try {
            error_log("EmailService: Sending approval notification via Admin API");
            
            // Load Service Key for Admin API
            $supabaseServiceKey = getenv('SUPABASE_SERVICE_KEY');
            if (!$supabaseServiceKey) {
                error_log("EmailService: SUPABASE_SERVICE_KEY not found");
                return [
                    'success' => false,
                    'message' => 'Service key not configured'
                ];
            }
            
            // ✅ Use Admin API /auth/v1/admin/generateLink with Service Key
            // This correctly passes {{ .Data.purpose }} to the template
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $this->supabaseUrl . '/auth/v1/admin/generateLink');
            curl_setopt($ch, CURLOPT_POST, true);
            
            $postData = [
                'type' => 'magiclink',
                'email' => $userEmail,
                'data' => [
                    'purpose' => 'approval',  // ✅ Admin API correctly passes this to template
                    'certificate_type' => $requestData['certificate_type'] ?? 'Certificate',
                    'request_purpose' => $requestData['purpose'] ?? 'General purpose',
                    'status' => $status ?? 'approved',
                    'timestamp' => date('F j, Y \a\t g:i A')
                ]
            ];
            
            error_log("✅ APPROVAL EMAIL - Using Admin API:");
            error_log("📧 Email: " . $userEmail);
            error_log("🔑 Using Service Key (Admin API)");
            error_log("📋 Purpose: approval");
            error_log("📄 Status: " . ($status ?? 'approved'));
            error_log("🎯 Template: Magic Link with purpose='approval' (GREEN section)");

            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $supabaseServiceKey,  // ✅ Use Service Key
                'apikey: ' . $supabaseServiceKey
            ]);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            curl_close($ch);

            if ($httpCode == 200) {
                error_log("EmailService: Approval notification sent successfully via Admin API");
                return [
                    'success' => true,
                    'message' => 'Approval notification sent',
                    'recipient' => $userEmail,
                    'subject' => $subject,
                    'method' => 'supabase_admin_api'
                ];
            } else {
                error_log("EmailService: Failed to send notification - HTTP $httpCode: $response");
                return [
                    'success' => false,
                    'message' => "Failed to send notification: HTTP $httpCode",
                    'error' => $response
                ];
            }
            
        } catch (Exception $e) {
            error_log("EmailService: Exception in notification system - " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Email system error: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * Get email subject based on request status
     */
    private function getEmailSubject($requestData, $status) {
        $certificateType = $requestData['certificate_type'] ?? 'Certificate';
        
        switch ($status) {
            case 'approved':
                return "✅ Certificate Approved - {$certificateType}";
            case 'denied':
                return "⚠️ Certificate Update - {$certificateType}";
            case 'submitted':
            default:
                return "📄 Certificate Submitted - {$certificateType}";
        }
    }
    
    /**
     * Log email for debugging
     */
    private function logEmail($to, $subject, $type, $status) {
        $logData = [
            'timestamp' => date('Y-m-d H:i:s'),
            'recipient' => $to,
            'subject' => $subject,
            'type' => $type,
            'status' => $status,
            'method' => 'supabase_unified'
        ];
        
        error_log("EmailService: Email Log - " . json_encode($logData));
    }
    
    /**
     * Test email functionality
     */
    public function testEmail($testEmail = 'test@example.com') {
        $testData = [
            'certificate_type' => 'Certificate of Residency',
            'purpose' => 'Testing unified email system'
        ];
        
        return $this->sendRequestNotification($testEmail, $testData, 'submitted');
    }
}

?>