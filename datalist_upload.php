<?php
require 'vendor/autoload.php';
use PhpOffice\PhpSpreadsheet\IOFactory;

// Check if a file is uploaded
if (!isset($_FILES['dataListFile']) || $_FILES['dataListFile']['error'] !== UPLOAD_ERR_OK) {
    die("File upload failed.");
}

// Save uploaded file to temporary folder
$tmpFilePath = $_FILES['dataListFile']['tmp_name'];

// Database connection
$conn = new mysqli("localhost", "root", "", "sanwa_intec");
if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);

// Create table if it doesn't exist (UNIQUE KEY DIHAPUS)
$tableCreateQuery = "
CREATE TABLE IF NOT EXISTS data_list (
    id INT AUTO_INCREMENT PRIMARY KEY,
    workflow_name VARCHAR(255) NOT NULL,
    comp_name VARCHAR(255) NOT NULL,
    comp_value VARCHAR(255) NOT NULL,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_workflow_comp (workflow_name, comp_name),
    INDEX idx_active (is_active)
)";
if (!$conn->query($tableCreateQuery)) {
    die("Error creating table: " . $conn->error);
}

// Read Excel file
$spreadsheet = IOFactory::load($tmpFilePath);
$sheet = $spreadsheet->getActiveSheet();
$data = $sheet->toArray(null, true, true, true);

// Function to clean cell values
function cleanValue($value) {
    return trim($value ?? '');
}

// Ensure the header row exists
if (!isset($data[1])) {
    die("Excel file is empty or invalid.");
}

// Get all headers from Excel dynamically
$headerRow = $data[1];
$requiredHeaders = ['WorkFlowName', 'CompName', 'CompValue'];
$excelHeaders = [];
$refValueColumns = [];

foreach ($headerRow as $colLetter => $headerValue) {
    $cleanHeader = cleanValue($headerValue);
    if (!empty($cleanHeader)) {
        $excelHeaders[$colLetter] = $cleanHeader;
        
        // Detect RefValue columns dynamically
        if (preg_match('/^RefValue#(\d+)$/i', $cleanHeader, $matches)) {
            $refValueColumns[$colLetter] = $cleanHeader;
        }
    }
}

// Validate required headers exist
$foundHeaders = array_values($excelHeaders);
$missingRequired = [];
foreach ($requiredHeaders as $required) {
    $found = false;
    foreach ($foundHeaders as $header) {
        if (strcasecmp($header, $required) === 0) {
            $found = true;
            break;
        }
    }
    if (!$found) {
        $missingRequired[] = $required;
    }
}

if (!empty($missingRequired)) {
    die("Invalid Excel format. Missing required headers: " . implode(', ', $missingRequired));
}

// Find column positions for required fields
$workflowCol = null;
$compNameCol = null;
$compValueCol = null;

foreach ($excelHeaders as $col => $header) {
    if (strcasecmp($header, 'WorkFlowName') === 0) $workflowCol = $col;
    if (strcasecmp($header, 'CompName') === 0) $compNameCol = $col;
    if (strcasecmp($header, 'CompValue') === 0) $compValueCol = $col;
}

echo "<!-- Debug: Found " . count($refValueColumns) . " RefValue columns -->\n";
echo "<!-- Debug: RefValue columns: " . implode(', ', array_values($refValueColumns)) . " -->\n";

// Array to store parsed data
$dataListEntries = [];

// Process data starting from row 2 (since row 1 is header)
for ($rowIndex = 2; $rowIndex <= count($data); $rowIndex++) {
    if (!isset($data[$rowIndex])) continue;
    
    $row = $data[$rowIndex];
    
    // Extract data
    $workFlowName = cleanValue($row[$workflowCol] ?? '');
    $compName = cleanValue($row[$compNameCol] ?? '');
    $compValue = cleanValue($row[$compValueCol] ?? '');
    
    // Skip completely empty rows
    if (empty($workFlowName) && empty($compName) && empty($compValue)) {
        continue;
    }
    
    // Validate required fields
    if (empty($workFlowName)) {
        die("WorkFlowName cannot be empty at row $rowIndex.");
    }
    
    if (empty($compName)) {
        die("CompName cannot be empty at row $rowIndex.");
    }
    
    if (empty($compValue)) {
        die("CompValue cannot be empty at row $rowIndex.");
    }
    
    // Extract RefValue columns dynamically
    $refValues = [];
    foreach ($refValueColumns as $colLetter => $colName) {
        $refValue = cleanValue($row[$colLetter] ?? '');
        $refValues[$colName] = $refValue;
    }
    
    // Store entry
    $entry = [
        'workflow_name' => $workFlowName,
        'comp_name' => $compName,
        'comp_value' => $compValue,
        'row_number' => $rowIndex
    ];
    
    // Add RefValues to entry
    foreach ($refValues as $colName => $value) {
        $entry[$colName] = $value;
    }
    
    $dataListEntries[] = $entry;
    
    echo "<!-- Debug: Processed row $rowIndex - WorkFlowName: $workFlowName, CompName: $compName, CompValue: $compValue -->\n";
}

if (empty($dataListEntries)) {
    die("No valid data found in the Excel file.");
}

echo "<!-- Debug: Total entries to process: " . count($dataListEntries) . " -->\n";

// === DATABASE SAVING PROCESS ===

// Get list of existing columns
$existingCols = [];
$res = $conn->query("SHOW COLUMNS FROM data_list");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $existingCols[] = $row['Field'];
    }
}

// Add RefValue columns dynamically if missing
foreach (array_values($refValueColumns) as $colName) {
    if (!in_array($colName, $existingCols)) {
        $sql = "ALTER TABLE data_list ADD COLUMN `$colName` VARCHAR(255) NULL";
        if (!$conn->query($sql)) {
            die("Error adding column '$colName': " . $conn->error);
        }
        echo "<!-- Debug: Added column $colName -->\n";
    }
}

// Insert data into database
$successCount = 0;
$conn->autocommit(FALSE); // Start transaction

try {
    foreach ($dataListEntries as $entry) {
        // Prepare columns and values
        $columns = ['workflow_name', 'comp_name', 'comp_value'];
        $values = [
            "'" . $conn->real_escape_string($entry['workflow_name']) . "'",
            "'" . $conn->real_escape_string($entry['comp_name']) . "'",
            "'" . $conn->real_escape_string($entry['comp_value']) . "'"
        ];
        
        // Add RefValue columns dynamically if present
        foreach (array_values($refValueColumns) as $colName) {
            if (isset($entry[$colName]) && !empty($entry[$colName])) {
                $columns[] = "`$colName`";
                $values[] = "'" . $conn->real_escape_string($entry[$colName]) . "'";
            }
        }
        
        $sql = "INSERT INTO data_list (" . implode(", ", $columns) . ") VALUES (" . implode(", ", $values) . ")";
        
        if (!$conn->query($sql)) {
            throw new Exception("Error inserting data: " . $conn->error);
        }
        
        $successCount++;
    }
    
    $conn->commit(); // Commit transaction
    
    // Success message
    echo "
    <!DOCTYPE html>
    <html>
    <head>
        <title>Upload Successful</title>
        <script src='dist/js/sweetalert2.min.js'></script>
        <link rel='stylesheet' href='dist/css/sweetalert2.min.css'>
    </head>
    <body>
        <script>
            Swal.fire({
                title: 'Success!',
                text: 'Successfully uploaded $successCount data list entries to the database!',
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
    $conn->rollback(); // Rollback on error
    
    echo "
    <!DOCTYPE html>
    <html>
    <head>
        <title>Upload Failed</title>
        <script src='dist/js/sweetalert2.min.js'></script>
        <link rel='stylesheet' href='dist/css/sweetalert2.min.css'>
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