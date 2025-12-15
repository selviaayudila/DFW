<?php
date_default_timezone_set('Asia/Jakarta');

if (session_status() === PHP_SESSION_NONE) 
    session_start();

// Database connection
$conn = new mysqli("localhost", "root", "", "sanwa_intec");
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Initialize database tables
initializeTables($conn);

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    handleAjaxRequest($conn, $action);
    exit;
}

$conn->close();

function initializeTables($conn) {
    // Create data_entry table (existing code)
    $conn->query("CREATE TABLE IF NOT EXISTS data_entry (
        entry_id INT AUTO_INCREMENT PRIMARY KEY,
        workflow_name VARCHAR(255) NOT NULL,
        step_id VARCHAR(255) DEFAULT '1',
        entry_data TEXT,
        status ENUM('PENDING', 'IN_PROGRESS', 'COMPLETED', 'DRAFT') DEFAULT 'COMPLETED',
        started_at TIMESTAMP NULL,
        total_steps INT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )");

    // Check and update existing data_entry_values table structure
    updateDataEntryValuesTable($conn);
    
    createGlobalVariablesTable($conn);
    
    createUploadDirectories();

$conn->query("CREATE TABLE IF NOT EXISTS data_list (
    id INT AUTO_INCREMENT PRIMARY KEY,
    workflow_name VARCHAR(255) NOT NULL,
    comp_name VARCHAR(255) NOT NULL,  
    comp_value VARCHAR(255) NOT NULL,  
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_workflow_comp (workflow_name, comp_name),  
    INDEX idx_active (is_active)
)");
}

function createGlobalVariablesTable($conn) {
    try {
        $sql = "CREATE TABLE IF NOT EXISTS global_variables (
            id INT AUTO_INCREMENT PRIMARY KEY,
            workflow_name VARCHAR(255) NOT NULL,
            component_name VARCHAR(255) NOT NULL,
            id_number INT NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY unique_workflow_component (workflow_name, component_name)
        )";
        
        if ($conn->query($sql)) {
            error_log("Global variables table created/verified successfully");
        } else {
            error_log("Error creating global variables table: " . $conn->error);
        }
    } catch (Exception $e) {
        error_log("Error creating global_variables table: " . $e->getMessage());
    }
}

function createUploadDirectories() {
    $upload_dirs = [
        'uploads',
        'uploads/images',
        'uploads/images/workflows'
    ];
    
    foreach ($upload_dirs as $dir) {
        if (!file_exists($dir)) {
            mkdir($dir, 0755, true);
            error_log("Created directory: $dir");
        }
    }
}

function getDropdownData($conn, $workflow_name, $comp_condition) {  
    try {
        
        error_log("getDropdownData called - Workflow: '$workflow_name', CompCondition (DataList CompName): '$comp_condition'");
        
        $stmt = $conn->prepare("
            SELECT comp_value 
            FROM data_list 
            WHERE workflow_name = ? 
            AND comp_name = ?  
            AND is_active = 1
            ORDER BY comp_value ASC
        ");
        
        if (!$stmt) {
            error_log("Failed to prepare statement: " . $conn->error);
            return [];
        }
        
        $stmt->bind_param("ss", $workflow_name, $comp_condition);
        
        if (!$stmt->execute()) {
            error_log("Failed to execute query: " . $stmt->error);
            $stmt->close();
            return [];
        }
        
        $result = $stmt->get_result();
        
        $options = [];
        while ($row = $result->fetch_assoc()) {
            $options[] = $row['comp_value'];
        }
        
        $stmt->close();
        
     
        error_log("Found " . count($options) . " options for CompName '$comp_condition' in workflow '$workflow_name'");
        if (count($options) > 0) {
            error_log("Sample options: " . implode(", ", array_slice($options, 0, 5)));
        }
        
        return $options;
        
    } catch (Exception $e) {
        error_log("Error getting dropdown data: " . $e->getMessage());
        return [];
    }
}

function getRefValueFromDataList($conn, $workflow_name, $source_comp_name, $selected_value, $target_column) {
    try {
        error_log("getRefValueFromDataList - Workflow: '$workflow_name', SourceComp: '$source_comp_name', SelectedValue: '$selected_value', TargetColumn: '$target_column'");
        
       
        $allowed_columns = ['RefValue#01', 'RefValue#02', 'RefValue#03', 'RefValue#04', 'RefValue#05'];
        if (!in_array($target_column, $allowed_columns)) {
            error_log("Invalid target column: $target_column");
            return null;
        }
        
        $safe_column = "`" . str_replace("`", "``", $target_column) . "`";
        
     
        $sql = "SELECT $safe_column as ref_value 
                FROM data_list 
                WHERE TRIM(workflow_name) = TRIM(?) COLLATE utf8mb4_unicode_ci
                AND TRIM(comp_name) = TRIM(?) COLLATE utf8mb4_unicode_ci
                AND TRIM(comp_value) = TRIM(?) COLLATE utf8mb4_unicode_ci
                LIMIT 1";
        
        error_log("SQL Query: $sql");
        error_log("Parameters: workflow='" . trim($workflow_name) . "', comp_name='" . trim($source_comp_name) . "', comp_value='" . trim($selected_value) . "'");
        
        $stmt = $conn->prepare($sql);
        
        if (!$stmt) {
            error_log("Failed to prepare statement: " . $conn->error);
            return null;
        }
        
        $trimmed_workflow = trim($workflow_name);
        $trimmed_comp_name = trim($source_comp_name);
        $trimmed_comp_value = trim($selected_value);
        
        $stmt->bind_param("sss", $trimmed_workflow, $trimmed_comp_name, $trimmed_comp_value);
        
        if (!$stmt->execute()) {
            error_log("Failed to execute query: " . $stmt->error);
            $stmt->close();
            return null;
        }
        
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $ref_value = $row['ref_value'] ?? null;
            $stmt->close();
            
       
            if ($ref_value === null || trim($ref_value) === '') {
                error_log("⚠️ RefValue found but is NULL or empty for '$selected_value' in column '$target_column'");
                return null;
            }
            
            error_log("Found RefValue: '$ref_value' for '$selected_value' from column '$target_column'");
            return trim($ref_value);
        }
        
        $stmt->close();
        
      
        error_log("No RefValue found. Running debug query...");
        $debug_stmt = $conn->prepare("SELECT comp_name, comp_value, workflow_name FROM data_list WHERE workflow_name LIKE ? AND comp_name LIKE ? LIMIT 5");
        $like_workflow = "%$workflow_name%";
        $like_comp = "%$source_comp_name%";
        $debug_stmt->bind_param("ss", $like_workflow, $like_comp);
        $debug_stmt->execute();
        $debug_result = $debug_stmt->get_result();
        
        error_log("Debug: Found " . $debug_result->num_rows . " similar rows:");
        while ($debug_row = $debug_result->fetch_assoc()) {
            error_log("  - workflow: '" . $debug_row['workflow_name'] . "', comp_name: '" . $debug_row['comp_name'] . "', comp_value: '" . $debug_row['comp_value'] . "'");
        }
        $debug_stmt->close();
        
        return null;
        
    } catch (Exception $e) {
        error_log("Error getting RefValue from DataList: " . $e->getMessage());
        return null;
    }
}


function parseMultipleDataListRefs($comp_condition) {
    $refs = [];
    
    if (empty($comp_condition)) {
        return $refs;
    }
    
   
    $parts = preg_split('/[;,]/', $comp_condition);
    
    foreach ($parts as $part) {
        $part = trim($part);
        
        if (preg_match('/^DataListREF_([^_]+)_to_(RefValue#0[1-5])$/i', $part, $matches)) {
            $refs[] = [
                'source_comp_name' => trim($matches[1]),
                'target_column' => trim($matches[2]),
                'full_pattern' => $part
            ];
        }
    }
    
    return $refs;
}


function updateDataEntryValuesTable($conn) {
    try {
        // Check if step_id column exists
        $result = $conn->query("SHOW COLUMNS FROM data_entry_values LIKE 'step_id'");
        if ($result->num_rows == 0) {
            // Add step_id column if it doesn't exist
            $conn->query("ALTER TABLE data_entry_values ADD COLUMN step_id VARCHAR(255) NOT NULL DEFAULT '1' AFTER entry_id");
            error_log("Added step_id column to data_entry_values table");
        }
        
        // Check if created_at column exists and has proper default
        $result = $conn->query("SHOW COLUMNS FROM data_entry_values LIKE 'created_at'");
        if ($result->num_rows == 0) {
            // Add created_at column if it doesn't exist
            $conn->query("ALTER TABLE data_entry_values ADD COLUMN created_at DATETIME DEFAULT CURRENT_TIMESTAMP AFTER created_by");
            error_log("Added created_at column to data_entry_values table");
        } else {
            // Check if created_at has proper default value
            $result = $conn->query("SHOW FULL COLUMNS FROM data_entry_values WHERE Field = 'created_at'");
            $column_info = $result->fetch_assoc();
            if ($column_info && $column_info['Default'] === null) {
                // Update created_at to have proper default
                $conn->query("ALTER TABLE data_entry_values MODIFY COLUMN created_at DATETIME DEFAULT CURRENT_TIMESTAMP");
                error_log("Updated created_at column default in data_entry_values table");
            }
        }
        
        // Check if updated_at column exists
        $result = $conn->query("SHOW COLUMNS FROM data_entry_values LIKE 'updated_at'");
        if ($result->num_rows == 0) {
            // Add updated_at column if it doesn't exist
            $conn->query("ALTER TABLE data_entry_values ADD COLUMN updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at");
            error_log("Added updated_at column to data_entry_values table");
        }
        
        // Check if unique constraint exists
        $result = $conn->query("SHOW INDEX FROM data_entry_values WHERE Key_name = 'unique_entry_step_component'");
        if ($result->num_rows == 0) {
            // Add unique constraint if it doesn't exist - with error handling
            try {
                // First, remove any duplicate records
                $conn->query("
                    DELETE t1 FROM data_entry_values t1
                    INNER JOIN data_entry_values t2 
                    WHERE t1.id > t2.id 
                    AND t1.entry_id = t2.entry_id 
                    AND t1.step_id = t2.step_id 
                    AND t1.component_name = t2.component_name
                ");
                
                $conn->query("ALTER TABLE data_entry_values ADD UNIQUE KEY unique_entry_step_component (entry_id, step_id, component_name)");
                error_log("Added unique constraint to data_entry_values table");
            } catch (Exception $e) {
                // If constraint fails, log but continue
                error_log("Could not add unique constraint (possible duplicates exist): " . $e->getMessage());
            }
        }
        
        // Update existing records to have step_id = '1' if they don't have it
        $conn->query("UPDATE data_entry_values SET step_id = '1' WHERE step_id IS NULL OR step_id = ''");
        
        // Update existing records to have proper created_at if they're NULL
        $conn->query("UPDATE data_entry_values SET created_at = COALESCE(created_at, NOW()) WHERE created_at IS NULL");
        
        // Update existing records to have proper updated_at if they're NULL
        $conn->query("UPDATE data_entry_values SET updated_at = COALESCE(updated_at, created_at, NOW()) WHERE updated_at IS NULL");
        
    } catch (Exception $e) {
        error_log("Error updating data_entry_values table structure: " . $e->getMessage());
    }
}

function getCurrentUserId() {
    return $_SESSION['user_id'] ?? $_SESSION['username'] ?? 'system';
}

function getCurrentUserGroup() {
    return $_SESSION['user_group'] ?? $_SESSION['UserGroup'] ?? null;
}

function calculateTotalSteps($conn, $workflow_name) {
    try {
        $stmt = $conn->prepare("SELECT COUNT(DISTINCT StepID) as step_count FROM workflow_steps WHERE WorkFlowName = ?");
        $stmt->bind_param("s", $workflow_name);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result && $result->num_rows > 0) {
            $count = (int)$result->fetch_assoc()['step_count'];
            return $count > 0 ? $count : 1;
        }
        
        return 1;
    } catch (Exception $e) {
        error_log("Error calculating total steps: " . $e->getMessage());
        return 1;
    }
}

function determineWorkflowStatus($conn, $workflow_name, $user_status, $current_step_id = '1') {
    try {
        if ($user_status === 'DRAFT') return 'DRAFT';
        
        $stmt = $conn->prepare("SELECT StepID, NextStepID FROM workflow_steps WHERE WorkFlowName = ? AND StepID = ? LIMIT 1");
        $stmt->bind_param("ss", $workflow_name, $current_step_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $step_info = $result->fetch_assoc();
            $total_steps = calculateTotalSteps($conn, $workflow_name);
            $next_step = $step_info['NextStepID'] ?? '';
            
       
            if ($total_steps <= 1 || 
                $step_info['StepID'] === $next_step || 
                empty($next_step) || 
                strtoupper(trim($next_step)) === 'CLOSE') {
                return 'COMPLETED';
            } else {
                return 'IN_PROGRESS';
            }
        }
        
        return 'PENDING';
    } catch (Exception $e) {
        error_log("Error determining workflow status: " . $e->getMessage());
        return 'PENDING';
    }
}

function extractWorkflowComponents($row) {
    $components = [];
    $componentNumbers = [];
    
    // Get workflow_name from the row
    $workflow_name = $row['WorkFlowName'] ?? '';
    
   
    foreach (array_keys($row) as $column) {
        if (preg_match('/^Comp(\d+)_CompName$/', $column, $matches)) {
            $componentNumbers[] = (int)$matches[1];
        }
    }
    
    sort($componentNumbers);
    
    foreach ($componentNumbers as $i) {
        $comp_name = $row["Comp{$i}_CompName"] ?? '';
        $comp_type = $row["Comp{$i}_CompType"] ?? '';
        $comp_title = $row["Comp{$i}_CompTitle"] ?? '';
        $comp_enable = $row["Comp{$i}_CompEnable"] ?? '';
        $comp_mandatory = $row["Comp{$i}_CompMandatory"] ?? '';
        

        $comp_option = $row["Comp{$i}_CompOption"] ?? 
                      $row["CompOption"] ?? 
                      $row["Comp{$i}_COMPOPTION"] ?? '';
        
       
        $comp_condition = $row["Comp{$i}_CompCondition"] ?? 
                         $row["CompCondition"] ?? 
                         $row["Comp{$i}_COMPCONDITION"] ?? '';
        
     
        if (!empty($comp_name) && !empty($comp_type) && $comp_enable == 'E') {
    $component = [
        'name' => $comp_name,
        'type' => $comp_type,
        'title' => $comp_title,
        'mandatory' => $comp_mandatory == 'Y',
        'option' => $comp_option,
        'compcondition' => $comp_condition,
        'COMPCONDITION' => $comp_condition,
        'workflow_name' => $workflow_name 
    ];
    
  
    $component['readonly'] = parseReadonlyFromOption($comp_option);
            
            // === HANDLE: INPUT_BARCODE ===
            if ($comp_type === 'INPUT_BARCODE') {
                $component['supports_camera'] = true;
                $component['supports_manual'] = true;
                $component['placeholder'] = 'Scan QR Code atau ketik manual';
                $component['scan_button_text'] = 'Scan Barcode';
                $component['input_type'] = 'barcode';
                $component['camera_permission_required'] = true;
                
                $delimiter = parseDelimiterFromCondition($comp_condition);
                $component['qr_delimiter'] = $delimiter;
                
                $option_result = parseDataIndexesFromOption($comp_option);
                $data_indexes = $option_result['indexes'];
                $join_separator = $option_result['separator'];

                $component['qr_data_indexes'] = $data_indexes;
                $component['qr_join_separator'] = $join_separator;
                $component['has_qr_processing'] = (!empty($delimiter) || !empty($data_indexes));
                
                if ($component['has_qr_processing']) {
                    error_log("QR Config for {$comp_name}: Delimiter='{$delimiter}', Indexes=" . json_encode($data_indexes) . ", Separator='{$join_separator}'");
                }
            }

            // === HANDLE: INPUT_IDGENERATOR ===
            if ($comp_type === 'INPUT_IDGENERATOR') {
                $component['generator_type'] = $comp_condition;
                $component['generator_config'] = parseIDGeneratorConfig($comp_option);
                $component['auto_generate'] = true;
                $component['readonly'] = true;
                
                global $conn;
                $generated_id = generateIDByType($comp_condition, $comp_option, null, $comp_name, $conn, $workflow_name);
                $component['generated_value'] = $generated_id;
                
                error_log("ID Generator component: {$comp_name}, Workflow: {$workflow_name}, Type: {$comp_condition}, Generated: {$generated_id}, Scope: {$component['generator_config']['scope']}");
            }

            // === HANDLE: HEADER ===
if ($comp_type === 'HEADER') {
    $component['is_header'] = true;
    $component['display_only'] = true;
    

    $styling = parseHeaderStyling($comp_condition);
    $component['header_styling'] = $styling;
    
    error_log("HEADER component: {$comp_name}, Title: '{$comp_title}', Styling: " . json_encode($styling));
}

            // === HANDLE: INPUT_OCR ===
if ($comp_type === 'INPUT_OCR') {
    $component['supports_scan'] = true;
    $component['machine_type'] = $comp_condition; // MachineParameter1, MachineParameter2, etc
    $component['placeholder'] = 'OCR result will appear here';
    $component['readonly'] = true;
    $component['input_type'] = 'ocr';
    
    error_log("OCR component: {$comp_name}, MachineType: {$comp_condition}");
}

// === HANDLE: INPUT_CHECKBOX ===
if ($comp_type === 'INPUT_CHECKBOX') {
    $component['is_checkbox'] = true;
    $component['default_value'] = ''; // Default: unchecked (blank)
    $component['checkbox_type'] = 'toggle'; // Toggle on/off with click
    $component['checked_value'] = 'TICK'; // Value when checked
    $component['unchecked_value'] = ''; // Value when unchecked (blank)
    
    error_log("CHECKBOX component: {$comp_name}, Title: '{$comp_title}'");
}

// === HANDLE: INPUT_IMAGE_DISPLAY ===
if ($comp_type === 'INPUT_IMAGE_DISPLAY') {
    $component['display_type'] = 'image';
    $component['readonly'] = true;
    $component['is_image_display'] = true;
    $component['source_component'] = $comp_condition; // Component name to get image from
    
    error_log("INPUT_IMAGE_DISPLAY component: {$comp_name}, Source: {$comp_condition}");
}

       // === HANDLE: INPUT_DROPBOX ===
if ($comp_type === 'INPUT_DROPBOX') {
    global $conn;
    
    $dropdown_workflow_name = $row['WorkFlowName'] ?? $workflow_name;
    
  
    
    if (!empty($comp_condition)) {
        $datalist_comp_name = trim($comp_condition); 
        
        error_log("Processing INPUT_DROPBOX - Component: $comp_name, DataList CompName: '$datalist_comp_name', Workflow: $dropdown_workflow_name");
        
      
        $dropdown_options = getDropdownData($conn, $dropdown_workflow_name, $datalist_comp_name);
        $component['dropdown_options'] = $dropdown_options;
        $component['datalist_source'] = $datalist_comp_name; // Store for reference
        
        error_log("Dropdown component: {$comp_name}, DataList Source: '{$datalist_comp_name}', Options count: " . count($dropdown_options));
        
        if (count($dropdown_options) > 0) {
            error_log("Sample options for {$comp_name}: " . implode(", ", array_slice($dropdown_options, 0, 3)));
        } else {
            error_log("WARNING: No dropdown options found for DataList CompName '{$datalist_comp_name}' in workflow '{$dropdown_workflow_name}'");
        }
    } else {
        error_log("WARNING: INPUT_DROPBOX component '$comp_name' has empty CompCondition");
        $component['dropdown_options'] = [];
    }
    
   
    $allow_manual = (stripos($comp_option, 'allow_manual_input') !== false || stripos($comp_option, 'Allow_Manual_Input') !== false);
    $component['allow_manual_input'] = $allow_manual;
}


// === HANDLE: INPUT_TABLE ===
if ($comp_type === 'INPUT_TABLE') {
    // Parse CompCondition untuk table configuration
    $table_config = parseTableConfiguration($comp_condition);
    $component['table_config'] = $table_config;
    
    // Parse CompOption untuk ALLOW_NOTES setting
    $component['allow_notes'] = false; // Default: false
    
    if (!empty($comp_option)) {
        // Check ALLOW_NOTES=true atau ALLOW_NOTES=false
        if (preg_match('/ALLOW_NOTES\s*=\s*(true|false)/i', $comp_option, $matches)) {
            $component['allow_notes'] = (strtolower($matches[1]) === 'true');
        }
    }
    
    // Store reference field names for dynamic filtering
    $component['row_reference_field'] = $table_config['row_reference_field'] ?? '';
    $component['column_reference_field'] = $table_config['column_reference_field'] ?? '';
    
    error_log("INPUT_TABLE component: {$comp_name}");
    error_log("   Config: " . json_encode($table_config));
    error_log("   AllowNotes: " . ($component['allow_notes'] ? 'true' : 'false'));
    error_log("   RowRefField: '{$component['row_reference_field']}'");
    error_log("   ColRefField: '{$component['column_reference_field']}'");
}


// === HANDLE: INPUTBOX ===
if (in_array($comp_type, ['INPUTBOX', 'INPUTBOX_FULLLINE', 'INPUTBOX_HALFLINE'])) {
 
    if (!empty($comp_condition) && strpos($comp_condition, 'DataListREF') !== false) {
        
        $dataListRefPattern = '/^DataListREF_([^_]+)_to_(RefValue#\d{2})$/i';
        
        if (preg_match($dataListRefPattern, $comp_condition, $matches)) {
            $source_comp_name = trim($matches[1]);
            $target_column = trim($matches[2]);
            
            $component['datalist_ref'] = [
                'source_comp_name' => $source_comp_name, 
                'target_column' => $target_column,
                'auto_fill' => true
            ];
            
        
            if (!isset($component['readonly'])) {
                $component['readonly'] = true;
            }
            
            
            error_log("INPUTBOX with DataListREF - Component: $comp_name, Source: $source_comp_name, Target: $target_column");
        }
    } else {
        // Regular INPUTBOX validation (NUM, ALPHA, NULL)
        if (!empty($comp_condition)) {
            $component['validation_type'] = strtoupper($comp_condition);
        }
    }
}


$components[] = $component;
        }
    }
    
    return $components;
}

function parseTableConfiguration($comp_condition) {
    $config = [
        'row_source' => '',               // "Mold_Temperature"
        'row_reference_field' => '',      // "MachineID" 
        'column_reference' => '',         // "PartID"
        'column_reference_field' => ''    // "PartNumber"
    ];
    
    if (empty($comp_condition)) {
        return $config;
    }
    
    try {
        // Parse JSON format
        $parsed = json_decode($comp_condition, true);
        
        if (json_last_error() === JSON_ERROR_NONE && is_array($parsed)) {
            // JSON format berhasil di-parse
            $config['row_source'] = trim($parsed['row_source'] ?? '');
            $config['row_reference_field'] = trim($parsed['row_reference_field'] ?? '');
            $config['column_reference'] = trim($parsed['column_reference'] ?? '');
            $config['column_reference_field'] = trim($parsed['column_reference_field'] ?? '');
        } else {
            // Fallback: Parse manual dengan regex
            if (preg_match('/"row_source"\s*:\s*"([^"]+)"/', $comp_condition, $matches)) {
                $config['row_source'] = trim($matches[1]);
            }
            
            if (preg_match('/"row_reference_field"\s*:\s*"([^"]+)"/', $comp_condition, $matches)) {
                $config['row_reference_field'] = trim($matches[1]);
            }
            
            if (preg_match('/"column_reference"\s*:\s*"([^"]+)"/', $comp_condition, $matches)) {
                $config['column_reference'] = trim($matches[1]);
            }
            
            if (preg_match('/"column_reference_field"\s*:\s*"([^"]+)"/', $comp_condition, $matches)) {
                $config['column_reference_field'] = trim($matches[1]);
            }
        }
        
        error_log("✅ Parsed table config: " . json_encode($config));
        
        // Validate required fields
        $required_fields = ['row_source', 'column_reference'];
        $missing_fields = [];
        
        foreach ($required_fields as $field) {
            if (empty($config[$field])) {
                $missing_fields[] = $field;
            }
        }
        
        if (!empty($missing_fields)) {
            error_log("⚠️ WARNING: Missing required table config fields: " . implode(', ', $missing_fields));
        }
        
    } catch (Exception $e) {
        error_log("Error parsing table configuration: " . $e->getMessage());
    }
    
    return $config;
}

function getTableDataFromDataList($conn, $workflow_name, $config, $reference_values = []) {
    try {
        $rows = [];
        $columns = [];
        
        // Validate config - HANYA 4 field yang diperlukan
        if (empty($config['row_source']) || empty($config['column_reference'])) {
            error_log("❌ Invalid table config - missing row_source or column_reference");
            return [
                'rows' => [], 
                'columns' => [], 
                'error' => 'Invalid configuration: row_source and column_reference are required',
                'success' => false
            ];
        }
        
        // Extract reference values (untuk filtering dinamis)
        $selected_machine_id = $reference_values['machine_id'] ?? null;
        $selected_product_id = $reference_values['product_id'] ?? null;
        
        error_log("━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━");
        error_log("📊 LOADING DYNAMIC TABLE (SIMPLIFIED)");
        error_log("   Workflow: '$workflow_name'");
        error_log("   Config: " . json_encode($config));
        error_log("   Row Source (CompName): '{$config['row_source']}'");
        error_log("   Column Reference (CompValue): '{$config['column_reference']}'");
        error_log("   Selected MachineID: " . ($selected_machine_id ?? 'NULL'));
        error_log("   Selected ProductID: " . ($selected_product_id ?? 'NULL'));
        error_log("━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━");
        
        // ✅ STEP 1: Load ROWS - Semua data dari row_source KECUALI yang CompValue = column_reference
        error_log("");
        error_log("STEP 1: Loading ROWS from CompName='{$config['row_source']}' (excluding CompValue='{$config['column_reference']}')");
        
        $sql_rows = "
            SELECT 
                comp_value,
                `RefValue#01` as ref_value_1,
                `RefValue#02` as ref_value_2,
                `RefValue#03` as ref_value_3,
                `RefValue#04` as ref_value_4,
                `RefValue#05` as ref_value_5
            FROM data_list 
            WHERE workflow_name = ?
            AND comp_name = ?
            AND comp_value != ?
            AND is_active = 1 
            ORDER BY id ASC
        ";
        
        $stmt = $conn->prepare($sql_rows);
        if (!$stmt) {
            error_log("❌ Failed to prepare row query: " . $conn->error);
            return [
                'rows' => [], 
                'columns' => [], 
                'error' => 'Database error: ' . $conn->error,
                'success' => false
            ];
        }
        
        $stmt->bind_param('sss', $workflow_name, $config['row_source'], $config['column_reference']);
        
        if (!$stmt->execute()) {
            error_log("❌ Failed to execute row query: " . $stmt->error);
            $stmt->close();
            return [
                'rows' => [], 
                'columns' => [], 
                'error' => 'Query execution failed: ' . $stmt->error,
                'success' => false
            ];
        }
        
        $result = $stmt->get_result();
        $row_count = $result->num_rows;
        
        error_log("   ✅ Found $row_count row(s) in DataList");
        
        if ($row_count === 0) {
            error_log("   ⚠️ No rows found in data_list table");
            $stmt->close();
            return [
                'rows' => [], 
                'columns' => [], 
                'error' => "No row data found for row_source: '{$config['row_source']}'",
                'success' => false
            ];
        }
        
        $detected_machine_id = null;
        $rows_skipped = 0;
        $rows_processed = 0;
        
        while ($row = $result->fetch_assoc()) {
            $comp_value = trim($row['comp_value'] ?? '');
            $ref_values = [
                'ref1' => trim($row['ref_value_1'] ?? ''),
                'ref2' => trim($row['ref_value_2'] ?? ''),
                'ref3' => trim($row['ref_value_3'] ?? ''),
                'ref4' => trim($row['ref_value_4'] ?? ''),
                'ref5' => trim($row['ref_value_5'] ?? '')
            ];
            
            $machine_id = $ref_values['ref1'];
            $row_label = $ref_values['ref2'];
            $input_config = $ref_values['ref3'];
            
            if (!$detected_machine_id && !empty($machine_id)) {
                $detected_machine_id = $machine_id;
            }
            
            // Filter by MachineID if specified (DYNAMIC FILTERING)
            if (!empty($selected_machine_id) && !empty($config['row_reference_field'])) {
                if (empty($machine_id) || strcasecmp($machine_id, $selected_machine_id) !== 0) {
                    $rows_skipped++;
                    error_log("   ⏭️  Skipped row: MachineID='$machine_id' (expected: '$selected_machine_id')");
                    continue;
                }
            }
            
            if (empty($row_label)) {
                $rows_skipped++;
                error_log("   ⚠️  Skipped row: Empty row label (RefValue#02)");
                continue;
            }
            
            // Parse input type from RefValue#03
            $input_type = 'INPUTBOX';
            $validation = '';
            $default_value = '';
            $dropdown_options = [];
            
            if (!empty($input_config)) {
                if (strpos($input_config, ':') !== false) {
                    list($type, $options_str) = array_map('trim', explode(':', $input_config, 2));
                    $input_type = strtoupper($type);
                    
                    if ($input_type === 'DROPDOWN') {
                        $options_str = trim($options_str, '"\'');
                        $dropdown_options = array_map('trim', explode(',', $options_str));
                    } elseif ($input_type === 'NUMBER') {
                        $validation = 'NUM';
                        $default_value = trim($options_str, '"\'');
                        $input_type = 'INPUTBOX';
                    } elseif ($input_type === 'ALPHA') {
                        $validation = 'ALPHA';
                        $default_value = trim($options_str, '"\'');
                        $input_type = 'INPUTBOX';
                    } elseif ($input_type === 'TEXT') {
                        $validation = '';
                        $default_value = trim($options_str, '"\'');
                        $input_type = 'INPUTBOX';
                    } else {
                        $default_value = trim($options_str, '"\'');
                    }
                } else {
                    $input_type = strtoupper(trim($input_config));
                    
                    if ($input_type === 'NUMBER') {
                        $validation = 'NUM';
                        $input_type = 'INPUTBOX';
                    } elseif ($input_type === 'TEXT') {
                        $validation = '';
                        $input_type = 'INPUTBOX';
                    }
                }
            }
            
            $row_data = [
                'row_id' => 'R' . (count($rows) + 1),
                'row_label' => $row_label,
                'row_full_label' => $comp_value . '-' . $row_label,
                'reference_value' => $machine_id,
                'input_type' => $input_type,
                'validation' => $validation,
                'default_value' => $default_value,
                'dropdown_options' => $dropdown_options,
                'comp_value' => $comp_value
            ];
            
            if (!empty($ref_values['ref4'])) {
                $row_data['extra_ref4'] = $ref_values['ref4'];
            }
            if (!empty($ref_values['ref5'])) {
                $row_data['extra_ref5'] = $ref_values['ref5'];
            }
            
            $rows[] = $row_data;
            $rows_processed++;
            
            error_log("   ✅ Processed row: '{$row_label}' (CompValue: '$comp_value', MachineID: '$machine_id', Type: $input_type" . 
                     (!empty($dropdown_options) ? ", Options: " . implode(',', $dropdown_options) : "") . ")");
        }
        
        $stmt->close();
        
        error_log("   📋 Total rows processed: $rows_processed");
        error_log("   ⏭️  Total rows skipped: $rows_skipped");
        
        // ✅ STEP 2: Load COLUMNS - Data dengan CompValue = column_reference
        error_log("");
        error_log("STEP 2: Loading COLUMNS from CompName='{$config['row_source']}' WHERE CompValue='{$config['column_reference']}'");
        
        $sql_cols = "
            SELECT 
                comp_value,
                `RefValue#01` as ref_value_1,
                `RefValue#02` as ref_value_2,
                `RefValue#03` as ref_value_3,
                `RefValue#04` as ref_value_4,
                `RefValue#05` as ref_value_5
            FROM data_list 
            WHERE workflow_name = ?
            AND comp_name = ?
            AND comp_value = ?
            AND is_active = 1 
            ORDER BY 
                CASE 
                    WHEN `RefValue#02` = 'R' THEN 0
                    WHEN `RefValue#02` REGEXP '^[0-9]+$' THEN CAST(`RefValue#02` AS UNSIGNED)
                    ELSE 999
                END ASC,
                `RefValue#02` ASC
        ";
        
        $stmt = $conn->prepare($sql_cols);
        if (!$stmt) {
            error_log("❌ Failed to prepare column query: " . $conn->error);
            return [
                'rows' => $rows, 
                'columns' => [], 
                'error' => 'Database error: ' . $conn->error,
                'success' => false
            ];
        }
        
        // 🔥 FIX: Cari data dengan CompName = row_source DAN CompValue = column_reference
        $stmt->bind_param('sss', $workflow_name, $config['row_source'], $config['column_reference']);
        
        if (!$stmt->execute()) {
            error_log("❌ Failed to execute column query: " . $stmt->error);
            $stmt->close();
            return [
                'rows' => $rows, 
                'columns' => [], 
                'error' => 'Query execution failed: ' . $stmt->error,
                'success' => false
            ];
        }
        
        $result = $stmt->get_result();
        $col_count = $result->num_rows;
        
        error_log("   ✅ Found $col_count column(s) in DataList");
        
        if ($col_count === 0) {
            error_log("   ⚠️ No columns found in data_list table");
            $stmt->close();
            return [
                'rows' => $rows, 
                'columns' => [], 
                'error' => "No column data found for column_reference: '{$config['column_reference']}'",
                'success' => false
            ];
        }
        
        $cols_skipped = 0;
        $cols_processed = 0;
        
        while ($row = $result->fetch_assoc()) {
            $comp_value = trim($row['comp_value'] ?? '');
            $ref_values = [
                'ref1' => trim($row['ref_value_1'] ?? ''),
                'ref2' => trim($row['ref_value_2'] ?? ''),
                'ref3' => trim($row['ref_value_3'] ?? ''),
                'ref4' => trim($row['ref_value_4'] ?? ''),
                'ref5' => trim($row['ref_value_5'] ?? '')
            ];
            
            $product_id = $ref_values['ref1'];
            $column_label = $ref_values['ref2'];
            
            // Filter by ProductID if specified (DYNAMIC FILTERING)
            if (!empty($selected_product_id) && !empty($config['column_reference_field'])) {
                if (empty($product_id) || strcasecmp($product_id, $selected_product_id) !== 0) {
                    $cols_skipped++;
                    error_log("   ⏭️  Skipped column: ProductID='$product_id' (expected: '$selected_product_id')");
                    continue;
                }
            }
            
            if (empty($column_label)) {
                $cols_skipped++;
                error_log("   ⚠️  Skipped column: Empty column label (RefValue#02)");
                continue;
            }
            
            $column_data = [
                'column_id' => 'C' . (count($columns) + 1),
                'column_label' => $column_label,
                'reference_value' => $product_id,
                'comp_value' => $comp_value
            ];
            
            if (!empty($ref_values['ref3'])) {
                $column_data['extra_ref3'] = $ref_values['ref3'];
            }
            if (!empty($ref_values['ref4'])) {
                $column_data['extra_ref4'] = $ref_values['ref4'];
            }
            if (!empty($ref_values['ref5'])) {
                $column_data['extra_ref5'] = $ref_values['ref5'];
            }
            
            $columns[] = $column_data;
            $cols_processed++;
            
            error_log("   ✅ Processed column: '{$column_label}' (ProductID: '$product_id')");
        }
        
        $stmt->close();
        
        error_log("   📋 Total columns processed: $cols_processed");
        error_log("   ⏭️  Total columns skipped: $cols_skipped");
        
        error_log("");
        error_log("━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━");
        error_log("✅ TABLE DATA LOADED SUCCESSFULLY");
        error_log("   Rows: " . count($rows));
        error_log("   Columns: " . count($columns));
        error_log("   Detected MachineID: " . ($detected_machine_id ?? 'N/A'));
        error_log("   Config used:");
        error_log("      row_source: '{$config['row_source']}' (CompName)");
        error_log("      row_reference_field: '{$config['row_reference_field']}'");
        error_log("      column_reference: '{$config['column_reference']}' (CompValue)");
        error_log("      column_reference_field: '{$config['column_reference_field']}'");
        error_log("━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━");
        
        return [
            'rows' => $rows,
            'columns' => $columns,
            'machine_id' => $detected_machine_id,
            'success' => true,
            'stats' => [
                'rows_processed' => $rows_processed,
                'rows_skipped' => $rows_skipped,
                'columns_processed' => $cols_processed,
                'columns_skipped' => $cols_skipped
            ]
        ];
        
    } catch (Exception $e) {
        error_log("💥 EXCEPTION in getTableDataFromDataList: " . $e->getMessage());
        error_log("   Stack trace: " . $e->getTraceAsString());
        return [
            'rows' => [],
            'columns' => [],
            'error' => $e->getMessage(),
            'success' => false
        ];
    }
}

function getAvailableRefValueColumns($conn, $table_name = 'data_list') {
    try {
        $stmt = $conn->prepare("SHOW COLUMNS FROM $table_name LIKE 'RefValue#%'");
        $stmt->execute();
        $result = $stmt->get_result();
        
        $ref_columns = [];
        while ($row = $result->fetch_assoc()) {
            $ref_columns[] = $row['Field'];
        }
        
        error_log("📋 Available RefValue columns: " . implode(', ', $ref_columns));
        return $ref_columns;
        
    } catch (Exception $e) {
        error_log("Error detecting RefValue columns: " . $e->getMessage());
        return ['RefValue#01', 'RefValue#02', 'RefValue#03', 'RefValue#04', 'RefValue#05'];
    }
}

function parseDelimiterFromCondition($comp_condition) {
    if (empty($comp_condition)) {
        return '';
    }
    
    $delimiter = '';
    
    try {
       
        error_log("Parsing delimiter from: '$comp_condition'");
        
       
        if (preg_match('/Delimiter\s*=\s*"([^"]*)"/', $comp_condition, $matches)) {
            $delimiter = $matches[1];
            error_log("Pattern 1 matched: '$delimiter'");
        }
        
        elseif (preg_match('/Delimiter\s*=\s*([^\s;,]+)/', $comp_condition, $matches)) {
            $delimiter = trim($matches[1]);
            error_log("Pattern 2 matched: '$delimiter'");
        }
        
        elseif (preg_match('/Delimiter\s*=\s*(.+)$/i', $comp_condition, $matches)) {
            $delimiter = trim($matches[1], '"\''); // Remove quotes if any
            error_log("Pattern 3 matched: '$delimiter'");
        }
       
        else {
            $delimiter = trim($comp_condition);
            error_log("Using as-is: '$delimiter'");
        }
        
        // Convert special representations
        switch (strtolower($delimiter)) {
            case 'comma':
                $delimiter = ',';
                break;
            case 'semicolon':
                $delimiter = ';';
                break;
            case 'pipe':
                $delimiter = '|';
                break;
            case 'tab':
                $delimiter = "\t";
                break;
            case 'space':
                $delimiter = ' ';
                break;
            case 'dash':
            case 'minus':
                $delimiter = '-';
                break;
            case 'underscore':
                $delimiter = '_';
                break;
            case 'colon':
                $delimiter = ':';
                break;
            case 'dot':
            case 'period':
                $delimiter = '.';
                break;
            
        }
        
        error_log("Final delimiter: '$delimiter'");
        
    } catch (Exception $e) {
        error_log("Error parsing delimiter from CompCondition: " . $e->getMessage());
    }
    
    return $delimiter;
}


function testDelimiterParsing() {
    $test_cases = [
        'Delimiter=" "',        // Spasi dalam quotes
        'Delimiter="-"',        // Dash dalam quotes  
        'Delimiter="|"',        // Pipe dalam quotes
        'Delimiter=","',        // Comma dalam quotes
        'Delimiter= -',         // Dash dengan spasi
        'Delimiter=-',          // Dash tanpa spasi
        'Delimiter=space',      // Keyword
        'Delimiter=dash',       // Keyword
        '-',                    // Direct delimiter
        '|',                    // Direct delimiter
    ];
    
    echo "<h2>Testing Delimiter Parsing</h2>";
    foreach ($test_cases as $test) {
        $result = parseDelimiterFromCondition($test);
        echo "Input: '$test' → Output: '$result'<br>";
    }
}

function parseDataIndexesFromOption($comp_option) {
    if (empty($comp_option)) {
        return ['indexes' => [], 'separator' => ' ']; // Default spasi
    }
    
    $indexes = [];
    $separator = ' '; // Default
    
    try {
        // Parse QRDataIndex
        if (preg_match('/QRDataIndex\s*=\s*([0-9,]+)/i', $comp_option, $matches)) {
            $index_string = $matches[1];
            $parts = explode(',', $index_string);
            
            foreach ($parts as $part) {
                $part = trim($part);
                if (is_numeric($part)) {
                    $indexes[] = (int)$part;
                }
            }
        }
        
        // Parse Separator
        if (preg_match('/Separator\s*=\s*"([^"]*)"/', $comp_option, $matches)) {
            $separator = $matches[1];
        } elseif (preg_match('/Separator\s*=\s*([^\s;,]+)/', $comp_option, $matches)) {
            $separator = trim($matches[1]);
        }
        
        error_log("Parsed from '$comp_option' - Indexes: " . json_encode($indexes) . ", Separator: '$separator'");
        
    } catch (Exception $e) {
        error_log("Error parsing CompOption: " . $e->getMessage());
    }
    
    return ['indexes' => $indexes, 'separator' => $separator];
}



function parseDataIndexes($comp_option_value) {
    if (empty($comp_option_value)) {
        return [];
    }
    
    $indexes = [];
    
    try {
        
        $parts = explode(',', $comp_option_value);
        
        foreach ($parts as $part) {
            $part = trim($part);
            if (is_numeric($part)) {
                $indexes[] = (int)$part;
            }
        }
        
    } catch (Exception $e) {
        error_log("Error parsing data indexes from CompOption: " . $e->getMessage());
    }
    
    return $indexes;
}

function processQRCodeData($raw_data, $delimiter = '', $data_indexes = [], $join_separator = ' ') {
    if (empty($delimiter) && empty($data_indexes)) {
        return trim($raw_data);
    }
    
    $processed_data = trim($raw_data);
    
    try {
        if (!empty($delimiter)) {
            if (strpos($processed_data, $delimiter) !== false) {
                $parts = explode($delimiter, $processed_data);
                
                if (!empty($data_indexes)) {
                    $selected_parts = [];
                    
                    foreach ($data_indexes as $index) {
                        $zero_based_index = $index - 1;
                        if ($zero_based_index >= 0 && isset($parts[$zero_based_index])) {
                            $selected_parts[] = trim($parts[$zero_based_index]);
                        }
                    }
                    
                    if (!empty($selected_parts)) {
                       
                        $processed_data = implode($join_separator, $selected_parts);
                    } else {
                        $processed_data = isset($parts[0]) ? trim($parts[0]) : $processed_data;
                    }
                } else {
                    
                    $processed_data = implode($join_separator, array_map('trim', $parts));
                }
            }
        }
        
        return trim($processed_data);
        
    } catch (Exception $e) {
        error_log("Error processing QR code data: " . $e->getMessage());
        return trim($raw_data);
    }
}


function validateBarcodeData($component_name, $value, $barcode_format = 'AUTO', $is_mandatory = false) {
    $errors = [];
    
    if ($is_mandatory && empty(trim($value))) {
        $errors[] = "$component_name wajib diisi";
        return $errors;
    }
    
    if (empty(trim($value))) {
        return $errors; 
    }
    
    $value = trim($value);
    
    // Validasi berdasarkan format barcode
    switch (strtoupper($barcode_format)) {
        case 'QR_CODE':
        case 'QRCODE':
            // QR code bisa berisi berbagai data
            if (strlen($value) > 2953) { // Kapasitas maksimum QR Code
                $errors[] = "$component_name data QR code terlalu panjang";
            }
           
            break;
            
        case 'EAN13':
            if (!preg_match('/^\d{13}$/', $value)) {
                $errors[] = "$component_name harus tepat 13 digit untuk format EAN13";
            } else {
                // Validasi checksum EAN13
                $check = 0;
                for ($i = 0; $i < 12; $i++) {
                    $check += intval($value[$i]) * (($i % 2 == 0) ? 1 : 3);
                }
                $checkDigit = (10 - ($check % 10)) % 10;
                if (intval($value[12]) !== $checkDigit) {
                    $errors[] = "$component_name checksum EAN13 tidak valid";
                }
            }
            break;
            
        case 'EAN8':
            if (!preg_match('/^\d{8}$/', $value)) {
                $errors[] = "$component_name harus tepat 8 digit untuk format EAN8";
            } else {
                // Validasi checksum EAN8
                $check = 0;
                for ($i = 0; $i < 7; $i++) {
                    $check += intval($value[$i]) * (($i % 2 == 0) ? 3 : 1);
                }
                $checkDigit = (10 - ($check % 10)) % 10;
                if (intval($value[7]) !== $checkDigit) {
                    $errors[] = "$component_name checksum EAN8 tidak valid";
                }
            }
            break;
            
        case 'CODE128':
            if (!preg_match('/^[\x20-\x7E]+$/', $value)) {
                $errors[] = "$component_name mengandung karakter tidak valid untuk CODE128";
            }
            if (strlen($value) > 80) {
                $errors[] = "$component_name terlalu panjang untuk format CODE128";
            }
            break;
            
        case 'AUTO':
        default:
            // Validasi umum
            if (strlen($value) > 2953) {
                $errors[] = "$component_name data terlalu panjang";
            }
            // Izinkan sebagian besar karakter yang bisa dicetak
            break;
    }
    
    return $errors;
}

function validateComponentData($component_name, $value, $compcondition, $is_mandatory = false) {
    $errors = [];
    
    // Skip validation for HEADER type (display only)
    if (empty($compcondition) && empty($value) && !$is_mandatory) {
        return $errors;
    }
    
    // === NEW: Skip validation for INPUT_IMAGE_DISPLAY (display only) ===
    if (stripos($component_name, 'IMAGE_DISPLAY') !== false) {
        return $errors;
    }
    
    // Check if component is INPUT_IMAGE_DISPLAY by checking if value is image path
    if (!empty($value) && preg_match('/^uploads\/images\/workflows\//', $value)) {
        return $errors;
    }
    
    switch (strtoupper($compcondition)) {
        case 'NUM':
            // FIXED: Allow decimal numbers (integer and decimal)
            if (!preg_match('/^-?[0-9]+(\.[0-9]+)?$/', $value)) {
                $errors[] = "$component_name must contain only numbers (decimal allowed)";
            }
            break;
            
        case 'ALPHA':
            if (!preg_match('/^[A-Za-z\s]+$/', $value)) {
                $errors[] = "$component_name must contain only letters";
            }
            break;

        case '':
            break;

        case 'EMAIL':
            if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
                $errors[] = "$component_name must be a valid email address";
            }
            break;
            
        case 'PHONE':
            if (!preg_match('/^[0-9+\-\s\(\)]+$/', $value)) {
                $errors[] = "$component_name must be a valid phone number";
            }
            break;
            
        case 'DECIMAL':
            if (!preg_match('/^[0-9]+\.?[0-9]*$/', $value)) {
                $errors[] = "$component_name must be a valid decimal number";
            }
            break;
            
        case 'URL':
            if (!filter_var($value, FILTER_VALIDATE_URL)) {
                $errors[] = "$component_name must be a valid URL";
            }
            break;
            
        case 'ALPHANUMERIC':
        case 'ALPHANUM':
            if (!preg_match('/^[A-Za-z0-9\s]+$/', $value)) {
                $errors[] = "$component_name must contain only letters and numbers";
            }
            break;
            
        case 'DATE':
            $date = DateTime::createFromFormat('Y-m-d', $value);
            if (!$date || $date->format('Y-m-d') !== $value) {
                $errors[] = "$component_name must be a valid date (YYYY-MM-DD)";
            }
            break;
            
        case 'TIME':
            $time = DateTime::createFromFormat('H:i', $value);
            if (!$time || $time->format('H:i') !== $value) {
                $errors[] = "$component_name must be a valid time (HH:MM)";
            }
            break;

        case 'SINGLE':
            // Single image validation untuk INPUT_CAMERA
            if (!empty($value)) {
                $image_to_check = is_array($value) ? (isset($value[0]) ? $value[0] : '') : $value;
                if (!empty($image_to_check)) {
                    if (!preg_match('/^data:image\/(jpeg|jpg|png|gif|webp);base64,/', $image_to_check) && 
                        !preg_match('/^uploads\/images\/workflows\//', $image_to_check)) {
                        $errors[] = "$component_name must be a valid image";
                    }
                }
            }
            break;
    
        case 'MULTIPLE':
            // Multiple images validation untuk INPUT_CAMERA
            if (!empty($value)) {
                $images_to_check = [];
                
                if (is_string($value)) {
                    $decoded = json_decode($value, true);
                    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                        $images_to_check = $decoded;
                    } else {
                        $images_to_check = [$value];
                    }
                } elseif (is_array($value)) {
                    $images_to_check = $value;
                }
                
                if (empty($images_to_check) && $is_mandatory) {
                    $errors[] = "$component_name requires at least one image";
                } else {
                    foreach ($images_to_check as $index => $image) {
                        if (empty($image)) continue;
                        if (!preg_match('/^data:image\/(jpeg|jpg|png|gif|webp);base64,/', $image) && 
                            !preg_match('/^uploads\/images\/workflows\//', $image)) {
                            $errors[] = "$component_name image " . ($index + 1) . " must be a valid image";
                        }
                    }
                }
            } elseif ($is_mandatory) {
                $errors[] = "$component_name is required";
            }
            break;

        case 'DATETIME':
            // Validasi format datetime
            $datetime_patterns = [
                '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',
                '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}$/',
                '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/',
                '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/'
            ];
            
            $is_valid_format = false;
            foreach ($datetime_patterns as $pattern) {
                if (preg_match($pattern, $value)) {
                    $is_valid_format = true;
                    break;
                }
            }
            
            if (!$is_valid_format) {
                $errors[] = "$component_name must be in valid datetime format (YYYY-MM-DD HH:MM:SS)";
            } else {
                $test_formats = ['Y-m-d H:i:s','Y-m-d\TH:i:s','Y-m-d H:i','Y-m-d\TH:i'];
                $is_valid_date = false;
                foreach ($test_formats as $format) {
                    $datetime = DateTime::createFromFormat($format, $value);
                    if ($datetime && $datetime->format($format) === $value) {
                        $year = (int)$datetime->format('Y');
                        $month = (int)$datetime->format('m');
                        $day = (int)$datetime->format('d');
                        $hour = (int)$datetime->format('H');
                        $minute = (int)$datetime->format('i');
                        $second = (int)$datetime->format('s');
                        
                        if ($year >= 1900 && $year <= 2100 &&
                            $month >= 1 && $month <= 12 &&
                            $day >= 1 && $day <= 31 &&
                            $hour >= 0 && $hour <= 23 &&
                            $minute >= 0 && $minute <= 59 &&
                            $second >= 0 && $second <= 59) {
                            $is_valid_date = true;
                            break;
                        }
                    }
                }
                if (!$is_valid_date) {
                    $errors[] = "$component_name contains invalid date or time values";
                }
            }
            break;

        case 'CAMERA':
        case 'IMAGE':
            if (!empty($value)) {
                if (!preg_match('/^data:image\/(jpeg|jpg|png|gif|webp);base64,/', $value) && 
                    !preg_match('/\.(jpg|jpeg|png|gif)$/i', $value)) {
                    $errors[] = "$component_name must be a valid image";
                }
            }
            break;

        case 'AUTO':
        case 'CODE128':
        case 'QR_CODE':
        case 'QRCODE':
        case 'EAN13':
        case 'EAN8':
        case 'CODE39':
        case 'PDF417':
        case 'CODABAR':
        case 'ITF':
        case 'AZTEC':
        case 'DATA_MATRIX':
        case 'BARCODE':
            $barcode_errors = validateBarcodeInput($component_name, $value, $compcondition, $is_mandatory);
            $errors = array_merge($errors, $barcode_errors);
            break;

        // Validasi untuk INPUT_IDGENERATOR
        case 'TYPE=1':
        case 'TYPE=2':
        case 'TYPE=3':
        case 'TYPE=4':
            if (!empty($value)) {
                if (strlen($value) > 100) {
                    $errors[] = "$component_name ID terlalu panjang";
                }
                if (!preg_match('/^[A-Za-z0-9\-_\.]+$/', $value)) {
                    $errors[] = "$component_name mengandung karakter tidak valid untuk ID";
                }
            }
            break;

        case 'INPUT_TABLE':
            // Validate table data structure
            if (!empty($value)) {
                $table_data = is_string($value) ? json_decode($value, true) : $value;
                
                if (!is_array($table_data)) {
                    $errors[] = "$component_name must contain valid table data";
                } else {
                    $allow_notes = false;
                    if (isset($component_info) && isset($component_info['allow_notes'])) {
                        $allow_notes = $component_info['allow_notes'];
                    }
                    
                    foreach ($table_data as $cell_key => $cell_value) {
                        if ($cell_key === 'notes') {
                            if (!$allow_notes) {
                                $errors[] = "$component_name does not allow notes (ALLOW_NOTES=false)";
                            } elseif (!is_string($cell_value)) {
                                $errors[] = "$component_name notes must be a string";
                            }
                        } elseif (!preg_match('/^R\d+_C\d+$/', $cell_key)) {
                            $errors[] = "$component_name contains invalid cell key: $cell_key";
                        }
                    }
                }
            }
            break;

        
        case 'INPUT_OCR':
            // OCR data validation
            if ($is_mandatory && empty(trim($value))) {
                $errors[] = "$component_name is required - please scan machine parameters";
            }

        
            if (!empty($value)) {
                // Example format validation
                // if (!preg_match('/TEMP:\d+/', $value)) {
                //     $errors[] = "$component_name has invalid OCR format";
                // }
            }
            break;

            case 'INPUT_CHECKBOX':
    // Checkbox validation - value should be "TICK" or blank
    if ($is_mandatory) {
        // For mandatory checkbox, must be "TICK"
        $is_checked = (trim($value) === 'TICK');
        if (!$is_checked) {
            $errors[] = "$component_name must be checked";
        }
    }
    // Validate value format
    if (!empty($value) && trim($value) !== 'TICK') {
        $errors[] = "$component_name has invalid checkbox value (expected 'TICK' or blank)";
    }
    break;

        default:
            // Tidak ada validasi khusus
            break;
    }

    return $errors;
}



function validateBarcodeInput($component_name, $value, $format, $is_mandatory = false) {
    $errors = [];
    
    // Cek mandatory
    if ($is_mandatory && empty(trim($value))) {
        $errors[] = "$component_name wajib diisi";
        return $errors;
    }
    
    
    if (empty(trim($value))) {
        return $errors;
    }
    
    $value = trim($value);
    
    // Validasi panjang umum
    if (strlen($value) > 2953) {
        $errors[] = "$component_name terlalu panjang";
    }
    
    // Validasi berdasarkan format
    switch (strtoupper($format)) {
        case 'QR_CODE':
        case 'QRCODE':
            // QR code bisa berisi berbagai data, validasi minimal
            if (strlen($value) < 1) {
                $errors[] = "$component_name tidak boleh kosong";
            }
            break;
            
        case 'EAN13':
            if (!preg_match('/^\d{13}$/', $value)) {
                $errors[] = "$component_name harus tepat 13 digit untuk format EAN13";
            } else {
                // Validasi checksum EAN13
                $check = 0;
                for ($i = 0; $i < 12; $i++) {
                    $check += intval($value[$i]) * (($i % 2 == 0) ? 1 : 3);
                }
                $checkDigit = (10 - ($check % 10)) % 10;
                if (intval($value[12]) !== $checkDigit) {
                    $errors[] = "$component_name checksum EAN13 tidak valid";
                }
            }
            break;
            
        case 'EAN8':
            if (!preg_match('/^\d{8}$/', $value)) {
                $errors[] = "$component_name harus tepat 8 digit untuk format EAN8";
            } else {
                // Validasi checksum EAN8
                $check = 0;
                for ($i = 0; $i < 7; $i++) {
                    $check += intval($value[$i]) * (($i % 2 == 0) ? 3 : 1);
                }
                $checkDigit = (10 - ($check % 10)) % 10;
                if (intval($value[7]) !== $checkDigit) {
                    $errors[] = "$component_name checksum EAN8 tidak valid";
                }
            }
            break;
            
        case 'CODE128':
            if (!preg_match('/^[\x20-\x7E]+$/', $value)) {
                $errors[] = "$component_name mengandung karakter tidak valid untuk CODE128";
            }
            if (strlen($value) > 80) {
                $errors[] = "$component_name terlalu panjang untuk format CODE128";
            }
            break;
            
        case 'AUTO':
        default:
            // Validasi umum untuk AUTO mode
            if (strlen($value) < 1) {
                $errors[] = "$component_name tidak boleh kosong";
            }
         
            break;
    }
    
    return $errors;
}

function validateBarcodeFormat($value, $format, $component_name) {
    $errors = [];
    
    if (empty($value)) {
        return $errors; // Empty values handled elsewhere
    }
    
    $value = trim($value);
    
    switch (strtoupper($format)) {
        case 'EAN13':
            if (!preg_match('/^\d{13}$/', $value)) {
                $errors[] = "$component_name must be exactly 13 digits";
            } else {
                // EAN13 checksum validation
                $check = 0;
                for ($i = 0; $i < 12; $i++) {
                    $check += intval($value[$i]) * (($i % 2 == 0) ? 1 : 3);
                }
                $checkDigit = (10 - ($check % 10)) % 10;
                if (intval($value[12]) !== $checkDigit) {
                    $errors[] = "$component_name has invalid EAN13 checksum";
                }
            }
            break;
            
        case 'EAN8':
            if (!preg_match('/^\d{8}$/', $value)) {
                $errors[] = "$component_name must be exactly 8 digits";
            } else {
                // EAN8 checksum validation
                $check = 0;
                for ($i = 0; $i < 7; $i++) {
                    $check += intval($value[$i]) * (($i % 2 == 0) ? 3 : 1);
                }
                $checkDigit = (10 - ($check % 10)) % 10;
                if (intval($value[7]) !== $checkDigit) {
                    $errors[] = "$component_name has invalid EAN8 checksum";
                }
            }
            break;
            
        case 'CODE128':
            // CODE128 accepts printable ASCII characters
            if (!preg_match('/^[\x20-\x7E]+$/', $value)) {
                $errors[] = "$component_name contains invalid characters for CODE128";
            }
            if (strlen($value) < 1 || strlen($value) > 80) {
                $errors[] = "$component_name length must be between 1-80 characters for CODE128";
            }
            break;
            
        case 'QR_CODE':
        case 'QRCODE':
            // QR codes can contain various data types
            if (strlen($value) > 2953) { // QR Code max capacity for alphanumeric
                $errors[] = "$component_name exceeds QR Code maximum capacity";
            }
            break;
            
        case 'AUTO':
        default:
            // Generic validation for AUTO mode
            if (strlen($value) > 2953) {
                $errors[] = "$component_name is too long";
            }
            // Check if it looks like common barcode formats
            if (preg_match('/^\d{8}$/', $value)) {
                // Could be EAN8
            } elseif (preg_match('/^\d{13}$/', $value)) {
                // Could be EAN13
            } elseif (preg_match('/^[\x20-\x7E]+$/', $value)) {
                // Could be CODE128 or QR
            } else {
                $errors[] = "$component_name contains characters that may not be compatible with common barcode formats";
            }
            break;
    }
    
    return $errors;
}

// VALIDATION: Data tetap disimpan lengkap
function validateWorkflowData($conn, $workflow_name, $step_id, $workflow_data) {
    $validation_errors = [];
    
    try {
        $user_groups = getCurrentUserGroups();
        if (empty($user_groups)) {
            return ['Validasi server gagal: User groups tidak ditemukan'];
        }
        
        $placeholders = str_repeat('?,', count($user_groups) - 1) . '?';
        $sql = "SELECT * FROM workflow_steps 
                WHERE WorkFlowName = ? AND StepID = ? AND UserGroup IN ($placeholders) 
                LIMIT 1";
        
        $stmt = $conn->prepare($sql);
        $params = array_merge([$workflow_name, $step_id], $user_groups);
        $types = 'ss' . str_repeat('s', count($user_groups));
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $components = extractWorkflowComponents($row);
            
            foreach ($components as $component) {
                $component_name = $component['name'];
                $component_title = $component['title'] ?: $component_name;
                $is_mandatory = $component['mandatory'] ?? false;
                $value = isset($workflow_data[$component_name]) ? $workflow_data[$component_name] : '';
                
                if ($component['type'] === 'INPUT_BARCODE') {
                    // Basic validation - data asli yang akan disimpan
                    if ($is_mandatory && empty(trim($value))) {
                        $validation_errors[] = "$component_title wajib diisi";
                    }
                    
                    if (!empty($value) && strlen($value) > 2953) {
                        $validation_errors[] = "$component_title data terlalu panjang";
                    }
                } else {
                    // Validasi komponen lainnya
                    $comp_errors = validateComponentData($component_name, $value, $component['compcondition'], $is_mandatory);
                    $validation_errors = array_merge($validation_errors, $comp_errors);
                }
            }
        }
        
    } catch (Exception $e) {
        error_log("Error dalam validasi workflow data: " . $e->getMessage());
        $validation_errors[] = "Terjadi error validasi: " . $e->getMessage();
    }
    
    return $validation_errors;
}


function validateDateTime($input_datetime) {
    if (empty($input_datetime)) return null;
    
    // FIXED: Replace "T" with space FIRST before processing
    $input_datetime = str_replace('T', ' ', $input_datetime);
    
    // Try MySQL format first
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $input_datetime)) {
        $datetime = DateTime::createFromFormat('Y-m-d H:i:s', $input_datetime);
        if ($datetime && $datetime->format('Y-m-d H:i:s') === $input_datetime) {
            return $input_datetime;
        }
    }
    
    // Try common formats (without "T" since we replaced it)
    $formats = [
        'Y-m-d H:i:s.u',
        'Y-m-d H:i:s',
        'Y-m-d H:i',
        'Y-m-d'
    ];
    
    foreach ($formats as $format) {
        $datetime = DateTime::createFromFormat($format, $input_datetime);
        if ($datetime !== false) {
            $datetime->setTimezone(new DateTimeZone('Asia/Jakarta'));
            return $datetime->format('Y-m-d H:i:s');
        }
    }
    
    // Fallback to strtotime
    $timestamp = strtotime($input_datetime);
    return $timestamp !== false ? date('Y-m-d H:i:s', $timestamp) : date('Y-m-d H:i:s');
}

function getCurrentUserGroups() {
    // Assuming user can belong to multiple groups stored as array or comma-separated
    $user_groups = $_SESSION['user_groups'] ?? $_SESSION['UserGroups'] ?? [];
    
    // Handle if stored as comma-separated string
    if (is_string($user_groups)) {
        $user_groups = array_map('trim', explode(',', $user_groups));
    }
    
    // Fallback to single group if multiple not available
    if (empty($user_groups)) {
        $single_group = getCurrentUserGroup();
        return !empty($single_group) ? [$single_group] : [];
    }
    
    return array_filter($user_groups); // Remove empty values
}

function getAvailableWorkflowsForUser($conn, $user_groups = null) {
    try {
        if (empty($user_groups)) {
            $user_groups = getCurrentUserGroups();
        }
        
        if (empty($user_groups)) {
            return [];
        }
        
        // Create placeholders for IN clause
        $placeholders = str_repeat('?,', count($user_groups) - 1) . '?';
        
        // Get distinct workflows where user's groups are in StepID = 1
        $sql = "
            SELECT DISTINCT WorkFlowName, StepName, UserGroup
            FROM workflow_steps 
            WHERE StepID = '1' 
            AND UserGroup IN ($placeholders)
            ORDER BY WorkFlowName
        ";
        
        $stmt = $conn->prepare($sql);
        
        // Create types string (all strings)
        $types = str_repeat('s', count($user_groups));
        $stmt->bind_param($types, ...$user_groups);
        
        $stmt->execute();
        $result = $stmt->get_result();
        
        $workflows = [];
        while ($row = $result->fetch_assoc()) {
            // Group by workflow name to show unique workflows
            $workflow_name = $row['WorkFlowName'];
            
            if (!isset($workflows[$workflow_name])) {
                $workflows[$workflow_name] = [
                    'workflow_name' => $workflow_name,
                    'step_name' => $row['StepName'],
                    'user_groups' => []
                ];
            }
            
            // Add this UserGroup to the workflow
            $workflows[$workflow_name]['user_groups'][] = $row['UserGroup'];
        }
        
        // Convert to indexed array and remove user_groups from display
        $final_workflows = [];
        foreach ($workflows as $workflow) {
            $final_workflows[] = [
                'workflow_name' => $workflow['workflow_name'],
                'step_name' => $workflow['step_name']
                // user_groups hidden but workflow is accessible
            ];
        }
        
        return $final_workflows;
        
    } catch (Exception $e) {
        error_log("Error getting available workflows for user: " . $e->getMessage());
        return [];
    }
}

function canUserAccessWorkflowStep($conn, $workflow_name, $step_id, $user_groups = null) {
    try {
        if (empty($user_groups)) {
            $user_groups = getCurrentUserGroups();
        }
        
        if (empty($user_groups)) {
            return false;
        }
        
        // Create placeholders for IN clause
        $placeholders = str_repeat('?,', count($user_groups) - 1) . '?';
        
        $sql = "
            SELECT COUNT(*) as count 
            FROM workflow_steps 
            WHERE WorkFlowName = ? 
            AND StepID = ? 
            AND UserGroup IN ($placeholders)
        ";
        
        $stmt = $conn->prepare($sql);
        
        // Bind parameters: workflow_name, step_id, then all user_groups
        $params = array_merge([$workflow_name, $step_id], $user_groups);
        $types = 'ss' . str_repeat('s', count($user_groups)); // 2 strings + user_groups strings
        
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $count = (int)$result->fetch_assoc()['count'];
            return $count > 0;
        }
        
        return false;
        
    } catch (Exception $e) {
        error_log("Error checking user access to workflow step: " . $e->getMessage());
        return false;
    }
}

function handleAjaxRequest($conn, $action) {
    header('Content-Type: application/json');
    
    error_log("AJAX Request - Action: $action, POST data: " . print_r($_POST, true));
    
    $handlers = [
        'get_workflow_components' => 'handleGetWorkflowComponents',
        'submit_workflow' => 'handleSubmitWorkflow',
        'start_workflow' => 'handleStartWorkflow',
        'update_workflow' => 'handleSubmitWorkflow',
        'delete_workflow' => 'handleDeleteWorkflow',
        'get_workflow_data' => 'handleGetWorkflowData',
        'get_next_workflow_step' => 'handleGetNextWorkflowStep',
        'get_workflow_by_step' => 'handleGetWorkflowByStep',
        'get_in_progress_workflows' => 'handleGetInProgressWorkflows',
        'get_pending_workflows' => 'handleGetPendingWorkflows',
        'get_available_workflows' => 'handleGetAvailableWorkflows',
        'process_barcode_scan' => 'handleBarcodeScan',
        'validate_barcode' => 'handleBarcodeValidation',
        'generate_id_preview' => 'handleGenerateIDPreview',
        'get_dropdown_options' => 'handleGetDropdownOptions',
        'get_ref_value' => 'handleGetRefValue', 
        'get_batch_ref_values' => 'handleGetBatchRefValues', 
        'get_table_data' => 'handleGetTableData',
        'get_step_data' => 'handleGetStepData', 
        'start_ocr' => 'handleStartOCR',
        'toggle_checkbox' => 'handleToggleCheckbox'
    ];
    
    if (isset($handlers[$action])) {
        try {
            $handlers[$action]($conn);
        } catch (Exception $e) {
            error_log("AJAX Handler Error for action '$action': " . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
        }
    } else {
        error_log("Invalid AJAX action: $action");
        echo json_encode(['success' => false, 'message' => 'Invalid action: ' . $action]);
    }
}

function handleGetTableData($conn) {
    try {
        $workflow_name = $_POST['workflow_name'] ?? '';
        $table_config_json = $_POST['table_config'] ?? '';
        $selected_machine_id = $_POST['selected_machine_id'] ?? null;
        $selected_product_id = $_POST['selected_product_id'] ?? null;
        
        if (empty($workflow_name) || empty($table_config_json)) {
            echo json_encode([
                'success' => false, 
                'message' => 'Workflow name and table config required'
            ]);
            return;
        }
        
        $table_config = json_decode($table_config_json, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            echo json_encode([
                'success' => false, 
                'message' => 'Invalid table config format: ' . json_last_error_msg()
            ]);
            return;
        }
        
        // Prepare reference values for filtering
        $reference_values = [
            'machine_id' => $selected_machine_id,
            'product_id' => $selected_product_id
        ];
        
        error_log("🔍 handleGetTableData called:");
        error_log("   Workflow: $workflow_name");
        error_log("   MachineID: " . ($selected_machine_id ?? 'NULL'));
        error_log("   ProductID: " . ($selected_product_id ?? 'NULL'));
        error_log("   Config: " . json_encode($table_config));
        
        $table_data = getTableDataFromDataList($conn, $workflow_name, $table_config, $reference_values);
        
        if (isset($table_data['success']) && $table_data['success']) {
            echo json_encode([
                'success' => true,
                'rows' => $table_data['rows'],
                'columns' => $table_data['columns'],
                'machine_id' => $table_data['machine_id'] ?? null,
                'row_count' => count($table_data['rows']),
                'column_count' => count($table_data['columns']),
                'config' => $table_config,
                'filters_applied' => $reference_values
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => $table_data['error'] ?? 'Failed to load table data',
                'rows' => [],
                'columns' => []
            ]);
        }
        
    } catch (Exception $e) {
        error_log("💥 Exception in handleGetTableData: " . $e->getMessage());
        echo json_encode([
            'success' => false, 
            'message' => 'Error: ' . $e->getMessage()
        ]);
    }
}


function handleGetDropdownOptions($conn) {
    try {
        $workflow_name = $_POST['workflow_name'] ?? '';
        $comp_condition = $_POST['comp_condition'] ?? '';  
        
        if (empty($workflow_name) || empty($comp_condition)) {
            echo json_encode([
                'success' => false, 
                'message' => 'Workflow name and CompCondition required'
            ]);
            return;
        }
        
        
        $options = getDropdownData($conn, $workflow_name, $comp_condition);
        
        echo json_encode([
            'success' => true,
            'options' => $options,
            'count' => count($options)
        ]);
        
    } catch (Exception $e) {
        echo json_encode([
            'success' => false, 
            'message' => 'Error: ' . $e->getMessage()
        ]);
    }
}

function handleGetStepData($conn) {
    try {
        $entry_id = $_POST['entry_id'] ?? '';
        $step_id = $_POST['step_id'] ?? '';
        $workflow_name = $_POST['workflow_name'] ?? ''; 
        
        error_log("handleGetStepData called - Entry: $entry_id, Step: $step_id, Workflow: $workflow_name");
        
        if (empty($entry_id) || empty($step_id)) {
            echo json_encode([
                'success' => false, 
                'message' => 'Entry ID and Step ID required'
            ]);
            return;
        }
        
        // Query untuk ambil data dari step tertentu
        $stmt = $conn->prepare("
            SELECT component_name, value 
            FROM data_entry_values 
            WHERE entry_id = ? AND step_id = ?
        ");
        
        $stmt->bind_param("is", $entry_id, $step_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $step_data = [];
        while ($row = $result->fetch_assoc()) {
            $step_data[$row['component_name']] = $row['value'];
        }
        
        $stmt->close();
        
        error_log("Step data retrieved: " . json_encode($step_data));
        
        if (!empty($step_data)) {
            echo json_encode([
                'success' => true,
                'step_data' => $step_data,
                'step_id' => $step_id,
                'entry_id' => $entry_id,
                'workflow_name' => $workflow_name 
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => "No data found for entry $entry_id, step $step_id"
            ]);
        }
        
    } catch (Exception $e) {
        error_log("Error in handleGetStepData: " . $e->getMessage());
        echo json_encode([
            'success' => false,
            'message' => 'Error: ' . $e->getMessage()
        ]);
    }
}

function handleGetRefValue($conn) {
    try {
        $workflow_name = $_POST['workflow_name'] ?? '';
        $source_comp_name = $_POST['source_comp_name'] ?? '';
        $selected_value = $_POST['selected_value'] ?? '';
        $target_column = $_POST['target_column'] ?? '';
        
        if (empty($workflow_name) || empty($source_comp_name) || empty($selected_value) || empty($target_column)) {
            echo json_encode([
                'success' => false, 
                'message' => 'Missing required parameters'
            ]);
            return;
        }
        
        // Validasi format target_column (RefValue#01 sampai RefValue#05)
        if (!preg_match('/^RefValue#0[1-5]$/', $target_column)) {
            echo json_encode([
                'success' => false, 
                'message' => 'Invalid target column format. Must be RefValue#01 to RefValue#05'
            ]);
            return;
        }
        
        $ref_value = getRefValueFromDataList($conn, $workflow_name, $source_comp_name, $selected_value, $target_column);
        
        if ($ref_value !== null) {
            echo json_encode([
                'success' => true,
                'ref_value' => $ref_value,
                'auto_filled' => true,
                'source_comp_name' => $source_comp_name,
                'target_column' => $target_column
            ]);
        } else {
            echo json_encode([
                'success' => false, 
                'message' => 'RefValue not found for selected option'
            ]);
        }
        
    } catch (Exception $e) {
        echo json_encode([
            'success' => false, 
            'message' => 'Error: ' . $e->getMessage()
        ]);
    }
}


function handleGetBatchRefValues($conn) {
    try {
        $workflow_name = $_POST['workflow_name'] ?? '';
        $source_comp_name = $_POST['source_comp_name'] ?? '';
        $selected_value = $_POST['selected_value'] ?? '';
        $target_columns_json = $_POST['target_columns'] ?? '[]';
        
        $target_columns = json_decode($target_columns_json, true);
        
        if (empty($workflow_name) || empty($source_comp_name) || empty($selected_value) || empty($target_columns)) {
            echo json_encode(['success' => false, 'message' => 'Missing required parameters']);
            return;
        }
        
        $results = [];
        
        foreach ($target_columns as $target_column) {
            // Validasi format
            if (!preg_match('/^RefValue#0[1-5]$/', $target_column)) {
                continue;
            }
            
            $ref_value = getRefValueFromDataList($conn, $workflow_name, $source_comp_name, $selected_value, $target_column);
            
            if ($ref_value !== null) {
                $results[$target_column] = $ref_value;
            }
        }
        
        echo json_encode([
            'success' => true,
            'ref_values' => $results,
            'count' => count($results)
        ]);
        
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
    }
}


function handleBarcodeScan($conn) {
    try {
        $scanned_data = $_POST['scanned_data'] ?? '';
        $component_name = $_POST['component_name'] ?? '';
        $workflow_name = $_POST['workflow_name'] ?? '';
        $step_id = $_POST['step_id'] ?? '1';
        
        if (empty($scanned_data) || empty($component_name)) {
            echo json_encode(['success' => false, 'message' => 'Data scan dan nama komponen diperlukan']);
            return;
        }
        
        // Bersihkan data scan asli
        $cleaned_raw_data = trim($scanned_data);
        $cleaned_raw_data = preg_replace('/[\x00-\x1F\x7F]/', '', $cleaned_raw_data);
        
        error_log("Barcode scan - Component: $component_name, Raw data: '$cleaned_raw_data'");
        
        // Cari QR processing config dari database
        $user_groups = getCurrentUserGroups();
        $placeholders = str_repeat('?,', count($user_groups) - 1) . '?';
        $sql = "SELECT * FROM workflow_steps 
                WHERE WorkFlowName = ? AND StepID = ? AND UserGroup IN ($placeholders) LIMIT 1";
        
        $stmt = $conn->prepare($sql);
        $params = array_merge([$workflow_name, $step_id], $user_groups);
        $types = 'ss' . str_repeat('s', count($user_groups));
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $qr_delimiter = '';
        $qr_data_indexes = [];
        $qr_join_separator = ' '; 
        
        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $components = extractWorkflowComponents($row);
            
            // Cari component yang sesuai
            foreach ($components as $component) {
                if ($component['name'] === $component_name && $component['type'] === 'INPUT_BARCODE') {
                    $qr_delimiter = $component['qr_delimiter'];
                    $qr_data_indexes = $component['qr_data_indexes'];
                    $qr_join_separator = $component['qr_join_separator'] ?? ' '; 
                    
                    // Debug log konfigurasi
                    error_log("Component config - Delimiter: '$qr_delimiter', Indexes: " . json_encode($qr_data_indexes) . ", JoinSep: '$qr_join_separator'");
                    break;
                }
            }
        }
        
        // Process QR data untuk display (pakai join_separator)
        $display_data = processQRCodeData($cleaned_raw_data, $qr_delimiter, $qr_data_indexes, $qr_join_separator);
        
        // Basic validation
        if (empty($cleaned_raw_data)) {
            echo json_encode(['success' => false, 'message' => 'Data QR Code kosong']);
            return;
        }
        
        echo json_encode([
            'success' => true,
            'raw_data' => $cleaned_raw_data,
            'display_data' => $display_data,
            'scan_timestamp' => date('Y-m-d H:i:s'),
            'message' => 'QR Code berhasil di-scan dan diproses',
            'qr_processed' => ($display_data !== $cleaned_raw_data),
            'config_used' => [
                'delimiter' => $qr_delimiter,
                'data_indexes' => $qr_data_indexes,
                'join_separator' => $qr_join_separator
            ],
            'debug_info' => [
                'component_name' => $component_name,
                'workflow_name' => $workflow_name,
                'step_id' => $step_id,
                'delimiter_found' => !empty($qr_delimiter),
                'indexes_found' => !empty($qr_data_indexes),
                'join_separator_used' => $qr_join_separator
            ]
        ]);
        
    } catch (Exception $e) {
        error_log("Error in handleBarcodeScan: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Error memproses scan: ' . $e->getMessage() ]);
    }
}


function handleBarcodeValidation($conn) {
    try {
        $barcode_value = $_POST['barcode_value'] ?? '';
        $component_name = $_POST['component_name'] ?? '';
        $expected_format = $_POST['expected_format'] ?? 'AUTO';
        $is_mandatory = ($_POST['is_mandatory'] ?? 'false') === 'true';
        
        if (empty($component_name)) {
            echo json_encode(['success' => false, 'message' => 'Nama komponen diperlukan']);
            return;
        }
        
        // Validasi barcode
        $errors = validateBarcodeInput($component_name, $barcode_value, $expected_format, $is_mandatory);
        
        if (empty($errors)) {
            $detected_format = detectBarcodeFormat($barcode_value);
            
            echo json_encode([
                'success' => true,
                'message' => 'Barcode valid',
                'detected_format' => $detected_format,
                'cleaned_value' => trim($barcode_value)
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors' => $errors
            ]);
        }
        
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Error validasi: ' . $e->getMessage()]);
    }
}


function detectBarcodeFormat($value) {
    if (empty($value)) {
        return 'UNKNOWN';
    }
    
    $value = trim($value);
    
    // Deteksi berdasarkan pattern
    if (preg_match('/^\d{13}$/', $value)) {
        return 'EAN13';
    } elseif (preg_match('/^\d{8}$/', $value)) {
        return 'EAN8';
    } elseif (preg_match('/^[A-Z0-9\-\.\ \$\/\+\%]+$/i', $value) && strlen($value) <= 80) {
        return 'CODE128';
    } elseif (strlen($value) > 80) {
        return 'QR_CODE';
    } else {
        // Coba deteksi QR code berdasarkan kompleksitas data
        if (strpos($value, 'http') === 0 || 
            strpos($value, 'mailto:') === 0 || 
            strpos($value, 'tel:') === 0 ||
            json_decode($value) !== null) {
            return 'QR_CODE';
        }
        return 'CODE128'; // Default fallback
    }
}


function parseIDGeneratorConfig($comp_option) {
    $config = [
        'prefix' => '',
        'start' => 0,
        'padding' => 6,
        'has_datetime' => false,
        'datetime_format' => '',
        'prefix_parts' => [],
        'scope' => 'LOCAL', // Default: LOCAL numbering
        'separator' => '' // Support custom separator
    ];
    
    if (empty($comp_option)) {
        return $config;
    }
    
    try {
        // Parse PREFIX dengan support concatenation dan empty string
        if (preg_match('/PREFIX\s*=\s*"([^"]*)"(?:\s*\+\s*"([^"]*)")?/i', $comp_option, $prefixMatches)) {
            $prefix1 = $prefixMatches[1] ?? '';
            $prefix2 = $prefixMatches[2] ?? '';
            
            $config['prefix_parts'] = array_filter([$prefix1, $prefix2]);
            $full_prefix = $prefix1 . $prefix2;
            $config['prefix'] = $full_prefix;
            
            // Check for DATETIMEFORMAT
            if (stripos($full_prefix, 'DATETIMEFORMAT') !== false) {
                $config['has_datetime'] = true;
                
                // Extract datetime format pattern
                if (preg_match('/DATETIMEFORMAT\(([^)]+)\)/i', $full_prefix, $dtMatches)) {
                    $config['datetime_format'] = $dtMatches[1];
                }
            }
        }
        
        // Parse START (only if no DATETIMEFORMAT)
        if (!$config['has_datetime'] && preg_match('/START\s*=\s*"?(\d+)"?/i', $comp_option, $startMatches)) {
            $config['start'] = (int)$startMatches[1];
        }
        
        // Parse PADDING (only if no DATETIMEFORMAT)
        if (!$config['has_datetime'] && preg_match('/PADDING\s*=\s*"?(\d+)"?/i', $comp_option, $paddingMatches)) {
            $config['padding'] = (int)$paddingMatches[1];
        }
        
        
        if (preg_match('/SCOPE\s*=\s*"?(GLOBAL|LOCAL)"?/i', $comp_option, $scopeMatches)) {
            $config['scope'] = strtoupper($scopeMatches[1]);
        }
        
 
        if (preg_match('/SEPARATOR\s*=\s*"([^"]*)"/', $comp_option, $sepMatches)) {
            $config['separator'] = $sepMatches[1];
        } elseif (preg_match('/SEPARATOR\s*=\s*([^\s;,]+)/', $comp_option, $sepMatches)) {
            $config['separator'] = trim($sepMatches[1]);
        }
        
        error_log("Parsed ID Generator config: " . json_encode($config));
        
    } catch (Exception $e) {
        error_log("Error parsing ID Generator config: " . $e->getMessage());
    }
    
    return $config;
}

function parseReadonlyFromOption($comp_option) {
    if (empty($comp_option)) {
        return false; // Default: editable
    }
    
    // Check for readonly=true (case insensitive)
    if (preg_match('/readonly\s*=\s*(true|false)/i', $comp_option, $matches)) {
        return (strtolower($matches[1]) === 'true');
    }
    
    return false; // Default: editable
}


function parseHeaderStyling($comp_condition) {
    $styling = [
        'font_color' => '#000000',      // Default: Black
        'box_color' => '#f0f0f0',      // Default: Light grey
        'background_color' => '#f0f0f0', // Same as box_color
        'has_box' => true,              // Default: Always has box (per requirements)
        'font_size' => 'medium',        // Default: medium
        'font_weight' => 'bold',        // Default: bold
        'text_align' => 'left',         // Default: left
        'padding' => '10px',            // Default padding
        'margin' => '10px 0'            // Default margin
    ];
    
    if (empty($comp_condition)) {
        return $styling;
    }
    
    try {
        // Parse FontColour / FontColor (support both spellings)
        if (preg_match('/FontColou?r\s*=\s*([#\w]+)/i', $comp_condition, $matches)) {
            $color = trim($matches[1]);
            $styling['font_color'] = convertColorNameToHex($color);
            error_log("HEADER - Parsed FontColor: {$styling['font_color']}");
        }
        
        // Parse BoxColour / BoxColor
        if (preg_match('/BoxColou?r\s*=\s*([#\w]+)/i', $comp_condition, $matches)) {
            $color = trim($matches[1]);
            $styling['box_color'] = convertColorNameToHex($color);
            $styling['background_color'] = $styling['box_color']; // Sync
            error_log("HEADER - Parsed BoxColor: {$styling['box_color']}");
        }
        
        // NOTE: "Box" field is REMOVED from parsing
        // Box is always enabled by default (has_box = true)
        
        // Other font properties (optional, for future use)
        if (preg_match('/FontSize\s*=\s*(small|medium|large|\d+px)/i', $comp_condition, $matches)) {
            $styling['font_size'] = strtolower(trim($matches[1]));
        }
        
        if (preg_match('/FontWeight\s*=\s*(normal|bold|bolder|lighter|\d+)/i', $comp_condition, $matches)) {
            $styling['font_weight'] = strtolower(trim($matches[1]));
        }
        
        if (preg_match('/TextAlign\s*=\s*(left|center|right)/i', $comp_condition, $matches)) {
            $styling['text_align'] = strtolower(trim($matches[1]));
        }
        
    } catch (Exception $e) {
        error_log("Error parsing header styling: " . $e->getMessage());
    }
    
    return $styling;
}

function convertColorNameToHex($color) {
    // Common color names to hex conversion
    $color_map = [
        'white' => '#FFFFFF',
        'black' => '#000000',
        'red' => '#FF0000',
        'blue' => '#0000FF',
        'green' => '#008000',
        'yellow' => '#FFFF00',
        'orange' => '#FFA500',
        'purple' => '#800080',
        'pink' => '#FFC0CB',
        'gray' => '#808080',
        'grey' => '#808080',
        'brown' => '#A52A2A',
        'navy' => '#000080',
        'teal' => '#008080',
        'cyan' => '#00FFFF',
        'magenta' => '#FF00FF',
        'lime' => '#00FF00',
        'maroon' => '#800000',
        'olive' => '#808000',
        'silver' => '#C0C0C0'
    ];
    
    $color_lower = strtolower(trim($color));
    
    // If already hex format, return as-is
    if (preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
        return strtoupper($color);
    }
    
    // If color name exists in map, return hex
    if (isset($color_map[$color_lower])) {
        return $color_map[$color_lower];
    }
    
    // If starts with # but not full hex, try to complete it
    if (substr($color, 0, 1) === '#') {
        return strtoupper($color);
    }
    
    // Default to black if unrecognized
    return '#000000';
}

function parseImagePaths($value) {
    if (empty($value)) {
        return [];
    }
    
    // Check if it's a JSON array
    if (is_string($value) && substr($value, 0, 1) === '[') {
        $decoded = json_decode($value, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $decoded;
        }
    }
    
    // Single image path
    return [$value];
}

function isImagePath($value) {
    if (empty($value)) return false;
    
    // Check for image extensions
    return preg_match('/\.(jpg|jpeg|png|gif|webp)$/i', $value);
}

function generateIDByType($type, $comp_option, $entry_id = null, $component_name = '', $conn = null, $workflow_name = '') {
    global $global_conn;
    if (!$conn) $conn = $global_conn;
    
    // PRIORITAS: Gunakan workflow_name yang diberikan
    if (empty($workflow_name)) {
        // Fallback 1: Coba ambil dari session
        if (isset($_SESSION['current_workflow']) && !empty($_SESSION['current_workflow'])) {
            $workflow_name = $_SESSION['current_workflow'];
            error_log("Using workflow_name from session: '$workflow_name'");
        }
      
        elseif (!empty($entry_id)) {
            $stmt = $conn->prepare("SELECT workflow_name FROM data_entry WHERE entry_id = ?");
            $stmt->bind_param("i", $entry_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows > 0) {
                $row = $result->fetch_assoc();
                $workflow_name = $row['workflow_name'];
                error_log("Retrieved workflow_name from data_entry: '$workflow_name' for entry_id: $entry_id");
            }
            $stmt->close();
        }
        // Fallback 3: Gunakan component_name sebagai identifier
        else {
            $workflow_name = 'WORKFLOW_' . strtoupper($component_name);
            error_log("Using fallback workflow_name: '$workflow_name'");
        }
    }
    
    $config = parseIDGeneratorConfig($comp_option);
    $generated_id = '';
    
    try {
        switch (strtoupper($type)) {
            case 'TYPE=1':
            case 'TYPE=3':
                if (!$config['has_datetime']) {
                    error_log("Calling getNextCounterValue with workflow_name: '$workflow_name', component: '$component_name', scope: '{$config['scope']}'");
                    
                    $counter = getNextCounterValue($conn, $component_name, $type, $config, $entry_id, $workflow_name);
                    $number_part = str_pad($counter, $config['padding'], '0', STR_PAD_LEFT);
                    $generated_id = $config['prefix'] . $config['separator'] . $number_part;
                } else {
                    $datetime_str = formatDateTime($config['datetime_format']);
                    $generated_id = str_replace('DATETIMEFORMAT(' . $config['datetime_format'] . ')', $datetime_str, $config['prefix']);
                }
                break;
                
            case 'TYPE=2':
                $datetime_str = formatDateTime($config['datetime_format']);
                $generated_id = str_replace('DATETIMEFORMAT(' . $config['datetime_format'] . ')', $datetime_str, $config['prefix']);
                break;
                
            case 'TYPE=4':
                $datetime_str = formatDateTime($config['datetime_format']);
                $prefix_with_datetime = $config['prefix_parts'][0] . $datetime_str;
                $generated_id = $prefix_with_datetime;
                break;
                
            default:
                error_log("Unknown ID Generator type: $type");
                $counter = getNextCounterValue($conn, $component_name, 'DEFAULT', $config, $entry_id, $workflow_name);
                $generated_id = 'ID_' . str_pad($counter, 6, '0', STR_PAD_LEFT);
                break;
        }
        
      
        $generated_id = ltrim($generated_id, $config['separator']);
        
        error_log("Generated ID for $type (component: $component_name, workflow: $workflow_name): $generated_id (scope: {$config['scope']})");
        
    } catch (Exception $e) {
        error_log("Error generating ID for $type: " . $e->getMessage());
        $generated_id = 'ERR_' . time();
    }
    
    return $generated_id;
}


function formatDateTime($pattern) {
    $now = new DateTime();
    $formatted = '';
    
    try {
        switch (strtoupper($pattern)) {
            case 'YYYYMMDD-HHMMSS':
                $formatted = $now->format('Ymd-His');
                break;
            case 'YYYYMMDDHHMM':
                $formatted = $now->format('YmdHi');
                break;
            case 'YYYYMMDD':
                $formatted = $now->format('Ymd');
                break;
            case 'YYYYMM':
                $formatted = $now->format('Ym');
                break;
            case 'YYYY':
                $formatted = $now->format('Y');
                break;
            case 'HHMMSS':
                $formatted = $now->format('His');
                break;
            case 'HHMM':
                $formatted = $now->format('Hi');
                break;
            case 'DD-MM-YYYY':
                $formatted = $now->format('d-m-Y');
                break;
            case 'MM/DD/YYYY':
                $formatted = $now->format('m/d/Y');
                break;
            default:
                // Try to parse as PHP date format
                $formatted = $now->format($pattern);
                break;
        }
    } catch (Exception $e) {
        error_log("Error formatting datetime with pattern $pattern: " . $e->getMessage());
        $formatted = $now->format('YmdHis'); // fallback
    }
    
    return $formatted;
}


function getNextCounterValue($conn, $component_name, $generator_type, $config, $entry_id = null, $workflow_name = '') {
    try {
        $scope = $config['scope'] ?? 'LOCAL';
        $start_value = $config['start'] ?? 0;
        
        
        if ($scope === 'GLOBAL' && empty($workflow_name)) {
            error_log("WARNING: GLOBAL scope requires workflow_name, but it's empty. Using fallback.");
            $workflow_name = 'DEFAULT_WORKFLOW';
        }
        
        error_log("getNextCounterValue called - Scope: $scope, Workflow: '$workflow_name', Component: '$component_name', Start: $start_value");
        
        if ($scope === 'GLOBAL') {
       
            $last_value = getGlobalLastValue($conn, $component_name, $generator_type, $workflow_name);
            $next_value = max($last_value + 1, $start_value);
            
          
            updateGlobalCounter($conn, $workflow_name, $component_name, $next_value);
            
            error_log("GLOBAL counter - Last: $last_value, Next: $next_value, Start: $start_value");
            return $next_value;
            
        } else {
         
            $last_value = getLocalLastValue($conn, $component_name, $generator_type, $entry_id);
            $next_value = max($last_value + 1, $start_value);
            
            error_log("LOCAL counter - Last: $last_value, Next: $next_value, Start: $start_value");
            return $next_value;
        }
        
    } catch (Exception $e) {
        error_log("Error getting next counter value: " . $e->getMessage());
        return $start_value > 0 ? $start_value : 1;
    }
}


function updateGlobalCounter($conn, $workflow_name, $component_name, $new_value) {
    try {
        // VALIDASI PARAMETER
        if (empty($workflow_name)) {
            error_log("ERROR: updateGlobalCounter called with empty workflow_name");
            return false;
        }
        
        if (empty($component_name)) {
            error_log("ERROR: updateGlobalCounter called with empty component_name");
            return false;
        }
        
        if (!is_numeric($new_value) || $new_value < 0) {
            error_log("ERROR: updateGlobalCounter called with invalid new_value: $new_value");
            return false;
        }
        
        error_log("updateGlobalCounter called with: workflow='$workflow_name', component='$component_name', value=$new_value");
        
        // Insert or update global counter
        $stmt = $conn->prepare("
            INSERT INTO global_variables (workflow_name, component_name, id_number) 
            VALUES (?, ?, ?) 
            ON DUPLICATE KEY UPDATE 
                id_number = VALUES(id_number),
                updated_at = CURRENT_TIMESTAMP
        ");
        
        $stmt->bind_param("ssi", $workflow_name, $component_name, $new_value);
        
        if ($stmt->execute()) {
            error_log("SUCCESS: Updated global counter: {$workflow_name}.{$component_name} = {$new_value}");
            
          
            $verify_stmt = $conn->prepare("SELECT * FROM global_variables WHERE workflow_name = ? AND component_name = ?");
            $verify_stmt->bind_param("ss", $workflow_name, $component_name);
            $verify_stmt->execute();
            $result = $verify_stmt->get_result();
            
            if ($result->num_rows > 0) {
                $row = $result->fetch_assoc();
                error_log("VERIFIED: Database contains - ID: {$row['id']}, Workflow: '{$row['workflow_name']}', Component: '{$row['component_name']}', Number: {$row['id_number']}");
            } else {
                error_log("WARNING: Verification failed - no record found after insert/update");
            }
            $verify_stmt->close();
            
        } else {
            error_log("FAILED: Could not update global counter: " . $stmt->error);
        }
        
        $stmt->close();
        return true;
        
    } catch (Exception $e) {
        error_log("ERROR in updateGlobalCounter: " . $e->getMessage());
        return false;
    }
}


function getGlobalLastValue($conn, $component_name, $generator_type, $workflow_name = '') {
    try {
     
        if (empty($workflow_name)) {
            error_log("ERROR: getGlobalLastValue called with empty workflow_name for component: $component_name");
            return 0;
        }
        
        // Untuk SCOPE=GLOBAL, gunakan tabel global_variables
        $stmt = $conn->prepare("SELECT id_number FROM global_variables WHERE workflow_name = ? AND component_name = ?");
        $stmt->bind_param("ss", $workflow_name, $component_name);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $last_value = (int)$row['id_number'];
            error_log("Global Last Value from table for {$workflow_name}.{$component_name}: {$last_value}");
            $stmt->close();
            return $last_value;
        }
        
        $stmt->close();
        error_log("No global last value found for {$workflow_name}.{$component_name}, starting from 0");
        return 0;
        
    } catch (Exception $e) {
        error_log("Error getting global last value: " . $e->getMessage());
        return 0;
    }
}

function getLocalLastValue($conn, $component_name, $generator_type, $entry_id = null) {
    try {
        
        static $local_counters = [];
        
        $key = $component_name . '_' . $generator_type;
        
        if (!isset($local_counters[$key])) {
            $local_counters[$key] = 0;
        }
        
        return $local_counters[$key]++;
        
    } catch (Exception $e) {
        error_log("Error getting local last value: " . $e->getMessage());
        return 0;
    }
}

function extractNumericFromID($id_value) {
    if (empty($id_value)) {
        return 0;
    }
    
    try {
        // Pattern 1: ID dengan format "PREFIX-NUMBER" (misal: SEB-0005)
        if (preg_match('/^.*?(\d+)$/', $id_value, $matches)) {
            return (int)$matches[1];
        }
        
        // Pattern 2: ID pure numeric (misal: 000005)
        if (preg_match('/^\d+$/', $id_value)) {
            return (int)$id_value;
        }
        
        // Pattern 3: ID dengan datetime + number (misal: SEB-20241201-0003)
        if (preg_match('/(\d+)$/', $id_value, $matches)) {
            return (int)$matches[1];
        }
        
        // Fallback: extract all numbers and take the last/largest one
        preg_match_all('/\d+/', $id_value, $matches);
        if (!empty($matches[0])) {
            $numbers = array_map('intval', $matches[0]);
            return max($numbers);
        }
        
        return 0;
        
    } catch (Exception $e) {
        error_log("Error extracting numeric from ID '$id_value': " . $e->getMessage());
        return 0;
    }
}

function handleGetAvailableWorkflows($conn) {
    try {
        $user_groups = getCurrentUserGroups();
        
        if (empty($user_groups)) {
            echo json_encode(['success' => false, 'message' => 'User groups not found in session']);
            return;
        }
        
        $workflows = getAvailableWorkflowsForUser($conn, $user_groups);
        
        echo json_encode([
            'success' => true, 
            'workflows' => $workflows,
            'user_groups' => $user_groups // For debugging
        ]);
        
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Error getting available workflows: ' . $e->getMessage()]);
    }
}

function handleStartWorkflow($conn) {
    try {
        $workflow_name = $_POST['workflow_name'] ?? '';
        
        if (empty($workflow_name)) {
            echo json_encode(['success' => false, 'message' => 'Workflow name is required']);
            return;
        }
        
        // NEW: Check if user can start this workflow (must be StepID = 1)
        $user_groups = getCurrentUserGroups();
        if (!canUserAccessWorkflowStep($conn, $workflow_name, '1', $user_groups)) {
            echo json_encode(['success' => false, 'message' => 'You do not have permission to start this workflow']);
            return;
        }
        
        $started_at = date('Y-m-d H:i:s');
        $_SESSION['workflow_start_time'] = $started_at;
        $_SESSION['current_workflow'] = $workflow_name;
        
        echo json_encode([
            'success' => true, 
            'message' => 'Workflow started',
            'started_at' => $started_at
        ]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Error starting workflow: ' . $e->getMessage()]);
    }
}

function handleGetWorkflowComponents($conn) {
    try {
        $workflow_name = $_POST['workflow_name'] ?? '';
        $step_id = $_POST['step_id'] ?? '1';
        $entry_id = $_POST['entry_id'] ?? null;
        
        if (empty($workflow_name)) {
            echo json_encode(['success' => false, 'message' => 'Workflow name is required']);
            return;
        }
        
        $user_groups = getCurrentUserGroups();
        
        // Get previous step data if continuing workflow
        $previous_step_data = [];
        if ($entry_id && is_numeric($entry_id)) {
            $stmt_entry = $conn->prepare("SELECT step_id, status, workflow_name, total_steps FROM data_entry WHERE entry_id = ? LIMIT 1");
            $stmt_entry->bind_param("i", $entry_id);
            $stmt_entry->execute();
            $result_entry = $stmt_entry->get_result();
            
            if ($result_entry->num_rows > 0) {
                $entry_data = $result_entry->fetch_assoc();
                $completed_step = (int)$entry_data['step_id'];
                $total_steps = $entry_data['total_steps'];
                
                if ($entry_data['status'] === 'COMPLETED') {
                    echo json_encode(['success' => false, 'message' => 'This workflow is already completed']);
                    return;
                }
                
                if ($entry_data['status'] === 'IN_PROGRESS') {
                    $next_step = $completed_step + 1;
                    if ($next_step <= $total_steps) {
                        $step_id = (string)$next_step;
                        
                        if (!canUserAccessWorkflowStep($conn, $workflow_name, $step_id, $user_groups)) {
                            echo json_encode(['success' => false, 'message' => 'You do not have permission to access this step']);
                            return;
                        }
                    } else {
                        echo json_encode(['success' => false, 'message' => 'All steps completed']);
                        return;
                    }
                } else if ($entry_data['status'] === 'DRAFT') {
                    $step_id = $entry_data['step_id'];
                    
                    if (!canUserAccessWorkflowStep($conn, $workflow_name, $step_id, $user_groups)) {
                        echo json_encode(['success' => false, 'message' => 'You do not have permission to access this step']);
                        return;
                    }
                }
                
                
                $stmt_prev = $conn->prepare("
                    SELECT step_id, component_name, value 
                    FROM data_entry_values 
                    WHERE entry_id = ?
                    ORDER BY step_id, component_name
                ");
                $stmt_prev->bind_param("i", $entry_id);
                $stmt_prev->execute();
                $result_prev = $stmt_prev->get_result();
                
                while ($row_prev = $result_prev->fetch_assoc()) {
                    $previous_step_data[$row_prev['component_name']] = $row_prev['value'];
                }
                $stmt_prev->close();
                
                error_log("✅ Loaded previous step data: " . json_encode($previous_step_data));
            }
        } else {
            if ($step_id !== '1') {
                echo json_encode(['success' => false, 'message' => 'New workflows must start from Step 1']);
                return;
            }
            
            if (!canUserAccessWorkflowStep($conn, $workflow_name, '1', $user_groups)) {
                echo json_encode(['success' => false, 'message' => 'You do not have permission to start this workflow']);
                return;
            }
            
            $started_at = date('Y-m-d H:i:s');
            $_SESSION['workflow_start_time'] = $started_at;
            $_SESSION['current_workflow'] = $workflow_name;
        }
        
        $placeholders = str_repeat('?,', count($user_groups) - 1) . '?';
        $sql = "SELECT * FROM workflow_steps WHERE WorkFlowName = ? AND StepID = ? AND UserGroup IN ($placeholders) LIMIT 1";
        
        $stmt = $conn->prepare($sql);
        $params = array_merge([$workflow_name, $step_id], $user_groups);
        $types = 'ss' . str_repeat('s', count($user_groups));
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $components = extractWorkflowComponents($row);
            
           // AUTO-FILL VALUES FROM PREVIOUS STEPS
foreach ($components as &$component) {
    $comp_name = $component['name'];
    $comp_type = $component['type'];
    $comp_condition = $component['compcondition'] ?? '';
                
                // Handle DataListREF auto-fill
                if (in_array($comp_type, ['INPUTBOX', 'INPUTBOX_FULLLINE', 'INPUTBOX_HALFLINE'])) {
                    if (strpos($comp_condition, 'DataListREF') !== false) {
                        if (preg_match('/^DataListREF_([^_]+)_to_(RefValue#\d{2})$/i', $comp_condition, $matches)) {
                            $source_comp_name = trim($matches[1]);
                            $target_column = trim($matches[2]);
                            
                            // Get source value from previous steps
                            if (isset($previous_step_data[$source_comp_name])) {
                                $source_value = $previous_step_data[$source_comp_name];
                                
                                error_log("🔍 Auto-filling $comp_name: source=$source_comp_name, value='$source_value', target=$target_column");
                                
                                $ref_value = getRefValueFromDataList($conn, $workflow_name, $source_comp_name, $source_value, $target_column);
                                
                                if ($ref_value !== null) {
                                    $component['default_value'] = $ref_value;
                                    error_log("✅ Auto-filled $comp_name = '$ref_value'");
                                } else {
                                    error_log("⚠️ RefValue not found for $comp_name");
                                }
                            } else {
                                error_log("⚠️ Source component '$source_comp_name' not found in previous steps");
                            }
                        }
                    }
                }
                
                
                  // === NEW: Handle INPUT_IMAGE_DISPLAY auto-fill ===
    if ($comp_type === 'INPUT_IMAGE_DISPLAY' && !empty($comp_condition)) {
        $source_component = $comp_condition;
        
        if (isset($previous_step_data[$source_component])) {
            $image_value = $previous_step_data[$source_component];
            $component['default_value'] = $image_value;
            $component['image_paths'] = parseImagePaths($image_value);
            
            error_log("✅ INPUT_IMAGE_DISPLAY auto-filled: $comp_name from $source_component");
            error_log("   Image value: $image_value");
        } else {
            error_log("⚠️ Source component '$source_component' not found in previous steps for INPUT_IMAGE_DISPLAY: $comp_name");
        }
    }
    
    // Handle direct value propagation (same component name)
    if (isset($previous_step_data[$comp_name]) && !isset($component['default_value'])) {
        $component['default_value'] = $previous_step_data[$comp_name];
        error_log("✅ Propagated value for $comp_name = '{$previous_step_data[$comp_name]}'");
    }
}
unset($component);
            
            $step_info = [
                'step_id' => $step_id,
                'next_step_id' => $row['NextStepID'] ?? null,
                'total_steps' => calculateTotalSteps($conn, $workflow_name),
                'current_step_number' => (int)$step_id,
                'user_groups' => $user_groups
            ];
            
            $response = [
                'success' => true, 
                'components' => $components,
                'step_info' => $step_info,
                'previous_step_data' => $previous_step_data // For debugging
            ];
            
            if (!$entry_id) {
                $response['started_at'] = $started_at;
            }
            
            echo json_encode($response);
        } else {
            echo json_encode(['success' => false, 'message' => "No components found for workflow '$workflow_name' step '$step_id' or you don't have permission to access this step"]);
        }
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Error getting workflow components: ' . $e->getMessage()]);
    }
}

function handleGetNextWorkflowStep($conn) {
    try {
        $workflow_name = $_POST['workflow_name'] ?? '';
        $current_step = $_POST['current_step'] ?? '';
        
        if (empty($workflow_name) || empty($current_step)) {
            echo json_encode(['success' => false, 'message' => 'Workflow name and current step are required']);
            return;
        }
        
        $user_groups = getCurrentUserGroups();
        
        // Find the next step
        $placeholders = str_repeat('?,', count($user_groups) - 1) . '?';
        $stmt = $conn->prepare("SELECT * FROM workflow_steps WHERE WorkFlowName = ? AND StepID = ? AND UserGroup IN ($placeholders) LIMIT 1");
        $params = array_merge([$workflow_name, $current_step], $user_groups);
        $types = 'ss' . str_repeat('s', count($user_groups));
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $current_row = $result->fetch_assoc();
            $next_step_id = $current_row['NextStepID'] ?? '';
            
            // If there's a next step and it's different from current
            if (!empty($next_step_id) && $next_step_id !== $current_step) {
                // Check if user can access next step
                if (!canUserAccessWorkflowStep($conn, $workflow_name, $next_step_id, $user_groups)) {
                    echo json_encode(['success' => false, 'message' => 'You do not have permission to access the next step']);
                    return;
                }
                
                // Get next step components
                $stmt2 = $conn->prepare("SELECT * FROM workflow_steps WHERE WorkFlowName = ? AND StepID = ? AND UserGroup IN ($placeholders) LIMIT 1");
                $stmt2->bind_param($types, ...$params);
                $stmt2->execute();
                $result2 = $stmt2->get_result();
                
                if ($result2->num_rows > 0) {
                    $next_row = $result2->fetch_assoc();
                    $components = extractWorkflowComponents($next_row);
                    
                    $step_info = [
                        'step_id' => $next_row['StepID'] ?? $next_step_id,
                        'next_step_id' => $next_row['NextStepID'] ?? $next_step_id,
                        'total_steps' => calculateTotalSteps($conn, $workflow_name)
                    ];
                    
                    echo json_encode([
                        'success' => true,
                        'components' => $components,
                        'step_info' => $step_info
                    ]);
                    return;
                }
            }
        }
        
        // No next step found or no access
        echo json_encode(['success' => false, 'message' => 'No next step available or no permission']);
        
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Error getting next step: ' . $e->getMessage()]);
    }
}

function handleGetWorkflowByStep($conn) {
    try {
        $workflow_name = $_POST['workflow_name'] ?? '';
        $step_id = $_POST['step_id'] ?? '';
        
        if (empty($workflow_name) || empty($step_id)) {
            echo json_encode(['success' => false, 'message' => 'Workflow name and step ID are required']);
            return;
        }
        
        $user_groups = getCurrentUserGroups();
        
        // Check if user can access this step
        if (!canUserAccessWorkflowStep($conn, $workflow_name, $step_id, $user_groups)) {
            echo json_encode(['success' => false, 'message' => 'You do not have permission to access this step']);
            return;
        }
        
        $placeholders = str_repeat('?,', count($user_groups) - 1) . '?';
        $stmt = $conn->prepare("SELECT * FROM workflow_steps WHERE WorkFlowName = ? AND StepID = ? AND UserGroup IN ($placeholders) LIMIT 1");
        $params = array_merge([$workflow_name, $step_id], $user_groups);
        $types = 'ss' . str_repeat('s', count($user_groups));
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $components = extractWorkflowComponents($row);
            
            $step_info = [
                'step_id' => $row['StepID'] ?? $step_id,
                'next_step_id' => $row['NextStepID'] ?? $step_id,
                'total_steps' => calculateTotalSteps($conn, $workflow_name)
            ];
            
            echo json_encode([
                'success' => true, 
                'components' => $components,
                'step_info' => $step_info
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Step not found for this workflow or no permission']);
        }
        
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Error getting workflow by step: ' . $e->getMessage()]);
    }
}

function handleGetInProgressWorkflows($conn) {
    try {
        $user_groups = getCurrentUserGroups();
        $workflows = getInProgressWorkflows($conn, $user_groups);
        echo json_encode(['success' => true, 'workflows' => $workflows]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Error getting in-progress workflows: ' . $e->getMessage()]);
    }
}

function handleGetPendingWorkflows($conn) {
    try {
        $workflows = getPendingWorkflows($conn);
        echo json_encode(['success' => true, 'workflows' => $workflows]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Error getting pending workflows: ' . $e->getMessage()]);
    }
}


function handleSubmitWorkflow($conn) {
    try {
        error_log("Submit workflow called with POST data: " . print_r($_POST, true));
        
        $workflow_name = $_POST['workflow_name'] ?? '';
        $workflow_data_json = $_POST['workflow_data'] ?? '';
        $user_status = $_POST['status'] ?? 'PENDING';
        $current_step_id = $_POST['step_id'] ?? '1';
        $entry_id = $_POST['entry_id'] ?? null;
        $total_steps = $_POST['total_steps'] ?? null;
        
        $started_at = $_SESSION['workflow_start_time'] ?? $_POST['started_at'] ?? null;
        
        if (empty($workflow_name) || empty($workflow_data_json)) {
            echo json_encode(['success' => false, 'message' => 'Workflow name and data are required']);
            return;
        }
        
        // Check user permission
        $user_groups = getCurrentUserGroups();
        if (!canUserAccessWorkflowStep($conn, $workflow_name, $current_step_id, $user_groups)) {
            echo json_encode(['success' => false, 'message' => 'You do not have permission to submit this step']);
            return;
        }
        
        $workflow_data = json_decode($workflow_data_json, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            echo json_encode(['success' => false, 'message' => 'Invalid workflow data format: ' . json_last_error_msg()]);
            return;
        }

        foreach ($workflow_data as $key => $value) {
            if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', $value)) {
                $workflow_data[$key] = str_replace('T', ' ', $value);
                error_log("Normalized datetime for $key: {$workflow_data[$key]}");
            }
        }
        
        $placeholders = str_repeat('?,', count($user_groups) - 1) . '?';
        $sql = "SELECT * FROM workflow_steps WHERE WorkFlowName = ? AND StepID = ? AND UserGroup IN ($placeholders) LIMIT 1";
        
        $stmt = $conn->prepare($sql);
        $params = array_merge([$workflow_name, $current_step_id], $user_groups);
        $types = 'ss' . str_repeat('s', count($user_groups));
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $components = [];
        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $components = extractWorkflowComponents($row);
        }
        $stmt->close();

        // Normalize checkbox values BEFORE validation and processing
foreach ($workflow_data as $key => $value) {
    // Cari component info untuk cek apakah ini checkbox
    $is_checkbox = false;
    foreach ($components as $comp) {
        if ($comp['name'] === $key && $comp['type'] === 'INPUT_CHECKBOX') {
            $is_checkbox = true;
            break;
        }
    }
    
    if ($is_checkbox) {
        // Convert ke "TICK" atau blank sesuai permintaan Mr Yeo
        if (in_array($value, ['true', '1', 1, 'TICK', true, 'on'], true)) {
            $workflow_data[$key] = 'TICK';
        } else {
            $workflow_data[$key] = ''; // Blank untuk uncheckeds
        }
        error_log("Checkbox normalized (BEFORE processing): $key = '" . $workflow_data[$key] . "'");
    }
}
        
        // Validate for all statuses except DRAFT
        if ($user_status !== 'DRAFT') {
            $validation_errors = validateWorkflowData($conn, $workflow_name, $current_step_id, $workflow_data);
            if (!empty($validation_errors)) {
                echo json_encode([
                    'success' => false, 
                    'message' => 'Validation failed: ' . implode('; ', $validation_errors),
                    'validation_errors' => $validation_errors
                ]);
                return;
            }
        }
        
        
        $total_steps = $total_steps ?: calculateTotalSteps($conn, $workflow_name);
        $current_step_number = (int)$current_step_id;
        
        // Get NextStepID from database
        $placeholders = str_repeat('?,', count($user_groups) - 1) . '?';
        $stmt = $conn->prepare("SELECT NextStepID FROM workflow_steps WHERE WorkFlowName = ? AND StepID = ? AND UserGroup IN ($placeholders) LIMIT 1");
        $params = array_merge([$workflow_name, $current_step_id], $user_groups);
        $types = 'ss' . str_repeat('s', count($user_groups));
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $next_step_from_db = null;
        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $next_step_from_db = $row['NextStepID'] ?? null;
        }
        $stmt->close();
        
        error_log("Current Step: $current_step_id, NextStepID from DB: " . ($next_step_from_db ?? 'NULL'));
        
        // Determine status based on NextStepID value
        if ($user_status === 'DRAFT') {
            $actual_status = 'DRAFT';
            $step_to_save = $current_step_id;
            $has_next_step = ($current_step_number < $total_steps);
            $next_step_id = $has_next_step ? (string)($current_step_number + 1) : null;
        } else {
            // Check if this is the last step
            $is_last_step = false;
            
            if (empty($next_step_from_db) || 
                strtoupper(trim($next_step_from_db)) === 'CLOSE' || 
                $next_step_from_db === $current_step_id) {
                $is_last_step = true;
            }
            
            // Also check if current step number >= total steps
            if ($current_step_number >= $total_steps) {
                $is_last_step = true;
            }
            
            if ($is_last_step) {
                $actual_status = 'COMPLETED';
                $step_to_save = $current_step_id;
                $has_next_step = false;
                $next_step_id = null;
                error_log("✅ Workflow COMPLETED - NextStepID: '$next_step_from_db', Current: $current_step_number, Total: $total_steps");
            } else {
                $actual_status = 'IN_PROGRESS';
                $step_to_save = $current_step_id;
                $has_next_step = true;
                // Use NextStepID from database if available, otherwise increment
                $next_step_id = !empty($next_step_from_db) && is_numeric($next_step_from_db) 
                    ? $next_step_from_db 
                    : (string)($current_step_number + 1);
                error_log("⏳ Workflow IN_PROGRESS - Next Step: $next_step_id");
            }
        }
        
        $result = saveWorkflowData($conn, $entry_id, $workflow_name, $step_to_save, $workflow_data_json, 
                                  $actual_status, $workflow_data, $total_steps, $started_at, $current_step_id);
        
        if ($result['success']) {
            $response = [
                'success' => true, 
                'message' => getCorrectStatusMessage($actual_status, $current_step_number, $total_steps),
                'entry_id' => $result['entry_id'],
                'status' => $actual_status,
                'completed_step_id' => $current_step_id,
                'next_step_id' => $next_step_id,
                'has_next_step' => $has_next_step,
                'current_step_number' => $current_step_number,
                'next_step_number' => $has_next_step ? ($current_step_number + 1) : null,
                'total_steps' => $total_steps,
                'started_at' => $started_at,
                'submitted_at' => date('Y-m-d H:i:s'),
                'validation_passed' => true,
                'next_step_from_db' => $next_step_from_db // For debugging
            ];
            
            echo json_encode($response);
        } else {
            echo json_encode(['success' => false, 'message' => 'Error saving workflow: ' . $result['error']]);
        }
        
    } catch (Exception $e) {
        error_log("Error in handleSubmitWorkflow: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Error processing request: ' . $e->getMessage()]);
    }
}

function isLastStep($conn, $workflow_name, $current_step_id, $user_groups = null) {
    try {
        if (empty($user_groups)) {
            $user_groups = getCurrentUserGroups();
        }
        
        $placeholders = str_repeat('?,', count($user_groups) - 1) . '?';
        $stmt = $conn->prepare("SELECT NextStepID FROM workflow_steps WHERE WorkFlowName = ? AND StepID = ? AND UserGroup IN ($placeholders) LIMIT 1");
        $params = array_merge([$workflow_name, $current_step_id], $user_groups);
        $types = 'ss' . str_repeat('s', count($user_groups));
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $next_step = $row['NextStepID'] ?? '';
            
            // Last step if: NextStepID is empty, "CLOSE", or same as current
            if (empty($next_step) || 
                strtoupper(trim($next_step)) === 'CLOSE' || 
                $next_step === $current_step_id) {
                return true;
            }
        }
        
        return false;
        
    } catch (Exception $e) {
        error_log("Error checking if last step: " . $e->getMessage());
        return false;
    }
}

function getCorrectStatusMessage($status, $current_step, $total_steps) {
    switch ($status) {
        case 'DRAFT':
            return "Step $current_step saved as draft";
        case 'IN_PROGRESS':
            $next_step = $current_step + 1;
            return "Step $current_step completed! Moving to Step $next_step...";
        case 'COMPLETED':
            return "Step $current_step completed! All workflow steps finished!";
        default:
            return 'Workflow submitted';
    }
}

function getNextStepId($conn, $workflow_name, $current_step_id) {
    try {
        // For simple numeric steps, just increment
        if (is_numeric($current_step_id)) {
            return (string)((int)$current_step_id + 1);
        }
        
        // For complex step IDs, check NextStepID in database
        $stmt = $conn->prepare("SELECT NextStepID FROM workflow_steps WHERE WorkFlowName = ? AND StepID = ? LIMIT 1");
        $stmt->bind_param("ss", $workflow_name, $current_step_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            return $row['NextStepID'] ?? null;
        }
        
        return null;
        
    } catch (Exception $e) {
        error_log("Error getting next step ID: " . $e->getMessage());
        return null;
    }
}

function handleDeleteWorkflow($conn) {
    try {
        $entry_id = $_POST['entry_id'] ?? '';
        
        if (empty($entry_id) || !is_numeric($entry_id)) {
            echo json_encode(['success' => false, 'message' => 'Valid Entry ID is required']);
            return;
        }
        
        $conn->begin_transaction();
        
        // First get file paths to delete physical files
        $stmt_files = $conn->prepare("SELECT value FROM data_entry_values WHERE entry_id = ? AND value LIKE 'uploads/%'");
        $stmt_files->bind_param("i", $entry_id);
        $stmt_files->execute();
        $result_files = $stmt_files->get_result();
        
        $files_to_delete = [];
        while ($row = $result_files->fetch_assoc()) {
            $file_path = $row['value'];
            if (file_exists($file_path)) {
                $files_to_delete[] = $file_path;
            }
        }
        
        $stmt1 = $conn->prepare("DELETE FROM data_entry_values WHERE entry_id = ?");
        $stmt1->bind_param("i", $entry_id);
        $stmt1->execute();
        
        $stmt2 = $conn->prepare("DELETE FROM data_entry WHERE entry_id = ?");
        $stmt2->bind_param("i", $entry_id);
        $stmt2->execute();
        
        if ($stmt2->affected_rows > 0) {
            $conn->commit();
            
            // Delete physical files after successful database deletion
            foreach ($files_to_delete as $file_path) {
                if (file_exists($file_path)) {
                    unlink($file_path);
                    error_log("Deleted file: $file_path");
                }
            }
            
            echo json_encode(['success' => true, 'message' => 'Workflow deleted successfully']);
        } else {
            $conn->rollback();
            echo json_encode(['success' => false, 'message' => 'Workflow not found']);
        }
        
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => 'Error deleting workflow: ' . $e->getMessage()]);
    }
}

function handleGetWorkflowData($conn) {
    try {
        $entry_id = $_POST['entry_id'] ?? '';
        
        if (empty($entry_id) || !is_numeric($entry_id)) {
            echo json_encode(['success' => false, 'message' => 'Valid Entry ID is required']);
            return;
        }
        
        $stmt = $conn->prepare("
            SELECT dev.component_name, dev.value, dev.created_by, dev.created_at, dev.step_id,
                   de.workflow_name, de.status, de.step_id as current_step_id, de.started_at, de.total_steps
            FROM data_entry_values dev
            JOIN data_entry de ON dev.entry_id = de.entry_id
            WHERE dev.entry_id = ?
            ORDER BY dev.step_id, dev.component_name
        ");
        $stmt->bind_param("i", $entry_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $workflow_data = [];
        $workflow_info = [];
        $steps_data = [];
        
        while ($row = $result->fetch_assoc()) {
            $step_id = $row['step_id'];
            
            // Group by step_id
            if (!isset($steps_data[$step_id])) {
                $steps_data[$step_id] = [];
            }
            
            $steps_data[$step_id][$row['component_name']] = [
                'value' => $row['value'],
                'created_by' => $row['created_by'],
                'created_at' => $row['created_at']
            ];
            
            // Also keep flat structure for backward compatibility
            $workflow_data[$row['component_name']] = [
                'value' => $row['value'],
                'created_by' => $row['created_by'],
                'created_at' => $row['created_at'],
                'step_id' => $step_id
            ];
            
            $workflow_info = [
                'workflow_name' => $row['workflow_name'],
                'status' => $row['status'],
                'step_id' => $row['current_step_id'],
                'started_at' => $row['started_at'],
                'total_steps' => $row['total_steps']
            ];
        }
        
        if (empty($workflow_data)) {
            echo json_encode(['success' => false, 'message' => 'No workflow data found']);
            return;
        }
        
        echo json_encode([
            'success' => true, 
            'workflow_data' => $workflow_data,
            'steps_data' => $steps_data, // Data grouped by step
            'workflow_info' => $workflow_info
        ]);
        
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Error retrieving workflow data: ' . $e->getMessage()]);
    }
}

function getInProgressWorkflows($conn, $user_groups = null) {
    try {
        if (empty($user_groups)) {
            $user_groups = getCurrentUserGroups();
        }
        
        if (empty($user_groups)) {
            return [];
        }
        
        $sql = "SELECT entry_id, workflow_name, step_id, status, created_at, total_steps 
                FROM data_entry 
                WHERE status = 'IN_PROGRESS'
                ORDER BY created_at DESC";
        
        $stmt = $conn->prepare($sql);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $workflows = [];
        while ($row = $result->fetch_assoc()) {
            $completed_step = (int)$row['step_id'];
            $next_step = $completed_step + 1;
            $total_steps = $row['total_steps'] ?: 1;
            
            // Only show if there's actually a next step to work on
            if ($next_step <= $total_steps) {
                // FIXED: Check multiple UserGroups for next step access
                $next_step_str = (string)$next_step;
                if (canUserAccessWorkflowStep($conn, $row['workflow_name'], $next_step_str, $user_groups)) {
                    $workflows[] = [
                        'entry_id' => $row['entry_id'],
                        'workflow_name' => $row['workflow_name'],
                        'current_step' => $next_step,
                        'completed_step' => $completed_step,
                        'total_steps' => $total_steps,
                        'step_id' => $row['step_id'],
                        'status' => $row['status'],
                        'created_at' => $row['created_at'],
                        'progress_text' => "Ready for Step $next_step (Step $completed_step completed)"
                    ];
                }
            }
        }
        
        return $workflows;
        
    } catch (Exception $e) {
        error_log("Error getting in-progress workflows: " . $e->getMessage());
        return [];
    }
}

function getPendingWorkflows($conn, $user_id = null) {
    try {
        $sql = "SELECT entry_id, workflow_name, step_id, status, created_at, total_steps 
                FROM data_entry 
                WHERE status IN ('PENDING', 'DRAFT')";
        
        if ($user_id && !empty($user_id)) {
            // Add user filter if you have user tracking
            // $sql .= " AND created_by = ?";
        }
        
        $sql .= " ORDER BY created_at DESC";
        
        $stmt = $conn->prepare($sql);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $workflows = [];
        while ($row = $result->fetch_assoc()) {
            $workflows[] = [
                'entry_id' => $row['entry_id'],
                'workflow_name' => $row['workflow_name'],
                'step_id' => $row['step_id'],
                'status' => $row['status'],
                'created_at' => $row['created_at'],
                'total_steps' => $row['total_steps'] ?: 1
            ];
        }
        
        return $workflows;
        
    } catch (Exception $e) {
        error_log("Error getting pending workflows: " . $e->getMessage());
        return [];
    }
}

// NEW: File upload functions for image handling
function generateUniqueFilename($original_extension = 'jpg') {
    $timestamp = time();
    $random = mt_rand(1000, 9999);
    $user_id = getCurrentUserId();
    return "{$user_id}_{$timestamp}_{$random}.{$original_extension}";
}


function saveBase64Image($base64_data, $workflow_name, $component_name, $entry_id = null) {
    try {
        // Validate base64 format
        if (!preg_match('/^data:image\/(jpeg|jpg|png|gif|webp);base64,(.+)$/i', $base64_data, $matches)) {
            error_log("Invalid base64 image format for component: $component_name");
            return false;
        }
        
        $image_type = strtolower($matches[1]);
        $image_data = base64_decode($matches[2]);
        
        if ($image_data === false) {
            error_log("Failed to decode base64 image for component: $component_name");
            return false;
        }
        
        // Validate file size (max 10MB)
        if (strlen($image_data) > 10 * 1024 * 1024) {
            error_log("Image too large for component: $component_name");
            return false;
        }
        
        // Create safe workflow folder name
        $safe_workflow_name = preg_replace('/[^a-zA-Z0-9_-]/', '_', $workflow_name);
        $workflow_folder = "uploads/images/workflows/" . $safe_workflow_name;
        
        
        if (!file_exists($workflow_folder)) {
            if (!mkdir($workflow_folder, 0755, true)) {
                error_log("Failed to create upload directory: $workflow_folder");
                return false;
            }
        }
        
        // Generate unique filename
        $extension = ($image_type === 'jpeg') ? 'jpg' : $image_type;
        $filename = generateUniqueFilename($extension);
        $file_path = $workflow_folder . '/' . $filename;
        
        // Ensure file doesn't already exist
        $counter = 1;
        $base_path = $file_path;
        while (file_exists($file_path)) {
            $path_info = pathinfo($base_path);
            $file_path = $path_info['dirname'] . '/' . $path_info['filename'] . "_$counter." . $path_info['extension'];
            $counter++;
        }
        
        // Save file
        if (file_put_contents($file_path, $image_data) === false) {
            error_log("Failed to save image file: $file_path");
            return false;
        }
        
        // Set proper permissions
        chmod($file_path, 0644);
        
        error_log("Successfully saved image: $file_path for component: $component_name");
        return $file_path;
        
    } catch (Exception $e) {
        error_log("Error saving base64 image for $component_name: " . $e->getMessage());
        return false;
    }
}


function processFileUploads($workflow_data, $workflow_name, $entry_id, $components, $current_workflow_name = '') {
    global $conn; // penting untuk akses database
    $processed_data = $workflow_data;
    
    // Debug log: workflow_name yang diterima
    error_log("processFileUploads called with workflow_name: '$workflow_name', current_workflow_name: '$current_workflow_name', entry_id: $entry_id");

   
    if (empty($workflow_name) && !empty($entry_id)) {
        $stmt = $conn->prepare("SELECT workflow_name FROM data_entry WHERE entry_id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $entry_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result && $result->num_rows > 0) {
                $row = $result->fetch_assoc();
                $workflow_name = $row['workflow_name'];
                error_log("Retrieved workflow_name from data_entry in processFileUploads: '$workflow_name'");
            }
            $stmt->close();
        }
    }
    
 
    $final_workflow_name = '';
    if (!empty($current_workflow_name)) {
        $final_workflow_name = $current_workflow_name;
    } elseif (!empty($workflow_name)) {
        $final_workflow_name = $workflow_name;
    } else {
        $final_workflow_name = 'DEFAULT_WORKFLOW';
    }
    
    error_log("Final workflow_name for processing: '$final_workflow_name'");
    
    foreach ($workflow_data as $component_name => $value) {
       
        if (empty($value)) {
            continue;
        }
        
    
        $component_info = null;
        foreach ($components as $comp) {
            if ($comp['name'] === $component_name) {
                $component_info = $comp;
                break;
            }
        }
        
        // Process INPUT_CAMERA (existing code)
        if ($component_info && $component_info['type'] === 'INPUT_CAMERA') {
            $camera_mode = strtoupper(trim($component_info['compcondition'] ?? 'SINGLE'));
            
            if ($camera_mode === 'MULTIPLE') {
                $images = [];
                if (is_string($value)) {
                    $decoded = json_decode($value, true);
                    $images = is_array($decoded) ? $decoded : [$value];
                } else if (is_array($value)) {
                    $images = $value;
                } else {
                    $images = [$value];
                }
                
                $saved_paths = [];
                foreach ($images as $image_data) {
                    if (empty($image_data)) continue;
                    
                    if (preg_match('/^data:image\/(jpeg|jpg|png|gif|webp);base64,/', $image_data)) {
                        $saved_path = saveBase64Image($image_data, $final_workflow_name, $component_name, $entry_id);
                        if ($saved_path) {
                            $saved_paths[] = $saved_path;
                        } else {
                            error_log("Failed to save base64 image for component: $component_name");
                        }
                    } else if (preg_match('/^uploads\//', $image_data)) {
                        $saved_paths[] = $image_data;
                    }
                }
                $processed_data[$component_name] = json_encode($saved_paths);
                
            } else { // SINGLE mode
                if (preg_match('/^data:image\/(jpeg|jpg|png|gif|webp);base64,/', $value)) {
                    $saved_path = saveBase64Image($value, $final_workflow_name, $component_name, $entry_id);
                    if ($saved_path) {
                        $processed_data[$component_name] = $saved_path;
                    } else {
                        error_log("Failed to save base64 image for component: $component_name");
                        $processed_data[$component_name] = $value;
                    }
                } else if (preg_match('/^uploads\//', $value)) {
                    $processed_data[$component_name] = $value;
                } else {
                    $processed_data[$component_name] = $value;
                }
            }
        }
        
        if ($component_info && $component_info['type'] === 'INPUT_IDGENERATOR') {
            $generator_type = $component_info['compcondition'] ?? 'TYPE=1';
            $comp_option    = $component_info['option'] ?? '';
            
            error_log("Processing ID Generator - Component: $component_name, Final Workflow: '$final_workflow_name', Entry ID: $entry_id, Type: $generator_type");
            
           
            if (empty($value) || $value === 'AUTO_GENERATE') {
                $generated_id = generateIDByType($generator_type, $comp_option, $entry_id, $component_name, $conn, $final_workflow_name);
                
               
                $unique_id = ensureUniqueID($conn, $component_name, $generated_id, $final_workflow_name, $entry_id);
                $processed_data[$component_name] = $unique_id;
                
                error_log("Auto-generated ID for {$component_name} in workflow '{$final_workflow_name}': {$unique_id}");
            } else {
                $processed_data[$component_name] = $value;
            }
        }
    }
    
    return $processed_data;
}


function handleGenerateIDPreview($conn) {
    try {
        $component_name = $_POST['component_name'] ?? '';
        $generator_type = $_POST['generator_type'] ?? 'TYPE=1';
        $comp_option = $_POST['comp_option'] ?? '';
        $workflow_name = $_POST['workflow_name'] ?? '';
        
       
        if (empty($workflow_name)) {
            // Prioritas 1: Dari session
            if (isset($_SESSION['current_workflow']) && !empty($_SESSION['current_workflow'])) {
                $workflow_name = $_SESSION['current_workflow'];
                error_log("Using workflow_name from session: '$workflow_name'");
            }
   
            elseif (isset($_POST['current_workflow']) && !empty($_POST['current_workflow'])) {
                $workflow_name = $_POST['current_workflow'];
                error_log("Using workflow_name from POST current_workflow: '$workflow_name'");
            }
            // Fallback: Default
            else {
                $workflow_name = 'PREVIEW_WORKFLOW';
                error_log("Using fallback workflow_name: '$workflow_name'");
            }
        }
        
        if (empty($component_name) || empty($generator_type)) {
            echo json_encode(['success' => false, 'message' => 'Parameter tidak lengkap']);
            return;
        }
        
        error_log("handleGenerateIDPreview called with workflow_name: '$workflow_name', component: '$component_name'");
        
       
        $preview_id = generateIDByType($generator_type, $comp_option, null, $component_name, $conn, $workflow_name);
        
       
        $config = parseIDGeneratorConfig($comp_option);
        
        // Get global/local context info
        $context_info = [];
        if ($config['scope'] === 'GLOBAL') {
            $last_global = getGlobalLastValue($conn, $component_name, $generator_type, $workflow_name);
            $context_info['last_global_value'] = $last_global;
            $context_info['next_number'] = $last_global + 1;
        }
        
        echo json_encode([
            'success' => true,
            'preview_id' => $preview_id,
            'generator_type' => $generator_type,
            'config' => $config,
            'context_info' => $context_info,
            'workflow_name_used' => $workflow_name, // Debug info
            'message' => "ID preview berhasil dibuat (Scope: {$config['scope']})",
            'timestamp' => date('Y-m-d H:i:s')
        ]);
        
    } catch (Exception $e) {
        error_log("Error generating ID preview: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
    }
}


function validateIDUniqueness($conn, $component_name, $generated_id, $workflow_name, $exclude_entry_id = null) {
    try {
        $sql = "SELECT COUNT(*) as count FROM data_entry_values dev
                JOIN data_entry de ON dev.entry_id = de.entry_id
                WHERE dev.component_name = ? AND dev.value = ? AND de.workflow_name = ?";
        
        $params = [$component_name, $generated_id, $workflow_name];
        $types = 'sss';
        
        if ($exclude_entry_id) {
            $sql .= " AND dev.entry_id != ?";
            $params[] = $exclude_entry_id;
            $types .= 'i';
        }
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $count = $result->fetch_assoc()['count'];
        return $count == 0; 
        
    } catch (Exception $e) {
        error_log("Error checking ID uniqueness: " . $e->getMessage());
        return true; 
    }
}


function ensureUniqueID($conn, $component_name, $base_id, $workflow_name, $exclude_entry_id = null) {
    $unique_id = $base_id;
    $counter = 1;
    
    while (!validateIDUniqueness($conn, $component_name, $unique_id, $workflow_name, $exclude_entry_id)) {
      
        $unique_id = $base_id . '_' . str_pad($counter, 3, '0', STR_PAD_LEFT);
        $counter++;
        
        // Prevent infinite loop
        if ($counter > 999) {
            $unique_id = $base_id . '_' . time();
            break;
        }
    }
    
    if ($unique_id !== $base_id) {
        error_log("ID collision resolved: $base_id -> $unique_id");
    }
    
    return $unique_id;
}


function generateBarcodeInputHTML($component) {
    $component_name = $component['name'];
    $component_title = $component['title'];
    $barcode_format = $component['barcode_format'];
    $is_mandatory = $component['mandatory'] ? 'required' : '';
    $placeholder = $component['placeholder'] ?? 'Scan atau ketik barcode';
    
    $html = "
    <div class='barcode-input-container' data-component='$component_name'>
        <label for='$component_name'>$component_title " . ($component['mandatory'] ? '*' : '') . "</label>
        
        <!-- Input field untuk hasil scan atau input manual -->
        <div class='input-group'>
            <input type='text' 
                   id='$component_name' 
                   name='$component_name' 
                   placeholder='$placeholder'
                   class='form-control barcode-input' 
                   $is_mandatory
                   data-barcode-format='$barcode_format'>
            
            <button type='button' 
                    class='btn btn-primary scan-button' 
                    id='{$component_name}_scan_btn'
                    onclick='startBarcodeScanner(\"$component_name\", \"$barcode_format\")'>
                📱 Scan
            </button>
        </div>
        
        <!-- Area untuk preview kamera -->
        <div id='{$component_name}_camera_preview' class='camera-preview' style='display: none;'>
            <video id='{$component_name}_video' autoplay playsinline></video>
            <div class='scanner-overlay'>
                <div class='scanner-line'></div>
            </div>
            <div class='scanner-controls'>
                <button type='button' onclick='stopBarcodeScanner(\"$component_name\")'>Cancel</button>
                <button type='button' onclick='toggleFlashlight(\"$component_name\")'>Flash</button>
            </div>
        </div>
        
        <!-- Status scanning -->
        <div id='{$component_name}_status' class='scanner-status'></div>
    </div>
    ";
    
    return $html;
}


function saveWorkflowData($conn, $entry_id, $workflow_name, $step_id, $entry_data, $status, $workflow_data, $total_steps, $start_time, $current_step_id) {
    $conn->begin_transaction();
    
    try {
        $created_by = getCurrentUserId();
        $started_at = ($status !== 'DRAFT' && !empty($start_time)) ? validateDateTime($start_time) : null;
        $now = date('Y-m-d H:i:s'); // Current timestamp

      
        foreach ($workflow_data as $key => $value) {
            if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', $value)) {
                $workflow_data[$key] = str_replace('T', ' ', $value);
                error_log("Normalized datetime in saveWorkflowData for $key: {$workflow_data[$key]}");
            }
        }

        error_log("saveWorkflowData called with workflow_name: '$workflow_name', entry_id: $entry_id");
        
        // Get component definitions to process images
        $user_groups = getCurrentUserGroups();
        $placeholders = str_repeat('?,', count($user_groups) - 1) . '?';
        $sql_comp = "SELECT * FROM workflow_steps 
                     WHERE WorkFlowName = ? AND StepID = ? AND UserGroup IN ($placeholders) LIMIT 1";
        
        $stmt_comp = $conn->prepare($sql_comp);
        $params_comp = array_merge([$workflow_name, $current_step_id], $user_groups);
        $types_comp = 'ss' . str_repeat('s', count($user_groups));
        $stmt_comp->bind_param($types_comp, ...$params_comp);
        $stmt_comp->execute();
        $result_comp = $stmt_comp->get_result();
        
        $components = [];
        if ($result_comp->num_rows > 0) {
            $row = $result_comp->fetch_assoc();
            $components = extractWorkflowComponents($row);
        }
        $stmt_comp->close();

        // Process INPUT_TABLE (initial cleanup before upload)
        foreach ($workflow_data as $component_name => $value) {
            $component_info = null;
            foreach ($components as $comp) {
                if ($comp['name'] === $component_name) {
                    $component_info = $comp;
                    break;
                }
            }

            // Process INPUT_TABLE
            if ($component_info && $component_info['type'] === 'INPUT_TABLE') {
                $table_data = is_array($value) ? $value : json_decode($value, true);
                
                if (is_array($table_data)) {
                    // Check ALLOW_NOTES setting
                    $allow_notes = isset($component_info['allow_notes']) ? filter_var($component_info['allow_notes'], FILTER_VALIDATE_BOOLEAN) : false;

                    // Remove notes if not allowed
                    if (!$allow_notes) {
                        if (isset($table_data['notes'])) {
                            unset($table_data['notes']);
                            error_log("Removed notes field from $component_name (ALLOW_NOTES=false)");
                        } elseif (is_array($table_data) && isset($table_data[0]) && is_array($table_data[0])) {
                            foreach ($table_data as &$row) {
                                if (isset($row['notes'])) {
                                    unset($row['notes']);
                                }
                            }
                            unset($row);
                            error_log("Removed notes field from table rows in $component_name (ALLOW_NOTES=false)");
                        }
                    }

                    // Convert to JSON string for storage
                    $workflow_data[$component_name] = json_encode($table_data);
                }
            }
        }

        // Process file uploads
        error_log("Calling processFileUploads with workflow_name: '$workflow_name'");
        $processed_workflow_data = processFileUploads($workflow_data, $workflow_name, $entry_id, $components, $workflow_name);

        // New improved INPUT_TABLE handling
        foreach ($processed_workflow_data as $component_name => $value) {
            $component_info = null;
            foreach ($components as $comp) {
                if ($comp['name'] === $component_name) {
                    $component_info = $comp;
                    break;
                }
            }

            // Process INPUT_TABLE
            if ($component_info && $component_info['type'] === 'INPUT_TABLE') {
                $table_data = is_array($value) ? $value : json_decode($value, true);
                
                if (is_array($table_data)) {
                    // Check ALLOW_NOTES setting
                    $allow_notes = isset($component_info['allow_notes']) ? 
                                  filter_var($component_info['allow_notes'], FILTER_VALIDATE_BOOLEAN) : false;

                    // Remove notes if not allowed
                    if (!$allow_notes) {
                        if (isset($table_data['notes'])) {
                            unset($table_data['notes']);
                            error_log("Removed notes field from $component_name (ALLOW_NOTES=false)");
                        }
                    }

                    // Validate cell data format
                    foreach ($table_data as $key => $val) {
                        if ($key === 'notes') continue; // Skip notes validation
                        
                        // Must be R{num}_C{num} format
                        if (!preg_match('/^R\d+_C\d+$/', $key)) {
                            error_log("⚠️ Invalid table cell key: $key");
                            unset($table_data[$key]);
                        }
                    }

                    // Convert back to JSON string for storage
                    $processed_workflow_data[$component_name] = json_encode($table_data);
                    
                    error_log("✅ INPUT_TABLE processed: $component_name, Cells: " . count($table_data));
                }
            }
        }

        // Ensure unique IDs
        foreach ($processed_workflow_data as $component_name => $value) {
            $component_info = null;
            foreach ($components as $comp) {
                if ($comp['name'] === $component_name) {
                    $component_info = $comp;
                    break;
                }
            }
            
            if ($component_info && $component_info['type'] === 'INPUT_IDGENERATOR' && !empty($value)) {
                $unique_id = ensureUniqueID($conn, $component_name, $value, $workflow_name, $entry_id);
                if ($unique_id !== $value) {
                    $processed_workflow_data[$component_name] = $unique_id;
                    error_log("Updated ID for uniqueness in workflow '$workflow_name': {$component_name} = {$unique_id}");
                }
            }
        }


        // Debug: Log nilai checkbox sebelum disimpan
foreach ($processed_workflow_data as $comp_name => $comp_value) {
    $is_checkbox = false;
    foreach ($components as $comp) {
        if ($comp['name'] === $comp_name && $comp['type'] === 'INPUT_CHECKBOX') {
            $is_checkbox = true;
            break;
        }
    }
    
    if ($is_checkbox) {
        error_log("💾 FINAL VALUE before DB save - $comp_name: '" . $comp_value . "' (length: " . strlen($comp_value) . ")");
        
        // VALIDASI: Pastikan hanya "TICK" atau blank
        if ($comp_value !== 'TICK' && $comp_value !== '') {
            error_log("⚠️ WARNING: Invalid checkbox value detected! Component: $comp_name, Value: '$comp_value'");
            // Force correct value
            $processed_workflow_data[$comp_name] = ($comp_value ? 'TICK' : '');
            error_log("   → Corrected to: '" . $processed_workflow_data[$comp_name] . "'");
        }
    }
}
        // Update entry_data with processed data
        $entry_data = json_encode($processed_workflow_data);
        
        if ($entry_id && is_numeric($entry_id)) {
            // Update existing entry
            if ($status === 'DRAFT') {
                $stmt = $conn->prepare("UPDATE data_entry SET entry_data = ?, status = ?, step_id = ?, total_steps = ?, updated_at = NOW() WHERE entry_id = ?");
                $stmt->bind_param("sssii", $entry_data, $status, $step_id, $total_steps, $entry_id);
            } else {
                $stmt = $conn->prepare("UPDATE data_entry SET entry_data = ?, status = ?, step_id = ?, started_at = COALESCE(started_at, ?), total_steps = ?, updated_at = NOW() WHERE entry_id = ?");
                $stmt->bind_param("ssssii", $entry_data, $status, $step_id, $started_at, $total_steps, $entry_id);
            }
            
            if (!$stmt->execute()) {
                throw new Exception("Failed to update entry: " . $stmt->error);
            }
            
            // Only delete values for current step
            $stmt_delete = $conn->prepare("DELETE FROM data_entry_values WHERE entry_id = ? AND step_id = ?");
            $stmt_delete->bind_param("is", $entry_id, $current_step_id);
            $stmt_delete->execute();
        } else {
            // Insert new entry
            $stmt = $conn->prepare("INSERT INTO data_entry (workflow_name, step_id, entry_data, status, started_at, total_steps, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("sssssis", $workflow_name, $step_id, $entry_data, $status, $started_at, $total_steps, $now);
            
            if (!$stmt->execute()) {
                throw new Exception("Failed to insert entry: " . $stmt->error);
            }
            
            $entry_id = $conn->insert_id;
        }

        // Insert or Update individual component values
        if (!empty($processed_workflow_data) && is_array($processed_workflow_data)) {
            $stmt_check = $conn->prepare("SELECT COUNT(*) as count FROM data_entry_values WHERE entry_id = ? AND step_id = ?");
            $stmt_check->bind_param("is", $entry_id, $current_step_id);
            $stmt_check->execute();
            $result_check = $stmt_check->get_result();
            $is_update = ($result_check->fetch_assoc()['count'] > 0);
            $stmt_check->close();
            
            if ($is_update) {
                $stmt_values = $conn->prepare("
                    INSERT INTO data_entry_values (entry_id, step_id, component_name, value, created_by, created_at, updated_at) 
                    VALUES (?, ?, ?, ?, ?, ?, ?) 
                    ON DUPLICATE KEY UPDATE 
                        value = VALUES(value), 
                        updated_at = VALUES(updated_at)
                ");
            } else {
                $stmt_values = $conn->prepare("
                    INSERT INTO data_entry_values (entry_id, step_id, component_name, value, created_by, created_at, updated_at) 
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
            }
            
            foreach ($processed_workflow_data as $component_name => $value) {
                if (is_array($value)) $value = json_encode($value);
                $value = (string)$value;
                
                $stmt_values->bind_param("issssss", $entry_id, $current_step_id, $component_name, $value, $created_by, $now, $now);
                
                if (!$stmt_values->execute()) {
                    throw new Exception("Failed to save value for $component_name in step $current_step_id: " . $stmt_values->error);
                }
            }
            
            if (isset($stmt_values)) {
                $stmt_values->close();
            }
        }

        $conn->commit();
        return ['success' => true, 'entry_id' => $entry_id];
        
    } catch (Exception $e) {
        $conn->rollback();
        error_log("Error saving workflow data: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}


function validateCameraData($component_name, $value, $camera_mode = 'SINGLE') {
    $errors = [];
    
    if (empty($value)) {
        return $errors; // Let mandatory validation handle this
    }
    
    $camera_mode = strtoupper(trim($camera_mode));
    
    if ($camera_mode === 'MULTIPLE') {
        // Validate multiple images
        $images = [];
        
        if (is_string($value)) {
            // Try to decode JSON
            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $images = $decoded;
            } else {
                // Single string value
                $images = [$value];
            }
        } else if (is_array($value)) {
            $images = $value;
        } else {
            $errors[] = "$component_name must contain valid image data";
            return $errors;
        }
        
        if (empty($images)) {
            $errors[] = "$component_name requires at least one image";
            return $errors;
        }
        
        // Validate each image
        foreach ($images as $index => $image) {
            $image_num = $index + 1;
            
            if (empty($image)) {
                $errors[] = "$component_name image $image_num cannot be empty";
                continue;
            }
            
            // Check if base64 or file path
            if (!preg_match('/^data:image\/(jpeg|jpg|png|gif|webp);base64,/', $image) && 
                !preg_match('/^uploads\/images\/workflows\/.*\.(jpg|jpeg|png|gif|webp)$/i', $image)) {
                $errors[] = "$component_name image $image_num must be a valid image (base64 or file path)";
            }
        }
        
    } else {
        // SINGLE mode validation
        if (is_array($value)) {
            $image = isset($value[0]) ? $value[0] : '';
        } else {
            $image = $value;
        }
        
        if (empty($image)) {
            return $errors; // Empty handled by mandatory validation
        }
        
        // Validate single image
        if (!preg_match('/^data:image\/(jpeg|jpg|png|gif|webp);base64,/', $image) && 
            !preg_match('/^uploads\/images\/workflows\/.*\.(jpg|jpeg|png|gif|webp)$/i', $image)) {
            $errors[] = "$component_name must be a valid image (base64 or file path)";
        }
    }
    
    return $errors;
}


function cleanupOrphanFiles($conn) {
    try {
        $upload_dir = 'uploads/images/workflows/';
        
        if (!is_dir($upload_dir)) {
            return;
        }
        
        // Get all file paths from database
        $stmt = $conn->prepare("SELECT DISTINCT value FROM data_entry_values WHERE value LIKE 'uploads/%'");
        $stmt->execute();
        $result = $stmt->get_result();
        
        $db_files = [];
        while ($row = $result->fetch_assoc()) {
            $value = $row['value'];
            
            // Handle JSON arrays
            if (substr($value, 0, 1) === '[') {
                $paths = json_decode($value, true);
                if (is_array($paths)) {
                    $db_files = array_merge($db_files, $paths);
                }
            } else {
                $db_files[] = $value;
            }
        }
        
        // Scan upload directory
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($upload_dir));
        
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $file_path = str_replace('\\', '/', $file->getPathname());
                
                // If file not in database, delete it
                if (!in_array($file_path, $db_files)) {
                    // Check if file is older than 1 hour (to avoid deleting recently uploaded files)
                    if (time() - filemtime($file_path) > 3600) {
                        unlink($file_path);
                        error_log("Deleted orphan file: $file_path");
                    }
                }
            }
        }
        
    } catch (Exception $e) {
        error_log("Error cleaning up orphan files: " . $e->getMessage());
    }
}


function getEntryImages($conn, $entry_id) {
    try {
        $stmt = $conn->prepare("
            SELECT component_name, value, step_id
            FROM data_entry_values 
            WHERE entry_id = ? AND value LIKE 'uploads/%'
            ORDER BY step_id, component_name
        ");
        $stmt->bind_param("i", $entry_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $images = [];
        while ($row = $result->fetch_assoc()) {
            $value = $row['value'];
            $step_id = $row['step_id'];
            $component_name = $row['component_name'];
            
            // Handle JSON arrays
            if (substr($value, 0, 1) === '[') {
                $paths = json_decode($value, true);
                if (is_array($paths)) {
                    foreach ($paths as $index => $path) {
                        $images[] = [
                            'component_name' => $component_name,
                            'step_id' => $step_id,
                            'file_path' => $path,
                            'url' => getImageUrl($path),
                            'index' => $index
                        ];
                    }
                }
            } else {
                // Single file
                $images[] = [
                    'component_name' => $component_name,
                    'step_id' => $step_id,
                    'file_path' => $value,
                    'url' => getImageUrl($value),
                    'index' => 0
                ];
            }
        }
        
        return $images;
        
    } catch (Exception $e) {
        error_log("Error getting entry images: " . $e->getMessage());
        return [];
    }
}


function formatFileSize($bytes) {
    if ($bytes >= 1073741824) {
        return number_format($bytes / 1073741824, 2) . ' GB';
    } elseif ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    } elseif ($bytes >= 1024) {
        return number_format($bytes / 1024, 2) . ' KB';
    } else {
        return $bytes . ' bytes';
    }
}


function debugCameraSubmission($workflow_data, $components) {
    $debug_info = [];
    
    foreach ($workflow_data as $component_name => $value) {
        $component_info = null;
        foreach ($components as $comp) {
            if ($comp['name'] === $component_name) {
                $component_info = $comp;
                break;
            }
        }
        
        if ($component_info && $component_info['type'] === 'INPUT_CAMERA') {
            $debug_info[$component_name] = [
                'type' => $component_info['type'],
                'camera_mode' => $component_info['compcondition'] ?? 'SINGLE',
                'value_type' => gettype($value),
                'value_length' => is_string($value) ? strlen($value) : 'N/A',
                'is_base64' => is_string($value) ? preg_match('/^data:image\/', $value) : false,
                'is_file_path' => is_string($value) ? preg_match('/^uploads\//', $value) : false,
                'is_array' => is_array($value),
                'array_count' => is_array($value) ? count($value) : 'N/A'
            ];
        }
    }
    
    error_log("Camera submission debug: " . print_r($debug_info, true));
    return $debug_info;
}


function debugBarcodeSubmission($workflow_data, $components) {
    $debug_info = [];
    
    foreach ($workflow_data as $component_name => $value) {
        $component_info = null;
        foreach ($components as $comp) {
            if ($comp['name'] === $component_name) {
                $component_info = $comp;
                break;
            }
        }
        
        if ($component_info && $component_info['type'] === 'INPUT_BARCODE') {
            $debug_info[$component_name] = [
                'type' => $component_info['type'],
                'barcode_format' => $component_info['compcondition'] ?? 'AUTO',
                'value_type' => gettype($value),
                'value_length' => is_string($value) ? strlen($value) : 'N/A',
                'value' => $value
            ];
        }
    }
    
    error_log("Barcode submission debug: " . print_r($debug_info, true));
    return $debug_info;
}

function parseCameraValue($value, $camera_mode = 'SINGLE') {
    if (empty($value)) {
        return null;
    }
    
    if (strtoupper($camera_mode) === 'MULTIPLE') {
        // Handle multiple images
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            return is_array($decoded) ? $decoded : [$value];
        }
        return is_array($value) ? $value : [$value];
    } else {
        // Handle single image
        if (is_array($value)) {
            return isset($value[0]) ? $value[0] : '';
        }
        return $value;
    }
}

// FIXED: Updated to handle file paths properly
function formatCameraValueForSaving($value, $camera_mode = 'SINGLE') {
    if (empty($value)) {
        return '';
    }
    
    if (strtoupper($camera_mode) === 'MULTIPLE') {
        // Always save multiple images as JSON array
        if (is_array($value)) {
            return json_encode($value);
        } else {
            // Single value, wrap in array
            return json_encode([$value]);
        }
    } else {
        // Single mode - save as string
        if (is_array($value)) {
            return isset($value[0]) ? $value[0] : '';
        }
        return $value;
    }
}

// NEW: Function to get image URL for display
function getImageUrl($file_path) {
    // Convert file path to web-accessible URL
    if (preg_match('/^uploads\//', $file_path)) {
        return $file_path; // Return as-is for web access
    }
    return $file_path;
}

// NEW: Function to clean up old image files
function cleanupOldImages($conn, $entry_id, $step_id) {
    try {
        // Get old file paths before deletion
        $stmt = $conn->prepare("SELECT value FROM data_entry_values WHERE entry_id = ? AND step_id = ? AND value LIKE 'uploads/%'");
        $stmt->bind_param("is", $entry_id, $step_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        while ($row = $result->fetch_assoc()) {
            $file_path = $row['value'];
            
            // Handle JSON arrays of file paths
            if (substr($file_path, 0, 1) === '[') {
                $paths = json_decode($file_path, true);
                if (is_array($paths)) {
                    foreach ($paths as $path) {
                        if (file_exists($path)) {
                            unlink($path);
                            error_log("Deleted old file: $path");
                        }
                    }
                }
            } else {
                // Single file path
                if (file_exists($file_path)) {
                    unlink($file_path);
                    error_log("Deleted old file: $file_path");
                }
            }
        }
    } catch (Exception $e) {
        error_log("Error cleaning up old images: " . $e->getMessage());
    }
}

function handleToggleCheckbox($conn) {
    try {
        $component_name = $_POST['component_name'] ?? '';
        $current_value = $_POST['current_value'] ?? '';
        
        if (empty($component_name)) {
            echo json_encode(['success' => false, 'message' => 'Component name required']);
            return;
        }
        
        // Toggle: jika "TICK" maka kosongkan, jika kosong/lainnya maka "TICK"
        $new_value = (trim($current_value) === 'TICK') ? '' : 'TICK';
        
        echo json_encode([
            'success' => true,
            'new_value' => $new_value,
            'display_value' => ($new_value === 'TICK') ? '✓' : '✗',
            'is_checked' => ($new_value === 'TICK'),
            'component_name' => $component_name
        ]);
        
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
    }
}

// NEW: Debug function to check submit issues
function debugSubmitIssues() {
    $debug_info = [
        'session_status' => session_status(),
        'session_data' => $_SESSION ?? [],
        'post_data' => $_POST ?? [],
        'request_method' => $_SERVER['REQUEST_METHOD'] ?? '',
        'content_type' => $_SERVER['CONTENT_TYPE'] ?? '',
        'php_errors' => error_get_last()
    ];
    
    error_log("Submit Debug Info: " . print_r($debug_info, true));
    return $debug_info;
}


function handleStartOCR($conn) {
    try {
        // Get request parameters
        $component_name = $_POST['component_name'] ?? '';
        $machine_type = $_POST['machine_type'] ?? 'MachineParameter1';
        $workflow_name = $_POST['workflow_name'] ?? '';
        $timestamp = $_POST['timestamp'] ?? date('Y-m-d H:i:s');
        
        // Validate required parameters
        if (empty($component_name)) {
            echo json_encode([
                'success' => false,
                'message' => 'Component name is required'
            ]);
            return;
        }
        
        // Log the OCR request
        error_log("OCR Request received:");
        error_log("  - Component: $component_name");
        error_log("  - Machine Type: $machine_type");
        error_log("  - Workflow: $workflow_name");
        error_log("  - Timestamp: $timestamp");
        
        
        // For now: Return dummy response
        $dummy_result = generateDummyOCRResult($machine_type);
        
        echo json_encode([
            'success' => true,
            'message' => 'OCR request received (dummy response)',
            'ocr_result' => $dummy_result,
            'machine_type' => $machine_type,
            'timestamp' => $timestamp,
            'debug' => [
                'component' => $component_name,
                'workflow' => $workflow_name,
                'note' => 'This is a dummy response. Real OCR integration will be implemented next.',
                'next_steps' => [
                    '1. Integrate with Arahma OCR API',
                    '2. Send machine screenshot to Arahma',
                    '3. Receive parameter data from Arahma',
                    '4. Map data to form fields'
                ]
            ]
        ]);
        
    } catch (Exception $e) {
        error_log("Error in handleStartOCR: " . $e->getMessage());
        echo json_encode([
            'success' => false,
            'message' => 'OCR request failed: ' . $e->getMessage()
        ]);
    }
}

/**
 * Generate dummy OCR result for testing
 * Replace this with real Arahma OCR API call
 */
function generateDummyOCRResult($machine_type) {
    // Simulate different responses based on machine type
    $dummy_data = [
        'MachineParameter1' => "TEMP:85°C|PRESSURE:120PSI|SPEED:1500RPM|STATUS:OK",
        'MachineParameter2' => "VOLTAGE:220V|CURRENT:15A|POWER:3.3KW|FREQ:50HZ",
        'MachineParameter3' => "FLOW:350L/MIN|TEMP:72°C|LEVEL:85%|MODE:AUTO"
    ];
    
    return $dummy_data[$machine_type] ?? "MACHINE:ONLINE|TIME:" . date('H:i:s');
}

/**
 * Call Arahma OCR API (To be implemented)
 * This function will be implemented when Arahma provides API details
 */
function callArahmaOCR($machine_type) {
  
    
    return null; // Placeholder
}

/**
 * Parse Arahma OCR response (To be implemented)
 */
function parseArahmaResponse($response) {
    
    
    return null; // Placeholder
}


?>

