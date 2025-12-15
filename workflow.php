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
    
    $condition = trim($condition);
    
    // Check if NULL
    if (strtoupper($condition) === 'NULL') {
        return true;
    }
    
    // Check Delimiter format: Delimiter="x" or Delimiter='x' where x is any character
    $delimiterPattern = '/^Delimiter\s*=\s*["\'](.)["\']$/i';
    if (preg_match($delimiterPattern, $condition, $matches)) {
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
    
    // Valid format: QRDataIndex=x,y,z;Separator="abc"
    $qrPattern = '/^QRDataIndex\s*=\s*(\d+(?:\s*,\s*\d+)*)\s*;\s*Separator\s*=\s*["\']([^"\']*)["\']$/i';
    if (preg_match($qrPattern, $option, $matches)) {
        $indices = $matches[1];
        
        // Validate that indices are valid numbers
        $indexArray = array_map('trim', explode(',', $indices));
        foreach ($indexArray as $index) {
            if (!is_numeric($index) || intval($index) < 1) {
                return false;
            }
        }
        
        return true;
    }
    
    return false;
}

// Function: Validate INPUT_IDGENERATOR CompOption format
function validateIDGeneratorOption($option, $type = 'TYPE=1') {
    if (empty($option)) {
        return false;
    }
    
    $option = trim($option);
    
    if (strtoupper($option) === 'NULL') {
        return false;
    }
    
    switch (strtoupper($type)) {
        case 'TYPE=1':
            return validateType1Format($option);
        case 'TYPE=2':
            return validateType2Format($option);
        case 'TYPE=3':
            return validateType3Format($option);
        case 'TYPE=4':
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
    
    $prefixMatch = preg_match($prefixPattern, $option, $prefixMatches);
    $startMatch = preg_match($startPattern, $option, $startMatches);
    $paddingMatch = preg_match($paddingPattern, $option, $paddingMatches);
    
    if (!$prefixMatch || !$startMatch || !$paddingMatch) {
        return false;
    }
    
    $start = $startMatches[1] ?? '';
    $padding = $paddingMatches[1] ?? '';
    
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
    
    if (!empty($start) || !empty($padding)) {
        return false;
    }
    
    if (stripos($prefix, 'DATETIMEFORMAT') === false) {
        return false;
    }
    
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
    
    if (!empty($start) || !empty($padding)) {
        return false;
    }
    
    if (empty($prefix1) || empty($prefix2)) {
        return false;
    }
    
    if (stripos($prefix2, 'DATETIMEFORMAT') === false) {
        return false;
    }
    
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
        return "CompOption cannot be empty for CompType 'INPUT_IDGENERATOR' in component #$componentIndex for workflow '$workflowName' column $col";
    }
    
    $option = trim($option);
    
    if (strtoupper($option) === 'NULL') {
        return "CompOption cannot be 'NULL' for CompType 'INPUT_IDGENERATOR' in component #$componentIndex for workflow '$workflowName' column $col";
    }
    
    if (!preg_match('/PREFIX\s*=/i', $option)) {
        return "Invalid CompOption format for INPUT_IDGENERATOR in component #$componentIndex for workflow '$workflowName' column $col. The correct format for $type is: PREFIX=\"...\", START=..., PADDING=...";
    }
    
    switch (strtoupper($type)) {
        case 'TYPE=1':
            return "Invalid CompOption format for INPUT_IDGENERATOR TYPE=1 in component #$componentIndex for workflow '$workflowName' column $col. The correct format is: PREFIX=\"\", START=0, PADDING=6";
        case 'TYPE=2':
            return "Invalid CompOption format for INPUT_IDGENERATOR TYPE=2 in component #$componentIndex for workflow '$workflowName' column $col. The correct format is: PREFIX=\"DATETIMEFORMAT(YYYYMMDD-hhmmss)\", START=\"\", PADDING=\"\"";
        case 'TYPE=3':
            return "Invalid CompOption format for INPUT_IDGENERATOR TYPE=3 in component #$componentIndex for workflow '$workflowName' column $col. The correct format is: PREFIX=\"SEB-\", START=1, PADDING=4";
        case 'TYPE=4':
            return "Invalid CompOption format for INPUT_IDGENERATOR TYPE=4 in component #$componentIndex for workflow '$workflowName' column $col. The correct format is: PREFIX=\"SEB-\"+\"DATETIMEFORMAT(YYYYMMDDhhmm)\", START=\"\", PADDING=\"\"";
        default:
            return "Invalid CompOption format for INPUT_IDGENERATOR in component #$componentIndex for workflow '$workflowName' column $col";
    }
}


// ===== INPUT_TABLE VALIDATION FUNCTIONS =====

// Function: Validate INPUT_TABLE CompCondition format (JSON config)
function validateTableCondition($condition) {
    if (empty($condition)) {
        return false; // CompCondition is mandatory for INPUT_TABLE
    }
    
    $condition = trim($condition);
    
    // Check if NULL
    if (strtoupper($condition) === 'NULL') {
        return false; // NULL is not allowed
    }
    
    // Must be valid JSON
    $config = json_decode($condition, true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        return false; // Invalid JSON
    }
    
    // Required keys
    $requiredKeys = ['row_source', 'row_reference_field', 'column_reference', 'column_reference_field'];
    
    foreach ($requiredKeys as $key) {
        if (!isset($config[$key]) || empty(trim($config[$key]))) {
            return false; // Missing or empty required key
        }
    }
    
    return true;
}

// Function: Validate INPUT_TABLE CompOption format
function validateTableOption($option) {
    if (empty($option)) {
        return true; // Empty is allowed (default: no notes)
    }
    
    $option = trim($option);
    
    // Check if NULL
    if (strtoupper($option) === 'NULL') {
        return true; // NULL is valid (means no notes)
    }
    
    // Valid formats: ALLOW_NOTES=true, ALLOW_NOTES=false, readonly=true, readonly=false
    if (preg_match('/^ALLOW_NOTES\s*=\s*(true|false)$/i', $option)) {
        return true;
    }
    
    if (preg_match('/^readonly\s*=\s*(true|false)$/i', $option)) {
        return true;
    }
    
    return false;
}

// Function: Get detailed error message for INPUT_TABLE validation
function getTableValidationError($condition, $option, $componentIndex, $workflowName, $col) {
    $errors = [];
    
    // Validate CompCondition
    if (empty($condition)) {
        $errors[] = "CompCondition cannot be empty for INPUT_TABLE in component #$componentIndex for workflow '$workflowName' column $col. Format: JSON with keys row_source, row_reference_field, column_reference, column_reference_field";
    } else {
        $condition = trim($condition);
        
        if (strtoupper($condition) === 'NULL') {
            $errors[] = "CompCondition cannot be 'NULL' for INPUT_TABLE in component #$componentIndex for workflow '$workflowName' column $col";
        } else {
            $config = json_decode($condition, true);
            
            if (json_last_error() !== JSON_ERROR_NONE) {
                $errors[] = "CompCondition must be a valid JSON for INPUT_TABLE in component #$componentIndex for workflow '$workflowName' column $col. Error: " . json_last_error_msg();
            } else {
                $requiredKeys = ['row_source', 'row_reference_field', 'column_reference', 'column_reference_field'];
                $missingKeys = [];
                
                foreach ($requiredKeys as $key) {
                    if (!isset($config[$key]) || empty(trim($config[$key]))) {
                        $missingKeys[] = $key;
                    }
                }
                
                if (!empty($missingKeys)) {
                    $errors[] = "CompCondition for INPUT_TABLE must contain the following keys: " . implode(', ', $missingKeys) . " in component #$componentIndex for workflow '$workflowName' column $col";
                }
            }
        }
    }
    
    // Validate CompOption
    if (!empty($option) && !validateTableOption($option)) {
        $errors[] = "CompOption for INPUT_TABLE must be 'ALLOW_NOTES=true', 'ALLOW_NOTES=false', 'readonly=true', 'readonly=false', 'NULL', or empty in component #$componentIndex for workflow '$workflowName' column $col. Current value: '$option'";
    }
    
    return implode('; ', $errors);
}


// ===== END OF INPUT_TABLE VALIDATION FUNCTIONS =====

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
$workflowStepIDs = [];
foreach ($columns as $col) {
    $workflowName = cleanValue($data[1][$col] ?? '');
    $stepID = cleanValue($data[3][$col] ?? '');
    
    if (empty($workflowName)) {
        continue;
    }
    
    if (!is_numeric($stepID)) {
    die("StepID must be a number in column $col. Value: '$stepID'");
}

    
    $stepID = (int)$stepID;
    
    if (!isset($workflowStepIDs[$workflowName])) {
        $workflowStepIDs[$workflowName] = [];
    }
    $workflowStepIDs[$workflowName][] = $stepID;
}

// Check if each WorkFlowName starts from StepID 1
foreach ($workflowStepIDs as $workflowName => $stepIDs) {
    sort($stepIDs);
    $firstStep = $stepIDs[0];
    
   if ($firstStep !== 1) {
    die("Workflow '$workflowName' does not start from StepID 1. The first StepID found is $firstStep. A workflow must start from StepID 1.");
}

if (!in_array(1, $stepIDs)) {
    die("Workflow '$workflowName' does not contain StepID 1. Only workflows that start from StepID 1 can be uploaded to the database.");
}
}

echo "<!-- Debug: Validation passed - All workflows start from StepID 1 -->\n";

// STAGE 2: PROCESS DATA AFTER VALIDATION PASSES
foreach ($columns as $col) {
    echo "<!-- Debug: Processing column $col -->\n";
    
    // Get fixed fields data from rows 1–6
    $stepData = [];
    foreach ($fixedFieldsStructure as $row => $fieldName) {
        $value = cleanValue($data[$row][$col] ?? '');
        $stepData[$fieldName] = $value;
        echo "<!-- Debug: Row $row ($fieldName): '$value' -->\n";
    }
    
    $workflowName = $stepData['WorkFlowName'];
    
    if (empty($workflowName)) {
        echo "<!-- Debug: Skipping column $col – empty WorkFlowName -->\n";
        continue;
    }
    
    // Check for duplicate WorkFlowName + StepName combination
    $stepKey = $workflowName . '_' . $stepData['StepName'];
    if (in_array($stepKey, $processedWorkflows)) {
        die("The combination of WorkFlowName '$workflowName' and StepName '" . $stepData['StepName'] . "' was found more than once.");
    }
    $processedWorkflows[] = $stepKey;
    
    // Validate required fields
    foreach ($fixedFieldsStructure as $fieldName) {
        if (empty($stepData[$fieldName])) {
            die("Field '$fieldName' cannot be empty in column $col.");
        }
    }
    
    // Validate StepID must be numeric
    if (!is_numeric($stepData['StepID'])) {
        die("StepID must be a number in column $col. Value: '" . $stepData['StepID'] . "'");
    }
    
    // Get component data starting from row 7
    $componentData = [];
    $currentRow = 7;
    $componentIndex = 1;
    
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
        
        $currentRow += 7;
        $componentIndex++;
    }
    
    // Validate components if any exist
    if (!empty($componentData)) {
        // UPDATED: Added 'HEADER' and 'INPUT_IMAGE_DISPLAY' to the list of valid types
$validTypes = ['TEXTBOX', 'TEXTBOX_FULLLINE', 'TITLEBOX_FULLLINE', 'TEXTAREA', 'FORMTABLE_INPUT', 'TABLE_INPUT', 'INPUTBOX', 'INPUTBOX_FULLLINE', 'INPUTBOX_HALFLINE', 'SELECT', 'INPUT_DATETIME', 'INPUT_CAMERA', 'INPUT_BARCODE', 'INPUT_IDGENERATOR', 'INPUT_DROPBOX', 'INPUT_TABLE', 'INPUT_CHECKBOX', 'HEADER', 'INPUT_IMAGE_DISPLAY'];
        $validEnable = ['E', 'D'];
        $validMandatory = ['Y', 'N', 'NULL'];
        
        for ($i = 1; $i < $componentIndex; $i++) {
            $compName = $componentData["Comp{$i}_CompName"] ?? '';
            $compType = $componentData["Comp{$i}_CompType"] ?? '';
            $compEnable = $componentData["Comp{$i}_CompEnable"] ?? '';
            $compMandatory = $componentData["Comp{$i}_CompMandatory"] ?? '';
            $compCondition = $componentData["Comp{$i}_CompCondition"] ?? '';
            $compOption = $componentData["Comp{$i}_CompOption"] ?? '';
            
            // Skip validation if CompName is empty
            if (empty($compName)) continue;
            
            if (!empty($compType) && !in_array($compType, $validTypes)) {
                die("CompType '$compType' is invalid for component #$i in workflow '$workflowName' column $col");
            }
            
            if (!empty($compEnable) && !in_array($compEnable, $validEnable)) {
                die("CompEnable must be 'E' or 'D' for component #$i in workflow '$workflowName' column $col");
            }
            
            if (!empty($compMandatory) && !in_array($compMandatory, $validMandatory)) {
                die("CompMandatory must be 'Y', 'N', 'NULL', or empty for component #$i in workflow '$workflowName' column $col");
            }
            
            // VALIDATE CompCondition and CompOption based on CompType
            if ($compType === 'INPUT_DATETIME') {
                $validDateTimeConditions = ['DATETIME', 'DATE', 'TIME'];
                
                if (empty($compCondition)) {
                    die("CompCondition cannot be empty for CompType 'INPUT_DATETIME' in component #$i for workflow '$workflowName' column $col. CompCondition must be: DATETIME, DATE, or TIME.");
                }
                
                if (!in_array(strtoupper($compCondition), $validDateTimeConditions)) {
                    die("CompCondition for INPUT_DATETIME must be 'DATETIME', 'DATE', or 'TIME' for component #$i in workflow '$workflowName' column $col. Current value: '$compCondition'");
                }
                
                echo "<!-- Debug: INPUT_DATETIME validation passed – Component $i: " . strtoupper($compCondition) . " -->\n";
                
            } elseif ($compType === 'INPUT_CAMERA') {
                $validCameraConditions = ['SINGLE', 'MULTIPLE', 'NULL'];
                
                if (empty($compCondition)) {
                    echo "<!-- Debug: INPUT_CAMERA validation – Component $i: Default (SINGLE) -->\n";
                } elseif (!in_array(strtoupper($compCondition), $validCameraConditions)) {
                    die("CompCondition for INPUT_CAMERA must be 'SINGLE', 'MULTIPLE', 'NULL', or empty (default SINGLE) for component #$i in workflow '$workflowName' column $col. Current value: '$compCondition'");
                } else {
                    echo "<!-- Debug: INPUT_CAMERA validation passed – Component $i: " . strtoupper($compCondition) . " -->\n";
                }
                
            } elseif ($compType === 'INPUT_BARCODE') {
                if (!validateBarcodeCondition($compCondition)) {
                    die("CompCondition for INPUT_BARCODE must use the format 'Delimiter=\"x\"' (where x is the separator character), 'NULL', or empty for component #$i in workflow '$workflowName' column $col. Current value: '$compCondition'");
                }
                
                if (!validateBarcodeOption($compOption)) {
                    die("CompOption for INPUT_BARCODE must use the format 'QRDataIndex=x,y,z;Separator=\"abc\"' (where x,y,z are index numbers and abc is the separator), 'NULL', or empty for component #$i in workflow '$workflowName' column $col. Current value: '$compOption'");
                }
                
                echo "<!-- Debug: INPUT_BARCODE validation passed – Component $i -->\n";
                echo "<!-- Debug: CompCondition: '$compCondition' -->\n";
                echo "<!-- Debug: CompOption: '$compOption' -->\n";
                
            } elseif ($compType === 'INPUT_IDGENERATOR') {
                $validIDGeneratorConditions = ['TYPE=1', 'TYPE=2', 'TYPE=3', 'TYPE=4'];
                
                if (empty($compCondition)) {
                    die("CompCondition cannot be empty for CompType 'INPUT_IDGENERATOR' in component #$i for workflow '$workflowName' column $col. CompCondition must be: TYPE=1, TYPE=2, TYPE=3, or TYPE=4.");
                }
                
                if (!in_array(strtoupper($compCondition), $validIDGeneratorConditions)) {
                    die("CompCondition for INPUT_IDGENERATOR must be 'TYPE=1', 'TYPE=2', 'TYPE=3', or 'TYPE=4' for component #$i in workflow '$workflowName' column $col. Current value: '$compCondition'");
                }
                
                $conditionType = strtoupper($compCondition);
                if (!validateIDGeneratorOption($compOption, $conditionType)) {
                    die(getIDGeneratorValidationError($compOption, $i, $workflowName, $col, $conditionType));
                }
                
                echo "<!-- Debug: INPUT_IDGENERATOR validation passed – Component $i -->\n";
                echo "<!-- Debug: CompCondition: '$compCondition' -->\n";
                echo "<!-- Debug: CompOption: '$compOption' -->\n";
                
            } elseif ($compType === 'INPUT_DROPBOX') {
                if (empty($compCondition)) {
                    die("CompCondition cannot be empty for CompType 'INPUT_DROPBOX' in component #$i for workflow '$workflowName' column $col. CompCondition must contain a CompName that exists in the data_list table.");
                }
                
                if (strtoupper($compCondition) === 'NULL') {
                    die("CompCondition cannot be 'NULL' for CompType 'INPUT_DROPBOX' in component #$i for workflow '$workflowName' column $col.");
                }
                
                // Check if the referenced CompName exists in data_list
                $escapedCondition = $conn->real_escape_string($compCondition);
                $escapedWorkflow = $conn->real_escape_string($workflowName);
                
                $checkQuery = "SELECT COUNT(*) as cnt FROM data_list WHERE workflow_name = '$escapedWorkflow' AND comp_name = '$escapedCondition'";
                $result = $conn->query($checkQuery);
                
                if (!$result) {
                    die("Error while checking CompCondition reference '$compCondition': " . $conn->error);
                }
                
                $row = $result->fetch_assoc();
                if ($row['cnt'] == 0) {
                    die("CompCondition '$compCondition' for INPUT_DROPBOX in component #$i for workflow '$workflowName' column $col was not found in the data_list table. Make sure CompName '$compCondition' exists in DataList for workflow '$workflowName'.");
                }
                
                // Validate CompOption - UPDATED TO SUPPORT readonly=true/false
                if (!empty($compOption)) {
                    $validDropboxOptions = ['Allow_Manual_Input', 'readonly=true', 'readonly=false', 'NULL'];
                    if (!in_array($compOption, $validDropboxOptions)) {
                        die("CompOption for INPUT_DROPBOX must be 'Allow_Manual_Input', 'readonly=true', 'readonly=false', 'NULL', or empty for component #$i in workflow '$workflowName' column $col. Current value: '$compOption'");
                    }
                }
                
                echo "<!-- Debug: INPUT_DROPBOX validation passed – Component $i -->\n";
                echo "<!-- Debug: CompCondition: '$compCondition' (found in data_list) -->\n";
                echo "<!-- Debug: CompOption: '$compOption' -->\n";
                
           // Replace the INPUT_TABLE validation section (around line 568-635) with this:

} elseif ($compType === 'INPUT_TABLE') {
    if (!validateTableCondition($compCondition)) {
        $errorMsg = getTableValidationError($compCondition, $compOption, $i, $workflowName, $col);
        die($errorMsg);
    }

    $tableConfig = json_decode($compCondition, true);
    $escapedWorkflow = $conn->real_escape_string($workflowName);
    $rowSource = $conn->real_escape_string($tableConfig['row_source']);
    $rowReferenceField = $conn->real_escape_string($tableConfig['row_reference_field']);
    $columnReference = $conn->real_escape_string($tableConfig['column_reference']);
    $columnReferenceField = $conn->real_escape_string($tableConfig['column_reference_field']);

    // Check if row_source exists - either as CompName OR as CompValue
    $checkRowQuery = "SELECT COUNT(*) as cnt FROM data_list 
                     WHERE workflow_name = '$escapedWorkflow' 
                     AND (comp_name = '$rowSource' OR comp_value = '$rowSource')";
    $result = $conn->query($checkRowQuery);

    if (!$result) {
        die("Error while checking row_source '$rowSource': " . $conn->error);
    }

    $row = $result->fetch_assoc();
    if ($row['cnt'] == 0) {
        die("row_source '$rowSource' for INPUT_TABLE in component #$i was not found in DataList.<br><br>" .
            "<strong>Required:</strong><br>" .
            "• Upload the DataList Excel file first<br>" .
            "• Ensure '$rowSource' exists either as CompName OR CompValue in workflow '$workflowName'<br><br>" .
            "<strong>Current DataList structure:</strong><br>" .
            "WorkflowName='$workflowName', CompName='CheckList_Process_17', CompValue='$rowSource'");
    }

    // Check if column_reference exists - either as CompName OR as CompValue
    $checkColQuery = "SELECT COUNT(*) as cnt FROM data_list 
                     WHERE workflow_name = '$escapedWorkflow' 
                     AND (comp_name = '$columnReference' OR comp_value = '$columnReference')";
    $result = $conn->query($checkColQuery);

    if (!$result) {
        die("Error while checking column_reference '$columnReference': " . $conn->error);
    }

    $row = $result->fetch_assoc();
    if ($row['cnt'] == 0) {
        die("column_reference '$columnReference' for INPUT_TABLE in component #$i was not found in DataList.<br><br>" .
            "<strong>Required:</strong><br>" .
            "• Upload the DataList Excel file first<br>" .
            "• Ensure '$columnReference' exists either as CompName OR CompValue in workflow '$workflowName'");
    }

    // Validate CompOption
    if (!validateTableOption($compOption)) {
        $errorMsg = getTableValidationError($compCondition, $compOption, $i, $workflowName, $col);
        die($errorMsg);
    }

    echo "<!-- Debug: INPUT_TABLE validation passed - Component $i -->\n";
    echo "<!-- Debug: row_source '$rowSource' found in DataList -->\n";
    echo "<!-- Debug: column_reference '$columnReference' found in DataList -->\n";

            } elseif (stripos($compType, 'INPUTBOX') !== false) {
                // VALIDATION: INPUTBOX - Can be NUM/ALPHA/NULL/empty OR DataListREF format
                
                if (empty($compCondition)) {
                    echo "<!-- Debug: INPUTBOX validation - Component $i: Default (Alphanumeric) -->\n";
                    
                } elseif (in_array(strtoupper($compCondition), ['NUM', 'ALPHA', 'NULL'])) {
                    echo "<!-- Debug: INPUTBOX validation - Component $i: " . strtoupper($compCondition) . " -->\n";
                    
                } elseif (preg_match('/^DataListREF_([^_]+)_to_(RefValue#\d{2})$/i', $compCondition, $matches)) {
                    $refCompName = $matches[1];
                    $targetColumn = $matches[2];
                    
                    // Check if referenced CompName exists in data_list
                    $escapedRefComp = $conn->real_escape_string($refCompName);
                    $escapedWorkflow = $conn->real_escape_string($workflowName);
                    
                    $checkQuery = "SELECT COUNT(*) as cnt FROM data_list WHERE workflow_name = '$escapedWorkflow' AND comp_name = '$escapedRefComp'";
                    $result = $conn->query($checkQuery);
                    
                    if (!$result) {
                        die("Error while checking DataListREF reference: " . $conn->error);
                    }
                    
                    $row = $result->fetch_assoc();
                    if ($row['cnt'] == 0) {
                        die("CompCondition '$compCondition' for INPUTBOX in component #$i for workflow '$workflowName' column $col is invalid. CompName '$refCompName' not found in data_list table for workflow '$workflowName'.");
                    }
                    
                    echo "<!-- Debug: INPUTBOX validation - Component $i: DataListREF to $refCompName -> $targetColumn (VALID) -->\n";
                    
                } else {
                    die("CompCondition for INPUTBOX must be 'NUM', 'ALPHA', 'NULL', empty, or format 'DataListREF_[CompName]_to_RefValue#XX' (XX = 01-99) for component #$i in workflow '$workflowName' column $col. Current value: '$compCondition'");
                }
                
                // VALIDATION: INPUTBOX CompOption - Can be readonly=true/false, NULL, or empty
                if (!empty($compOption)) {
                    $validInputboxOptions = ['readonly=true', 'readonly=false', 'NULL'];
                    if (!in_array($compOption, $validInputboxOptions)) {
                        die("CompOption for INPUTBOX must be 'readonly=true', 'readonly=false', 'NULL', or empty for component #$i in workflow '$workflowName' column $col. Current value: '$compOption'");
                    }
                    echo "<!-- Debug: INPUTBOX CompOption validation passed - Component $i: '$compOption' -->\n";
                }
                
} elseif ($compType === 'INPUT_CHECKBOX') {
                // VALIDATION: INPUT_CHECKBOX
                // CompCondition: Should be NULL or empty (not used for checkbox)
                // CompOption: Should be NULL or empty (not used for checkbox)
                
                if (!empty($compCondition) && strtoupper($compCondition) !== 'NULL') {
                    echo "<!-- Debug: INPUT_CHECKBOX has CompCondition: '$compCondition' (will be ignored) -->\n";
                }
                
                if (!empty($compOption) && strtoupper($compOption) !== 'NULL') {
                    echo "<!-- Debug: INPUT_CHECKBOX has CompOption: '$compOption' (will be ignored) -->\n";
                }
                
                // CompTitle is mandatory for checkbox (this is the label text)
                $compTitle = $componentData["Comp{$i}_CompTitle"] ?? '';
                if (empty($compTitle)) {
                    die("CompTitle cannot be empty for INPUT_CHECKBOX in component #$i for workflow '$workflowName' column $col. CompTitle is used as the checkbox label text.");
                }
                
                echo "<!-- Debug: INPUT_CHECKBOX validation passed - Component $i: '$compTitle' -->\n";
                
            } elseif ($compType === 'HEADER') {


            } elseif ($compType === 'HEADER') {
                // VALIDATION: HEADER - CompCondition can only contain FontColour and BoxColour
                // Example: FontColour=White, BoxColour=Blue
                
                if (!empty($compCondition)) {
                    $condition = trim($compCondition);
                    
                    if (strtoupper($condition) !== 'NULL') {
                        // Split by comma and validate each part
                        $parts = array_map('trim', explode(',', $condition));
                        $validKeys = ['FontColour', 'BoxColour'];
                        
                        foreach ($parts as $part) {
                            // Check format: Key=Value
                            if (!preg_match('/^(FontColour|BoxColour)\s*=\s*(.+)$/i', $part, $matches)) {
                                die("CompCondition for HEADER must be in format 'FontColour=<color>' or 'BoxColour=<color>' (comma-separated) for component #$i in workflow '$workflowName' column $col. Current value: '$compCondition'");
                            }
                            
                            $key = $matches[1];
                            $value = trim($matches[2]);
                            
                            if (empty($value)) {
                                die("Value for '$key' cannot be empty in CompCondition for HEADER component #$i in workflow '$workflowName' column $col");
                            }
                        }
                        
                        echo "<!-- Debug: HEADER validation passed - Component $i: CompCondition='$compCondition' -->\n";
                    } else {
                        echo "<!-- Debug: HEADER validation - Component $i: NULL (no formatting) -->\n";
                    }
                } else {
                    echo "<!-- Debug: HEADER validation - Component $i: No formatting (default) -->\n";
                }
                
                // CompOption should be NULL or empty for HEADER
                if (!empty($compOption) && strtoupper($compOption) !== 'NULL') {
                    echo "<!-- Debug: HEADER has CompOption: '$compOption' -->\n";
                }
        }
    }
    

    } elseif ($compType === 'INPUT_IMAGE_DISPLAY') {
                // VALIDATION: INPUT_IMAGE_DISPLAY
                // CompCondition: Path to image or image source reference
                // CompOption: Display options (size, alignment, etc.) - optional
                
                // CompCondition is mandatory for INPUT_IMAGE_DISPLAY
                if (empty($compCondition) || strtoupper($compCondition) === 'NULL') {
                    die("CompCondition cannot be empty or 'NULL' for INPUT_IMAGE_DISPLAY in component #$i for workflow '$workflowName' column $col. CompCondition must contain the image source path or reference.");
                }
                
                // CompOption validation (optional - can be empty, NULL, or contain display settings)
                if (!empty($compOption) && strtoupper($compOption) !== 'NULL') {
                    // Optional: You can add specific CompOption format validation here if needed
                    // For example: Width=100px, Height=auto, Align=center
                    echo "<!-- Debug: INPUT_IMAGE_DISPLAY has CompOption: '$compOption' -->\n";
                }
                
                echo "<!-- Debug: INPUT_IMAGE_DISPLAY validation passed - Component $i: CompCondition='$compCondition' -->\n";
                
        }

    // Merge all data
    $allData = array_merge($stepData, $componentData);
    $workflowSteps[] = $allData;

    echo "<!-- Debug: Added workflow step for column $col with " . count($allData) . " fields -->\n";
}

if (empty($workflowSteps)) {
    die("No valid workflow data found.");
}

// Check for duplicate WorkFlowName in database 
foreach ($workflowSteps as $step) {
    $workflowName = $conn->real_escape_string($step['WorkFlowName']);
    $stepID = $step['StepID'];
    $check = $conn->query("SELECT COUNT(*) AS cnt FROM workflow_steps WHERE WorkFlowName = '$workflowName' AND StepID = '$stepID'");
    if ($check && $check->fetch_assoc()['cnt'] > 0) {
        die("WorkFlowName '$workflowName' with StepID '$stepID' already exists in the database.");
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
$allFields = [];
foreach ($workflowSteps as $step) {
    foreach (array_keys($step) as $field) {
        if (!in_array($field, $allFields)) {
            $allFields[] = $field;
        }
    }
}

// Add new columns if they don't exist
foreach ($allFields as $field) {
    if (!in_array($field, $existingCols)) {
        $fieldType = ($field === 'StepID') ? 'INT' : 'TEXT';
        $sql = "ALTER TABLE workflow_steps ADD COLUMN `$field` $fieldType NULL";
        if (!$conn->query($sql)) {
            die("Error adding column '$field': " . $conn->error);
        }
    }
}

// Insert data for each workflow step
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
            throw new Exception("Error inserting data: " . $conn->error);
        }
        
        $successCount++;
    }
    
    $conn->commit(); // Commit transaction
    
    // Success response
    echo "
    <!DOCTYPE html>
    <html>
    <head>
        <title>Upload Successful</title>
        <script src='plugins/sweetalert2/sweetalert2.all.min.js'></script>
        <link rel='stylesheet' href='plugins/sweetalert2/sweetalert2.min.css'>
    </head>
    <body>
        <script>
            Swal.fire({
                title: 'Success!',
                text: 'Successfully uploaded $successCount workflow steps to the database!',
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
        <title>Upload Failed</title>
        <script src='plugins/sweetalert2/sweetalert2.all.min.js'></script>
        <link rel='stylesheet' href='plugins/sweetalert2/sweetalert2.min.css'>
    </head>
    <body>
        <script>
            Swal.fire({
                title: 'Failed!',
                text: 'An error occurred while saving data: " . addslashes($e->getMessage()) . "',
                icon: 'error',
                confirmButtonText: 'Try Again',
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