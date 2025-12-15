<?php
require 'vendor/autoload.php';
use PhpOffice\PhpSpreadsheet\IOFactory;

// Check if file is uploaded
if (!isset($_FILES['excelFile']) || $_FILES['excelFile']['error'] !== UPLOAD_ERR_OK) {
    die("File upload failed.");
}

// Save file to temporary folder
$tmpFilePath = $_FILES['excelFile']['tmp_name'];

// Database connection
$conn = new mysqli("localhost", "root", "", "sanwa_intec");
if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);

// Create table if not exists
$tableCreateQuery = "
CREATE TABLE IF NOT EXISTS workflow_steps (
    id INT AUTO_INCREMENT PRIMARY KEY,
    WorkFlowName VARCHAR(255) NOT NULL,
    StepName VARCHAR(255) NOT NULL,
    StepID INT NOT NULL,
    UserGroup VARCHAR(255) NOT NULL,
    NextStepID VARCHAR(50) NOT NULL,
    Remark TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_workflow_step (WorkFlowName, StepID)
)";
if (!$conn->query($tableCreateQuery)) {
    die("Error creating table: " . $conn->error);
}

// Read Excel file
$spreadsheet = IOFactory::load($tmpFilePath);
$sheet = $spreadsheet->getActiveSheet();
$data = $sheet->toArray(null, true, true, true);

// Function to clean data
function cleanValue($value) {
    return trim($value ?? '');
}

// Function to validate INPUT_BARCODE CompCondition format
function validateBarcodeCondition($condition) {
    if (empty($condition)) {
        return true; // Empty is allowed (default)
    }
    
    // Valid formats:
    // 1. Delimiter="," atau Delimiter=","
    // 2. NULL
    // 3. Empty (default)
    
    $condition = trim($condition);
    
    // Check if NULL
    if (strtoupper($condition) === 'NULL') {
        return true;
    }
    
    // Check Delimiter format: Delimiter="x" or Delimiter='x' where x is any character
    $delimiterPattern = '/^Delimiter\s*=\s*["\'](.)["\']$/i';
    if (preg_match($delimiterPattern, $condition, $matches)) {
        // Valid delimiter format found
        return true;
    }
    
    return false;
}

// Function to validate INPUT_BARCODE CompOption format  
function validateBarcodeOption($option) {
    if (empty($option)) {
        return true; // Empty is allowed
    }
    
    $option = trim($option);
    
    // Check if NULL
    if (strtoupper($option) === 'NULL') {
        return true;
    }
    
    // Valid format: QRDataIndex=x,y,z;Separator="abc" or QRDataIndex=x,y,z;Separator='abc'
    // where x,y,z are numbers and abc is any string
    $qrPattern = '/^QRDataIndex\s*=\s*(\d+(?:\s*,\s*\d+)*)\s*;\s*Separator\s*=\s*["\']([^"\']*)["\']$/i';
    if (preg_match($qrPattern, $option, $matches)) {
        // Valid QRDataIndex format found
        $indices = $matches[1];
        $separator = $matches[2];
        
        // Validate that indices are valid numbers
        $indexArray = array_map('trim', explode(',', $indices));
        foreach ($indexArray as $index) {
            if (!is_numeric($index) || intval($index) < 1) {
                return false; // Index must be positive number
            }
        }
        
        return true;
    }
    
    return false;
}

// Function: Validate INPUT_IDGENERATOR CompOption format
function validateIDGeneratorOption($option, $type = 'TYPE=1') {
    if (empty($option)) {
        return false; // CompOption is mandatory for INPUT_IDGENERATOR
    }
    
    $option = trim($option);
    
    // Check if NULL
    if (strtoupper($option) === 'NULL') {
        return false; // NULL is not allowed for INPUT_IDGENERATOR
    }
    
    // Validate based on TYPE
    switch (strtoupper($type)) {
        case 'TYPE=1':
            // Format 1: PREFIX="", START=0, PADDING=6
            return validateType1Format($option);
            
        case 'TYPE=2':
            // Format 2: PREFIX="DATETIMEFORMAT(YYYYMMDD-hhmmss)", START="", PADDING=""
            return validateType2Format($option);
            
        case 'TYPE=3':
            // Format 3: PREFIX="SEB-", START=1, PADDING=4
            return validateType3Format($option);
            
        case 'TYPE=4':
            // Format 4: PREFIX="SEB-"+"DATETIMEFORMAT(YYYYMMDDhhmm)", START="", PADDING=""
            return validateType4Format($option);
            
        default:
            return false;
    }
}

// Validate TYPE=1: PREFIX="", START=0, PADDING=6
function validateType1Format($option) {
    $prefixPattern = '/PREFIX\s*=\s*"([^"]*)"(?:\s*\+\s*"([^"]*)")?/i';
    $startPattern = '/START\s*=\s*"?(\d+)"?/i';
    $paddingPattern = '/PADDING\s*=\s*"?(\d+)"?/i';
    
    // Extract PREFIX, START, PADDING
    $prefixMatch = preg_match($prefixPattern, $option, $prefixMatches);
    $startMatch = preg_match($startPattern, $option, $startMatches);
    $paddingMatch = preg_match($paddingPattern, $option, $paddingMatches);
    
    if (!$prefixMatch || !$startMatch || !$paddingMatch) {
        return false;
    }
    
    $prefix = $prefixMatches[1] ?? '';
    $start = $startMatches[1] ?? '';
    $padding = $paddingMatches[1] ?? '';
    
    // For TYPE=1: PREFIX can be empty, START and PADDING must be numeric
    if (!is_numeric($start) || !is_numeric($padding)) {
        return false;
    }
    
    $startNum = (int)$start;
    $paddingNum = (int)$padding;
    
    if ($startNum < 0 || $paddingNum <= 0 || $paddingNum > 20) {
        return false;
    }
    
    return true;
}

// Validate TYPE=2: PREFIX="DATETIMEFORMAT(YYYYMMDD-hhmmss)", START="", PADDING=""
function validateType2Format($option) {
    $prefixPattern = '/PREFIX\s*=\s*"([^"]*)"(?:\s*\+\s*"([^"]*)")?/i';
    $startPattern = '/START\s*=\s*"([^"]*)"/i';
    $paddingPattern = '/PADDING\s*=\s*"([^"]*)"/i';
    
    $prefixMatch = preg_match($prefixPattern, $option, $prefixMatches);
    $startMatch = preg_match($startPattern, $option, $startMatches);
    $paddingMatch = preg_match($paddingPattern, $option, $paddingMatches);
    
    if (!$prefixMatch || !$startMatch || !$paddingMatch) {
        return false;
    }
    
    $prefix = ($prefixMatches[1] ?? '') . ($prefixMatches[2] ?? '');
    $start = $startMatches[1] ?? '';
    $padding = $paddingMatches[1] ?? '';
    
    // For TYPE=2: START and PADDING must be empty, PREFIX must contain DATETIMEFORMAT
    if (!empty($start) || !empty($padding)) {
        return false;
    }
    
    if (stripos($prefix, 'DATETIMEFORMAT') === false) {
        return false;
    }
    
    // Validate DATETIMEFORMAT pattern
    $validPatterns = ['YYYYMMDD-hhmmss', 'YYYYMMDDhhmm', 'YYYYMMDD', 'YYYYMM', 'YYYY', 'hhmmss', 'hhmm', 'DD-MM-YYYY', 'MM/DD/YYYY'];
    $patternFound = false;
    foreach ($validPatterns as $pattern) {
        if (stripos($prefix, "DATETIMEFORMAT($pattern)") !== false) {
            $patternFound = true;
            break;
        }
    }
    
    return $patternFound;
}

// Validate TYPE=3: PREFIX="SEB-", START=1, PADDING=4
function validateType3Format($option) {
    $prefixPattern = '/PREFIX\s*=\s*"([^"]*)"(?:\s*\+\s*"([^"]*)")?/i';
    $startPattern = '/START\s*=\s*"?(\d+)"?/i';
    $paddingPattern = '/PADDING\s*=\s*"?(\d+)"?/i';
    
    $prefixMatch = preg_match($prefixPattern, $option, $prefixMatches);
    $startMatch = preg_match($startPattern, $option, $startMatches);
    $paddingMatch = preg_match($paddingPattern, $option, $paddingMatches);
    
    if (!$prefixMatch || !$startMatch || !$paddingMatch) {
        return false;
    }
    
    $prefix = $prefixMatches[1] ?? '';
    $start = $startMatches[1] ?? '';
    $padding = $paddingMatches[1] ?? '';
    
    // For TYPE=3: PREFIX should not be empty, START and PADDING must be numeric
    if (empty($prefix) || !is_numeric($start) || !is_numeric($padding)) {
        return false;
    }
    
    $startNum = (int)$start;
    $paddingNum = (int)$padding;
    
    if ($startNum < 0 || $paddingNum <= 0 || $paddingNum > 20) {
        return false;
    }
    
    return true;
}

// Validate TYPE=4: PREFIX="SEB-"+"DATETIMEFORMAT(YYYYMMDDhhmm)", START="", PADDING=""
function validateType4Format($option) {
    $prefixPattern = '/PREFIX\s*=\s*"([^"]*)"(?:\s*\+\s*"([^"]*)")?/i';
    $startPattern = '/START\s*=\s*"([^"]*)"/i';
    $paddingPattern = '/PADDING\s*=\s*"([^"]*)"/i';
    
    $prefixMatch = preg_match($prefixPattern, $option, $prefixMatches);
    $startMatch = preg_match($startPattern, $option, $startMatches);
    $paddingMatch = preg_match($paddingPattern, $option, $paddingMatches);
    
    if (!$prefixMatch || !$startMatch || !$paddingMatch) {
        return false;
    }
    
    $prefix1 = $prefixMatches[1] ?? '';
    $prefix2 = $prefixMatches[2] ?? '';
    $start = $startMatches[1] ?? '';
    $padding = $paddingMatches[1] ?? '';
    
    // For TYPE=4: START and PADDING must be empty, must have both prefix parts with DATETIMEFORMAT in second part
    if (!empty($start) || !empty($padding)) {
        return false;
    }
    
    if (empty($prefix1) || empty($prefix2)) {
        return false;
    }
    
    if (stripos($prefix2, 'DATETIMEFORMAT') === false) {
        return false;
    }
    
    // Validate DATETIMEFORMAT pattern
    $validPatterns = ['YYYYMMDD-hhmmss', 'YYYYMMDDhhmm', 'YYYYMMDD', 'YYYYMM', 'YYYY', 'hhmmss', 'hhmm', 'DD-MM-YYYY', 'MM/DD/YYYY'];
    $patternFound = false;
    foreach ($validPatterns as $pattern) {
        if (stripos($prefix2, "DATETIMEFORMAT($pattern)") !== false) {
            $patternFound = true;
            break;
        }
    }
    
    return $patternFound;
}

// Function: Get detailed error message for INPUT_IDGENERATOR validation
function getIDGeneratorValidationError($option, $componentIndex, $workflowName, $col, $type = 'TYPE=1') {
    if (empty($option)) {
        return "CompOption tidak boleh kosong untuk CompType 'INPUT_IDGENERATOR' di komponen #$componentIndex untuk workflow '$workflowName' kolom $col";
    }
    
    $option = trim($option);
    
    if (strtoupper($option) === 'NULL') {
        return "CompOption tidak boleh 'NULL' untuk CompType 'INPUT_IDGENERATOR' di komponen #$componentIndex untuk workflow '$workflowName' kolom $col";
    }
    
    // Check if basic structure is present
    if (!preg_match('/PREFIX\s*=/i', $option)) {
        return "Format CompOption tidak valid untuk INPUT_IDGENERATOR di komponen #$componentIndex untuk workflow '$workflowName' kolom $col. Format yang valid untuk $type: PREFIX=\"...\", START=..., PADDING=...";
    }
    
    // Provide specific error messages based on TYPE
    switch (strtoupper($type)) {
        case 'TYPE=1':
            return "Format CompOption tidak valid untuk INPUT_IDGENERATOR TYPE=1 di komponen #$componentIndex untuk workflow '$workflowName' kolom $col. Format yang benar: PREFIX=\"\", START=0, PADDING=6";
            
        case 'TYPE=2':
            return "Format CompOption tidak valid untuk INPUT_IDGENERATOR TYPE=2 di komponen #$componentIndex untuk workflow '$workflowName' kolom $col. Format yang benar: PREFIX=\"DATETIMEFORMAT(YYYYMMDD-hhmmss)\", START=\"\", PADDING=\"\"";
            
        case 'TYPE=3':
            return "Format CompOption tidak valid untuk INPUT_IDGENERATOR TYPE=3 di komponen #$componentIndex untuk workflow '$workflowName' kolom $col. Format yang benar: PREFIX=\"SEB-\", START=1, PADDING=4";
            
        case 'TYPE=4':
            return "Format CompOption tidak valid untuk INPUT_IDGENERATOR TYPE=4 di komponen #$componentIndex untuk workflow '$workflowName' kolom $col. Format yang benar: PREFIX=\"SEB-\"+\"DATETIMEFORMAT(YYYYMMDDhhmm)\", START=\"\", PADDING=\"\"";
            
        default:
            return "Format CompOption tidak valid untuk INPUT_IDGENERATOR di komponen #$componentIndex untuk workflow '$workflowName' kolom $col";
    }
}

// Detect how many columns have data (starting from column B)
$maxCol = 'B';
foreach ($data[1] as $col => $value) {
    if ($col !== 'A' && !empty(cleanValue($value))) {
        $maxCol = $col;
    }
}

// Convert column letter to range (B, C, D, etc.)
$columns = [];
$currentCol = 'B';
while ($currentCol <= $maxCol) {
    $columns[] = $currentCol;
    $currentCol++;
}

echo "<!-- Debug: Detected columns: " . implode(', ', $columns) . " -->";

// Fixed fields structure based on Excel rows
$fixedFieldsStructure = [
    1 => 'WorkFlowName',
    2 => 'StepName', 
    3 => 'StepID',
    4 => 'UserGroup',
    5 => 'NextStepID',
    6 => 'Remark'
];

// Array to store all workflow steps
$workflowSteps = [];
$processedWorkflows = [];

// STAGE 1: INITIAL VALIDATION - CHECK IF ALL WORKFLOWS START FROM STEPID 1
$workflowStepIDs = []; // Array to store StepID per WorkFlowName
foreach ($columns as $col) {
    // Get WorkFlowName and StepID
    $workflowName = cleanValue($data[1][$col] ?? '');
    $stepID = cleanValue($data[3][$col] ?? '');
    
    // Skip if WorkFlowName is empty
    if (empty($workflowName)) {
        continue;
    }
    
    // Validate StepID must be numeric
    if (!is_numeric($stepID)) {
        die("StepID harus berupa angka di kolom $col. Nilai: '$stepID'");
    }
    
    $stepID = (int)$stepID;
    
    // Store StepID for each WorkFlowName
    if (!isset($workflowStepIDs[$workflowName])) {
        $workflowStepIDs[$workflowName] = [];
    }
    $workflowStepIDs[$workflowName][] = $stepID;
}

// Check if each WorkFlowName starts from StepID 1 (first step must be 1)
foreach ($workflowStepIDs as $workflowName => $stepIDs) {
    // Sort stepIDs to get the smallest step
    sort($stepIDs);
    $firstStep = $stepIDs[0]; // First/smallest step
    
    if ($firstStep !== 1) {
        die("Workflow '$workflowName' tidak dimulai dari StepID 1. StepID pertama yang ditemukan adalah $firstStep. Sebuah workflow harus dimulai dari StepID 1.");
    }

    // Additional validation: check if StepID 1 exists
    if (!in_array(1, $stepIDs)) {
        die("Workflow '$workflowName' tidak mengandung StepID 1. Hanya workflow yang dimulai dari StepID 1 yang dapat diunggah ke database.");
    }
}

echo "<!-- Debug: Validation passed - All workflows start from StepID 1 -->\n";

// STAGE 2: PROCESS DATA AFTER VALIDATION PASSES
foreach ($columns as $col) {
    echo "<!-- Debug: Processing column $col -->\n";
    
    // Get fixed fields data from rows 1-6
    $stepData = [];
    foreach ($fixedFieldsStructure as $row => $fieldName) {
        $value = cleanValue($data[$row][$col] ?? '');
        $stepData[$fieldName] = $value;
        echo "<!-- Debug: Row $row ($fieldName): '$value' -->\n";
    }
    
    $workflowName = $stepData['WorkFlowName'];
    
    // Skip if WorkFlowName is empty
    // Skip if WorkflowName is empty
    if (empty($workflowName)) {
        echo "<!-- Debug: Skipping column $col - empty WorkFlowName -->\n";
        continue;
    }
    
    // Check for duplicate WorkFlowName + StepName combination
    // Check for duplicate WorkflowName + StepName combination
    // Check for duplicate WorkflowName + StepName combination
    $stepKey = $workflowName . '_' . $stepData['StepName'];
    if (in_array($stepKey, $processedWorkflows)) {
        die("Kombinasi WorkFlowName '$workflowName' dan StepName '" . $stepData['StepName'] . "' ditemukan lebih dari sekali.");
    }
    $processedWorkflows[] = $stepKey;
    
    // Validate required fields
    // Validate required fields
    // Validate required fields
    foreach ($fixedFieldsStructure as $fieldName) {
        if (empty($stepData[$fieldName])) {
            die("Field '$fieldName' tidak boleh kosong di kolom $col.");
        }
    }
    
    // Validate StepID must be numeric
    // Validate StepID must be numeric
    if (!is_numeric($stepData['StepID'])) {
        die("StepID harus berupa angka di kolom $col. Nilai: '" . $stepData['StepID'] . "'");
    }
    
    // Get component data starting from row 7
    // Get component data starting from row 7
    $componentData = [];
    $currentRow = 7;
    $componentIndex = 1;
    
    // Component structure (7 rows per component)
    // Component structure (7 rows per component)
    $componentStructure = [
        'CompName',
        'CompType', 
        'CompTitle',
        'CompEnable',
        'CompMandatory',
        'CompCondition',
        'CompOption'
    ];
    
    while ($currentRow <= count($data)) {
        $hasComponentData = false;
        
        // Check if there's still component data
        for ($i = 0; $i < 7; $i++) {
            $rowData = cleanValue($data[$currentRow + $i][$col] ?? '');
            if (!empty($rowData)) {
                $hasComponentData = true;
                break;
            }
        }
        
        if (!$hasComponentData) break;
        
        // Get data for one component (7 rows)
        for ($i = 0; $i < 7; $i++) {
            if (($currentRow + $i) > count($data)) break;
            
            $fieldName = $componentStructure[$i];
            $value = cleanValue($data[$currentRow + $i][$col] ?? '');
            $componentKey = "Comp{$componentIndex}_{$fieldName}";
            $componentData[$componentKey] = $value;
            
            echo "<!-- Debug: Component row " . ($currentRow + $i) . " ($componentKey): '$value' -->\n";
        }
        
        $currentRow += 7; // Move to next component
        $componentIndex++;
    }
    
    // Validate components if any exist
    if (!empty($componentData)) {
        $validTypes = ['TEXTBOX', 'TEXTBOX_FULLLINE', 'TEXTAREA', 'FORMTABLE_INPUT', 'TABLE_INPUT', 'INPUTBOX', 'INPUTBOX_FULLLINE', 'INPUTBOX_HALFLINE', 'SELECT', 'INPUT_DATETIME', 'INPUT_CAMERA', 'INPUT_BARCODE', 'INPUT_IDGENERATOR', 'INPUT_DROPBOX'];
        $validEnable = ['E', 'D'];
        $validMandatory = ['Y', 'N', 'NULL']; // Valid values for CompMandatory
        $validConditions = ['NUM', 'ALPHA', 'NULL', '']; // Valid values for CompCondition
        
        for ($i = 1; $i < $componentIndex; $i++) {
            $compName = $componentData["Comp{$i}_CompName"] ?? '';
            $compType = $componentData["Comp{$i}_CompType"] ?? '';
            $compEnable = $componentData["Comp{$i}_CompEnable"] ?? '';
            $compMandatory = $componentData["Comp{$i}_CompMandatory"] ?? '';
            $compCondition = $componentData["Comp{$i}_CompCondition"] ?? '';
            $compOption = $componentData["Comp{$i}_CompOption"] ?? '';
            
            // Skip validation if CompName is empty (component doesn't exist)
            if (empty($compName)) continue;
            
            if (!empty($compType) && !in_array($compType, $validTypes)) {
                die("CompType '$compType' tidak valid untuk komponen #$i di workflow '$workflowName' kolom $col");
            }
            
            if (!empty($compEnable) && !in_array($compEnable, $validEnable)) {
                die("CompEnable harus 'E' atau 'D' untuk komponen #$i di workflow '$workflowName' kolom $col");
            }
            
            // Validate CompMandatory - can be empty, or must be Y/N/NULL
            if (!empty($compMandatory) && !in_array($compMandatory, $validMandatory)) {
                die("CompMandatory harus 'Y', 'N', 'NULL', atau kosong untuk komponen #$i di workflow '$workflowName' kolom $col");
            }
            
            // VALIDATE CompCondition and CompOption based on CompType
            if ($compType === 'INPUT_DATETIME') {
                // For INPUT_DATETIME, CompCondition must be one of: DATETIME, DATE, or TIME
                $validDateTimeConditions = ['DATETIME', 'DATE', 'TIME'];
                
                if (empty($compCondition)) {
                    die("CompCondition tidak boleh kosong untuk CompType 'INPUT_DATETIME' di komponen #$i untuk workflow '$workflowName' kolom $col. CompCondition harus berisi: DATETIME, DATE, atau TIME");
                }
                
                if (!in_array(strtoupper($compCondition), $validDateTimeConditions)) {
                    die("CompCondition untuk INPUT_DATETIME harus 'DATETIME', 'DATE', atau 'TIME' untuk komponen #$i di workflow '$workflowName' kolom $col. Nilai saat ini: '$compCondition'");
                }
                
                // Log for debugging
                echo "<!-- Debug: INPUT_DATETIME validation passed - Component $i: " . strtoupper($compCondition) . " -->\n";
                
            } elseif ($compType === 'INPUT_CAMERA') {
                // VALIDATION: INPUT_CAMERA
                // For INPUT_CAMERA, CompCondition must be one of: SINGLE, MULTIPLE, or empty (default SINGLE)
                $validCameraConditions = ['SINGLE', 'MULTIPLE', 'NULL'];
                
                // If CompCondition is empty, consider as SINGLE (default)
                if (empty($compCondition)) {
                    echo "<!-- Debug: INPUT_CAMERA validation - Component $i: Default (SINGLE) -->\n";
                } elseif (!in_array(strtoupper($compCondition), $validCameraConditions)) {
                    die("CompCondition untuk INPUT_CAMERA harus 'SINGLE', 'MULTIPLE', 'NULL', atau kosong (default SINGLE) untuk komponen #$i di workflow '$workflowName' kolom $col. Nilai saat ini: '$compCondition'");
                } else {
                    // Log for debugging
                    echo "<!-- Debug: INPUT_CAMERA validation passed - Component $i: " . strtoupper($compCondition) . " -->\n";
                }
                
            } elseif ($compType === 'INPUT_BARCODE') {
                // ENHANCED VALIDATION: INPUT_BARCODE
                // For INPUT_BARCODE, CompCondition must follow specific delimiter format
                if (!validateBarcodeCondition($compCondition)) {
                    die("CompCondition untuk INPUT_BARCODE harus menggunakan format 'Delimiter=\"x\"' (dimana x adalah karakter pemisah), 'NULL', atau kosong untuk komponen #$i di workflow '$workflowName' kolom $col. Nilai saat ini: '$compCondition'");
                }
                
                // Validate CompOption format for INPUT_BARCODE
                if (!validateBarcodeOption($compOption)) {
                    die("CompOption untuk INPUT_BARCODE harus menggunakan format 'QRDataIndex=x,y,z;Separator=\"abc\"' (dimana x,y,z adalah angka indeks dan abc adalah separator), 'NULL', atau kosong untuk komponen #$i di workflow '$workflowName' kolom $col. Nilai saat ini: '$compOption'");
                }
                
                // Log for debugging
                echo "<!-- Debug: INPUT_BARCODE validation passed - Component $i -->\n";
                echo "<!-- Debug: CompCondition: '$compCondition' -->\n";
                echo "<!-- Debug: CompOption: '$compOption' -->\n";
                echo "<!-- Debug: CompOption: '$compOption' -->\n";
                
            } elseif ($compType === 'INPUT_IDGENERATOR') {
                // VALIDATION: INPUT_IDGENERATOR
                // CompCondition must be TYPE=1, TYPE=2, TYPE=3, or TYPE=4
                $validIDGeneratorConditions = ['TYPE=1', 'TYPE=2', 'TYPE=3', 'TYPE=4'];
                
                if (empty($compCondition)) {
                    die("CompCondition tidak boleh kosong untuk CompType 'INPUT_IDGENERATOR' di komponen #$i untuk workflow '$workflowName' kolom $col. CompCondition harus berisi: TYPE=1, TYPE=2, TYPE=3, atau TYPE=4");
                }
                
                if (!in_array(strtoupper($compCondition), $validIDGeneratorConditions)) {
                    die("CompCondition untuk INPUT_IDGENERATOR harus 'TYPE=1', 'TYPE=2', 'TYPE=3', atau 'TYPE=4' untuk komponen #$i di workflow '$workflowName' kolom $col. Nilai saat ini: '$compCondition'");
                }
                
                // Validate CompOption format for INPUT_IDGENERATOR based on TYPE
                $conditionType = strtoupper($compCondition);
                if (!validateIDGeneratorOption($compOption, $conditionType)) {
                    die(getIDGeneratorValidationError($compOption, $i, $workflowName, $col, $conditionType));
                }
                
                // Log for debugging
                echo "<!-- Debug: INPUT_IDGENERATOR validation passed - Component $i -->\n";
                echo "<!-- Debug: CompCondition: '$compCondition' -->\n";
                echo "<!-- Debug: CompOption: '$compOption' -->\n";
                
            } elseif ($compType === 'INPUT_DROPBOX') {
                // VALIDATION: INPUT_DROPBOX
                // For INPUT_DROPBOX, CompCondition should be empty (will be retrieved from DataList table)
                // CompOption can be 'allow_manual_input' or empty
                
                // CompCondition should be empty for INPUT_DROPBOX
                if (!empty($compCondition)) {
                    echo "<!-- Warning: INPUT_DROPBOX CompCondition should be empty - Component $i: '$compCondition' -->\n";
                    // Note: We don't die here, just log a warning as per the conversation
                }
                
                // Validate CompOption: can be 'allow_manual_input', empty, or NULL
                if (!empty($compOption)) {
                    $validDropboxOptions = ['Allow_Manual_Input', 'NULL'];
                    if (!in_array($compOption, $validDropboxOptions)) {
                        die("CompOption untuk INPUT_DROPBOX harus 'Allow_Manual_Input', 'NULL', atau kosong untuk komponen #$i di workflow '$workflowName' kolom $col. Nilai saat ini: '$compOption'");
                    }
                }
                
                // Log for debugging
                echo "<!-- Debug: INPUT_DROPBOX validation passed - Component $i -->\n";
                echo "<!-- Debug: CompCondition: '$compCondition' (should be empty) -->\n";
                echo "<!-- Debug: CompOption: '$compOption' -->\n";
                
            } elseif (stripos($compType, 'INPUTBOX') !== false) {
                // For INPUTBOX, CompCondition can be empty (default alphanumeric) or NUM/ALPHA
                if (!empty($compCondition) && !in_array(strtoupper($compCondition), ['NUM', 'ALPHA', 'NULL'])) {
                    die("CompCondition untuk INPUTBOX harus 'NUM', 'ALPHA', 'NULL', atau kosong untuk komponen #$i di workflow '$workflowName' kolom $col. Nilai saat ini: '$compCondition'");
                }
                
                // Log for debugging
                $conditionType = empty($compCondition) ? 'Default (Alphanumeric)' : strtoupper($compCondition);
                echo "<!-- Debug: INPUTBOX validation - Component $i: $conditionType -->\n";
                
            } else {
                // For other CompType, CompCondition can contain any text
                echo "<!-- Debug: Other component type - CompCondition: '$compCondition' -->\n";
            }
            
            // Validate CompOption format for non-INPUT_BARCODE, non-INPUT_IDGENERATOR, and non-INPUT_DROPBOX components
            if ($compType !== 'INPUT_BARCODE' && $compType !== 'INPUT_IDGENERATOR' && $compType !== 'INPUT_DROPBOX') {
                $optionPattern = '/^(NULL|[A-Z0-9_]+)$/i';
                if (!empty($compOption) && !preg_match($optionPattern, $compOption)) {
                    die("Format CompOption tidak valid untuk komponen #$i di workflow '$workflowName' kolom $col");
                    die("Format CompOption tidak valid untuk komponen #$1 di workflow '$workflowNaame' kolom $col");
                }
            }
        }
    }
    
    // Merge all data
    $allData = array_merge($stepData, $componentData);
    $workflowSteps[] = $allData;
    
    echo "<!-- Debug: Added workflow step for column $col with " . count($allData) . " fields -->\n";
}

if (empty($workflowSteps)) {
    die("Tidak ditemukan data workflow yang valid.");
}

// Check for duplicate WorkFlowName in database 
foreach ($workflowSteps as $step) {
    $workflowName = $conn->real_escape_string($step['WorkFlowName']);
    $stepID = $step['StepID'];
    $check = $conn->query("SELECT COUNT(*) AS cnt FROM workflow_steps WHERE WorkFlowName = '$workflowName' AND StepID = '$stepID'");
    if ($check && $check->fetch_assoc()['cnt'] > 0) {
        die("WorkFlowName '$workflowName' dengan StepID '$stepID' sudah ada di database.");
    }
}

// === DATABASE SAVING PROCESS ===

// Get list of existing columns
$existingCols = [];
$res = $conn->query("SHOW COLUMNS FROM workflow_steps");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $existingCols[] = $row['Field'];
    }
}

// Collect all required fields
// Collect all required fields
foreach ($workflowSteps as $step) {
    foreach (array_keys($step) as $field) {
        if (!in_array($field, $allFields)) {
            $allFields[] = $field;
        }
    }
}

// Add new columns if they don't exist
// Add new columns if they don't exist
// Add new columns if they don't exist
foreach ($allFields as $field) {
    if (!in_array($field, $existingCols)) {
        $fieldType = ($field === 'StepID') ? 'INT' : 'TEXT';
        $sql = "ALTER TABLE workflow_steps ADD COLUMN `$field` $fieldType NULL";
        if (!$conn->query($sql)) {
            die("Error menambahkan kolom '$field': " . $conn->error);
        }
    }
}

// Insert data for each workflow step
// insert data for each workflow step
$successCount = 0;
$conn->autocommit(FALSE); // Start transaction

try {
    foreach ($workflowSteps as $stepData) {
        // Prepare columns and values
        $columns = [];
        $values = [];
        
        foreach ($stepData as $field => $value) {
            $columns[] = "`$field`";
            $values[] = "'" . $conn->real_escape_string($value) . "'";
        }
        
        $sql = "INSERT INTO workflow_steps (" . implode(", ", $columns) . ") VALUES (" . implode(", ", $values) . ")";
        
        if (!$conn->query($sql)) {
            throw new Exception("Error memasukkan data: " . $conn->error);
        }
        
        $successCount++;
    }
    
    $conn->commit(); // Commit transaction
    
    // Success response
    echo "
    <!DOCTYPE html>
    <html>
    <head>
        <title>Upload Berhasil</title>
        <script src='plugins/sweetalert2/sweetalert2.all.min.js'></script>
        <link rel='stylesheet' href='plugins/sweetalert2/sweetalert2.min.css'>
    </head>
    <body>
        <script>
            Swal.fire({
                title: 'Berhasil!',
                text: 'Berhasil mengunggah $successCount langkah workflow ke database!',
                icon: 'success',
                confirmButtonText: 'OK',
                confirmButtonColor: '#28a745',
                background: '#fff',
                showClass: {
                    popup: 'animate__animated animate__fadeInDown'
                },
                hideClass: {
                    popup: 'animate__animated animate__fadeOutUp'
                },
                timer: 3000,
                timerProgressBar: true,
                showConfirmButton: true,
                allowOutsideClick: false,
                customClass: {
                    title: 'swal-title',
                    content: 'swal-content'
                }
            }).then((result) => {
                if (result.isConfirmed || result.dismiss === Swal.DismissReason.timer) {
                    window.location.href = 'index.php';
                }
            });
        </script>
        <style>
            .swal-title {
                font-size: 28px !important;
                font-weight: bold !important;
                color: #28a745 !important;
            }
            .swal-content {
                font-size: 16px !important;
                color: #333 !important;
            }
        </style>
    </body>
    </html>";
    
} catch (Exception $e) {
    $conn->rollback(); // Rollback if error occurs
    
    echo "
    <!DOCTYPE html>
    <html>
    <head>
        <title>Upload Gagal</title>
        <script src='plugins/sweetalert2/sweetalert2.all.min.js'></script>
        <link rel='stylesheet' href='plugins/sweetalert2/sweetalert2.min.css'>
    </head>
    <body>
        <script>
            Swal.fire({
                title: 'Gagal!',
                text: 'Terjadi kesalahan saat menyimpan data: " . addslashes($e->getMessage()) . "',
                icon: 'error',
                confirmButtonText: 'Coba Lagi',
                confirmButtonColor: '#dc3545',
                background: '#fff',
                showClass: {
                    popup: 'animate__animated animate__shakeX'
                },
                allowOutsideClick: false
            }).then((result) => {
                if (result.isConfirmed) {
                    history.back();
                }
            });
        </script>
    </body>
    </html>";
}

$conn->close();
?>