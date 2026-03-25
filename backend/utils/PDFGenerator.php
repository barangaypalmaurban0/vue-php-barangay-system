<?php

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/Response.php';

// TCPDF is loaded via autoload, no need for use statement

class PDFGenerator {
    private $pdf;
    private $isPreview = false;
    
    public function __construct() {
        // Create new PDF document
        $this->pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
        
        // Set document information
        $this->pdf->SetCreator('Barangay Management System');
        $this->pdf->SetAuthor('Barangay Office');
        
        // Remove default header/footer
        $this->pdf->setPrintHeader(false);
        $this->pdf->setPrintFooter(false);
        
        // Set margins
        $this->pdf->SetMargins(20, 20, 20);
        $this->pdf->SetAutoPageBreak(TRUE, 20);
        
        // Set font
        $this->pdf->SetFont('times', '', 12);
    }
    
    /**
     * Generate certificate based on type
     */
    public function generateCertificate($requestData, $userData) {
        error_log("PDFGenerator: generateCertificate called");
        error_log("PDFGenerator: Certificate type: " . $requestData['certificate_type']);
        
        $type = $requestData['certificate_type'];
        
        try {
            switch ($type) {
                case 'Barangay Clearance':
                    error_log("PDFGenerator: Generating Barangay Clearance");
                    return $this->generateClearance($requestData, $userData);
                case 'Affidavit for Solo Parent':
                    error_log("PDFGenerator: Generating Solo Parent");
                    return $this->generateSoloParent($requestData, $userData);
                case 'Certificate of Low Income':
                    error_log("PDFGenerator: Generating Low Income");
                    return $this->generateLowIncome($requestData, $userData);
                case 'Certificate of Residency':
                    error_log("PDFGenerator: Generating Residency");
                    return $this->generateResidency($requestData, $userData);
                case 'Oath of Undertaking':
                    error_log("PDFGenerator: Generating Oath of Undertaking");
                    return $this->generateOathOfUndertaking($requestData, $userData);
                case 'Business Permit':
                    error_log("PDFGenerator: Generating Business Permit");
                    return $this->generateBusinessPermit($requestData, $userData);
                default:
                    error_log("PDFGenerator: Generating Generic Certificate");
                    return $this->generateGenericCertificate($requestData, $userData);
            }
        } catch (Exception $e) {
            error_log("PDFGenerator ERROR: " . $e->getMessage());
            error_log("PDFGenerator ERROR File: " . $e->getFile() . ":" . $e->getLine());
            throw $e;
        }
    }
    
    /**
     * Get color scheme based on certificate type
     */
    private function getColorScheme($title) {
        $schemes = [
            // Yellow/Orange theme - ONLY for Barangay Clearance
            'Barangay Clearance' => [
                'header_bg' => [255, 215, 0],      // Yellow/Gold
                'banner_bg' => [255, 140, 0],      // Orange
                'content_bg' => [255, 248, 220],   // Cream
                'border' => [220, 20, 60],         // Red
                'title' => [220, 20, 60]           // Red
            ],
            // White/Simple theme - ONLY for Affidavit for Solo Parent
            'Affidavit for Solo Parent' => [
                'header_bg' => [255, 255, 255],    // White (simple design)
                'banner_bg' => [255, 255, 255],    // White (no colored banner)
                'content_bg' => [255, 255, 255],   // White
                'border' => [0, 0, 0],             // Black
                'title' => [0, 0, 0]               // Black
            ],
            // Pink/Magenta theme - DEFAULT for ALL other certificates
            'default' => [
                'header_bg' => [255, 0, 255],      // Magenta/Pink
                'banner_bg' => [255, 215, 0],      // Yellow/Gold
                'content_bg' => [255, 248, 220],   // Cream/White
                'border' => [220, 20, 60],         // Red
                'title' => [220, 20, 60]           // Red
            ]
        ];
        
        // Return specific scheme if exists, otherwise use default pink theme
        return $schemes[$title] ?? $schemes['default'];
    }
    
    /**
     * Add barangay header with colors and styling based on certificate type
     */
    private function addHeader($title, $certificateType = null) {
        error_log("PDFGenerator: addHeader - START");
        
        try {
            error_log("PDFGenerator: Adding page...");
            $this->pdf->AddPage();
            
            error_log("PDFGenerator: Getting color scheme...");
            // Get color scheme for this certificate type
            $colors = $this->getColorScheme($certificateType ?? $title);
            error_log("PDFGenerator: Color scheme loaded");
            
            error_log("PDFGenerator: Drawing header background...");
            // Header background with dynamic color
            $this->pdf->SetFillColor($colors['header_bg'][0], $colors['header_bg'][1], $colors['header_bg'][2]);
            $this->pdf->Rect(0, 0, 210, 35, 'F');
            
            error_log("PDFGenerator: Loading logo paths...");
            // Add logos in header (left and right) - Using circular JPG for better appearance
            $logoLeftPath = __DIR__ . '/../../logo left side circular.jpg';
            $logoRightPath = __DIR__ . '/../../logo right side circular.jpg';
            
            error_log("PDFGenerator: Logo paths - Left: $logoLeftPath, Right: $logoRightPath");
            
            // Left logo (City of Baguio) - Circular
            if (file_exists($logoLeftPath)) {
                try {
                    error_log("PDFGenerator: Loading left logo...");
                    $this->pdf->Image($logoLeftPath, 20, 8, 25, 25, 'JPG');
                    error_log("PDFGenerator: Left logo loaded successfully");
                } catch (Exception $e) {
                    error_log('PDFGenerator: Failed to load left logo: ' . $e->getMessage());
                }
            } else {
                error_log("PDFGenerator: Left logo file not found!");
            }
            
            // Right logo (Urbano Barangay) - Circular
            if (file_exists($logoRightPath)) {
                try {
                    error_log("PDFGenerator: Loading right logo...");
                    $this->pdf->Image($logoRightPath, 165, 8, 25, 25, 'JPG');
                    error_log("PDFGenerator: Right logo loaded successfully");
                } catch (Exception $e) {
                    error_log('PDFGenerator: Failed to load right logo: ' . $e->getMessage());
                }
            } else {
                error_log("PDFGenerator: Right logo file not found!");
            }
            
            error_log("PDFGenerator: Adding control number...");
            // Add control number in top right
            $this->pdf->SetXY(140, 5);
            $this->pdf->SetFont('times', '', 8);
            $this->pdf->SetTextColor(0, 0, 0);
            $ctrlNo = 'CTRL NO. CL2026-03-' . str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT);
            $this->pdf->Cell(60, 4, $ctrlNo, 0, 0, 'R');
            
            error_log("PDFGenerator: Adding republic header text...");
            // Republic header
            $this->pdf->SetXY(20, 10);
            $this->pdf->SetFont('times', '', 9);
            $this->pdf->SetTextColor(0, 0, 0);
            $this->pdf->Cell(0, 4, 'Republic of the Philippines', 0, 1, 'C');
            $this->pdf->SetFont('times', '', 8);
            $this->pdf->Cell(0, 3, 'Cordillera Administrative Region', 0, 1, 'C');
            $this->pdf->Cell(0, 3, 'City of Baguio', 0, 1, 'C');
            $this->pdf->SetFont('times', 'B', 10);
            $this->pdf->Cell(0, 4, 'PALMA-URBANO BARANGAY', 0, 1, 'C');
            $this->pdf->SetFont('times', '', 8);
            $this->pdf->Cell(0, 3, 'Sofia V. Reyes Alley, Yandoc St.', 0, 1, 'C');
            $this->pdf->Cell(0, 3, 'Tel. No. 429-4085', 0, 1, 'C');
            
            error_log("PDFGenerator: Drawing banner...");
            // Banner for "Office of the Punong Barangay" with dynamic color
            $this->pdf->SetY(38);
            $this->pdf->SetFillColor($colors['banner_bg'][0], $colors['banner_bg'][1], $colors['banner_bg'][2]);
            $this->pdf->Rect(40, 38, 130, 10, 'F');
            
            $this->pdf->SetY(40);
            $this->pdf->SetFont('times', 'BI', 14);
            $this->pdf->SetTextColor(0, 0, 0);
            $this->pdf->Cell(0, 6, 'Office of the Punong Barangay', 0, 1, 'C');
            
            error_log("PDFGenerator: Drawing content background...");
            // Content background with dynamic color
            $this->pdf->SetFillColor($colors['content_bg'][0], $colors['content_bg'][1], $colors['content_bg'][2]);
            $this->pdf->Rect(0, 50, 210, 247, 'F');
            
            error_log("PDFGenerator: Drawing borders...");
            // Border around certificate with dynamic color
            $this->pdf->SetDrawColor($colors['border'][0], $colors['border'][1], $colors['border'][2]);
            $this->pdf->SetLineWidth(1.5);
            $this->pdf->Rect(15, 55, 180, 220);
            
            // Inner border
            $this->pdf->SetLineWidth(0.5);
            $this->pdf->Rect(18, 58, 174, 214);
            
            $this->pdf->SetY(65);
            
            error_log("PDFGenerator: Adding certificate title...");
            // Certificate title with dynamic color
            $this->pdf->SetTextColor($colors['title'][0], $colors['title'][1], $colors['title'][2]);
            $this->pdf->SetFont('times', 'BI', 22);
            $this->pdf->Cell(0, 10, $title, 0, 1, 'C');
            $this->pdf->SetTextColor(0, 0, 0); // Back to black
            
            error_log("PDFGenerator: Adding watermark...");
            // Add watermark text in background (straight, not rotated)
            $this->pdf->SetAlpha(0.08);
            $this->pdf->SetFont('times', 'B', 50);
            $this->pdf->SetTextColor(180, 180, 180);
            $this->pdf->SetXY(20, 150);
            $this->pdf->Cell(0, 0, 'PALMA-URBANO BARANGAY', 0, 0, 'C');
            $this->pdf->SetAlpha(1);
            $this->pdf->SetTextColor(0, 0, 0);
            
            // Add PREVIEW ONLY watermark if this is a preview
            if ($this->isPreview) {
                $this->pdf->SetAlpha(0.3);
                $this->pdf->SetFont('times', 'B', 40);
                $this->pdf->SetTextColor(255, 0, 0); // Red color
                $this->pdf->SetXY(20, 120);
                $this->pdf->Cell(0, 0, 'PREVIEW ONLY', 0, 0, 'C');
                $this->pdf->SetAlpha(1);
                $this->pdf->SetTextColor(0, 0, 0);
            }
            
            $this->pdf->SetY(80);
            
            error_log("PDFGenerator: addHeader - END");
        } catch (Exception $e) {
            error_log("PDFGenerator: addHeader - ERROR: " . $e->getMessage());
            throw $e;
        }
    }
    
    /**
     * Add barangay footer - all elements INSIDE the red border
     */
    private function addFooter($requestData, $certificateType = null) {
        error_log("PDFGenerator: addFooter - START");
        
        try {
            error_log("PDFGenerator: Adding footer text...");
            // Add some space before footer
            $this->pdf->Ln(8);
            
            // Signature section with bold+underlined date
            $this->pdf->SetX(25);
            $this->pdf->SetFont('times', '', 10);
            $this->pdf->Write(5, 'ISSUED this ');
            
            // DATE - Bold and Underlined
            $this->pdf->SetFont('times', 'BU', 10);
            $this->pdf->Write(5, date('jS') . ' day of ' . date('F Y'));
            
            // Continue normal text
            $this->pdf->SetFont('times', '', 10);
            $this->pdf->Write(5, ' here at the Office of Palma-Urbano Barangay Hall, Baguio City, Philippines upon the request of the aforesaid resident for any legal purpose it may serve.');
            
            $this->pdf->Ln(5);
            
            error_log("PDFGenerator: Adding signature sections...");
            // LEFT COLUMN - Requested by section (starts first)
            $leftStartY = $this->pdf->GetY();
            $this->pdf->SetXY(25, $leftStartY);
            $this->pdf->SetFont('times', '', 10);
            $this->pdf->Cell(0, 5, 'Requested by:', 0, 1, 'L');
            
            $this->pdf->Ln(10);
            
            // Signature line for applicant
            $this->pdf->SetX(25);
            $this->pdf->Cell(70, 5, '___________________________', 0, 1, 'L');
            
            $this->pdf->Ln(1);
            
            // Label - Signature of Applicant
            $this->pdf->SetX(25);
            $this->pdf->Cell(0, 5, 'Signature of Applicant', 0, 1, 'L');
            
            // RIGHT COLUMN - Attested by section (starts lower, aligned with signature line area)
            $rightStartY = $leftStartY + 20; // Position it lower to align with the signature area
            $this->pdf->SetXY(115, $rightStartY);
            $this->pdf->SetFont('times', '', 10);
            $this->pdf->Cell(0, 5, 'Attested by:', 0, 1, 'L');
            
            $this->pdf->Ln(10);
            
            // Official name (NO signature line)
            $this->pdf->SetX(115);
            $this->pdf->SetFont('times', 'B', 11);
            $this->pdf->Cell(0, 5, 'HON. FLORIDA T. GACAYAN', 0, 1, 'L');
            
            $this->pdf->Ln(1);
            
            // Label - Punong Barangay
            $this->pdf->SetX(115);
            $this->pdf->SetFont('times', '', 10);
            $this->pdf->Cell(0, 5, 'Punong Barangay', 0, 1, 'L');
            
            error_log("PDFGenerator: Checking if seal should be added...");
            // Add barangay seal (bottom right) - EXCEPT for Solo Parent - Using circular JPG
            if ($certificateType !== 'Affidavit for Solo Parent') {
                $sealPath = __DIR__ . '/../../seal below circular.jpg';
                if (file_exists($sealPath)) {
                    try {
                        error_log("PDFGenerator: Loading seal image...");
                        // Position seal at bottom right, inside the border
                        $this->pdf->Image($sealPath, 150, 235, 35, 35, 'JPG');
                        error_log("PDFGenerator: Seal loaded successfully");
                    } catch (Exception $e) {
                        error_log('PDFGenerator: Failed to load seal: ' . $e->getMessage());
                    }
                } else {
                    error_log("PDFGenerator: Seal file not found!");
                }
            } else {
                error_log("PDFGenerator: Seal skipped for Solo Parent certificate");
            }
            
            error_log("PDFGenerator: Adding document stamp box...");
            // Document stamp box (bottom left - matching reference design)
            $this->pdf->SetXY(25, 256);
            $this->pdf->SetDrawColor(220, 20, 60);
            $this->pdf->SetLineWidth(0.5);
            $this->pdf->Rect(25, 256, 65, 16);
        
        // Title in blue
        $this->pdf->SetXY(27, 257);
        $this->pdf->SetFont('times', 'B', 8);
        $this->pdf->SetTextColor(0, 0, 255); // Blue
        $this->pdf->Cell(61, 4, '"DOCUMENTARY STAMP TAX PAID"', 0, 1, 'C');
        
        // Reset to black
        $this->pdf->SetTextColor(0, 0, 0);
        
        // Two columns layout
        $leftColX = 27;
        $rightColX = 58;
        $lineY = 266;
        
        // Left column - G or Serial No.
        $this->pdf->SetXY($leftColX, $lineY);
        $this->pdf->SetFont('times', '', 7);
        $this->pdf->Cell(28, 3, '___________________', 0, 0, 'C');
        
        // Right column - Date line with actual date
        $this->pdf->SetXY($rightColX, $lineY);
        $this->pdf->SetFont('times', 'B', 8);
        $this->pdf->Cell(30, 3, date('m/d/Y'), 0, 1, 'C');
        
        // Labels below lines
        $this->pdf->SetXY($leftColX, $lineY + 3);
        $this->pdf->SetFont('times', '', 7);
        $this->pdf->Cell(28, 3, 'G or Serial No.', 0, 0, 'C');
        
        $this->pdf->SetXY($rightColX, $lineY + 3);
        $this->pdf->Cell(30, 3, 'Date of Payment', 0, 1, 'C');
        
        error_log("PDFGenerator: addFooter - END");
        } catch (Exception $e) {
            error_log("PDFGenerator: addFooter - ERROR: " . $e->getMessage());
            throw $e;
        }
        
        // Barangay seal removed per user request
        // Space reserved for physical seal to be applied after printing
    }
    
    /**
     * Generate Barangay Clearance with proper formatting
     */
    private function generateClearance($requestData, $userData) {
        $this->addHeader('Barangay Clearance', 'Barangay Clearance');
        
        $this->pdf->SetFont('times', 'BI', 11);
        $this->pdf->SetX(25);
        $this->pdf->Cell(0, 5, 'TO WHOM IT MAY CONCERN:', 0, 1, 'L');
        
        $this->pdf->Ln(3);
        
        $fullName = strtoupper($userData['first_name'] . ' ' . ($userData['middle_name'] ? $userData['middle_name'] . ' ' : '') . $userData['last_name']);
        $address = $userData['address'];
        
        $this->pdf->SetX(25);
        
        // Write text with bold+underline for filled fields
        $this->pdf->SetFont('times', '', 11);
        $this->pdf->Write(5, '        This is to certify that Mr./Ms. ');
        
        // NAME - Bold and Underlined
        $this->pdf->SetFont('times', 'BU', 11);
        $this->pdf->Write(5, $fullName);
        
        // Continue normal text
        $this->pdf->SetFont('times', '', 11);
        $this->pdf->Write(5, ' of legal age, Filipino, is a bonafide resident of No. ');
        
        // ADDRESS - Bold and Underlined
        $this->pdf->SetFont('times', 'BU', 11);
        $this->pdf->Write(5, $address);
        
        // Continue normal text
        $this->pdf->SetFont('times', '', 11);
        $this->pdf->Write(5, ', Purok 1, Palma-Urbano Barangay, Baguio City since CY 2022 up to present.');
        
        $this->pdf->Ln(10);
        $this->pdf->SetX(25);
        $this->pdf->Write(5, '        FURTHER, this is to CERTIFY that he has NO derogatory NOR pending criminal/civil/administrative charges filed in this barangay.');
        
        $this->addFooter($requestData, 'Barangay Clearance');
        
        return $this->savePDF($requestData['id']);
    }
    
    /**
     * Generate Affidavit for Solo Parent
     */
    private function generateSoloParent($requestData, $userData) {
        $this->addHeader('AFFIDAVIT FOR SOLO PARENT', 'Affidavit for Solo Parent');
        
        $this->pdf->SetFont('times', 'BI', 11);
        $this->pdf->SetX(25);
        $this->pdf->Cell(0, 5, 'TO WHOM IT MAY CONCERN:', 0, 1, 'L');
        
        $this->pdf->Ln(3);
        
        $fullName = strtoupper($userData['first_name'] . ' ' . ($userData['middle_name'] ? $userData['middle_name'] . ' ' : '') . $userData['last_name']);
        $address = $userData['address'];
        
        $this->pdf->SetX(25);
        
        // Write text with bold+underline for filled fields
        $this->pdf->SetFont('times', '', 11);
        $this->pdf->Write(5, 'This is to certify that ');
        
        // NAME - Bold and Underlined
        $this->pdf->SetFont('times', 'BU', 11);
        $this->pdf->Write(5, $fullName);
        
        // Continue normal text
        $this->pdf->SetFont('times', '', 11);
        $this->pdf->Write(5, ', of legal age, Filipino citizen, and a resident of ');
        
        // ADDRESS - Bold and Underlined
        $this->pdf->SetFont('times', 'BU', 11);
        $this->pdf->Write(5, $address);
        
        // Continue normal text
        $this->pdf->SetFont('times', '', 11);
        $this->pdf->Write(5, ', belongs to an indigent family in this barangay.');
        
        $this->pdf->Ln(10);
        $this->pdf->SetX(25);
        $this->pdf->Write(5, 'This certification is issued upon the request of the above-named person for ');
        
        // PURPOSE - Bold and Underlined
        $this->pdf->SetFont('times', 'BU', 11);
        $this->pdf->Write(5, strtolower($requestData['purpose']));
        
        // Continue normal text
        $this->pdf->SetFont('times', '', 11);
        $this->pdf->Write(5, '.');
        
        $this->pdf->Ln(10);
        $this->pdf->SetX(25);
        $this->pdf->Write(5, 'This certification is valid for six (6) months from the date of issue.');
        
        $this->addFooter($requestData, 'Affidavit for Solo Parent');
        
        return $this->savePDF($requestData['id']);
    }
    
    /**
     * Generate Certificate of Residency
     */
    private function generateResidency($requestData, $userData) {
        $this->addHeader('CERTIFICATE OF RESIDENCY', 'Certificate of Residency');
        
        $this->pdf->SetFont('times', 'BI', 11);
        $this->pdf->SetX(25);
        $this->pdf->Cell(0, 5, 'TO WHOM IT MAY CONCERN:', 0, 1, 'L');
        
        $this->pdf->Ln(3);
        
        $fullName = strtoupper($userData['first_name'] . ' ' . ($userData['middle_name'] ? $userData['middle_name'] . ' ' : '') . $userData['last_name']);
        $address = $userData['address'];
        
        $this->pdf->SetX(25);
        
        // Write text with bold+underline for filled fields
        $this->pdf->SetFont('times', '', 11);
        $this->pdf->Write(5, 'This is to certify that ');
        
        // NAME - Bold and Underlined
        $this->pdf->SetFont('times', 'BU', 11);
        $this->pdf->Write(5, $fullName);
        
        // Continue normal text
        $this->pdf->SetFont('times', '', 11);
        $this->pdf->Write(5, ', of legal age, Filipino citizen, is a bonafide resident of ');
        
        // ADDRESS - Bold and Underlined
        $this->pdf->SetFont('times', 'BU', 11);
        $this->pdf->Write(5, $address);
        
        // Continue normal text
        $this->pdf->SetFont('times', '', 11);
        $this->pdf->Write(5, '.');
        
        $this->pdf->Ln(10);
        $this->pdf->SetX(25);
        $this->pdf->Write(5, 'This certification is issued upon the request of the above-named person for ');
        
        // PURPOSE - Bold and Underlined
        $this->pdf->SetFont('times', 'BU', 11);
        $this->pdf->Write(5, strtolower($requestData['purpose']));
        
        // Continue normal text
        $this->pdf->SetFont('times', '', 11);
        $this->pdf->Write(5, '.');
        
        $this->pdf->Ln(10);
        $this->pdf->SetX(25);
        $this->pdf->Write(5, 'This certification is valid for six (6) months from the date of issue.');
        
        $this->addFooter($requestData, 'Certificate of Residency');
        
        return $this->savePDF($requestData['id']);
    }
    
    /**
     * Generate Certificate of Low Income
     */
    private function generateLowIncome($requestData, $userData) {
        $this->addHeader('CERTIFICATE OF LOW INCOME', 'Certificate of Low Income');
        
        $this->pdf->SetFont('times', 'BI', 11);
        $this->pdf->SetX(25);
        $this->pdf->Cell(0, 5, 'TO WHOM IT MAY CONCERN:', 0, 1, 'L');
        
        $this->pdf->Ln(3);
        
        $fullName = strtoupper($userData['first_name'] . ' ' . ($userData['middle_name'] ? $userData['middle_name'] . ' ' : '') . $userData['last_name']);
        $address = $userData['address'];
        
        $this->pdf->SetX(25);
        
        // Write text with bold+underline for filled fields
        $this->pdf->SetFont('times', '', 11);
        $this->pdf->Write(5, 'This is to certify that ');
        
        // NAME - Bold and Underlined
        $this->pdf->SetFont('times', 'BU', 11);
        $this->pdf->Write(5, $fullName);
        
        // Continue normal text
        $this->pdf->SetFont('times', '', 11);
        $this->pdf->Write(5, ', of legal age, Filipino citizen, and a resident of ');
        
        // ADDRESS - Bold and Underlined
        $this->pdf->SetFont('times', 'BU', 11);
        $this->pdf->Write(5, $address);
        
        // Continue normal text
        $this->pdf->SetFont('times', '', 11);
        $this->pdf->Write(5, ', belongs to a low-income family in this barangay.');
        
        $this->pdf->Ln(10);
        $this->pdf->SetX(25);
        $this->pdf->Write(5, 'This certification is issued upon the request of the above-named person for ');
        
        // PURPOSE - Bold and Underlined
        $this->pdf->SetFont('times', 'BU', 11);
        $this->pdf->Write(5, strtolower($requestData['purpose']));
        
        // Continue normal text
        $this->pdf->SetFont('times', '', 11);
        $this->pdf->Write(5, '.');
        
        $this->pdf->Ln(10);
        $this->pdf->SetX(25);
        $this->pdf->Write(5, 'This certification is valid for six (6) months from the date of issue.');
        
        $this->addFooter($requestData, 'Certificate of Low Income');
        
        return $this->savePDF($requestData['id']);
    }
    
    /**
     * Generate Oath of Undertaking
     */
    private function generateOathOfUndertaking($requestData, $userData) {
        error_log("PDFGenerator: generateOathOfUndertaking - START");
        
        try {
            error_log("PDFGenerator: Adding header...");
            $this->addHeader('OATH OF UNDERTAKING', 'Oath of Undertaking');
            
            error_log("PDFGenerator: Setting font...");
            $this->pdf->SetFont('times', 'BI', 11);
            $this->pdf->SetX(25);
            $this->pdf->Cell(0, 5, 'TO WHOM IT MAY CONCERN:', 0, 1, 'L');
            
            $this->pdf->Ln(3);
            
            error_log("PDFGenerator: Building content...");
            $fullName = strtoupper($userData['first_name'] . ' ' . ($userData['middle_name'] ? $userData['middle_name'] . ' ' : '') . $userData['last_name']);
            $address = $userData['address'];
            
            $this->pdf->SetX(25);
            
            // Write text with bold+underline for filled fields
            $this->pdf->SetFont('times', '', 11);
            $this->pdf->Write(5, 'I, ');
            
            // NAME - Bold and Underlined
            $this->pdf->SetFont('times', 'BU', 11);
            $this->pdf->Write(5, $fullName);
            
            // Continue normal text
            $this->pdf->SetFont('times', '', 11);
            $this->pdf->Write(5, ', of legal age, Filipino citizen, and a resident of ');
            
            // ADDRESS - Bold and Underlined
            $this->pdf->SetFont('times', 'BU', 11);
            $this->pdf->Write(5, $address);
            
            // Continue normal text
            $this->pdf->SetFont('times', '', 11);
            $this->pdf->Write(5, ', do hereby solemnly swear and undertake the following:');
            
            $this->pdf->Ln(10);
            $this->pdf->SetX(25);
            $this->pdf->Write(5, 'That I will comply with all the requirements and obligations as stated for ');
            
            // PURPOSE - Bold and Underlined
            $this->pdf->SetFont('times', 'BU', 11);
            $this->pdf->Write(5, strtolower($requestData['purpose']));
            
            // Continue normal text
            $this->pdf->SetFont('times', '', 11);
            $this->pdf->Write(5, '.');
            
            $this->pdf->Ln(10);
            $this->pdf->SetX(25);
            $this->pdf->Write(5, 'That I understand the legal implications of this undertaking and agree to abide by all terms and conditions.');
            
            $this->pdf->Ln(10);
            $this->pdf->SetX(25);
            $this->pdf->Write(5, 'This oath is valid for six (6) months from the date of issue.');
            
            error_log("PDFGenerator: Adding footer...");
            $this->addFooter($requestData, 'Oath of Undertaking');
            
            error_log("PDFGenerator: Saving PDF...");
            $result = $this->savePDF($requestData['id']);
            error_log("PDFGenerator: generateOathOfUndertaking - SUCCESS: $result");
            return $result;
        } catch (Exception $e) {
            error_log("PDFGenerator: generateOathOfUndertaking - ERROR: " . $e->getMessage());
            throw $e;
        }
    }
    
    /**
     * Generate Business Permit certificate
     */
    private function generateBusinessPermit($requestData, $userData) {
        error_log("PDFGenerator: generateBusinessPermit - START");
        
        try {
            error_log("PDFGenerator: Adding header...");
            $this->addHeader('BUSINESS PERMIT ENDORSEMENT', 'Business Permit');
            
            error_log("PDFGenerator: Setting font...");
            $this->pdf->SetFont('times', 'BI', 11);
            $this->pdf->SetX(25);
            $this->pdf->Cell(0, 5, 'TO WHOM IT MAY CONCERN:', 0, 1, 'L');
            
            $this->pdf->Ln(3);
            
            error_log("PDFGenerator: Building content...");
            $fullName = strtoupper($userData['first_name'] . ' ' . ($userData['middle_name'] ? $userData['middle_name'] . ' ' : '') . $userData['last_name']);
            $address = $userData['address'];
            
            $this->pdf->SetX(25);
            
            // Write text with bold+underline for filled fields
            $this->pdf->SetFont('times', '', 11);
            $this->pdf->Write(5, '        This is to certify that Mr./Ms. ');
            
            // NAME - Bold and Underlined
            $this->pdf->SetFont('times', 'BU', 11);
            $this->pdf->Write(5, $fullName);
            
            // Continue normal text
            $this->pdf->SetFont('times', '', 11);
            $this->pdf->Write(5, ', of legal age, Filipino citizen, and a bonafide resident of ');
            
            // ADDRESS - Bold and Underlined
            $this->pdf->SetFont('times', 'BU', 11);
            $this->pdf->Write(5, $address);
            
            // Continue normal text
            $this->pdf->SetFont('times', '', 11);
            $this->pdf->Write(5, ', Purok 1, Palma-Urbano Barangay, Baguio City.');
            
            $this->pdf->Ln(10);
            $this->pdf->SetX(25);
            $this->pdf->Write(5, '        This certification is issued to support the business permit application for ');
            
            // PURPOSE - Bold and Underlined
            $this->pdf->SetFont('times', 'BU', 11);
            $this->pdf->Write(5, strtolower($requestData['purpose']));
            
            // Continue normal text
            $this->pdf->SetFont('times', '', 11);
            $this->pdf->Write(5, '.');
            
            $this->pdf->Ln(10);
            $this->pdf->SetX(25);
            $this->pdf->Write(5, '        FURTHER, this is to CERTIFY that the above-named person has NO derogatory records and is in good standing within this barangay jurisdiction.');
            
            $this->pdf->Ln(10);
            $this->pdf->SetX(25);
            $this->pdf->Write(5, '        This endorsement is valid for six (6) months from the date of issue and is issued for business permit purposes only.');
            
            error_log("PDFGenerator: Adding footer...");
            $this->addFooter($requestData, 'Business Permit');
            
            error_log("PDFGenerator: Saving PDF...");
            $result = $this->savePDF($requestData['id']);
            error_log("PDFGenerator: generateBusinessPermit - SUCCESS: $result");
            return $result;
        } catch (Exception $e) {
            error_log("PDFGenerator: generateBusinessPermit - ERROR: " . $e->getMessage());
            throw $e;
        }
    }
    
    /**
     * Generate generic certificate
     */
    private function generateGenericCertificate($requestData, $userData) {
        $this->addHeader($requestData['certificate_type']);
        
        $this->pdf->SetFont('times', '', 12);
        $this->pdf->MultiCell(0, 7, 'TO WHOM IT MAY CONCERN:', 0, 'L');
        
        $this->pdf->Ln(5);
        
        $fullName = $userData['first_name'] . ' ' . ($userData['middle_name'] ? $userData['middle_name'] . ' ' : '') . $userData['last_name'];
        
        $content = "This is to certify that $fullName, of legal age, ";
        $content .= "Filipino citizen, and a resident of " . $userData['address'] . ".\n\n";
        $content .= "This certification is issued upon the request of the above-named person ";
        $content .= "for " . strtolower($requestData['purpose']) . ".\n\n";
        $content .= "This certification is valid for six (6) months from the date of issue.";
        
        $this->pdf->MultiCell(0, 7, $content, 0, 'J');
        
        $this->addFooter($requestData, $requestData['certificate_type']);
        
        return $this->savePDF($requestData['id']);
    }
    
    /**
     * Generate preview PDF (same as final but with watermark)
     */
    public function generatePreviewPDF($requestData, $userData) {
        error_log("PDFGenerator: generatePreviewPDF called");
        error_log("PDFGenerator: Certificate type: " . $requestData['certificate_type']);
        
        // Create NEW PDF instance for preview to avoid conflicts
        $this->pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
        
        // Set document information
        $this->pdf->SetCreator('Barangay Management System');
        $this->pdf->SetAuthor('Barangay Office');
        
        // Remove default header/footer
        $this->pdf->setPrintHeader(false);
        $this->pdf->setPrintFooter(false);
        
        // Set margins
        $this->pdf->SetMargins(20, 20, 20);
        $this->pdf->SetAutoPageBreak(TRUE, 20);
        
        // Set font
        $this->pdf->SetFont('times', '', 12);
        
        $type = $requestData['certificate_type'];
        
        try {
            // Set preview flag
            $this->isPreview = true;
            
            switch ($type) {
                case 'Barangay Clearance':
                    error_log("PDFGenerator: Generating Barangay Clearance Preview");
                    return $this->generateClearancePreview($requestData, $userData);
                case 'Affidavit for Solo Parent':
                    error_log("PDFGenerator: Generating Solo Parent Preview");
                    return $this->generateSoloParentPreview($requestData, $userData);
                case 'Certificate of Low Income':
                    error_log("PDFGenerator: Generating Low Income Preview");
                    return $this->generateLowIncomePreview($requestData, $userData);
                case 'Certificate of Residency':
                    error_log("PDFGenerator: Generating Residency Preview");
                    return $this->generateResidencyPreview($requestData, $userData);
                case 'Oath of Undertaking':
                    error_log("PDFGenerator: Generating Oath of Undertaking Preview");
                    return $this->generateOathOfUndertakingPreview($requestData, $userData);
                case 'Business Permit':
                    error_log("PDFGenerator: Generating Business Permit Preview");
                    return $this->generateBusinessPermitPreview($requestData, $userData);
                default:
                    error_log("PDFGenerator: Generating Generic Certificate Preview");
                    return $this->generateGenericCertificatePreview($requestData, $userData);
            }
        } catch (Exception $e) {
            error_log("PDFGenerator ERROR: " . $e->getMessage());
            error_log("PDFGenerator ERROR File: " . $e->getFile() . ":" . $e->getLine());
            throw $e;
        }
    }
    
    /**
     * Generate Barangay Clearance Preview (same as regular but with preview flag)
     */
    private function generateClearancePreview($requestData, $userData) {
        $this->addHeader('Barangay Clearance', 'Barangay Clearance');
        
        $this->pdf->SetFont('times', 'BI', 11);
        $this->pdf->SetX(25);
        $this->pdf->Cell(0, 5, 'TO WHOM IT MAY CONCERN:', 0, 1, 'L');
        
        $this->pdf->Ln(3);
        
        $fullName = strtoupper($userData['first_name'] . ' ' . ($userData['middle_name'] ? $userData['middle_name'] . ' ' : '') . $userData['last_name']);
        $address = $userData['address'];
        
        $this->pdf->SetX(25);
        
        // Write text with bold+underline for filled fields
        $this->pdf->SetFont('times', '', 11);
        $this->pdf->Write(5, '        This is to certify that Mr./Ms. ');
        
        // NAME - Bold and Underlined
        $this->pdf->SetFont('times', 'BU', 11);
        $this->pdf->Write(5, $fullName);
        
        // Continue normal text
        $this->pdf->SetFont('times', '', 11);
        $this->pdf->Write(5, ' of legal age, Filipino, is a bonafide resident of No. ');
        
        // ADDRESS - Bold and Underlined
        $this->pdf->SetFont('times', 'BU', 11);
        $this->pdf->Write(5, $address);
        
        // Continue normal text
        $this->pdf->SetFont('times', '', 11);
        $this->pdf->Write(5, ', Purok 1, Palma-Urbano Barangay, Baguio City since CY 2022 up to present.');
        
        $this->pdf->Ln(10);
        $this->pdf->SetX(25);
        $this->pdf->Write(5, '        FURTHER, this is to CERTIFY that he has NO derogatory NOR pending criminal/civil/administrative charges filed in this barangay.');
        
        $this->addFooter($requestData, 'Barangay Clearance');
        
        return $this->savePreviewPDF($requestData['id']);
    }
    
    /**
     * Generate Solo Parent Preview
     */
    private function generateSoloParentPreview($requestData, $userData) {
        $this->addHeader('AFFIDAVIT FOR SOLO PARENT', 'Affidavit for Solo Parent');
        
        $this->pdf->SetFont('times', 'BI', 11);
        $this->pdf->SetX(25);
        $this->pdf->Cell(0, 5, 'TO WHOM IT MAY CONCERN:', 0, 1, 'L');
        
        $this->pdf->Ln(3);
        
        $fullName = strtoupper($userData['first_name'] . ' ' . ($userData['middle_name'] ? $userData['middle_name'] . ' ' : '') . $userData['last_name']);
        $address = $userData['address'];
        
        $this->pdf->SetX(25);
        
        // Write text with bold+underline for filled fields
        $this->pdf->SetFont('times', '', 11);
        $this->pdf->Write(5, 'This is to certify that ');
        
        // NAME - Bold and Underlined
        $this->pdf->SetFont('times', 'BU', 11);
        $this->pdf->Write(5, $fullName);
        
        // Continue normal text
        $this->pdf->SetFont('times', '', 11);
        $this->pdf->Write(5, ', of legal age, Filipino citizen, and a resident of ');
        
        // ADDRESS - Bold and Underlined
        $this->pdf->SetFont('times', 'BU', 11);
        $this->pdf->Write(5, $address);
        
        // Continue normal text
        $this->pdf->SetFont('times', '', 11);
        $this->pdf->Write(5, ', belongs to an indigent family in this barangay.');
        
        $this->pdf->Ln(10);
        $this->pdf->SetX(25);
        $this->pdf->Write(5, 'This certification is issued upon the request of the above-named person for ');
        
        // PURPOSE - Bold and Underlined
        $this->pdf->SetFont('times', 'BU', 11);
        $this->pdf->Write(5, strtolower($requestData['purpose']));
        
        // Continue normal text
        $this->pdf->SetFont('times', '', 11);
        $this->pdf->Write(5, '.');
        
        $this->pdf->Ln(10);
        $this->pdf->SetX(25);
        $this->pdf->Write(5, 'This certification is valid for six (6) months from the date of issue.');
        
        $this->addFooter($requestData, 'Affidavit for Solo Parent');
        
        return $this->savePreviewPDF($requestData['id']);
    }
    
    /**
     * Generate Low Income Preview
     */
    private function generateLowIncomePreview($requestData, $userData) {
        $this->addHeader('CERTIFICATE OF LOW INCOME', 'Certificate of Low Income');
        
        $this->pdf->SetFont('times', 'BI', 11);
        $this->pdf->SetX(25);
        $this->pdf->Cell(0, 5, 'TO WHOM IT MAY CONCERN:', 0, 1, 'L');
        
        $this->pdf->Ln(3);
        
        $fullName = strtoupper($userData['first_name'] . ' ' . ($userData['middle_name'] ? $userData['middle_name'] . ' ' : '') . $userData['last_name']);
        $address = $userData['address'];
        
        $this->pdf->SetX(25);
        
        // Write text with bold+underline for filled fields
        $this->pdf->SetFont('times', '', 11);
        $this->pdf->Write(5, 'This is to certify that ');
        
        // NAME - Bold and Underlined
        $this->pdf->SetFont('times', 'BU', 11);
        $this->pdf->Write(5, $fullName);
        
        // Continue normal text
        $this->pdf->SetFont('times', '', 11);
        $this->pdf->Write(5, ', of legal age, Filipino citizen, and a resident of ');
        
        // ADDRESS - Bold and Underlined
        $this->pdf->SetFont('times', 'BU', 11);
        $this->pdf->Write(5, $address);
        
        // Continue normal text
        $this->pdf->SetFont('times', '', 11);
        $this->pdf->Write(5, ', belongs to a low-income family in this barangay.');
        
        $this->pdf->Ln(10);
        $this->pdf->SetX(25);
        $this->pdf->Write(5, 'This certification is issued upon the request of the above-named person for ');
        
        // PURPOSE - Bold and Underlined
        $this->pdf->SetFont('times', 'BU', 11);
        $this->pdf->Write(5, strtolower($requestData['purpose']));
        
        // Continue normal text
        $this->pdf->SetFont('times', '', 11);
        $this->pdf->Write(5, '.');
        
        $this->pdf->Ln(10);
        $this->pdf->SetX(25);
        $this->pdf->Write(5, 'This certification is valid for six (6) months from the date of issue.');
        
        $this->addFooter($requestData, 'Certificate of Low Income');
        
        return $this->savePreviewPDF($requestData['id']);
    }
    
    /**
     * Generate Residency Preview
     */
    private function generateResidencyPreview($requestData, $userData) {
        $this->addHeader('CERTIFICATE OF RESIDENCY', 'Certificate of Residency');
        
        $this->pdf->SetFont('times', 'BI', 11);
        $this->pdf->SetX(25);
        $this->pdf->Cell(0, 5, 'TO WHOM IT MAY CONCERN:', 0, 1, 'L');
        
        $this->pdf->Ln(3);
        
        $fullName = strtoupper($userData['first_name'] . ' ' . ($userData['middle_name'] ? $userData['middle_name'] . ' ' : '') . $userData['last_name']);
        $address = $userData['address'];
        
        $this->pdf->SetX(25);
        
        // Write text with bold+underline for filled fields
        $this->pdf->SetFont('times', '', 11);
        $this->pdf->Write(5, 'This is to certify that ');
        
        // NAME - Bold and Underlined
        $this->pdf->SetFont('times', 'BU', 11);
        $this->pdf->Write(5, $fullName);
        
        // Continue normal text
        $this->pdf->SetFont('times', '', 11);
        $this->pdf->Write(5, ', of legal age, Filipino citizen, is a bonafide resident of ');
        
        // ADDRESS - Bold and Underlined
        $this->pdf->SetFont('times', 'BU', 11);
        $this->pdf->Write(5, $address);
        
        // Continue normal text
        $this->pdf->SetFont('times', '', 11);
        $this->pdf->Write(5, '.');
        
        $this->pdf->Ln(10);
        $this->pdf->SetX(25);
        $this->pdf->Write(5, 'This certification is issued upon the request of the above-named person for ');
        
        // PURPOSE - Bold and Underlined
        $this->pdf->SetFont('times', 'BU', 11);
        $this->pdf->Write(5, strtolower($requestData['purpose']));
        
        // Continue normal text
        $this->pdf->SetFont('times', '', 11);
        $this->pdf->Write(5, '.');
        
        $this->pdf->Ln(10);
        $this->pdf->SetX(25);
        $this->pdf->Write(5, 'This certification is valid for six (6) months from the date of issue.');
        
        $this->addFooter($requestData, 'Certificate of Residency');
        
        return $this->savePreviewPDF($requestData['id']);
    }
    
    /**
     * Generate Oath of Undertaking Preview
     */
    private function generateOathOfUndertakingPreview($requestData, $userData) {
        error_log("PDFGenerator: generateOathOfUndertakingPreview - START");
        
        try {
            error_log("PDFGenerator: Adding header...");
            $this->addHeader('OATH OF UNDERTAKING', 'Oath of Undertaking');
            
            error_log("PDFGenerator: Setting font...");
            $this->pdf->SetFont('times', 'BI', 11);
            $this->pdf->SetX(25);
            $this->pdf->Cell(0, 5, 'TO WHOM IT MAY CONCERN:', 0, 1, 'L');
            
            $this->pdf->Ln(3);
            
            error_log("PDFGenerator: Building content...");
            $fullName = strtoupper($userData['first_name'] . ' ' . ($userData['middle_name'] ? $userData['middle_name'] . ' ' : '') . $userData['last_name']);
            $address = $userData['address'];
            
            $this->pdf->SetX(25);
            
            // Write text with bold+underline for filled fields
            $this->pdf->SetFont('times', '', 11);
            $this->pdf->Write(5, 'I, ');
            
            // NAME - Bold and Underlined
            $this->pdf->SetFont('times', 'BU', 11);
            $this->pdf->Write(5, $fullName);
            
            // Continue normal text
            $this->pdf->SetFont('times', '', 11);
            $this->pdf->Write(5, ', of legal age, Filipino citizen, and a resident of ');
            
            // ADDRESS - Bold and Underlined
            $this->pdf->SetFont('times', 'BU', 11);
            $this->pdf->Write(5, $address);
            
            // Continue normal text
            $this->pdf->SetFont('times', '', 11);
            $this->pdf->Write(5, ', do hereby solemnly swear and undertake the following:');
            
            $this->pdf->Ln(10);
            $this->pdf->SetX(25);
            $this->pdf->Write(5, 'That I will comply with all the requirements and obligations as stated for ');
            
            // PURPOSE - Bold and Underlined
            $this->pdf->SetFont('times', 'BU', 11);
            $this->pdf->Write(5, strtolower($requestData['purpose']));
            
            // Continue normal text
            $this->pdf->SetFont('times', '', 11);
            $this->pdf->Write(5, '.');
            
            $this->pdf->Ln(10);
            $this->pdf->SetX(25);
            $this->pdf->Write(5, 'That I understand the legal implications of this undertaking and agree to abide by all terms and conditions.');
            
            $this->pdf->Ln(10);
            $this->pdf->SetX(25);
            $this->pdf->Write(5, 'This oath is valid for six (6) months from the date of issue.');
            
            error_log("PDFGenerator: Adding footer...");
            $this->addFooter($requestData, 'Oath of Undertaking');
            
            error_log("PDFGenerator: Saving preview PDF...");
            $result = $this->savePreviewPDF($requestData['id']);
            error_log("PDFGenerator: generateOathOfUndertakingPreview - SUCCESS: $result");
            return $result;
        } catch (Exception $e) {
            error_log("PDFGenerator: generateOathOfUndertakingPreview - ERROR: " . $e->getMessage());
            throw $e;
        }
    }
    
    /**
     * Generate Business Permit Preview
     */
    private function generateBusinessPermitPreview($requestData, $userData) {
        error_log("PDFGenerator: generateBusinessPermitPreview - START");
        
        try {
            error_log("PDFGenerator: Adding header...");
            $this->addHeader('BUSINESS PERMIT ENDORSEMENT', 'Business Permit');
            
            error_log("PDFGenerator: Setting font...");
            $this->pdf->SetFont('times', 'BI', 11);
            $this->pdf->SetX(25);
            $this->pdf->Cell(0, 5, 'TO WHOM IT MAY CONCERN:', 0, 1, 'L');
            
            $this->pdf->Ln(3);
            
            error_log("PDFGenerator: Building content...");
            $fullName = strtoupper($userData['first_name'] . ' ' . ($userData['middle_name'] ? $userData['middle_name'] . ' ' : '') . $userData['last_name']);
            $address = $userData['address'];
            
            $this->pdf->SetX(25);
            
            // Write text with bold+underline for filled fields
            $this->pdf->SetFont('times', '', 11);
            $this->pdf->Write(5, '        This is to certify that Mr./Ms. ');
            
            // NAME - Bold and Underlined
            $this->pdf->SetFont('times', 'BU', 11);
            $this->pdf->Write(5, $fullName);
            
            // Continue normal text
            $this->pdf->SetFont('times', '', 11);
            $this->pdf->Write(5, ', of legal age, Filipino citizen, and a bonafide resident of ');
            
            // ADDRESS - Bold and Underlined
            $this->pdf->SetFont('times', 'BU', 11);
            $this->pdf->Write(5, $address);
            
            // Continue normal text
            $this->pdf->SetFont('times', '', 11);
            $this->pdf->Write(5, ', Purok 1, Palma-Urbano Barangay, Baguio City.');
            
            $this->pdf->Ln(10);
            $this->pdf->SetX(25);
            $this->pdf->Write(5, '        This certification is issued to support the business permit application for ');
            
            // PURPOSE - Bold and Underlined
            $this->pdf->SetFont('times', 'BU', 11);
            $this->pdf->Write(5, strtolower($requestData['purpose']));
            
            // Continue normal text
            $this->pdf->SetFont('times', '', 11);
            $this->pdf->Write(5, '.');
            
            $this->pdf->Ln(10);
            $this->pdf->SetX(25);
            $this->pdf->Write(5, '        FURTHER, this is to CERTIFY that the above-named person has NO derogatory records and is in good standing within this barangay jurisdiction.');
            
            $this->pdf->Ln(10);
            $this->pdf->SetX(25);
            $this->pdf->Write(5, '        This endorsement is valid for six (6) months from the date of issue and is issued for business permit purposes only.');
            
            error_log("PDFGenerator: Adding footer...");
            $this->addFooter($requestData, 'Business Permit');
            
            error_log("PDFGenerator: Saving preview PDF...");
            $result = $this->savePreviewPDF($requestData['id']);
            error_log("PDFGenerator: generateBusinessPermitPreview - SUCCESS: $result");
            return $result;
        } catch (Exception $e) {
            error_log("PDFGenerator: generateBusinessPermitPreview - ERROR: " . $e->getMessage());
            throw $e;
        }
    }
    
    /**
     * Generate generic certificate preview
     */
    private function generateGenericCertificatePreview($requestData, $userData) {
        $this->addHeader($requestData['certificate_type']);
        
        $this->pdf->SetFont('times', '', 12);
        $this->pdf->MultiCell(0, 7, 'TO WHOM IT MAY CONCERN:', 0, 'L');
        
        $this->pdf->Ln(5);
        
        $fullName = $userData['first_name'] . ' ' . ($userData['middle_name'] ? $userData['middle_name'] . ' ' : '') . $userData['last_name'];
        
        $content = "This is to certify that $fullName, of legal age, ";
        $content .= "Filipino citizen, and a resident of " . $userData['address'] . ".\n\n";
        $content .= "This certification is issued upon the request of the above-named person ";
        $content .= "for " . strtolower($requestData['purpose']) . ".\n\n";
        $content .= "This certification is valid for six (6) months from the date of issue.";
        
        $this->pdf->MultiCell(0, 7, $content, 0, 'J');
        
        $this->addFooter($requestData, $requestData['certificate_type']);
        
        return $this->savePreviewPDF($requestData['id']);
    }
    
    /**
     * Save preview PDF to file (separate from final certificate)
     */
    private function savePreviewPDF($requestId) {
        // Use simple timestamp-based filename for consistency
        $timestamp = time();
        $filename = 'preview_' . $timestamp . '.pdf';
        $filepath = __DIR__ . '/../uploads/previews/' . $filename;
        
        // Ensure previews directory exists
        if (!file_exists(__DIR__ . '/../uploads/previews')) {
            mkdir(__DIR__ . '/../uploads/previews', 0755, true);
        }
        
        $this->pdf->Output($filepath, 'F');
        
        error_log("PDFGenerator: Preview saved as: $filename");
        return $filename;
    }
    
    /**
     * Save PDF to file
     */
    private function savePDF($requestId) {
        $filename = 'certificate_' . $requestId . '_' . time() . '.pdf';
        $filepath = __DIR__ . '/../uploads/certificates/' . $filename;
        
        // Ensure certificates directory exists
        if (!file_exists(__DIR__ . '/../uploads/certificates')) {
            mkdir(__DIR__ . '/../uploads/certificates', 0755, true);
        }
        
        $this->pdf->Output($filepath, 'F');
        
        return $filename;
    }
    
    /**
     * Output PDF to browser
     */
    public function outputPDF($filename) {
        $this->pdf->Output($filename, 'I');
    }
}
