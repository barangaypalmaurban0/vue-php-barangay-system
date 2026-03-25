<?php

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/Response.php';

class ImageBasedPDFGenerator {
    private $pdf;
    private $isPreview = false;
    private $templatePath = null;
    private $imageWidth;
    private $imageHeight;
    
    public function __construct() {
        // Template selection and dimension calculation moved to generateCertificate/generatePreviewPDF methods
        $this->initializePDF();
    }

    private function calculatePDFDimensions() {
        if (!$this->templatePath || !file_exists($this->templatePath)) {
            throw new Exception("Template not found for dimension calculation");
        }

        $templateInfo = getimagesize($this->templatePath);
        if (!$templateInfo) {
            throw new Exception("Cannot get template image dimensions");
        }

        $templateWidth_px  = $templateInfo[0];
        $templateHeight_px = $templateInfo[1];

        $dpi       = 300;
        $px_to_mm  = 25.4 / $dpi;

        $this->imageWidth  = $templateWidth_px  * $px_to_mm;
        $this->imageHeight = $templateHeight_px * $px_to_mm;

        error_log("ImageBasedPDFGenerator: Template: {$templateWidth_px}x{$templateHeight_px}px => " .
                  round($this->imageWidth,2) . "x" . round($this->imageHeight,2) . "mm");
    }

    private function initializePDF() {
        $this->pdf = new TCPDF('P', 'mm', [$this->imageWidth, $this->imageHeight], true, 'UTF-8', false);
        $this->pdf->SetCreator('Barangay Management System');
        $this->pdf->SetAuthor('Barangay Office');
        $this->pdf->SetTitle('Barangay Certificate');
        $this->pdf->setPrintHeader(false);
        $this->pdf->setPrintFooter(false);
        $this->pdf->SetMargins(0, 0, 0);
        $this->pdf->SetAutoPageBreak(false);
        $this->pdf->SetFont('times', '', 12);
    }

    private function findCertificateTemplate($certificateType = null) {
        $possiblePaths = [];
        
        // Solo Parent specific template
        if ($certificateType === 'Affidavit for Solo Parent') {
            $possiblePaths = [
                __DIR__ . '/../certificate-templates/solo_parent_template.png',
                __DIR__ . '/../certificate-templates/solo_parent_template.jpg',
                'C:/xampp/htdocs/barangay-backend/certificate-templates/solo_parent_template.png',
                'C:/xampp/htdocs/barangay-backend/certificate-templates/solo_parent_template.jpg',
            ];
        }
        
        // Add generic fallback paths
        $possiblePaths = array_merge($possiblePaths, [
            __DIR__ . '/../certificate-templates/generic-certificate-template.png',
            __DIR__ . '/../certificate-templates/generic-certificate-template.jpg',
            __DIR__ . '/../certificate-templates/certificate-template.png',
            __DIR__ . '/../certificate-templates/certificate-template.jpg',
            'C:/xampp/htdocs/barangay-backend/certificate-templates/generic-certificate-template.png',
            'C:/xampp/htdocs/barangay-backend/certificate-templates/generic-certificate-template.jpg',
        ]);

        foreach ($possiblePaths as $path) {
            if (file_exists($path)) {
                $this->templatePath = $path;
                error_log("ImageBasedPDFGenerator: Using template: $path");
                break;
            }
        }

        if (!$this->templatePath) {
            error_log("ImageBasedPDFGenerator: No template found, using text-based fallback");
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  PUBLIC API
    // ─────────────────────────────────────────────────────────────────────────

    public function generateCertificate($requestData, $userData) {
        error_log("ImageBasedPDFGenerator: generateCertificate – type: " . $requestData['certificate_type']);

        try {
            // Select template based on certificate type
            $this->findCertificateTemplate($requestData['certificate_type']);
            
            // Calculate dimensions after template selection
            if ($this->templatePath) {
                $this->calculatePDFDimensions();
            }
            
            $this->initializePDF();
            $this->pdf->AddPage();

            if ($this->templatePath && extension_loaded('gd')) {
                $this->createImageBasedCertificate($requestData, $userData);
                error_log("ImageBasedPDFGenerator: image-based certificate generated");
            } else {
                $this->createTextBasedCertificate($requestData, $userData);
                error_log("ImageBasedPDFGenerator: text-based certificate generated (fallback)");
            }

            if ($this->isPreview) {
                $this->addPreviewWatermark();
            }

            return $this->savePDF($requestData['id'] ?? 'test_' . time());

        } catch (Exception $e) {
            error_log("ImageBasedPDFGenerator: ERROR – " . $e->getMessage());
            throw $e;
        }
    }

    public function generatePreviewPDF($requestData, $userData) {
        $original        = $this->isPreview;
        $this->isPreview = true;
        $result          = $this->generateCertificate($requestData, $userData);
        $this->isPreview = $original;
        return $result;
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  CORE CERTIFICATE BUILDER  (image-based)
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Lay down the template image, then draw all text STRICTLY inside the
     * black border box using a robust word-wrap engine.
     */
    private function createImageBasedCertificate($requestData, $userData) {

        /* ── 1. Background template ── */
        $this->pdf->Image(
            $this->templatePath,
            0, 0,
            $this->imageWidth, $this->imageHeight,
            '', '', '', false, 300,
            '', false, false, 0, false, false, false
        );

        /* ── 2. Build field values ── */
        $fullName = strtoupper(
            $userData['first_name'] . ' ' .
            ($userData['middle_name'] ? $userData['middle_name'] . ' ' : '') .
            $userData['last_name']
        );
        $address         = $userData['address'];
        $purpose         = $requestData['purpose'];
        $certificateType = $requestData['certificate_type'];

        $this->pdf->SetTextColor(0, 0, 0);

        $W = $this->imageWidth;
        $H = $this->imageHeight;

        /* ── 3. Border box geometry ──
         *
         *  Tweak these four percentages to match your template's inner white area.
         *  Current values place the box at roughly the same position visible in
         *  the screenshot (28 % from top, centred horizontally).
         */
        $boxX      = $W * 0.08;    // left edge   (~17 mm for 216 mm page)
        $boxY      = $H * 0.28;    // top edge    (~78 mm for 280 mm page)
        $boxWidth  = $W * 0.84;    // width       (~181 mm)
        $boxHeight = $H * 0.55;    // height      (~154 mm)

        /* ── 4. Draw the border ── */
        // Border removed per user request
        // $this->pdf->SetDrawColor(0, 0, 0);
        // $this->pdf->SetLineWidth(0.8);
        // $this->pdf->Rect($boxX, $boxY, $boxWidth, $boxHeight, 'D');

        /* ── 5. Content area (inset from border) ── */
        $margin       = 6;                             // mm padding inside box
        $contentX     = $boxX + $margin;
        $contentY     = $boxY + $margin;
        $contentWidth = $boxWidth - ($margin * 2);
        $maxY         = $boxY + $boxHeight - $margin;  // hard bottom limit

        /* ── 6. "TO WHOM IT MAY CONCERN:" header ── */
        $this->pdf->SetFont('times', 'B', 12);
        $this->pdf->SetXY($contentX, $contentY);
        $this->pdf->Cell($contentWidth, 6, 'TO WHOM IT MAY CONCERN:', 0, 1, 'L');

        $curY = $contentY + 9;  // gap below header

        /* ── 7. Certificate body ── */
        $this->pdf->SetTextColor(0, 0, 0);
        $age = isset($userData['age']) ? $userData['age'] : null;
        $curY = $this->renderCertificateBody(
            $certificateType, $fullName, $address, $purpose, $age, $requestData,
            $contentX, $curY, $contentWidth, $maxY
        );
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  CERTIFICATE BODY ROUTER
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Renders the certificate paragraphs inside the box.
     * Returns the Y position after the last line of text.
     *
     * @param string $type
     * @param string $fullName   already uppercased
     * @param string $address
     * @param string $purpose
     * @param float  $x         left edge of content area
     * @param float  $startY    top of first paragraph
     * @param float  $width     usable width (mm)
     * @param float  $maxY      hard bottom limit (mm) – text will not exceed this
     * @return float  Y after last rendered line
     */
    private function renderChildrenTable($x, $startY, $width, $maxY, $lh, $childrenData = null) {
        // Use provided children data or fallback to placeholder
        if ($childrenData && is_array($childrenData) && !empty($childrenData)) {
            $children = $childrenData;
        } else {
            // Fallback to placeholder data for manual fill-in
            $children = [
                ['name' => '________________________', 'dob' => '__________', 'age' => '____'],
                ['name' => '________________________', 'dob' => '__________', 'age' => '____'],
                ['name' => '________________________', 'dob' => '__________', 'age' => '____'],
            ];
        }

        $curY = $startY + 3; // Add some gap before table
        $tableWidth = $width * 0.8; // Use 80% of available width
        $tableX = $x + ($width - $tableWidth) / 2; // Center the table

        // Table header
        $this->pdf->SetFont('Times', 'B', 10);
        $this->pdf->SetXY($tableX, $curY);
        $this->pdf->Cell($tableWidth/3, $lh, 'Name of Child', 1, 0, 'C');
        $this->pdf->Cell($tableWidth/3, $lh, 'Date of Birth', 1, 0, 'C');
        $this->pdf->Cell($tableWidth/3, $lh, 'Age', 1, 1, 'C');
        $curY += $lh;

        // Table rows
        $this->pdf->SetFont('Times', '', 10);
        foreach ($children as $child) {
            if ($curY >= $maxY) break;

            $this->pdf->SetXY($tableX, $curY);
            $this->pdf->Cell($tableWidth/3, $lh, $child['name'], 1, 0, 'L');
            $this->pdf->Cell($tableWidth/3, $lh, $child['dob'], 1, 0, 'C');
            $this->pdf->Cell($tableWidth/3, $lh, $child['age'], 1, 1, 'C');
            $curY += $lh;
        }

        return $curY + 5; // Add gap after table
    }


    /**
     * @param string $type      certificate type
     * @param string $fullName   already uppercased
     * @param string $address
     * @param string $purpose
     * @param float  $x         left edge of content area
     * @param float  $startY    top of first paragraph
     * @param float  $width     usable width (mm)
     * @param float  $maxY      hard bottom limit (mm) – text will not exceed this
     * @return float  Y after last rendered line
     */
    private function renderCertificateBody(
        $type, $fullName, $address, $purpose, $age, $requestData,
        $x, $startY, $width, $maxY
    ) {
        $lh      = 5.5;   // line height (mm)
        $paraGap = 3;     // extra gap between paragraphs (mm)

        $paragraphs = [];

        // Shared issued line with dynamic purpose — date is bold+underlined
        $issuedLine = 'ISSUED this **' . date('jS') . ' day of ' . date('F') . ', ' . date('Y') .
                      '** at Palma-Urbano Barangay Hall, Baguio City, Philippines upon request ' .
                      'of the aforesaid resident for **' . strtolower($purpose) . '**.';

        switch ($type) {

            case 'Barangay Clearance':
                $paragraphs[] = 'This is to certify that Mr./Ms. **' . $fullName . '** of legal age, ' .
                                'Filipino, is a bonafide resident of No. **' . $address .
                                '** since CY 2022 up to present.';

                $paragraphs[] = 'FURTHER, this is to CERTIFY that **he has NO derogatory NOR pending ' .
                                'criminal/civil/administrative charges filed in this barangay.**';

                $paragraphs[] = 'ISSUED this **' . date('jS') . ' day of ' . date('F') . ', ' . date('Y') .
                                '** here at the Office of Palma-Urbano Barangay Hall, Baguio City, ' .
                                'Philippines upon the request of the aforesaid resident for **' .
                                strtolower($purpose) . '**.';
                break;

            case 'Affidavit for Solo Parent':
                // Fix age display logic - age should be automatic from database
                if ($age && is_numeric($age)) {
                    $ageText = $age . ' years old';
                } else {
                    $ageText = 'of legal age';
                }

                $paragraphs[] = 'That **' . $fullName . '** ' . $ageText . ', is a bona fide ' .
                                'resident at **' . $address . '** ' .
                                'is a Single Parent as defined under Section 3a of The Solo Parent ' .
                                'Welfare Act of RA 8972 as Expanded by RA 11861 (SOLO PARENT - **' . 
                                ($requestData['soloParentCategory'] ?? '_____________') . '**).';

                $paragraphs[] = 'His/Her children is/are under her/his custody.';

                // Initialize curY
                $curY = $startY;

                // Render initial paragraphs
                foreach ($paragraphs as $para) {
                    if ($curY >= $maxY) break;
                    $curY = $this->writeParagraph($para, $x, $curY, $width, $lh, $maxY);
                    $curY += $paraGap;
                }

                // Add children table
                // Extract children data from request if available
                $childrenData = null;
                if (isset($requestData['children']) && is_array($requestData['children'])) {
                    $childrenData = $requestData['children'];
                }
                $curY = $this->renderChildrenTable($x, $curY, $width, $maxY, $lh, $childrenData);

                // Final paragraphs
                $finalParagraphs = [
                    'Upon verification, the solo parent applicant is not involved into a ' .
                    'new relationship up to present which gives them consideration to be a ' .
                    'certified solo parent. This affidavit is being issued upon the request ' .
                    'of **' . $fullName . '** for the authentication of his/her present ' .
                    'status as eligible Solo Parent.',
                    
                    'Issued this **' . date('jS') . ' day of ' . date('F') . ', ' . date('Y') .
                    '** at Palma-Urbano Barangay Hall.'
                ];
                
                foreach ($finalParagraphs as $para) {
                    if ($curY >= $maxY) break;
                    $curY = $this->writeParagraph($para, $x, $curY, $width, $lh, $maxY);
                    $curY += $paraGap;
                }
                
                return $curY;
                break;

            case 'Certificate of Residency':
                $paragraphs[] = 'This is to CERTIFY that according to the records of this office **' .
                                $fullName . '** of legal age, Filipino, is a bonafide resident of ' .
                                'No. **' . $address . '**.';

                $paragraphs[] = 'This is to certify further that **' . $fullName . '** has been in ' .
                                'the above address since CY 2019 up to present.';

                $paragraphs[] = $issuedLine;
                break;

            case 'Certificate of Low Income':
                $paragraphs[] = 'This is to CERTIFY that according to the records of this office ' .
                                'Mr./Ms. **' . $fullName . '** of legal age, Filipino, is a bonafide ' .
                                'resident of No. **' . $address . '** since CY 2018 up to present.';

                $paragraphs[] = 'This is to certify further that **' . $fullName . '** belongs to a ' .
                                'low-income family.';

                $paragraphs[] = $issuedLine;
                break;

            case 'Oath of Undertaking':
                $paragraphs[] = 'This is to CERTIFY that Ms./Mr. **' . $fullName . '** is a bonafide ' .
                                'resident of No. **' . $address . '** since March 2025, is a qualified ' .
                                'availee of RA 11261 or the First Time Jobseekers Act of 2019.';

                $paragraphs[] = 'This is to certify further that the holder/bearer was informed of ' .
                                'his rights, including the duties and responsibilities accorded by ' .
                                'RA 11261 through the Oath of Undertaking he has signed and executed ' .
                                'in the presence of our Barangay Officials.';

                $paragraphs[] = $issuedLine;
                break;

            case 'Business Permit':
                $paragraphs[] = 'This is to certify that Mr./Ms. **' . $fullName . '**, of legal age, ' .
                                'Filipino citizen, and a bonafide resident of **' . $address . '**.';

                $paragraphs[] = 'This certification is issued to support the business permit ' .
                                'application for **' . strtolower($purpose) . '**.';

                $paragraphs[] = 'FURTHER, this is to CERTIFY that the above-named person has NO ' .
                                'derogatory records and is in good standing within this barangay jurisdiction.';

                $paragraphs[] = 'This endorsement is valid for six (6) months from the date of issue ' .
                                'and is issued for business permit purposes only.';
                break;

            default:
                $paragraphs[] = 'This is to certify that **' . $fullName . '**, of legal age, ' .
                                'Filipino citizen, and a resident of **' . $address . '**.';

                $paragraphs[] = 'This certification is issued upon the request of the above-named ' .
                                'person for **' . strtolower($purpose) . '**.';

                $paragraphs[] = 'This certification is valid for six (6) months from the date of issue.';
                break;
        }

        /* ── Render each paragraph ── */
        $curY = $startY;
        foreach ($paragraphs as $para) {
            if ($curY >= $maxY) break;   // safety: no more room

            $curY = $this->writeParagraph($para, $x, $curY, $width, $lh, $maxY);
            $curY += $paraGap;           // gap between paragraphs
        }

        return $curY;
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  WORD-WRAP ENGINE  (the real fix)
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Renders one paragraph with inline bold+underline formatting.
     *
     * Text is split on SPACE tokens.  Each token is measured with the correct
     * font style BEFORE it is placed so that line breaks happen at accurate
     * character widths.  Tokens marked with ** … ** use 'BU' style; all other
     * tokens use '' style.
     *
     * @param string $text      paragraph text; **word(s)** marks bold+underlined
     * @param float  $x         left edge of content column
     * @param float  $startY    Y to start at
     * @param float  $width     column width in mm
     * @param float  $lh        line height in mm
     * @param float  $maxY      hard bottom limit
     * @return float  Y after last line
     */
    private function writeParagraph($text, $x, $startY, $width, $lh, $maxY) {
        $fontSize = 11;

        /* ── Tokenise: split into (string, isBold) pairs ── */
        $tokens = [];          // [ ['text'=>'...', 'bold'=>bool] ]
        $raw    = explode('**', $text);
        foreach ($raw as $i => $chunk) {
            if ($chunk === '') continue;

            // Split chunk into individual space-separated words but preserve
            // inter-word spaces so we can measure them accurately.
            $words = preg_split('/(\s+)/', $chunk, -1, PREG_SPLIT_DELIM_CAPTURE);
            $bold  = ($i % 2 === 1);
            foreach ($words as $word) {
                if ($word === '') continue;
                $tokens[] = ['text' => $word, 'bold' => $bold];
            }
        }

        $curX = $x;
        $curY = $startY;

        foreach ($tokens as $token) {
            $word = $token['text'];
            $bold = $token['bold'];

            /* Set font to measure width */
            $this->pdf->SetFont('times', $bold ? 'B' : '', $fontSize);
            $wordWidth = $this->pdf->GetStringWidth($word);

            /* ── Line break if word doesn't fit ── */
            if ($curX + $wordWidth > $x + $width && $curX > $x) {
                $curY += $lh;
                $curX  = $x;

                if ($curY + $lh > $maxY) break;  // out of box – stop
            }

            /* ── Render ── */
            $this->pdf->SetXY($curX, $curY);
            $this->pdf->Cell($wordWidth, $lh, $word, 0, 0, 'L', false, '', 0, false, 'T', 'T');
            $curX += $wordWidth;
        }

        /* Return Y at the bottom of the last line */
        return $curY + $lh;
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  TEXT-BASED FALLBACK (unchanged logic, just cleaned up)
    // ─────────────────────────────────────────────────────────────────────────

    private function createTextBasedCertificate($requestData, $userData) {
        $fullName = strtoupper(
            $userData['first_name'] . ' ' .
            ($userData['middle_name'] ? $userData['middle_name'] . ' ' : '') .
            $userData['last_name']
        );
        $address         = $userData['address'];
        $purpose         = $requestData['purpose'];
        $certificateType = $requestData['certificate_type'];

        $this->pdf->SetFont('times', 'B', 16);
        $this->pdf->SetTextColor(0, 0, 0);
        $this->pdf->Cell(0, 10, 'REPUBLIC OF THE PHILIPPINES', 0, 1, 'C');
        $this->pdf->Cell(0, 8, 'CITY OF BAGUIO', 0, 1, 'C');
        $this->pdf->Cell(0, 8, 'BARANGAY PALMA-URBANO', 0, 1, 'C');
        $this->pdf->Ln(10);

        $this->pdf->SetFont('times', 'B', 18);
        $this->pdf->SetTextColor(128, 0, 0);
        $this->pdf->Cell(0, 12, strtoupper($certificateType), 0, 1, 'C');
        $this->pdf->Ln(15);

        $this->pdf->SetFont('times', 'B', 13);
        $this->pdf->SetTextColor(0, 0, 0);
        $this->pdf->Cell(0, 8, 'TO WHOM IT MAY CONCERN:', 0, 1, 'L');
        $this->pdf->Ln(8);

        $this->pdf->SetFont('times', '', 11);
        $content = $this->generateCompactCertificateText($certificateType, $fullName, $address, $purpose);
        $this->pdf->MultiCell(0, 6, $content, 0, 'J', false, 1, '', '', true, 0, false, true, 0, 'T', false);

        $this->pdf->Ln(15);
        $this->pdf->Cell(0, 6, 'Issued this ' . date('jS') . ' day of ' . date('F Y') . '.', 0, 1, 'L');
        $this->pdf->Ln(20);

        $this->pdf->Cell($this->imageWidth * 0.6, 6, '', 0, 0, 'L');
        $this->pdf->Cell($this->imageWidth * 0.3, 6, '_________________________', 0, 1, 'C');
        $this->pdf->Cell($this->imageWidth * 0.6, 6, '', 0, 0, 'L');
        $this->pdf->SetFont('times', 'B', 10);
        $this->pdf->Cell($this->imageWidth * 0.3, 6, 'BARANGAY CAPTAIN', 0, 1, 'C');

        $this->pdf->Ln(15);
        $this->pdf->SetFont('times', '', 10);
        $this->pdf->Cell(0, 6, 'Requested by:', 0, 1, 'L');
        $this->pdf->Ln(5);
        $this->pdf->Cell($this->imageWidth * 0.3, 6, '_________________________', 0, 1, 'L');
        $this->pdf->Cell($this->imageWidth * 0.3, 6, 'Signature of Applicant', 0, 1, 'L');
    }

    private function generateCompactCertificateText($certificateType, $fullName, $address, $purpose) {
        switch ($certificateType) {
            case 'Barangay Clearance':
                return "This is to certify that Mr./Ms. $fullName of legal age, Filipino, is a bonafide resident of No. $address since CY 2022 up to present.\n\nFURTHER, this is to CERTIFY that he has NO derogatory NOR pending criminal/civil/administrative charges filed in this barangay.";
            case 'Affidavit for Solo Parent':
                return "This is to certify that $fullName, of legal age, Filipino citizen, and a resident of $address, belongs to an indigent family in this barangay.\n\nThis certification is issued upon the request of the above-named person for " . strtolower($purpose) . ".\n\nThis certification is valid for six (6) months from the date of issue.";
            case 'Certificate of Residency':
                return "This is to certify that $fullName, of legal age, Filipino citizen, is a bonafide resident of $address since CY 2020 up to present.\n\nThis certification is issued upon the request of the above-named person for " . strtolower($purpose) . " and other legal purposes.\n\nThis certification is valid for six (6) months from the date of issue.";
            case 'Certificate of Low Income':
                return "This is to certify that $fullName, of legal age, Filipino citizen, and a resident of $address, belongs to a low-income family in this barangay.\n\nThis certification is issued upon the request of the above-named person for " . strtolower($purpose) . ".\n\nThis certification is valid for six (6) months from the date of issue.";
            case 'Oath of Undertaking':
                return "I, $fullName, of legal age, Filipino citizen, and a resident of $address, do hereby solemnly swear and undertake the following:\n\nThat I will comply with all the requirements and obligations as stated for " . strtolower($purpose) . ".\n\nThat I understand the legal implications of this undertaking and agree to abide by all terms and conditions.\n\nThis oath is valid for six (6) months from the date of issue.";
            case 'Business Permit':
                return "This is to certify that Mr./Ms. $fullName, of legal age, Filipino citizen, and a bonafide resident of $address.\n\nThis certification is issued to support the business permit application for " . strtolower($purpose) . ".\n\nFURTHER, this is to CERTIFY that the above-named person has NO derogatory records and is in good standing within this barangay jurisdiction.\n\nThis endorsement is valid for six (6) months from the date of issue and is issued for business permit purposes only.";
            default:
                return "This is to certify that $fullName, of legal age, Filipino citizen, and a resident of $address.\n\nThis certification is issued upon the request of the above-named person for " . strtolower($purpose) . ".\n\nThis certification is valid for six (6) months from the date of issue.";
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  HELPERS
    // ─────────────────────────────────────────────────────────────────────────

    private function addPreviewWatermark() {
        $this->pdf->SetAlpha(0.3);
        $this->pdf->SetFont('times', 'B', 40);
        $this->pdf->SetTextColor(255, 0, 0);
        $this->pdf->SetXY(0, $this->imageHeight / 2);
        $this->pdf->Cell($this->imageWidth, 0, 'PREVIEW ONLY', 0, 0, 'C');
        $this->pdf->SetAlpha(1);
        $this->pdf->SetTextColor(0, 0, 0);
    }

    private function savePDF($requestId) {
        $prefix    = $this->isPreview ? 'preview_' : 'certificate_';
        $filename  = $prefix . $requestId . '_' . time() . '.pdf';
        $directory = $this->isPreview
            ? __DIR__ . '/../uploads/previews/'
            : __DIR__ . '/../uploads/certificates/';
        $filepath  = $directory . $filename;

        if (!file_exists($directory)) {
            mkdir($directory, 0755, true);
        }

        $this->pdf->Output($filepath, 'F');

        error_log("ImageBasedPDFGenerator: saved $filename ({$this->imageWidth}x{$this->imageHeight}mm)");
        return $filename; // Return filename instead of binary content
    }

    public function outputPDF($filename) {
        $this->pdf->Output($filename, 'I');
    }
}