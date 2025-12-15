<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

// Get user data from session with null checks
$user_id = $_SESSION['user_id'];
$username = $_SESSION['username'] ?? 'Unknown User';
$email = $_SESSION['email'] ?? 'No email provided';

// FIXED: Handle multiple user groups properly
$user_groups = $_SESSION['user_groups'] ?? $_SESSION['UserGroups'] ?? [];

// Handle different formats of user_groups
if (is_string($user_groups)) {
    // If stored as comma-separated string, convert to array
    $user_groups = array_map('trim', explode(',', $user_groups));
} elseif (!is_array($user_groups)) {
    $user_groups = [];
}

// Get primary group for backward compatibility
$user_group = $_SESSION['primary_group'] ?? $_SESSION['user_group'] ?? $_SESSION['UserGroup'] ?? null;

// If no user_groups array but have single group, create array
if (empty($user_groups) && !empty($user_group)) {
    $user_groups = [$user_group];
}

// If still empty, set default
if (empty($user_groups)) {
    $user_groups = ['No group assigned'];
    $user_group = 'No group assigned';
} else {
    // Set primary group to first group if not set
    if (empty($user_group)) {
        $user_group = $user_groups[0];
    }
}

// FIXED: Create display string for all user groups
$user_groups_display = implode(', ', $user_groups);

// Include the backend functions
include_once 'workflow_form.php';

$conn = new mysqli("localhost", "root", "", "sanwa_intec");
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// FIXED: Get available workflows using the updated function
$available_workflows = [];
$available_workflows_data = [];

try {
    if (!in_array('No group assigned', $user_groups)) {
        // Use the dynamic function with proper array parameter
        $available_workflows_data = getAvailableWorkflowsForUser($conn, $user_groups, [
            'step_filter' => '1',
            'group_workflows' => true,
            'include_metadata' => false
        ]);
        
        // Extract workflow names for dropdown
        foreach ($available_workflows_data as $workflow_data) {
            if (isset($workflow_data['workflow_name'])) {
                $available_workflows[] = $workflow_data['workflow_name'];
            }
        }
    }
} catch (Exception $e) {
    error_log("Error fetching available workflows: " . $e->getMessage());
    $available_workflows = [];
    $available_workflows_data = [];
}

// FIXED: Fetch in-progress workflows with proper user groups
$inProgressWorkflows = [];
try {
    $inProgressWorkflows = getInProgressWorkflows($conn, $user_groups);
} catch (Exception $e) {
    error_log("Error fetching in-progress workflows: " . $e->getMessage());
    $inProgressWorkflows = [];
}

// FIXED: Fetch pending workflows (this function may need user_id parameter)
$pendingWorkflows = [];
try {
    $pendingWorkflows = getPendingWorkflows($conn, $user_id);
} catch (Exception $e) {
    error_log("Error fetching pending workflows: " . $e->getMessage());
    $pendingWorkflows = [];
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="dist/img/logo.png" type="image/png">
    <title>Workflow Step - Digital Form Workflow</title>
     <link rel="stylesheet" href="style.css">
    <!-- HTML5 QR Code Library -->
    <script src="dist/js/html5-qrcode.min.js"></script>
</head>

<body>
    <div class="container">
       <div class="header">
    <div class="brand">
        <img src="dist/img/logo-dfw.png" alt="Logo" class="logo">
        <h1>Digital Form Workflow</h1>
    </div>

    <div class="user-info">
        <div class="user-details">
            <strong>Welcome, <?php echo htmlspecialchars($username); ?>!</strong><br>
            Email: <?php echo htmlspecialchars($email); ?><br>
            Groups: <?php echo htmlspecialchars($user_groups_display); ?><br>
            <small>UserID: <?php echo htmlspecialchars($user_id); ?></small>
        </div>
        <button class="logout-btn" onclick="logout()">Logout</button>
    </div>
</div>
        <div class="workflow-container">
            <div class="error-message" id="errorMessage"></div>
            <div class="success-message" id="successMessage"></div>

            <!-- Step Indicator (only show when workflow is active) -->
            <div class="step-indicator" id="stepIndicator" style="display: none;">
                <!-- Steps will be dynamically generated here -->
            </div>

            <!-- New Workflow Section -->
            <?php if (!empty($available_workflows)): ?>
                <button class="initial-button" id="initialStartButton" onclick="showWorkflowSelection()">
                    START NEW WORKFLOW
                </button>

                <div class="workflow-selection" id="workflowSelection">
                    <div class="workflow-count">
                        <?php echo count($available_workflows); ?> workflow(s) available for groups: <strong><?php echo htmlspecialchars($user_groups_display); ?></strong>
                        <br><small>Only workflows starting with Step 1 are shown here</small>
                    </div>
                    
                    <div class="form-group">
                        <label for="workflowSelect">Select Workflow:</label>
                        <select id="workflowSelect" name="workflow" onchange="selectWorkflow(this.value)">
                            <option value="" disabled selected>-- Choose a workflow --</option>
                            <?php foreach ($available_workflows as $workflow): ?>
                                <option value="<?php echo htmlspecialchars($workflow); ?>">
                                    <?php echo htmlspecialchars($workflow); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="workflow-form" id="workflowForm">
                    <h2 id="workflowTitle">Workflow Form</h2>
                    <div id="formContainer"></div>
                    
                    <div class="btn-row">
                        <button class="btn btn-submit" onclick="submitWorkflow('SUBMIT')">Submit Step</button>
                        <button class="btn btn-draft" onclick="submitWorkflow('DRAFT')">Save as Draft</button>
                        <button class="btn btn-cancel" onclick="cancelWorkflow()">Cancel</button>
                    </div>
                </div>
            <?php else: ?>
                <div class="no-workflows">
                    <p><strong>No workflows available for your groups</strong></p>
                    <p>Your current groups: <strong><?php echo htmlspecialchars($user_groups_display); ?></strong></p>
                    <p>You can only start workflows that your groups are authorized for Step 1.</p>
                </div>
            <?php endif; ?>
        </div>

        <!-- Workflows in Progress - ONLY SHOW ON MAIN DASHBOARD -->
        <div class="section" id="progressSection">
            <div class="section-header">
                <h3>Workflows in Progress</h3>
                <button class="refresh-btn" onclick="refreshWorkflows('progress')">
                    <span>🔄</span> Refresh
                </button>
            </div>
            <div id="progressWorkflows">
                <?php if (count($inProgressWorkflows) > 0): ?>
                    <?php foreach ($inProgressWorkflows as $workflow): ?>
                        <div class="workflow-item" onclick="continueWorkflow(<?= $workflow['entry_id'] ?>)">
                            <div class="workflow-title"><?= htmlspecialchars($workflow['workflow_name']) ?></div>
                            <div class="workflow-progress">
                                <div class="progress-header">
                                    <span>Step <?= $workflow['current_step'] ?> of <?= $workflow['total_steps'] ?></span>
                                    <span class="workflow-status status-progress">In Progress</span>
                                </div>
                                <div class="progress-bar">
                                    <div class="progress-fill" style="width: <?= ($workflow['current_step']/$workflow['total_steps'])*100 ?>%"></div>
                                </div>
                                <div class="workflow-info">
                                    Started: <?= date('M d, Y H:i', strtotime($workflow['created_at'])) ?><br>
                                    <?= htmlspecialchars($workflow['progress_text']) ?><br>
                                    <small><strong>Your Role:</strong> Next step handler</small>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="no-workflows">
                        <p>No workflows currently in progress for your role</p>
                        <small>Only workflows where your group <strong><?php echo htmlspecialchars($user_group); ?></strong> is authorized for the next step are shown</small>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Workflows Pending - ONLY SHOW ON MAIN DASHBOARD -->
        <div class="section" id="pendingSection">
            <div class="section-header">
                <h3>Workflows Pending to Start</h3>
                <button class="refresh-btn" onclick="refreshWorkflows('pending')">
                    <span>🔄</span> Refresh
                </button>
            </div>
            <div id="pendingWorkflows">
                <?php if (count($pendingWorkflows) > 0): ?>
                    <?php foreach ($pendingWorkflows as $workflow): ?>
                        <div class="workflow-item" onclick="startPendingWorkflow(<?= $workflow['entry_id'] ?>)">
                            <div class="workflow-title"><?= htmlspecialchars($workflow['workflow_name']) ?></div>
                            <div class="workflow-details">
                                <div class="workflow-info">
                                    Created: <?= date('M d, Y H:i', strtotime($workflow['created_at'])) ?><br>
                                    Step: <?= htmlspecialchars($workflow['step_id']) ?>
                                </div>
                                <span class="workflow-status status-<?= strtolower($workflow['status']) ?>">
                                    <?= ucfirst($workflow['status']) ?>
                                </span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="no-workflows">
                        <p>No workflows pending to start</p>
                        <small>Only workflows where you have appropriate permissions are shown</small>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
   <script>

    
(function() {
    const checkboxStyles = document.createElement('style');
    checkboxStyles.id = 'checkbox-styles';
    checkboxStyles.textContent = `
        @keyframes tickAppear {
            0% {
                opacity: 0;
                transform: scale(0.5) rotate(-45deg);
            }
            50% {
                transform: scale(1.1) rotate(0deg);
            }
            100% {
                opacity: 1;
                transform: scale(1) rotate(0deg);
            }
        }

        .checkbox-row:hover .checkbox-box {
            border-color: #000 !important;
            box-shadow: 0 4px 8px rgba(0,0,0,0.2) !important;
        }

        .checkbox-container-group {
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            border-radius: 8px;
            overflow: hidden;
        }

        .checkbox-row:last-child {
            border-bottom: none !important;
        }

        /* ============================== */
        /*      FIX UKURAN CHECKBOX       */
        /* ============================== */
        .checkbox-box {
            width: 40px !important;
            height: 40px !important;
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            border-radius: 8px !important;
            position: relative !important;
        }

        /* ============================== */
        /*      FIX UKURAN ICON ✔          */
        /* ============================== */
        .checkbox-box svg {
            width: 5px !important;
            height: 5px !important;
            stroke-width: 3px !important;
            animation: tickAppear 0.2s ease-out;
        }
    `;
    document.head.appendChild(checkboxStyles);
})();


   function processQRCodeData(rawData, delimiter, dataIndexes, joinSeparator = ' ') {
    if (!delimiter && (!dataIndexes || dataIndexes.length === 0)) {
        return rawData.trim();
    }
    
    let processedData = rawData.trim();
    
    if (delimiter && processedData.includes(delimiter)) {
        const parts = processedData.split(delimiter);
        
        if (dataIndexes && dataIndexes.length > 0) {
            const selectedParts = [];
            dataIndexes.forEach(index => {
                const zeroBasedIndex = index - 1;
                if (zeroBasedIndex >= 0 && parts[zeroBasedIndex]) {
                    selectedParts.push(parts[zeroBasedIndex].trim());
                }
            });
        
            processedData = selectedParts.length > 0 ? selectedParts.join(joinSeparator) : parts[0]?.trim() || processedData;
        } else {
        
            processedData = parts.map(p => p.trim()).join(joinSeparator);
        }
    }
    
    return processedData.trim();
}


function debugQRProcessing(componentName, rawData, delimiter, dataIndexes, processedData) {
    console.log('QR Processing Debug:', {
        component: componentName,
        raw_data: rawData,
        delimiter: delimiter,
        data_indexes: dataIndexes,
        processed_data: processedData,
        processing_applied: processedData !== rawData
    });
}
        // ==================== MULTI-STEP WORKFLOW FUNCTIONS ====================

        // Global variables for multi-step workflow
        let workflowStartTime = null;
        let currentWorkflowData = {};
        let isWorkflowStarted = false;
        let selectedWorkflow = '';
        let workflowComponents = [];
        let currentStep = 1;
        let totalSteps = 1;
        let workflowEntryId = null;
        let isExistingWorkflow = false;
        let currentStepId = '1';
        let nextStepId = '1';
         // FIXED: Pass all user groups to JavaScript
        let userGroups = <?php echo json_encode($user_groups); ?>;
        let userGroupsDisplay = '<?php echo htmlspecialchars($user_groups_display); ?>';

         // Update existing variables
        let userGroup = userGroupsDisplay; // For backward compatibility

        // ✅ ADD THESE NEW VARIABLES:
let selectedMachineId = null;      // ← TAMBAHKAN INI
let selectedProductId = null;       // ← TAMBAHKAN INI
let selectedProductName = null;     // ← TAMBAHKAN INI (untuk PartName)
       
document.addEventListener('DOMContentLoaded', function() {
    if (!document.getElementById('validation-error-styles')) {
        // Tambahkan di bagian DOMContentLoaded (sekitar baris 322)
const spinnerStyles = document.createElement('style');
spinnerStyles.textContent = `
    @keyframes spin {
        0% { transform: rotate(0deg); }
        100% { transform: rotate(360deg); }
    }
`;


document.addEventListener('DOMContentLoaded', function() {
    console.log('Multi-Step Digital Form Workflow initialized');
    console.log('User Groups:', userGroups);
    
    // ✅ NEW: Add checkbox value watcher for debugging
    setInterval(() => {
        const checkboxes = document.querySelectorAll('input[data-type="checkbox"]');
        if (checkboxes.length > 0) {
            const checkboxStates = {};
            checkboxes.forEach(cb => {
                const compName = cb.getAttribute('data-component-name');
                checkboxStates[compName] = cb.value;
            });
            console.log('📊 Current checkbox states:', checkboxStates);
        }
    }, 5000); // Log every 5 seconds
});

document.head.appendChild(spinnerStyles);
        const styleElement = document.createElement('style');
        styleElement.id = 'validation-error-styles';
        styleElement.textContent = `
            .field-error-highlight {
                border: 2px solid #dc3545 !important;
                background-color: #fff5f5 !important;
                animation: shake 0.3s ease-in-out;
            }
            @keyframes shake {
                0%, 100% { transform: translateX(0); }
                25% { transform: translateX(-5px); }
                75% { transform: translateX(5px); }
            }
            .bottom-error-message {
                margin: 20px 0;
                padding: 15px;
                background-color: #f8d7da;
                border: 1px solid #f5c6cb;
                border-radius: 4px;
                color: #721c24;
                animation: fadeInUp 0.4s ease-out;
            }
            @keyframes fadeInUp {
                from { opacity: 0; transform: translateY(20px); }
                to { opacity: 1; transform: translateY(0); }
            }
            .bottom-error-message strong {
                font-size: 16px;
                display: block;
                margin-bottom: 10px;
            }
            .bottom-error-message ul {
                margin: 0;
                padding-left: 20px;
            }
        `;
        document.head.appendChild(styleElement);
    }
});

let qrScannersMap = new Map(); 
let scannerStates = new Map();

const QR_SCANNER_STATES = {
    IDLE: 'idle',
    STARTING: 'starting', 
    RUNNING: 'running',
    STOPPING: 'stopping',
    ERROR: 'error'
};

// Set scanner state
function setQRScannerState(componentIndex, state, message = null) {
    scannerStates.set(componentIndex, { state, message, timestamp: Date.now() });
    console.log(`QR Scanner ${componentIndex}: ${state}`, message);
    
    let statusText = '';
    switch (state) {
        case QR_SCANNER_STATES.IDLE:
            statusText = 'Scanner ready - Press button to start';
            break;
        case QR_SCANNER_STATES.STARTING:
            statusText = 'Opening camera...';
            break;
        case QR_SCANNER_STATES.RUNNING:
            statusText = 'Scanner active - Point at QR Code';
            break;
        case QR_SCANNER_STATES.STOPPING:
            statusText = 'Closing camera...';
            break;
        case QR_SCANNER_STATES.ERROR:
            statusText = `Error: ${message || 'An error occurred'}`;
            break;
    }

    
    updateScannerStatus(componentIndex, statusText);
}

// Get current scanner state
function getQRScannerState(componentIndex) {
    const stateInfo = scannerStates.get(componentIndex);
    return stateInfo ? stateInfo.state : QR_SCANNER_STATES.IDLE;
}


function refreshAvailableWorkflows() {
    // Check if elements exist before proceeding
    const workflowSelect = document.getElementById('workflowSelect');
    if (!workflowSelect) {
        console.warn('Workflow select element not found, skipping refresh');
        return;
    }
    
    fetch('workflow_form.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'action=get_available_workflows'
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            updateWorkflowDropdown(data.workflows);
        } else {
            showMessage('Error refreshing workflows: ' + data.message, 'error');
        }
    })
    .catch(error => {
        showMessage('Error refreshing workflows: ' + error.message, 'error');
        console.error('Error:', error);
    });
}


function processBarcodeWithBackend(componentName, scannedData) {
    if (!selectedWorkflow || !currentStepId) {
        return Promise.reject(new Error('No active workflow'));
    }
    
    return fetch('workflow_form.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: new URLSearchParams({
            action: 'process_barcode_scan',
            scanned_data: scannedData,
            component_name: componentName,
            workflow_name: selectedWorkflow,
            step_id: currentStepId
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            return {
                raw_data: data.raw_data,
                display_data: data.display_data,
                qr_processed: data.qr_processed,
                config_used: data.config_used
            };
        } else {
            throw new Error(data.message);
        }
    });
}


function setBarcodeValue(componentName, rawData, displayData) {
    const input = document.querySelector(`input[name="${componentName}"]`);
    if (input) {
     
        input.value = displayData;
        
        // Store raw data untuk backend dan currentWorkflowData
        input.setAttribute('data-raw-value', rawData);
        input.setAttribute('data-is-barcode', 'true');
        
     
        currentWorkflowData[componentName] = rawData;
    }
}


function getFormData() {
    const formData = {};
    const inputs = document.querySelectorAll('input, select, textarea');
    
    inputs.forEach(input => {
        if (input.name) {
            // For barcode inputs, use raw data
            if (input.hasAttribute('data-raw-value') && input.hasAttribute('data-is-barcode')) {
                formData[input.name] = input.getAttribute('data-raw-value');
            } else {
                // For regular inputs, use display value
                formData[input.name] = input.value;
            }
        }
    });
    
    return formData;
}


function handleScanSuccess(componentIndex, decodedText) {
    const field = document.getElementById(`field_${componentIndex}`);
    const componentName = workflowComponents[componentIndex].name;
    

    processBarcodeWithBackend(componentName, decodedText)
        .then(result => {
            // Set dual values
            field.value = result.display_data; 
            field.setAttribute('data-raw-value', result.raw_data); 
            

            currentWorkflowData[componentName] = result.raw_data;
            
            // Show processing info
            if (result.qr_processed) {
                updateScannerStatus(componentIndex, `Processed: ${result.display_data}`);
            } else {
                updateScannerStatus(componentIndex, `Scanned: ${result.display_data}`);
            }
            
            // Stop scanner
            stopBarcodeScanner(componentIndex);
        })
        .catch(error => {
            console.error('Backend processing failed:', error);
           
            field.value = decodedText;
            field.setAttribute('data-raw-value', decodedText);
            currentWorkflowData[componentName] = decodedText;
            updateScannerStatus(componentIndex, `Scanned (no processing): ${decodedText}`);
            stopBarcodeScanner(componentIndex);
        });
}


function showQRProcessingInfo(componentName, configUsed) {
    const info = document.getElementById(`${componentName}_processing_info`);
    if (info) {
        info.style.display = 'block';
        info.querySelector('.delimiter').textContent = configUsed.delimiter || 'None';
        info.querySelector('.indexes').textContent = configUsed.data_indexes?.join(', ') || 'None';
    }
}

function updateWorkflowDropdown(workflows) {
    const workflowSelect = document.getElementById('workflowSelect');
    const workflowCount = document.querySelector('.workflow-count');
    const noWorkflowsDiv = document.querySelector('.no-workflows');
    const workflowSelection = document.getElementById('workflowSelection');
    const initialButton = document.getElementById('initialStartButton');
    
    // Check if required elements exist
    if (!workflowSelect) {
        console.error('Workflow select element not found');
        return;
    }
    
    // Clear existing options except first one
    workflowSelect.innerHTML = '<option value="" disabled selected>-- Choose a workflow --</option>';
    
    // Add new options
    if (workflows && workflows.length > 0) {
        workflows.forEach(workflow => {
            const option = document.createElement('option');
            option.value = workflow.workflow_name || workflow;
            option.textContent = workflow.workflow_name || workflow;
            workflowSelect.appendChild(option);
        });
    }
    
    // Update count display with null check
    if (workflowCount) {
        workflowCount.innerHTML = `
            ${workflows ? workflows.length : 0} workflow(s) available for groups: <strong>${userGroupsDisplay}</strong>
            <br><small>Only workflows starting with Step 1 are shown here</small>
        `;
    }
    
    // Show/hide sections based on availability
    if (!workflows || workflows.length === 0) {
        // No workflows available
        if (noWorkflowsDiv) {
            noWorkflowsDiv.style.display = 'block';
            noWorkflowsDiv.innerHTML = `
                <p><strong>No workflows available for your groups</strong></p>
                <p>Your current groups: <strong>${userGroupsDisplay}</strong></p>
                <p>You can only start workflows that your groups are authorized for Step 1.</p>
            `;
        }
        if (workflowSelection) {
            workflowSelection.style.display = 'none';
        }
        if (initialButton) {
            initialButton.style.display = 'none'; // Hide button if no workflows
        }
    } else {
        // Workflows available
        if (noWorkflowsDiv) {
            noWorkflowsDiv.style.display = 'none';
        }
        if (initialButton) {
            initialButton.style.display = 'block'; // Show button if workflows exist
        }
    }
}

function showWorkflowSelection() {
    const initialButton = document.getElementById('initialStartButton');
    const workflowSelection = document.getElementById('workflowSelection');
    
    if (!initialButton || !workflowSelection) {
        console.error('Required elements not found for workflow selection');
        return;
    }
    
    initialButton.style.display = 'none';
    workflowSelection.style.display = 'block';
    workflowSelection.classList.add('slide-down');
    
    // HIDE status sections AND no-workflow message when workflow selection starts
    hideStatusSections();
    hideNoWorkflowMessage();
}

document.addEventListener('DOMContentLoaded', function() {
    console.log('Multi-Step Digital Form Workflow initialized');
    console.log('User Groups:', userGroups);
    
    // Wait a bit for all elements to be fully rendered
    setTimeout(() => {
        // Check if we have workflows from server-side
        const workflowSelect = document.getElementById('workflowSelect');
        const noWorkflowsDiv = document.querySelector('.no-workflows');
        
        if (workflowSelect && workflowSelect.options.length <= 1) {
            // No workflows in dropdown, refresh from server
            refreshAvailableWorkflows();
        }
        
        // Set focus on initial button if it exists and is visible
        const initialButton = document.getElementById('initialStartButton');
        if (initialButton && initialButton.style.display !== 'none') {
            initialButton.focus();
        }
    }, 500);

    // Auto-refresh workflows every 30 seconds (only when not in form filling mode)
    setInterval(() => {
        if (!isWorkflowStarted) {
            refreshWorkflows('progress');
            refreshWorkflows('pending');
        }
    }, 30000);
});


     
function selectWorkflow(workflowName) {
    if (!workflowName) {
        return;
    }
    
    selectedWorkflow = workflowName;
    isExistingWorkflow = false;
    currentStep = 1;
    currentStepId = '1';
    workflowEntryId = null;
    
    
    console.log('Selected workflow:', workflowName);
    
    // Hide workflow selection and show loading
    const workflowSelection = document.getElementById('workflowSelection');
    workflowSelection.style.display = 'none';
    
    const workflowForm = document.getElementById('workflowForm');
    const workflowTitle = document.getElementById('workflowTitle');
    const formContainer = document.getElementById('formContainer');
    
    // Update title and show form with loading
    workflowTitle.textContent = `${workflowName} - Step 1`;
    formContainer.innerHTML = '<div class="loading-text">Starting workflow and checking authorization...</div>';
    workflowForm.style.display = 'block';
    
    // HIDE status sections when form starts
    hideStatusSections();
    
    
    fetch('workflow_form.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: `action=start_workflow&workflow_name=${encodeURIComponent(workflowName)}`
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            workflowStartTime = data.started_at;
            isWorkflowStarted = true;
            
         
            console.log('Workflow started at (server time):', workflowStartTime);
            console.log('Selected workflow confirmed for backend:', selectedWorkflow);
            
            // Load workflow components for step 1
            return loadWorkflowComponents(workflowName, '1', false);
        } else {
            throw new Error(data.message || 'Failed to start workflow');
        }
    })
    .catch(error => {
        if (error.message.includes('permission') || error.message.includes('authorized')) {
            showMessage('Access Denied: ' + error.message, 'error');
            setTimeout(() => {
                refreshAvailableWorkflows();
                cancelWorkflow();
            }, 3000);
        } else {
            showMessage('Error starting workflow: ' + error.message, 'error');
            console.error('Error:', error);
            cancelWorkflow();
        }
    });
}

        function continueWorkflow(entryId) {
    console.log('Continuing workflow with entry ID:', entryId);
    
    
    ensureFormElementsExist();
    
    // Hide ALL dashboard elements
    const initialButton = document.getElementById('initialStartButton');
    const workflowSelection = document.getElementById('workflowSelection');
    
    if (initialButton) initialButton.style.display = 'none';
    if (workflowSelection) workflowSelection.style.display = 'none';
    
    hideStatusSections();
    hideNoWorkflowMessage(); 
    
    // Get form elements
    const workflowForm = document.getElementById('workflowForm');
    const workflowTitle = document.getElementById('workflowTitle');
    const formContainer = document.getElementById('formContainer');
    
    // Show loading state
    workflowTitle.textContent = 'Loading workflow...';
    formContainer.innerHTML = '<div class="loading-text">Loading workflow data and checking permissions...</div>';
    workflowForm.style.display = 'block';
    
    // Fetch workflow data
    fetch('workflow_form.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: `action=get_workflow_data&entry_id=${entryId}`
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            selectedWorkflow = data.workflow_info.workflow_name;
            const completedStep = parseInt(data.workflow_info.step_id);
            totalSteps = data.workflow_info.total_steps || 1;
            workflowEntryId = entryId;
            isExistingWorkflow = true;
            workflowStartTime = data.workflow_info.started_at;
            
            console.log('Workflow info:', data.workflow_info);
            console.log('Completed step:', completedStep, 'Status:', data.workflow_info.status);
            
            if (data.workflow_info.status === 'IN_PROGRESS') {
                currentStep = completedStep + 1;
                currentStepId = currentStep.toString();
                console.log('Loading next step:', currentStepId);
                currentWorkflowData = {};
            } else if (data.workflow_info.status === 'DRAFT') {
                currentStep = completedStep;
                currentStepId = completedStep.toString();
                console.log('Continuing draft step:', currentStepId);
                
                currentWorkflowData = {};
                Object.keys(data.workflow_data).forEach(key => {
                    const stepData = data.workflow_data[key];
                    if (stepData.step_id === currentStepId) {
                        currentWorkflowData[key] = stepData.value;
                        setTimeout(() => {
                            const barcodeInput = document.querySelector(`input[name="${key}"][data-component-name]`);
                            if (barcodeInput) {
                                barcodeInput.setAttribute('data-raw-value', stepData.value);
                                barcodeInput.value = stepData.value;
                            }
                        }, 500);
                    }
                });
            }
            
            loadWorkflowComponents(selectedWorkflow, currentStepId, true);
        } else {
            showMessage('Error loading workflow: ' + data.message, 'error');
            resetWorkflowForm();
        }
    })
    .catch(error => {
        showMessage('Error loading workflow: ' + error.message, 'error');
        console.error('Error:', error);
        resetWorkflowForm();
    });
}


function hideNoWorkflowMessage() {
    const noWorkflowDiv = document.querySelector('.no-workflows');
    if (noWorkflowDiv && noWorkflowDiv.parentElement.className === 'workflow-container') {
        noWorkflowDiv.style.display = 'none';
    }
}


function showNoWorkflowMessage() {
    const noWorkflowDiv = document.querySelector('.no-workflows');
    if (noWorkflowDiv && noWorkflowDiv.parentElement.className === 'workflow-container') {
        noWorkflowDiv.style.display = 'block';
    }
}



function ensureFormElementsExist() {
    
    let workflowContainer = document.querySelector('.workflow-container');
    if (!workflowContainer) {
        console.error('Workflow container not found!');
        showMessage('Error: Page structure missing. Please refresh.', 'error');
        return;
    }
    
    
    let workflowForm = document.getElementById('workflowForm');
    if (!workflowForm) {
        console.warn('workflowForm not found, creating...');
        workflowForm = document.createElement('div');
        workflowForm.id = 'workflowForm';
        workflowForm.className = 'workflow-form';
        workflowForm.style.display = 'none';
        
        workflowForm.innerHTML = `
            <h2 id="workflowTitle">Workflow Form</h2>
            <div id="formContainer"></div>
            <div class="btn-row">
                <button class="btn btn-submit" onclick="submitWorkflow('SUBMIT')">Submit Step</button>
                <button class="btn btn-draft" onclick="submitWorkflow('DRAFT')">Save as Draft</button>
                <button class="btn btn-cancel" onclick="cancelWorkflow()">Cancel</button>
            </div>
        `;
        
        workflowContainer.appendChild(workflowForm);
    }
    
    
    let workflowTitle = document.getElementById('workflowTitle');
    if (!workflowTitle) {
        workflowTitle = document.createElement('h2');
        workflowTitle.id = 'workflowTitle';
        workflowTitle.textContent = 'Workflow Form';
        workflowForm.insertBefore(workflowTitle, workflowForm.firstChild);
    }
    
    
    let formContainer = document.getElementById('formContainer');
    if (!formContainer) {
        formContainer = document.createElement('div');
        formContainer.id = 'formContainer';
        const titleElement = document.getElementById('workflowTitle');
        titleElement.parentNode.insertBefore(formContainer, titleElement.nextSibling);
    }
    
    console.log('✓ Form elements verified/created');
}


        function startPendingWorkflow(entryId) {
            console.log('Starting pending workflow with entry ID:', entryId);
            continueWorkflow(entryId); // Use same logic as continue workflow
        }

     
function loadWorkflowComponents(workflowName, stepId = '1', isExisting = false) {
    const workflowForm = document.getElementById('workflowForm');
    const workflowTitle = document.getElementById('workflowTitle');
    const formContainer = document.getElementById('formContainer');

  
    console.log('loadWorkflowComponents called with workflowName:', workflowName);
    console.log('Current selectedWorkflow before update:', selectedWorkflow);

    
    selectedWorkflow = workflowName;
    
    
    if (typeof(Storage) !== "undefined") {
        sessionStorage.setItem('current_workflow', workflowName);
    }

    // Update title
    workflowTitle.textContent = `${workflowName} - Step ${currentStep}`;
    formContainer.innerHTML = '<div class="loading-text">Loading workflow components and checking permissions...</div>';
    workflowForm.style.display = 'block';
    
    // Build request body
    let requestBody = `action=get_workflow_components&workflow_name=${encodeURIComponent(workflowName)}&step_id=${encodeURIComponent(stepId)}`;
    
    // Add entry_id for existing workflows
    if (isExisting && workflowEntryId) {
        requestBody += `&entry_id=${workflowEntryId}`;
    }
    
    
    requestBody += `&current_workflow=${encodeURIComponent(workflowName)}`;
    
   return fetch('workflow_form.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: requestBody
    })
    .then(response => response.json())
    .then(data => {
    if (data.success) {
        workflowComponents = data.components;
        
      
        if (data.previous_step_data && Object.keys(data.previous_step_data).length > 0) {
            console.log('Previous step data received from backend:', data.previous_step_data);
            console.log(`   Found ${Object.keys(data.previous_step_data).length} component(s) from previous steps`);
            
            // Store in memory for reference
            Object.keys(data.previous_step_data).forEach(compName => {
                currentWorkflowData[compName] = data.previous_step_data[compName];
            });
        } else {
            console.log('ℹ️ No previous step data in backend response (this is Step 1 or new workflow)');
        }
        
        if (data.step_info) {
            currentStepId = data.step_info.step_id;
            totalSteps = data.step_info.total_steps;
            currentStep = data.step_info.current_step_number;
        }
        
        if (data.started_at && !isExisting) {
            workflowStartTime = data.started_at;
        }
        
        renderWorkflowForm();
        updateStepIndicator();
        
        setTimeout(() => {
            console.log('Checking for auto-fill needs...', {
                isExisting,
                workflowEntryId,
                currentStep,
                stepId
            });
            
            if (isExisting && workflowEntryId && currentStep > 1) {
                const previousStepNumber = currentStep - 1;
                console.log(`Loading previous step ${previousStepNumber} data for auto-fill...`);
                loadPreviousStepDataForAutoFill(workflowEntryId, previousStepNumber);
            } else {
                console.log('Auto-fill not triggered because:', {
                    isExisting,
                    hasEntryId: !!workflowEntryId,
                    currentStep,
                    message: currentStep <= 1 ? 'This is Step 1 (no previous data)' : 'New workflow (no previous data)'
                });
            }
        }, 1000);
    } else {
        throw new Error(data.message || 'Failed to load components');
    }
})

    .catch(error => {
        if (error.message.includes('permission') || error.message.includes('authorized') || error.message.includes('access')) {
            showMessage('Access Denied: ' + error.message, 'error');
            setTimeout(() => {
                window.location.reload();
            }, 3000);
        } else {
            showMessage('Error loading workflow components: ' + error.message, 'error');
        }
        console.error('Error:', error);
        cancelWorkflow();
    });
}

function loadPreviousStepDataForAutoFill(entryId, previousStepNumber) {
    if (previousStepNumber < 1) {
        console.log('No previous step to load data from (step < 1)');
        return;
    }
    
    if (!selectedWorkflow || selectedWorkflow.trim() === '') {
        console.error('Cannot load previous step data: selectedWorkflow is empty');
        return;
    }
    
    
    const autoFillTargets = document.querySelectorAll('input[data-auto-fill="true"]');
    if (autoFillTargets.length === 0) {
        console.log('ℹ️ No auto-fill targets in current step, skipping previous step data fetch');
        return; 
    }
    
    const previousStepId = previousStepNumber.toString();
    
    console.log(`🔍 Fetching previous step data: Entry ${entryId}, Step ${previousStepId}, Workflow: ${selectedWorkflow}`);
    

    
    fetch('workflow_form.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: new URLSearchParams({
            action: 'get_step_data',
            entry_id: entryId,
            step_id: previousStepId,
            workflow_name: selectedWorkflow 
        })
    })
    .then(response => {
        console.log('Response received:', response.status);
        return response.json();
    })
    .then(data => {
        console.log('Previous step data response:', data);
        
        if (data.success && data.step_data) {
            console.log('Previous step data loaded:', data.step_data);
            
            
            const targets = document.querySelectorAll('input[data-auto-fill="true"]');
            console.log(`Found ${targets.length} auto-fill target(s) in current step`);
            
            
            Object.keys(data.step_data).forEach(compName => {
                const compValue = data.step_data[compName];
                console.log(`Triggering auto-fill from: ${compName} = "${compValue}"`);
                
            
                currentWorkflowData[compName] = compValue;
                
                triggerAutoFillFromPreviousStep(compName, compValue);
            });
        } else {
            console.warn('⚠️ No previous step data found or error:', data.message);
        }
    })
    .catch(error => {
        console.error('Error loading previous step data:', error);
    });
}

function triggerAutoFillFromPreviousStep(sourceCompName, sourceValue) {
    console.log(`🔎 Checking auto-fill targets for source: "${sourceCompName}"`);
    

    const autoFillTargets = document.querySelectorAll('input[data-auto-fill="true"]');
    
    console.log(`Found ${autoFillTargets.length} total auto-fill target(s) in DOM`);
    
    let matchCount = 0;
    
    autoFillTargets.forEach((targetField, idx) => {
        const targetSourceComp = targetField.getAttribute('data-source-comp-name');
        const targetColumn = targetField.getAttribute('data-target-column');
        const targetCompName = targetField.getAttribute('data-component-name');
        
        console.log(`  Target ${idx + 1}:`, {
            component: targetCompName,
            sourceComp: targetSourceComp,
            targetColumn: targetColumn,
            matches: targetSourceComp === sourceCompName
        });
        
       
        if (targetSourceComp === sourceCompName) {
            matchCount++;
            console.log(`MATCH! Auto-filling ${targetCompName} from ${sourceCompName}`);
            
           
            fetchRefValueAndFill(targetField, sourceCompName, sourceValue, targetColumn, targetCompName);
        }
    });
    
    if (matchCount === 0) {
        console.warn(`⚠️ No auto-fill targets found for source "${sourceCompName}"`);
    } else {
        console.log(`Triggered auto-fill for ${matchCount} target(s)`);
    }
}

        
function handleBarcodeError(componentName, error, fallbackData = null) {
    console.error(`Barcode processing error for ${componentName}:`, error);
    
    if (fallbackData) {
        
        setBarcodeValue(componentName, fallbackData, fallbackData);
        showMessage(`QR Code scanned (processing failed): ${error.message}`, 'warning');
    } else {
        showMessage(`Barcode processing error: ${error.message}`, 'error');
    }
}


        // SIMPLIFIED: No format validation, just check if not empty
function validateBarcodeInput(element, condition, component) {
    const value = element.value.trim();
    let isValid = value.length > 0; // Just check if not empty
    let errorMessage = isValid ? '' : 'QR Code content cannot be empty';
    
    if (isValid) {
        // Clear any error styling
        element.style.borderColor = '';
        element.style.backgroundColor = '';
        const errorDiv = element.parentNode.querySelector('.validation-error');
        if (errorDiv) errorDiv.remove();
    } else {
        element.style.borderColor = '#ff4444';
        element.style.backgroundColor = '#fff5f5';
        showMessage(errorMessage, 'error');
    }
    
    return isValid;
}
       

function submitWorkflow(status) {
    const workflowData = {};
    let hasError = false;

    workflowComponents.forEach((component, index) => {
        const componentType = (component.type || '').toUpperCase();
        const condition = (component.compcondition || component.COMPCONDITION || '').toUpperCase();
        const componentName = component.title || component.name;

        
        if (componentType === 'HEADER') {
            console.log(`⏭️ Skipping HEADER component: ${componentName} (no validation/submission needed)`);
            return; 
        }

        if (componentType === 'INPUT_IMAGE_DISPLAY') {
            console.log(`⏭️ Skipping INPUT_IMAGE_DISPLAY: ${componentName} (display only, no validation needed)`);
            
            // Just store the value if exists
            const field = document.getElementById(`field_${index}`);
            if (field && field.value) {
                workflowData[component.name] = field.value;
            }
            
            return; // Skip to next component
        }

        
        // --- INPUT_CAMERA ---
        if (componentType === 'INPUT_CAMERA') {
            const cameraMode = (component.compcondition || component.COMPCONDITION || 'SINGLE').toUpperCase();
            const cameraData = currentWorkflowData[component.name];

            if (status === 'SUBMIT' && component.mandatory) {
                if (!cameraData || (Array.isArray(cameraData) && cameraData.length === 0)) {
                    showMessage(`Please capture image(s) for: ${componentName}`, 'error');
                    hasError = true;
                    return;
                }
            }

            if (cameraData) {
                if (cameraMode === 'MULTIPLE' && Array.isArray(cameraData)) {
                    workflowData[component.name] = JSON.stringify(cameraData);
                } else if (cameraMode === 'SINGLE') {
                    workflowData[component.name] = Array.isArray(cameraData) ? cameraData[0] : cameraData;
                } else {
                    workflowData[component.name] = cameraData;
                }
            }
        }

        // --- INPUT_BARCODE ---
        else if (componentType === 'INPUT_BARCODE') {
            const field = document.getElementById(`field_${index}`);
            if (field) {
                const qrValue = field.value.trim();

                if (status === 'SUBMIT' && component.mandatory && !qrValue) {
                    showMessage(`Please scan or enter QR Code for: ${componentName}`, 'error');
                    field.focus();
                    hasError = true;
                    return;
                }

                workflowData[component.name] = qrValue;
            }
        }

// === INPUT_CHECKBOX ===
else if (componentType === 'INPUT_CHECKBOX') {
    const hiddenInput = document.getElementById(`checkbox_${index}`);
    
    if (hiddenInput) {
        const checkboxValue = hiddenInput.value;
        const isChecked = (checkboxValue === 'TICK' || checkboxValue === '1'); // ✅ FIX: Check both formats
        
        const isReadonly = (hiddenInput.getAttribute('data-readonly') === 'true');
        
        // Validation: mandatory check (skip for readonly)
        if (status === 'SUBMIT' && component.mandatory && !isChecked && !isReadonly) {
            showMessage(`Please check: ${componentName}`, 'error');
            
            const container = hiddenInput.closest('.checkbox-row');
            if (container) {
                container.style.borderColor = '#dc3545';
                container.style.background = '#fff5f5';
                container.scrollIntoView({ behavior: 'smooth', block: 'center' });
                
                const parentGroup = container.closest('.checkbox-container-group');
                if (parentGroup) {
                    let errorDiv = parentGroup.querySelector('.validation-error');
                    if (!errorDiv) {
                        errorDiv = document.createElement('div');
                        errorDiv.className = 'validation-error';
                        errorDiv.style.cssText = 'color: #dc3545; font-size: 12px; margin: 8px 25px; padding: 8px; background: #f8d7da; border-radius: 4px;';
                        parentGroup.appendChild(errorDiv);
                    }
                    errorDiv.textContent = `${componentName} must be checked`;
                }
                
                setTimeout(() => {
                    container.style.borderColor = '';
                    container.style.background = 'white';
                }, 3000);
            }
            
            hasError = true;
            return;
        }
        
       // ✅ SUBMIT VALUE - BOTH editable AND readonly checkboxes
        // Submit as 'TICK' or empty string to match backend expectation
        workflowData[component.name] = isChecked ? 'TICK' : '';
        
        console.log(`✅ Checkbox submitted: ${component.name} = "${workflowData[component.name]}" (${isChecked ? 'CHECKED ✓' : 'UNCHECKED ☐'}) ${isReadonly ? '[READONLY]' : '[EDITABLE]'}`);
    }
}


        // --- INPUT_IDGENERATOR ---
        else if (componentType === 'INPUT_IDGENERATOR') {
            const field = document.getElementById(`field_${index}`);
            if (field) {
                const idValue = field.value.trim();
                const generatorConfig = component.generator_config || {};
                const scopeDisplay = generatorConfig.scope || 'LOCAL';
                const scopeIcon = scopeDisplay === 'GLOBAL' ? '🌐' : '📍';

                if (status === 'SUBMIT' && component.mandatory && !idValue) {
                    showMessage(`Please generate ID for: ${componentName}`, 'error');
                    field.focus();
                    hasError = true;
                    return;
                }

                if (!idValue || idValue === 'AUTO_GENERATE') {
                    workflowData[component.name] = 'AUTO_GENERATE';
                    console.log(`${scopeIcon} Submitting AUTO_GENERATE ${scopeDisplay} ID for: ${component.name} in workflow: ${selectedWorkflow}`);
                } else {
                    workflowData[component.name] = idValue;
                    console.log(`${scopeIcon} Submitting existing ${scopeDisplay} ID: ${idValue} for: ${component.name} in workflow: ${selectedWorkflow}`);
                }
            }
        }

        // --- INPUT_DROPBOX ---
        else if (componentType === 'INPUT_DROPBOX') {
            const field = document.getElementById(`field_${index}`);
            if (field) {
                const value = field.value.trim();
                const allowManual = (component.option || '').toLowerCase().includes('allow_manual_input');
                const dropdownOptions = component.dropdown_options || [];

                if (status === 'SUBMIT' && component.mandatory && !value) {
                    showMessage(`Please select/enter value for: ${componentName}`, 'error');
                    field.focus();
                    hasError = true;
                    return;
                }

                if (!allowManual && value && !dropdownOptions.includes(value)) {
                    showMessage(`Invalid value for ${componentName}. Please select from the list.`, 'error');
                    field.focus();
                    hasError = true;
                    return;
                }

                workflowData[component.name] = value;
                console.log(`Dropdown value: ${component.name} = ${value}`);
            }
        }

        // ===== REPLACE YOUR CURRENT INPUT_TABLE SECTION WITH THIS COMPLETE VERSION =====

// --- INPUT_TABLE ---
else if (componentType === 'INPUT_TABLE') {
    const tableData = currentWorkflowData[component.name] || {};

    if (status === 'SUBMIT' && component.mandatory) {
        // ✅ Check if at least one cell has a value (checkbox OR input)
        const filledCells = Object.keys(tableData).filter(key => {
            if (!key.startsWith('R')) return false;
            
            const value = tableData[key];
            
            // Check for checkbox (value = 'checked' or 'TICK')
            if (value === 'checked' || value === 'TICK') return true;
            
            // Check for input (not empty)
            if (value !== '' && value !== null && value !== undefined) return true;
            
            return false;
        });
        
        if (filledCells.length === 0) {
            showMessage(`Please fill in at least one value in: ${componentName}`, 'error');
            hasError = true;
            return;
        }
        
        console.log(`✅ ${componentName}: ${filledCells.length} cell(s) filled (checkbox + input)`);
    }
    
    // ✅ Validate numeric values in input cells
    let validationErrors = [];
    Object.keys(tableData).forEach(cellKey => {
        if (cellKey.startsWith('R')) {
            const value = tableData[cellKey];
            
            // Skip checkbox values
            if (value === 'checked' || value === 'TICK') return;
            
            // Validate numeric cells
            if (value && value !== '') {
                // Find the cell element to check validation type
                const cellElement = document.querySelector(`[data-cell-key="${cellKey}"][data-component-name="${component.name}"]`);
                if (cellElement && cellElement.getAttribute('data-validation') === 'NUM') {
                    const numValue = parseFloat(value);
                    if (isNaN(numValue)) {
                        validationErrors.push(`Invalid number in cell ${cellKey}: "${value}"`);
                    }
                }
            }
        }
    });
    
    if (validationErrors.length > 0) {
        showMessage(`Table validation errors: ${validationErrors.join('; ')}`, 'error');
        console.error('❌ Table validation failed:', validationErrors);
        hasError = true;
        return;
    }

    workflowData[component.name] = JSON.stringify(tableData);
    console.log(`✅ Table data prepared for submission: ${component.name}`, tableData);
}

// --- OTHER COMPONENTS (EXISTING CODE REMAINS) ---
else {
    const field = document.getElementById(`field_${index}`);
    if (field) {
        if (status === 'SUBMIT' && component.mandatory && !field.value.trim()) {
            showMessage(`Please fill in: ${componentName}`, 'error');
            field.focus();
            hasError = true;
            return;
        }
        
      

                // Handle INPUT_DATETIME
if (componentType === 'INPUT_DATETIME') {
    const field = document.getElementById(`field_${index}`);
    if (field) {
        let datetimeValue = field.value;
        
        // ✅ NORMALIZE: Convert T to space before submit
        if (datetimeValue && datetimeValue.includes('T')) {
            datetimeValue = datetimeValue.replace('T', ' ');
            console.log(`📅 Datetime normalized for ${component.name}: "${datetimeValue}"`);
        }
        
        if (status === 'SUBMIT' && component.mandatory && !datetimeValue) {
            showMessage(`Please fill in: ${componentTitle}`, 'error');
            field.focus();
            hasError = true;
            return;
        }
        
        workflowData[component.name] = datetimeValue;
        console.log(`Datetime submitted: ${component.name} = "${datetimeValue}"`);
    }
}
                workflowData[component.name] = field.value;
            }
        }
    });
    

    document.querySelectorAll('.field-error-highlight').forEach(el => {
        el.classList.remove('field-error-highlight');
    });
    
    const existingBottomError = document.querySelector('.bottom-error-message');
    if (existingBottomError) existingBottomError.remove();
    
    if (hasError) {
        const errorMessages = [];
        const errorFields = [];
        
        // Collect all errors
        workflowComponents.forEach((component, index) => {
            const componentType = (component.type || '').toUpperCase();
            const componentName = component.title || component.name;
            
            if (status === 'SUBMIT' && component.mandatory) {
                const field = document.getElementById(`field_${index}`);
                let isEmpty = !field || !field.value || field.value.trim() === '';
                
                if (isEmpty) {
                    errorMessages.push(`${componentName} is required`);
                    errorFields.push(index);
                }
            }
        });
        
        // Highlight error fields
        errorFields.forEach(idx => {
            const field = document.getElementById(`field_${idx}`);
            if (field) {
                field.classList.add('field-error-highlight');
                if (idx === errorFields[0]) {
                    field.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            }
        });
        
        // Show bottom error message
        if (errorMessages.length > 0) {
            const errorContainer = document.createElement('div');
            errorContainer.className = 'bottom-error-message';
            errorContainer.innerHTML = `
                <strong>⚠️ Please fix the following errors:</strong>
                <ul>${errorMessages.map(msg => `<li>${msg}</li>`).join('')}</ul>
            `;
            
            const buttonContainer = document.querySelector('.btn-row');
            if (buttonContainer) {
                buttonContainer.parentNode.insertBefore(errorContainer, buttonContainer);
                errorContainer.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        }
        
        return; // Stop submission
    }
    
    
    const formData = new FormData();
    formData.append('action', 'submit_workflow');
    formData.append('workflow_name', selectedWorkflow);
    formData.append('status', status === 'SUBMIT' ? 'PENDING' : 'DRAFT');
    formData.append('workflow_data', JSON.stringify(workflowData));
    formData.append('total_steps', totalSteps);
    formData.append('current_workflow', selectedWorkflow);
    formData.append('step_id', currentStepId);

    if (workflowEntryId) formData.append('entry_id', workflowEntryId);
    if (workflowStartTime) formData.append('started_at', workflowStartTime);

    
    console.log('📤 SUBMITTING WORKFLOW:', {
        workflow: selectedWorkflow,
        current_step: currentStepId,
        total_steps: totalSteps,
        status: status,
        entry_id: workflowEntryId,
        has_data: Object.keys(workflowData).length > 0
    });

    
    fetch('workflow_form.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        console.log('📥 SUBMIT RESPONSE:', data);

        if (data.success) {
            workflowEntryId = data.entry_id;

            const finalStatus = data.status;
            const nextStepId = data.next_step_id;
            const hasNextStep = data.has_next_step;

            console.log('📊 Status Details:', {
                status: finalStatus,
                next_step: nextStepId,
                has_next: hasNextStep,
                current_step: currentStepId,
                total_steps: totalSteps
            });

            let displayMessage = data.message || '';
            let messageType = 'success';
            let reloadDelay = 1500;

            if (finalStatus === 'COMPLETED') {
                displayMessage = `Step ${currentStepId} completed! All workflow steps finished!`;
                messageType = 'success';
                reloadDelay = 2000;
                console.log('WORKFLOW COMPLETED - No more steps');
            }
            else if (finalStatus === 'IN_PROGRESS') {
                const nextStep = nextStepId || (parseInt(currentStepId) + 1);
                displayMessage = `Step ${currentStepId} completed! Moving to Step ${nextStep}...`;
                messageType = 'success';
                console.log(`WORKFLOW IN_PROGRESS - Next step: ${nextStep}`);
            }
            else if (finalStatus === 'DRAFT') {
                displayMessage = `Step ${currentStepId} saved as draft`;
                messageType = 'info';
                console.log('DRAFT SAVED');
            }

            showMessage(displayMessage, messageType);

            setTimeout(() => {
                console.log('🔄 Reloading page...');
                window.location.reload();
            }, reloadDelay);

        } else {
           
            if (data.validation_errors && data.validation_errors.length > 0) {
                showMessage('Validation Error: ' + data.validation_errors.join('; '), 'error');
            } else if (data.message && (data.message.includes('permission') || data.message.includes('authorized'))) {
                showMessage('Access Denied: ' + data.message, 'error');
                setTimeout(() => window.location.reload(), 3000);
            } else {
                showMessage('Error submitting workflow: ' + (data.message || 'Unknown error'), 'error');
            }
        }
    })
    .catch(error => {
        showMessage('Error submitting workflow: ' + error.message, 'error');
        console.error('Submit Error:', error);
    });
}


function getStatusMessage(responseStatus, currentStepNum, totalSteps, nextStepId) {
    switch (responseStatus) {
        case 'COMPLETED':
            return `Step ${currentStepNum} completed! All workflow steps finished!`;
            
        case 'IN_PROGRESS':
            const nextStep = nextStepId || (currentStepNum + 1);
            return `Step ${currentStepNum} completed! Moving to Step ${nextStep}...`;
            
        case 'DRAFT':
            return `Step ${currentStepNum} saved as draft`;
            
        default:
            return 'Workflow submitted successfully';
    }
}


function hideStatusSections() {
    const progressSection = document.getElementById('progressSection');
    const pendingSection = document.getElementById('pendingSection');
    
    // ADD NULL CHECKS
    if (progressSection) {
        progressSection.style.display = 'none';
    } else {
        console.warn('progressSection element not found');
    }
    
    if (pendingSection) {
        pendingSection.style.display = 'none';
    } else {
        console.warn('pendingSection element not found');
    }
}

function showStatusSections() {
    const progressSection = document.getElementById('progressSection');
    const pendingSection = document.getElementById('pendingSection');
    
    // ADD NULL CHECKS
    if (progressSection) {
        progressSection.style.display = 'block';
    }
    if (pendingSection) {
        pendingSection.style.display = 'block';
    }
}

        function refreshWorkflows(type) {
            const action = type === 'progress' ? 'get_in_progress_workflows' : 'get_pending_workflows';
            const containerId = type === 'progress' ? 'progressWorkflows' : 'pendingWorkflows';
            const container = document.getElementById(containerId);
            
            // Show loading
            container.innerHTML = '<div class="loading-text">Refreshing workflows for your group...</div>';
            
            fetch('workflow_form.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=${action}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    updateWorkflowDisplay(data.workflows, type);
                } else {
                    container.innerHTML = `<div class="error">Error: ${data.message}</div>`;
                }
            })
            .catch(error => {
                container.innerHTML = `<div class="error">Error refreshing workflows</div>`;
                console.error('Error:', error);
            });
        }

        function updateWorkflowDisplay(workflows, type) {
            const containerId = type === 'progress' ? 'progressWorkflows' : 'pendingWorkflows';
            const container = document.getElementById(containerId);
            
            if (workflows.length === 0) {
                const message = type === 'progress' 
                    ? `No workflows currently in progress for your role<br><small>Only workflows where your group <strong>${userGroup}</strong> is authorized for the next step are shown</small>`
                    : `No workflows pending to start<br><small>Only workflows where you have appropriate permissions are shown</small>`;
                container.innerHTML = `<div class="no-workflows"><p>${message}</p></div>`;
                return;
            }
            
            let html = '';
            workflows.forEach(workflow => {
                if (type === 'progress') {
                    const progressPercent = (workflow.current_step / workflow.total_steps) * 100;
                    html += `
                        <div class="workflow-item" onclick="continueWorkflow(${workflow.entry_id})">
                            <div class="workflow-title">${escapeHtml(workflow.workflow_name)}</div>
                            <div class="workflow-progress">
                                <div class="progress-header">
                                    <span>Step ${workflow.current_step} of ${workflow.total_steps}</span>
                                    <span class="workflow-status status-progress">In Progress</span>
                                </div>
                                <div class="progress-bar">
                                    <div class="progress-fill" style="width: ${progressPercent}%"></div>
                                </div>
                                <div class="workflow-info">
                                    Started: ${formatDate(workflow.created_at)}<br>
                                    ${escapeHtml(workflow.progress_text)}<br>
                                    <small><strong>Your Role:</strong> Next step handler for group ${userGroup}</small>
                                </div>
                            </div>
                        </div>
                    `;
                } else {
                    html += `
                        <div class="workflow-item" onclick="startPendingWorkflow(${workflow.entry_id})">
                            <div class="workflow-title">${escapeHtml(workflow.workflow_name)}</div>
                            <div class="workflow-details">
                                <div class="workflow-info">
                                    Created: ${formatDate(workflow.created_at)}<br>
                                    Step: ${escapeHtml(workflow.step_id)}
                                </div>
                                <span class="workflow-status status-${workflow.status.toLowerCase()}">
    ${workflow.status.charAt(0).toUpperCase() + workflow.status.slice(1)}
</span>

                            </div>
                        </div>
                    `;
                }
            });
            
            container.innerHTML = html;
        }

        function updateStepIndicator() {
            const stepIndicator = document.getElementById('stepIndicator');
            
            if (totalSteps <= 1) {
                stepIndicator.style.display = 'none';
                return;
            }
            
            stepIndicator.style.display = 'flex';
            
            let stepsHTML = '';
            for (let i = 1; i <= totalSteps; i++) {
                let stepClass = 'step-pending';
                let statusText = 'Pending';
                
                if (i < currentStep) {
                    stepClass = 'step-completed';
                    statusText = 'Completed';
                } else if (i === currentStep) {
                    stepClass = 'step-current';
                    statusText = 'Working';
                }
                
                stepsHTML += `
                    <div class="step">
                        <div class="step-number ${stepClass}">${i}</div>
                        <div class="step-label">Step ${i}</div>
                        <div class="step-status">${statusText}</div>
                        ${i < totalSteps ? `<div class="step-connector ${i < currentStep ? 'completed' : ''}"></div>` : ''}
                    </div>
                `;
            }
            
            stepIndicator.innerHTML = stepsHTML;
        }

function renderWorkflowForm() {
  
    if (!selectedWorkflow || selectedWorkflow.trim() === '') {
        console.error('renderWorkflowForm called but selectedWorkflow is empty!');
        showMessage('Workflow not detected. Please refresh and try again.', 'error');
        
        // Try to recover from session storage
        if (typeof(Storage) !== "undefined") {
            const sessionWorkflow = sessionStorage.getItem('current_workflow');
            if (sessionWorkflow) {
                selectedWorkflow = sessionWorkflow;
                console.log('Recovered workflow from session:', selectedWorkflow);
            } else {
                return; // Stop rendering if no workflow
            }
        } else {
            return; // Stop rendering if no workflow
        }
    }

    let formHTML = '';
    let checkboxGroupOpen = false; // Track if checkbox group container is open
    
    // Add server start time display
    if (workflowStartTime) {
        formHTML += `
            <div class="info-box" style="background: #e8f5e8; padding: 10px; margin-bottom: 15px; border-radius: 4px;">
                <small><strong>Workflow Started:</strong> ${workflowStartTime} (Server Time)</small>
            </div>
        `;
    }
    
    workflowComponents.forEach((component, index) => {
        const fieldId = `field_${index}`;
        const requiredClass = component.mandatory ? 'required' : '';
        const requiredAttr = component.mandatory ? 'required' : '';
        const existingValue = currentWorkflowData[component.name] || '';
        const componentType = (component.type || '').toUpperCase();
        
        console.log(`📋 Processing component ${index}: ${component.name} (${componentType})`);
        
        // ===== HANDLE: HEADER =====
        if (componentType === 'HEADER') {
            // Close any open checkbox group before header
            if (checkboxGroupOpen) {
                formHTML += `</div>`; // Close checkbox-container-group
                checkboxGroupOpen = false;
            }
            
            const styling = component.header_styling || {};
            
            let headerStyle = `
                font-size: ${getFontSizeValue(styling.font_size || 'medium')};
                font-weight: ${styling.font_weight || 'bold'};
                color: ${styling.font_color || '#FFFFFF'};
                text-align: ${styling.text_align || 'left'};
                padding: ${styling.padding || '15px 20px'};
                margin: ${styling.margin || '0 0 0 0'};
                background-color: ${styling.box_color || '#0000FF'};
                border-radius: 0;
            `;
            
            formHTML += `
                <div class="header-component" style="${headerStyle}">
                    ${component.title || component.name}
                </div>
            `;
            
            console.log(`HEADER rendered: ${component.name} in Step ${currentStep}`);
            return; // Skip to next component
        }

// ===== HANDLE: INPUT_CHECKBOX =====
if (componentType === 'INPUT_CHECKBOX') {
    if (!checkboxGroupOpen) {
        formHTML += `
            <div class="checkbox-container-group" style="border: 3px solid #dc3545; background: #ffffff; margin: 0 0 20px 0; overflow: hidden;">
        `;
        checkboxGroupOpen = true;
    }
    
    const checkboxId = `checkbox_${index}`;
    
    // ✅ Parse existing value: 'TICK' = checked, blank/empty = unchecked
    let isChecked = false;
    if (existingValue === 'TICK' || existingValue === 'tick') {
        isChecked = true;
    }
    
    // ✅ Check if readonly (from previous step)
    const isReadonly = (component.readonly === true);
    
    console.log(`🔲 Rendering INPUT_CHECKBOX: ${component.name}, Checked: ${isChecked}, Readonly: ${isReadonly}, Raw value: '${existingValue}'`);
    
    // ✅ TAMPILAN SAMA untuk editable dan readonly, hanya behavior yang beda
    formHTML += `
        <div class="checkbox-row" 
             style="display: flex; align-items: center; justify-content: space-between; padding: 18px 25px; border-bottom: 1px solid #e0e0e0; min-height: 75px; background: white; transition: background 0.2s; ${!isReadonly ? 'cursor: pointer;' : 'cursor: default;'}"
             ${!isReadonly ? `onclick="toggleCheckbox(${index})"` : ''}
             ${!isReadonly ? `onmouseover="this.style.background='#f8f9fa'"` : ''}
             ${!isReadonly ? `onmouseout="this.style.background='white'"` : ''}>
            
            <div class="checkbox-text" style="flex: 1; padding-right: 25px;">
                <span style="color: #495057; font-size: 16px; line-height: 1.6;">
                    ${component.title || component.name}
                </span>
                ${component.mandatory ? '<span style="color: #dc3545; font-weight: bold; margin-left: 5px; font-size: 18px;">*</span>' : ''}
                ${isReadonly ? '<span style="color: #999; font-size: 12px; margin-left: 8px;">(Read-only)</span>' : ''}
            </div>
            
            <div class="checkbox-box-wrapper" style="padding: 5px;">
                <div class="checkbox-box ${isReadonly ? 'readonly' : 'editable'}" 
     id="${checkboxId}_box" 
     style="width: 48px; height: 48px; border: 3px solid #000; border-radius: 8px; display: flex; align-items: center; justify-content: center; background: white; transition: all 0.2s; box-shadow: 0 2px 4px rgba(0,0,0,0.1); ${isReadonly ? 'background-color: #f5f5f5; border-color: #000;' : ''}">
    ${isChecked ? '<span id="' + checkboxId + '_tick" style="display: block; color: #000; font-size: 36px; font-weight: 900; line-height: 1; user-select: none;">✓</span>' : '<span id="' + checkboxId + '_tick" style="display: none; color: #000; font-size: 36px; font-weight: 900; line-height: 1; user-select: none;">✓</span>'}
</div>

            </div>
            
            <!-- Hidden Input - store 'TICK' or blank -->
            <input type="hidden" 
                   id="${checkboxId}" 
                   name="${component.name}" 
                   value="${isChecked ? 'TICK' : ''}"
                   data-component-name="${component.name}"
                   data-type="checkbox"
                   data-readonly="${isReadonly}"
                   ${requiredAttr}>
        </div>
    `;
    
    // ✅ Store value in workflow data
    currentWorkflowData[component.name] = isChecked ? 'TICK' : '';
    console.log(`✅ INPUT_CHECKBOX rendered: ${component.name}, Value: '${currentWorkflowData[component.name]}', Readonly: ${isReadonly}`);
    
    return;
}
        
        // ===== HANDLE: INPUT_IMAGE_DISPLAY =====
if (componentType === 'INPUT_IMAGE_DISPLAY') {
    const sourceComponent = component.compcondition || component.COMPCONDITION || '';
    const imagePaths = component.image_paths || [];
    const defaultValue = component.default_value || '';
    const componentTitle = component.title || component.TITLE || component.name;
    const isMandatory = component.mandatory === 'Y' || component.mandatory === true;
    
    console.log(`Rendering INPUT_IMAGE_DISPLAY: ${component.name}, Source: ${sourceComponent}`);
    
    // ADD TITLE/LABEL FIRST (sama seperti komponen lain)
    formHTML += `
        <label class="form-label${isMandatory ? ' required' : ''}" style="
            display: block; 
            font-weight: 600; 
            margin-bottom: 10px; 
            color: #333; 
            font-size: 16px;">
            ${escapeHtml(componentTitle)}
            ${isMandatory ? ' <span style="color: red;">*</span>' : ''}
        </label>
    `;
    
    if (imagePaths.length > 0 || defaultValue) {
        // Parse image paths
        let images = [];
        if (imagePaths.length > 0) {
            images = imagePaths;
        } else if (defaultValue) {
            try {
                if (defaultValue.startsWith('[')) {
                    images = JSON.parse(defaultValue);
                } else {
                    images = [defaultValue];
                }
            } catch (e) {
                images = [defaultValue];
            }
        }
        
        formHTML += `
            <div class="image-display-container" style="
                padding: 15px; 
                background: #f8f9fa; 
                border: 2px solid #007bff; 
                border-radius: 8px; 
                margin-bottom: 15px;">
                
                <div class="image-display-grid" style="
                    display: grid; 
                    grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); 
                    gap: 15px;">
                    ${images.map((imagePath, idx) => `
                        <div class="image-display-item" style="text-align: center;">
                            <div class="image-wrapper" style="
                                position: relative; 
                                overflow: hidden; 
                                border-radius: 8px; 
                                background: #fff; 
                                padding: 5px;
                                border: 2px solid #ddd;">
                                <img src="${escapeHtml(imagePath)}" 
                                     alt="Image ${idx + 1}" 
                                     class="img-display-preview"
                                     onclick="openImageModal('${escapeHtml(imagePath).replace(/'/g, "\\'")}')"
                                     onerror="this.src='data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 width=%22100%22 height=%22100%22%3E%3Ctext x=%2250%25%22 y=%2250%25%22 text-anchor=%22middle%22%3EImage not found%3C/text%3E%3C/svg%3E'"
                                     style="
                                        width: 100%; 
                                        max-width: 250px; 
                                        height: auto; 
                                        max-height: 250px; 
                                        object-fit: contain; 
                                        cursor: pointer; 
                                        transition: transform 0.2s, box-shadow 0.2s; 
                                        border-radius: 4px;"
                                     onmouseover="this.style.transform='scale(1.05)'; this.style.boxShadow='0 4px 12px rgba(0,0,0,0.15)';"
                                     onmouseout="this.style.transform='scale(1)'; this.style.boxShadow='none';">
                            </div>
                            <div class="image-info" style="
                                margin-top: 8px; 
                                font-size: 11px; 
                                color: #6c757d; 
                                word-break: break-all;">
                                ${escapeHtml(imagePath.split('/').pop())}
                            </div>
                        </div>
                    `).join('')}
                </div>
                
                <!-- Hidden input to store value -->
                <input type="hidden" 
                       id="${fieldId}" 
                       name="${component.name}" 
                       value="${escapeHtml(defaultValue)}"
                       data-component-name="${component.name}">
                
                <div class="image-display-info" style="
                    margin-top: 15px; 
                    padding: 10px; 
                    background: #e7f3ff; 
                    border-radius: 6px; 
                    border-left: 4px solid #007bff; 
                    font-size: 12px; 
                    color: #666;">
                    ${images.length} image(s) displayed<br>
                    <small style="color: #999;">🔒 Read-only field - Click image to view full size</small>
                </div>
            </div>
        `;
        
        // Store value in currentWorkflowData
        currentWorkflowData[component.name] = defaultValue;
        
    } else {
        // No image available
        formHTML += `
            <div class="image-display-container" style="
                padding: 30px; 
                background: #f8f9fa; 
                border: 2px dashed #dee2e6; 
                border-radius: 8px; 
                text-align: center; 
                color: #666;
                margin-bottom: 15px;">
                <div style="font-size: 48px; margin-bottom: 15px;">📷</div>
                <div style="font-size: 16px; font-weight: 600; margin-bottom: 10px;">
                    No image available
                </div>
                <small style="color: #999;">
                    Image from component: <strong>${escapeHtml(sourceComponent)}</strong><br>
                    (Image will appear after capture in previous step)
                </small>
                
                <!-- Hidden input -->
                <input type="hidden" 
                       id="${fieldId}" 
                       name="${component.name}" 
                       value=""
                       data-component-name="${component.name}">
            </div>
        `;
    }
    
    console.log(`✅ INPUT_IMAGE_DISPLAY rendered: ${component.name}`);
    
    // SKIP normal form-group rendering
    formHTML += `</div>`; // Close form-group
    return; // Skip to next component
}

        // ===== NORMAL FORM GROUP for other components =====
        formHTML += `
            <div class="form-group">
                <label class="form-label ${requiredClass}" for="${fieldId}">
                    ${component.title || component.name}
                    ${component.mandatory ? ' <span style="color: red;">*</span>' : ''}
                </label>`;
        
        // Handle INPUT_CAMERA with MULTIPLE support
        if (componentType === 'INPUT_CAMERA') {
            const cameraMode = (component.compcondition || component.COMPCONDITION || 'SINGLE').toUpperCase();
            const isMultiple = cameraMode === 'MULTIPLE';
            const maxImages = isMultiple ? 10 : 1;
            
            let existingImages = [];
            if (existingValue) {
                if (typeof existingValue === 'string') {
                    try {
                        existingImages = JSON.parse(existingValue);
                        if (!Array.isArray(existingImages)) {
                            existingImages = [existingValue];
                        }
                    } catch(e) {
                        existingImages = [existingValue];
                    }
                } else if (Array.isArray(existingValue)) {
                    existingImages = existingValue;
                } else {
                    existingImages = [existingValue];
                }
            }
            
            currentWorkflowData[component.name] = existingImages.length > 0 
                ? (isMultiple ? existingImages : existingImages[0]) 
                : (isMultiple ? [] : null);
            
            formHTML += `
                <div class="camera-container ${existingImages.length > 0 ? 'has-image' : ''}" id="camera_container_${index}">
                    <input type="file" 
                           class="camera-input" 
                           id="${fieldId}" 
                           name="${component.name}" 
                           accept="image/*"
                           capture="camera"
                           ${isMultiple ? 'multiple' : ''}
                           ${requiredAttr}
                           onchange="handleCameraCapture(this, ${index}, '${cameraMode}')"
                           style="display: none;">
                    
                    <div class="camera-buttons">
                        <button type="button" 
                                class="camera-button btn btn-secondary" 
                                onclick="document.getElementById('${fieldId}').click()"
                                style="padding: 10px 15px; margin-bottom: 10px; margin-right: 10px;">
                            📷 ${isMultiple ? 'Add Photos' : 'Take Photo'} ${component.mandatory ? '*' : ''}
                        </button>
                        
                        ${isMultiple && existingImages.length > 0 ? `
                            <button type="button" 
                                    class="clear-all-button btn btn-danger" 
                                    onclick="clearAllImages(${index})"
                                    style="padding: 10px 15px; margin-bottom: 10px;">
                                🗑️ Clear All
                            </button>
                        ` : ''}
                    </div>
                    
                    <div class="image-preview" id="preview_${index}">
                        ${existingImages.length > 0 ? generateImagePreview(existingImages, index, isMultiple) : ''}
                    </div>
                    
                    <div class="camera-info" style="font-size: 12px; color: #666; margin-top: 5px;">
                        Mode: <strong>${cameraMode}</strong> | 
                        ${isMultiple ? `Multiple images (max ${maxImages})` : 'Single image only'}
                    </div>
                </div>
            `;
        }
        
        // Handle INPUT_DATETIME
else if (componentType === 'INPUT_DATETIME') {
    const keyboardAttrs = generateMobileKeyboardAttributes(component);
    
    // ✅ FIX: Format value sesuai input type
    let displayValue = existingValue;
    if (displayValue) {
        if (keyboardAttrs.inputType === 'datetime-local') {
            // Input datetime-local butuh format YYYY-MM-DDTHH:MM (dengan T)
            displayValue = displayValue.replace(' ', 'T');
        } else if (keyboardAttrs.inputType === 'date') {
            // Input date butuh format YYYY-MM-DD (ambil date part saja)
            displayValue = displayValue.split(' ')[0];
        } else if (keyboardAttrs.inputType === 'time') {
            // Input time butuh format HH:MM (ambil time part saja)
            const timePart = displayValue.split(' ')[1] || displayValue;
            displayValue = timePart.substring(0, 5); // HH:MM only
        }
    }
    
    formHTML += `<input type="${keyboardAttrs.inputType}" 
                       class="form-control datetime-input" 
                       id="${fieldId}" 
                       name="${component.name}" 
                       value="${escapeHtml(displayValue)}" 
                       ${requiredAttr}
                       ${keyboardAttrs.inputMode}
                       ${keyboardAttrs.pattern}
                       ${keyboardAttrs.autocomplete}
                       ${keyboardAttrs.spellcheck}
                       ${keyboardAttrs.autocapitalize}
                       placeholder="${keyboardAttrs.placeholder}"
                       title="${keyboardAttrs.title}"
                       onchange="normalizeDateTimeValue(this)"
                       data-component-name="${component.name}">`;
}

        // Handle INPUTBOX dengan DataListREF support
        else if (componentType === 'INPUTBOX' || componentType === 'INPUTBOX_FULLLINE' || componentType === 'INPUTBOX_HALFLINE') {
            const width = (component.type.includes('FULLLINE') || component.type === 'INPUTBOX') 
                ? '100%' 
                : (component.type.includes('HALFLINE') ? '50%' : 'auto');
            
            const isReadonly = component.readonly === true;
            const readonlyAttr = isReadonly ? 'readonly' : '';
            const readonlyClass = isReadonly ? 'readonly-field' : '';
            const readonlyStyle = isReadonly ? 'background-color: #e9ecef; cursor: not-allowed;' : '';
            
            const isAutoFillTarget = (component.compcondition || '').includes('DataListREF');
            let autoFillConfig = null;
            
            if (isAutoFillTarget) {
                const refPattern = /^DataListREF_([^_]+)_to_(RefValue#\d{2})$/i;
                const matches = component.compcondition.match(refPattern);
                
                if (matches) {
                    autoFillConfig = {
                        source_comp_name: matches[1],
                        target_column: matches[2],
                        is_auto_fill: true
                    };
                    
                    console.log(`Auto-fill target: ${component.name}`, autoFillConfig);
                }
            }
            
            const keyboardAttrs = generateMobileKeyboardAttributes(component);
            
            formHTML += `
                <div class="inputbox-container">
                    <input type="${keyboardAttrs.inputType}" 
                           class="form-control ${isAutoFillTarget ? 'auto-fill-target' : ''} ${readonlyClass}" 
                           id="${fieldId}" 
                           name="${component.name}" 
                           value="${escapeHtml(existingValue)}" 
                           style="width: ${width}; ${isAutoFillTarget ? 'background-color: #f0f8ff; border: 2px dashed #007bff;' : readonlyStyle}" 
                           ${isAutoFillTarget || isReadonly ? 'readonly' : ''}
                           ${requiredAttr}
                           ${keyboardAttrs.inputMode}
                           ${keyboardAttrs.pattern}
                           ${keyboardAttrs.autocomplete}
                           ${keyboardAttrs.spellcheck}
                           ${keyboardAttrs.autocapitalize}
                           placeholder="${isAutoFillTarget ? 'Will be filled automatically' : (isReadonly ? 'Read-only field' : keyboardAttrs.placeholder)}"
                           title="${isReadonly ? 'This field is read-only (value from previous step)' : keyboardAttrs.title}"
                           data-component-name="${component.name}"
                           data-component-index="${index}"
                           ${isAutoFillTarget ? `data-auto-fill="true" data-source-comp-name="${autoFillConfig.source_comp_name}" data-target-column="${autoFillConfig.target_column}"` : ''}>
                    
                    ${isAutoFillTarget ? `
                        <div class="auto-fill-info" style="font-size: 12px; color: #007bff; margin-top: 5px; padding: 5px; background: #e7f3ff; border-radius: 3px;">
                            <strong>Auto-fill from:</strong> ${autoFillConfig.source_comp_name} → ${autoFillConfig.target_column}
                        </div>
                    ` : ''}
                    
                    ${isReadonly && !isAutoFillTarget ? `
                        <div class="readonly-info" style="font-size: 12px; color: #666; margin-top: 5px; padding: 5px; background: #f8f9fa; border-radius: 3px;">
                            🔒 <strong>Read-only field</strong> - Value from previous step
                        </div>
                    ` : ''}
                </div>
            `;
        }
        // Handle INPUT_BARCODE
        else if (componentType === 'INPUT_BARCODE') {
            formHTML += `
                <div class="qr-container" style="border: 1px solid #ddd; border-radius: 6px; padding: 15px; margin-bottom: 10px;">
                    <input type="text" 
                           class="form-control" 
                           id="${fieldId}" 
                           name="${component.name}" 
                           value="${escapeHtml(existingValue)}" 
                           ${requiredAttr}
                           data-component-name="${component.name}"
                           data-component-index="${index}"
                           placeholder="QR Code will appear here"
                           style="margin-bottom: 10px;">
                    
                    <div class="qr-buttons" style="display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 10px;">
                        <button type="button" 
                                class="btn btn-primary" 
                                id="start_scan_${index}"
                                onclick="startBarcodeScanner(${index})"
                                style="padding: 8px 15px; flex: 1; min-width: 120px;">
                            Start QR Scanner
                        </button>
                        
                        <button type="button" 
                                class="btn btn-danger" 
                                id="stop_scan_${index}"
                                onclick="stopBarcodeScanner(${index})"
                                style="padding: 8px 15px; flex: 1; min-width: 120px; display: none;">
                            Stop Scanner
                        </button>
                        
                        <button type="button" 
                                class="btn btn-outline-secondary" 
                                onclick="clearBarcodeInput(${index})"
                                style="padding: 8px 15px;">
                            Clear
                        </button>
                    </div>
                    
                    <div id="barcode_scanner_${index}" 
                         class="qr-scanner-container"
                         style="width: 100%; max-width: 400px; margin: 0 auto; display: none; 
                                border: 1px solid #ccc; border-radius: 4px; background: #000;">
                    </div>
                    
                    <div id="scanner_status_${index}" 
                         class="scanner-status" 
                         style="font-size: 12px; color: #666; text-align: center; margin-top: 8px; 
                                padding: 5px; border-radius: 3px; background: #f8f9fa;">
                        Ready to scan QR Code
                    </div>
                    
                    <div class="qr-info" style="font-size: 12px; color: #666; margin-top: 5px;">
                        Format: <strong>QR Code Only</strong> | 
                        Camera will open for real-time scanning
                    </div>
                </div>
            `;
        }
        // Handle INPUT_OCR
        else if (componentType === 'INPUT_OCR') {
            const machineType = component.compcondition || 'MachineParameter1';
            
            formHTML += `
                <div class="ocr-container" style="border: 2px solid #007bff; border-radius: 8px; padding: 15px; margin-bottom: 10px; background: #f0f8ff;">
                    <input type="text" 
                           class="form-control ocr-result-input" 
                           id="${fieldId}" 
                           name="${component.name}" 
                           value="${escapeHtml(existingValue)}" 
                           ${requiredAttr}
                           readonly
                           data-component-name="${component.name}"
                           data-machine-type="${machineType}"
                           placeholder="OCR result will appear here"
                           style="background-color: #f0f8ff; border: 2px dashed #007bff; font-family: 'Courier New', monospace; margin-bottom: 10px;">
                    
                    <div class="ocr-buttons" style="display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 10px;">
                        <button type="button" 
                                class="btn btn-primary ocr-scan-button" 
                                id="btn_ocr_${index}"
                                onclick="startOCRScan(${index})"
                                style="padding: 10px 20px; flex: 1; min-width: 150px;">
                            📷 Scan Machine Parameters
                        </button>
                        
                        <button type="button" 
                                class="btn btn-outline-secondary" 
                                onclick="clearOCRInput(${index})"
                                style="padding: 10px 15px;">
                            🗑️ Clear
                        </button>
                    </div>
                    
                    <div id="ocr_status_${index}" 
                         class="ocr-status" 
                         style="font-size: 12px; color: #666; text-align: center; margin-top: 8px; 
                                padding: 8px; border-radius: 4px; background: #f8f9fa;">
                        Ready to scan
                    </div>
                    
                    <div class="ocr-info" style="font-size: 12px; color: #666; margin-top: 8px; padding: 10px; background: #e7f3ff; border-radius: 6px; border-left: 4px solid #007bff;">
                        <strong>Machine Type:</strong> ${machineType}<br>
                        <small>Will send OCR request to Arahma service</small>
                    </div>
                </div>
            `;
        }
        // Handle INPUT_IDGENERATOR
        else if (componentType === 'INPUT_IDGENERATOR') {
            const generatorType = component.compcondition || 'TYPE=1';
            const generatorConfig = component.generator_config || {};
            const previewId = component.generated_value || '';
            const scopeDisplay = generatorConfig.scope || 'LOCAL';
            const scopeColor = scopeDisplay === 'GLOBAL' ? '#007bff' : '#28a745';
            
            formHTML += `
                <div class="id-generator-container" style="border: 2px solid ${scopeColor}; border-radius: 8px; padding: 15px; margin-bottom: 10px; background: ${scopeDisplay === 'GLOBAL' ? '#f0f8ff' : '#f8fff8'};">
                    <input type="text" 
                           class="form-control id-generator-input" 
                           id="${fieldId}" 
                           name="${component.name}" 
                           value="${escapeHtml(existingValue || previewId)}" 
                           ${requiredAttr}
                           readonly
                           data-generator-type="${generatorType}"
                           data-component-name="${component.name}"
                           placeholder="ID will be generated automatically"
                           style="background-color: ${scopeDisplay === 'GLOBAL' ? '#f0f8ff' : '#f0f8f0'}; border: 2px dashed ${scopeColor}; font-family: 'Courier New', monospace; font-weight: bold; color: #155724;">
                    
                    <div class="id-generator-buttons" style="display: flex; gap: 10px; margin-top: 10px;">
                        <button type="button" 
                                class="btn btn-success" 
                                onclick="generateIDPreview(${index})"
                                style="padding: 8px 15px; flex: 1; background-color: ${scopeColor};">
                            🔄 Generate New ID
                        </button>
                        
                        <button type="button" 
                                class="btn btn-outline-secondary" 
                                onclick="clearIDGenerator(${index})"
                                style="padding: 8px 15px;">
                            🗑️ Clear
                        </button>
                    </div>
                    
                    <div class="id-generator-info" style="font-size: 12px; color: #666; margin-top: 8px; padding: 10px; background: ${scopeDisplay === 'GLOBAL' ? '#e7f3ff' : '#e8f5e8'}; border-radius: 6px; border-left: 4px solid ${scopeColor};">
                        <strong>Type:</strong> ${generatorType}<br>
                        <strong>Scope:</strong> <span style="color: ${scopeColor}; font-weight: bold;">${scopeDisplay}</span><br>
                        ${scopeDisplay === 'GLOBAL' 
                            ? '<small>ID is unique across all workflows globally</small>' 
                            : '<small>ID is unique within this workflow only</small>'}
                    </div>
                </div>
            `;
        }
        // Handle INPUT_DROPBOX
        else if (componentType === 'INPUT_DROPBOX') {
            const allowManualInput = (component.option || '').toLowerCase().includes('allow_manual_input');
            const dropdownOptions = component.dropdown_options || [];
            const hasOptions = dropdownOptions.length > 0;
            
            const isReadonly = component.readonly === true;
            const readonlyAttr = isReadonly ? 'readonly' : '';
            const readonlyClass = isReadonly ? 'readonly-field' : '';
            
            const isSourceDropdown = (component.compcondition || '').includes('DataListREF');
            const datalistSource = component.datalist_source || component.compcondition || '';
            
            console.log(`Rendering INPUT_DROPBOX: ${component.name}`, {
                workflow: selectedWorkflow,
                compName: component.name,
                datalistSource: datalistSource,
                optionsCount: dropdownOptions.length,
                allowManual: allowManualInput,
                isSourceDropdown: isSourceDropdown,
                isReadonly: isReadonly, 
                condition: component.compcondition
            });
            
            if (isReadonly) {
                formHTML += `
                    <div class="dropbox-container">
                        <input type="text" 
                               class="form-control readonly-field" 
                               id="${fieldId}" 
                               name="${component.name}" 
                               value="${escapeHtml(existingValue)}" 
                               readonly
                               ${requiredAttr}
                               title="This field is read-only (value from previous step)"
                               style="background-color: #e9ecef; cursor: not-allowed;">
                        
                        <div class="readonly-info" style="font-size: 12px; color: #666; margin-top: 5px; padding: 5px; background: #f8f9fa; border-radius: 3px;">
                            🔒 <strong>Read-only field</strong> - Value from previous step
                        </div>
                    </div>
                `;
            } else {
                formHTML += `
                    <div class="dropbox-container" style="position: relative;">
                        <input type="text" 
                               class="form-control dropbox-input" 
                               id="${fieldId}" 
                               name="${component.name}" 
                               value="${escapeHtml(existingValue)}" 
                               ${requiredAttr}
                               ${allowManualInput ? '' : 'readonly'}
                               placeholder="${allowManualInput ? 'Type or select from list' : 'Select from list'}"
                               autocomplete="off"
                               data-component-index="${index}"
                               data-component-name="${component.name}"
                               data-datalist-source="${datalistSource}"
                               data-allow-manual="${allowManualInput}"
                               data-workflow-name="${selectedWorkflow}"
                               data-is-source-dropdown="${isSourceDropdown}"
                               style="padding-right: 35px;">
                        
                        <button type="button" 
                                class="dropdown-toggle-btn" 
                                onclick="toggleDropdownList(${index})"
                                style="position: absolute; right: 8px; top: 50%; transform: translateY(-130%); 
                                       background: none; border: none; cursor: pointer; font-size: 16px; color: #666;"
                                title="Show options">
                            ▼
                        </button>
                        
                        <div id="dropbox_list_${index}" 
                             class="dropbox-list" 
                             style="display: none; position: absolute; z-index: 1000; width: 100%; 
                                    max-height: 200px; overflow-y: auto; background: white; 
                                    border: 1px solid #ddd; border-radius: 4px; margin-top: 2px; 
                                    box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
                            ${hasOptions ? generateDropdownListHTML(dropdownOptions, index) : 
                              '<div style="padding: 10px; color: #999; text-align: center;">No options available</div>'}
                        </div>
                        
                        <div class="dropbox-info" style="font-size: 12px; color: #666; margin-top: 5px;">
                            ${allowManualInput ? 'Manual input allowed' : 'Select from list only'} | 
                            <strong>${dropdownOptions.length}</strong> option(s) available
                            ${datalistSource ? `<br><small>Source: <strong>${datalistSource}</strong></small>` : ''}
                            ${isSourceDropdown ? '<br><span style="color: #007bff;">✨ Selection will auto-fill related fields</span>' : ''}
                        </div>
                    </div>
                `;
            }
        }
        // Handle INPUT_TABLE
        else if (componentType === 'INPUT_TABLE') {
            const tableConfig = component.table_config || {};
            const allowNotes = component.allow_notes || false;
            
            console.log(`Rendering INPUT_TABLE: ${component.name}`, {
                workflow: selectedWorkflow,
                config: tableConfig,
                allowNotes: allowNotes
            });
            
            formHTML += `
                <div class="table-container" id="table_container_${index}">
                    <div class="table-loading" style="padding: 20px; text-align: center; color: #666;">
                        ⏳ Loading table data...
                    </div>
                </div>
                
                <div class="table-info" style="font-size: 12px; color: #666; margin-top: 5px;">
                    📊 Table will be generated from DataList sources
                    ${allowNotes ? '<br>📝 Notes field is enabled' : ''}
                </div>
            `;
            
            component._needsTableInit = true;
            component._tableIndex = index;
            component._tableConfig = tableConfig;
            component._allowNotes = allowNotes;
        }
        // Handle all other types (TEXTBOX, SELECT, etc.)
        else {
            switch (componentType) {
                case 'TEXTBOX':
                case 'TEXTBOX_FULLLINE':
                case 'FORMTABLE_INPUT':
                case 'TABLE_INPUT':
                    const width = (component.type.includes('FULLLINE') || component.type === 'INPUTBOX') 
                        ? '100%' 
                        : (component.type.includes('HALFLINE') ? '50%' : 'auto');
                    
                    const keyboardAttrs = generateMobileKeyboardAttributes(component);
                    
                    formHTML += `<input type="${keyboardAttrs.inputType}" 
                                       class="form-control" 
                                       id="${fieldId}" 
                                       name="${component.name}" 
                                       value="${escapeHtml(existingValue)}" 
                                       style="width: ${width};" 
                                       ${requiredAttr}
                                       ${keyboardAttrs.inputMode}
                                       ${keyboardAttrs.pattern}
                                       ${keyboardAttrs.autocomplete}
                                       ${keyboardAttrs.spellcheck}
                                       ${keyboardAttrs.autocapitalize}
                                       placeholder="${keyboardAttrs.placeholder}"
                                       title="${keyboardAttrs.title}">`;
                    break;

                case 'SELECT':
                    formHTML += `<select class="form-control" id="${fieldId}" name="${component.name}" ${requiredAttr}>`;
                    formHTML += `<option value="">-- Select Option --</option>`;
                    if (component.option) {
                        const options = component.option.split(',');
                        options.forEach(option => {
                            const selected = existingValue === option.trim() ? 'selected' : '';
                            formHTML += `<option value="${escapeHtml(option.trim())}" ${selected}>${escapeHtml(option.trim())}</option>`;
                        });
                    }
                    formHTML += `</select>`;
                    break;

                default:
                    const defaultKeyboardAttrs = generateMobileKeyboardAttributes({type: component.type, compcondition: null});
                    formHTML += `<input type="${defaultKeyboardAttrs.inputType}" 
                                       class="form-control" 
                                       id="${fieldId}" 
                                       name="${component.name}" 
                                       value="${escapeHtml(existingValue)}" 
                                       ${requiredAttr}
                                       ${defaultKeyboardAttrs.inputMode}
                                       ${defaultKeyboardAttrs.autocomplete}
                                       ${defaultKeyboardAttrs.spellcheck}
                                       ${defaultKeyboardAttrs.autocapitalize}
                                       placeholder="${defaultKeyboardAttrs.placeholder}">`;
            }
        }
        
        formHTML += `</div>`;
    });

   
    document.getElementById('formContainer').innerHTML = formHTML;

setTimeout(() => {
    setupInputValidation();
    
    // STEP 1: Setup MachineID and ProductName listeners FIRST
    console.log('Setting up table dependency listeners before table initialization...');
    setupTableDependencyListeners(); // ← GANTI INI
    
    // STEP 2: Initialize ID Generators
    setTimeout(() => {
        initializeIDGenerators();
    }, 500);
    
    // STEP 3: Initialize tables AFTER listeners ready
    console.log('Initializing tables after listener setup...');
    setTimeout(() => {
        initializeAllTables();
    }, 1000);
    
    // STEP 4: Auto-fill code (existing)
    setTimeout(() => {
        console.log('Checking for auto-fill needs after render...');
        if (isExistingWorkflow && workflowEntryId && currentStep > 1) {
            const previousStepNumber = currentStep - 1;
            console.log(`Loading previous step ${previousStepNumber} data for auto-fill...`);
            loadPreviousStepDataForAutoFill(workflowEntryId, previousStepNumber);
        }
    }, 1500);
    
}, 100);

}

function updateScannerStatus(componentIndex, status) {
    const statusElement = document.getElementById(`scanner_status_${componentIndex}`);
    if (statusElement) {
        statusElement.textContent = status;
        
        // Update styling based on status
        statusElement.style.padding = '5px';
        statusElement.style.borderRadius = '3px';
        statusElement.style.fontSize = '12px';
        statusElement.style.textAlign = 'center';
        statusElement.style.marginTop = '8px';
        
        if (status.includes('aktif') || status.includes('Scanner aktif')) {
            statusElement.style.background = '#d4edda';
            statusElement.style.color = '#155724';
            statusElement.style.border = '1px solid #c3e6cb';
        } else if (status.includes('Gagal') || status.includes('error')) {
            statusElement.style.background = '#f8d7da';
            statusElement.style.color = '#721c24';
            statusElement.style.border = '1px solid #f5c6cb';
        } else if (status.includes('dihentikan')) {
            statusElement.style.background = '#fff3cd';
            statusElement.style.color = '#856404';
            statusElement.style.border = '1px solid #ffeaa7';
        } else {
            statusElement.style.background = '#f8f9fa';
            statusElement.style.color = '#666';
            statusElement.style.border = '1px solid #dee2e6';
        }
    }
}

// Start QR Code scanner with backend configuration
function startBarcodeScanner(componentIndex, condition = 'QR') {
    console.log(`Starting QR Code scanner ${componentIndex}`);
    
    const currentState = getQRScannerState(componentIndex);
    if (currentState === QR_SCANNER_STATES.RUNNING) {
        console.log(`QR Scanner ${componentIndex} is already active`);
        return;
    }
    
    if (currentState === QR_SCANNER_STATES.STARTING) {
        console.log(`QR Scanner ${componentIndex} is currently starting`);
        return;
    }
    
    if (typeof Html5Qrcode === 'undefined') {
        setQRScannerState(componentIndex, QR_SCANNER_STATES.ERROR, 'Html5Qrcode library is not available');
        showMessage('QR Code scanner library is not available', 'error');
        return;
    }

    const scannerId = `barcode_scanner_${componentIndex}`;
    const scannerElement = document.getElementById(scannerId);
    const inputField = document.getElementById(`field_${componentIndex}`);
    
    if (!scannerElement) {
        setQRScannerState(componentIndex, QR_SCANNER_STATES.ERROR, 'Scanner element not found');
        showMessage('Scanner element not found', 'error');
        return;
    }
    
    if (!inputField) {
        setQRScannerState(componentIndex, QR_SCANNER_STATES.ERROR, 'Input field not found');
        showMessage('Input field not found', 'error');
        return;
    }

    const component = workflowComponents[componentIndex];
    const qrDelimiter = component.qr_delimiter || '';
    const qrDataIndexes = component.qr_data_indexes || [];

    if (qrScannersMap.has(componentIndex)) {
        stopBarcodeScanner(componentIndex);
        setTimeout(() => startQRScannerInternal(componentIndex, qrDelimiter, qrDataIndexes), 500);
        return;
    }
    
    startQRScannerInternal(componentIndex, qrDelimiter, qrDataIndexes);
}

function startQRScannerInternal(componentIndex, qrDelimiter = '', qrDataIndexes = []) {
    const scannerId = `barcode_scanner_${componentIndex}`;
    const scannerElement = document.getElementById(scannerId);
    const inputField = document.getElementById(`field_${componentIndex}`);
    const startButton = document.getElementById(`start_scan_${componentIndex}`);
    const stopButton = document.getElementById(`stop_scan_${componentIndex}`);
    
    setQRScannerState(componentIndex, QR_SCANNER_STATES.STARTING);
    
    // Update UI
    if (scannerElement) {
        scannerElement.style.display = 'block';
        scannerElement.innerHTML = '';
    }
    
    if (startButton) startButton.style.display = 'none';
    if (stopButton) stopButton.style.display = 'inline-block';
    
    // Create QR scanner instance
    let html5QrCode;
    try {
        html5QrCode = new Html5Qrcode(scannerId);
        qrScannersMap.set(componentIndex, html5QrCode);
    } catch (error) {
        setQRScannerState(componentIndex, QR_SCANNER_STATES.ERROR, error.message);
        showMessage('Gagal membuat QR scanner', 'error');
        resetQRScannerUI(componentIndex);
        return;
    }
    
    // QR Code configuration
    const qrConfig = {
        fps: 10,
        qrbox: function(viewfinderWidth, viewfinderHeight) {
            let qrboxSize = Math.min(viewfinderWidth, viewfinderHeight) * 0.7;
            return {
                width: Math.min(qrboxSize, 250),
                height: Math.min(qrboxSize, 250) // Square untuk QR Code
            };
        },
        aspectRatio: 1.0,
        disableFlip: false
    };

    if (typeof Html5QrcodeSupportedFormats !== 'undefined') {
        qrConfig.formatsToSupport = [Html5QrcodeSupportedFormats.QR_CODE];
    }
    
    const cameraConfig = { facingMode: "environment" };
    console.log(`Starting QR scanner ${componentIndex} with config:`, qrConfig);
    
    // Start QR scanning
    html5QrCode.start(
        cameraConfig,
        qrConfig,
    
        (decodedText, decodedResult) => {
            console.log(`QR Code raw data: ${decodedText}`);

         
            if (selectedWorkflow && currentStepId) {
                const componentName = workflowComponents[componentIndex].name;
                
                
                processBarcodeWithBackend(componentName, decodedText)
                    .then(result => {
                        // Set display data untuk user
                        if (inputField) {
                            inputField.value = result.display_data;
                            inputField.setAttribute('data-raw-value', result.raw_data);
                        }
                        
                        // Store RAW data untuk submit
                        currentWorkflowData[componentName] = result.raw_data;
                        
                        const message = result.qr_processed 
                            ? `QR processed: ${result.display_data}` 
                            : `QR scanned: ${result.display_data}`;
                        showMessage(message, 'success');
                    })
                    .catch(error => {
                        console.error('Backend processing failed:', error);
                        
                        if (inputField) {
                            inputField.value = decodedText;
                            inputField.setAttribute('data-raw-value', decodedText);
                        }
                        currentWorkflowData[componentName] = decodedText;
                        showMessage(`QR scanned (no processing): ${decodedText.substring(0, 50)}...`, 'warning');
                    });
            } else {
                
                const processedData = processQRCodeData(decodedText, qrDelimiter, qrDataIndexes);
                if (inputField) {
                    inputField.value = processedData;
                    inputField.setAttribute('data-raw-value', decodedText);
                }
                currentWorkflowData[workflowComponents[componentIndex].name] = decodedText;
            }

            // Auto-stop scanner setelah scan
            setTimeout(() => {
                if (getQRScannerState(componentIndex) === QR_SCANNER_STATES.RUNNING) {
                    stopBarcodeScanner(componentIndex);
                }
            }, 1000);
        },
        (errorMessage) => {
            if (errorMessage && !errorMessage.includes('NotFoundException')) {
                console.debug(`QR Scanner error: ${errorMessage}`);
            }
        }
    ).then(() => {
        setQRScannerState(componentIndex, QR_SCANNER_STATES.RUNNING);
        console.log(`QR Scanner ${componentIndex} started successfully`);
    }).catch(err => {
        console.error(`Failed to start QR scanner ${componentIndex}:`, err);
        handleQRScannerError(componentIndex, err, qrConfig);
    });
}

// SIMPLIFIED: QR Code validation (no format checking needed)
function validateQRCodeInput(inputElement, qrText) {
    // Basic validation
    const isValid = qrText && qrText.trim().length > 0;
    
    if (isValid) {
        // Clear any error styling
        inputElement.style.borderColor = '';
        inputElement.style.backgroundColor = '';
        
        // Remove error message if exists
        const errorDiv = inputElement.parentNode.querySelector('.validation-error');
        if (errorDiv) errorDiv.remove();
        
        console.log(`QR Code valid: ${qrText}`);
    } else {
        // Show error styling
        inputElement.style.borderColor = '#ff4444';
        inputElement.style.backgroundColor = '#fff5f5';
        
        showMessage('QR Code is invalid or empty', 'error');
    }
    
    return isValid;
}

// Handle QR scanner errors
function handleQRScannerError(componentIndex, err, qrConfig) {
    let errorMsg = 'Failed to open the camera for QR scanner';
    
    if (err.name === 'NotAllowedError') {
        errorMsg = 'Camera access denied. Please allow camera permission.';
    } else if (err.name === 'NotFoundError') {
        errorMsg = 'Camera not found on this device.';
    } else if (err.name === 'NotSupportedError') {
        errorMsg = 'QR scanner is not supported on this browser.';
    } else if (err.name === 'NotReadableError') {
        errorMsg = 'Camera is currently being used by another application.';
    } else if (err.message && err.message.includes('device not found')) {
        // Try front camera
        tryFrontCameraForQR(componentIndex, qrConfig);
        return;
    }
    
    showMessage(errorMsg, 'error');
    setQRScannerState(componentIndex, QR_SCANNER_STATES.ERROR, errorMsg);
    resetQRScannerUI(componentIndex);
    qrScannersMap.delete(componentIndex);
}

function tryFrontCameraForQR(componentIndex, qrConfig) {
    const scanner = qrScannersMap.get(componentIndex);
    const inputField = document.getElementById(`field_${componentIndex}`);
    
    if (!scanner) return;
    
    setQRScannerState(componentIndex, QR_SCANNER_STATES.STARTING, 'Mencoba front camera');
    
    scanner.start(
        { facingMode: "user" }, // Front camera
        qrConfig,
        (decodedText, decodedResult) => {
            if (inputField) {
                inputField.value = decodedText;
                const changeEvent = new Event('change', { bubbles: true });
                inputField.dispatchEvent(changeEvent);
            }
            
            showMessage(`QR Code berhasil discan: ${decodedText.substring(0, 100)}${decodedText.length > 100 ? '...' : ''}`, 'success');
            
            setTimeout(() => {
                if (getQRScannerState(componentIndex) === QR_SCANNER_STATES.RUNNING) {
                    stopBarcodeScanner(componentIndex);
                }
            }, 1000);
        },
        (errorMessage) => {
            if (errorMessage && !errorMessage.includes('NotFoundException')) {
                console.debug(`Front camera QR error: ${errorMessage}`);
            }
        }
    ).then(() => {
        setQRScannerState(componentIndex, QR_SCANNER_STATES.RUNNING, 'Menggunakan front camera');
        
    }).catch(frontErr => {
        showMessage('Tidak dapat mengakses kamera manapun', 'error');
        setQRScannerState(componentIndex, QR_SCANNER_STATES.ERROR, 'No camera available');
        resetQRScannerUI(componentIndex);
        qrScannersMap.delete(componentIndex);
    });
}

// Stop QR scanner
function stopBarcodeScanner(componentIndex) {
    console.log(`Stopping QR scanner ${componentIndex}`);
    
    const currentState = getQRScannerState(componentIndex);
    const scanner = qrScannersMap.get(componentIndex);
    
    // Check if can stop
    if (currentState === QR_SCANNER_STATES.IDLE) {
        console.log(`QR Scanner ${componentIndex} sudah idle`);
        resetQRScannerUI(componentIndex);
        return;
    }
    
    setQRScannerState(componentIndex, QR_SCANNER_STATES.STOPPING);
    
    if (scanner) {
        scanner.stop().then(() => {
            console.log(`QR Scanner ${componentIndex} berhasil dihentikan`);
            
            setTimeout(() => {
                try {
                    scanner.clear();
                    console.log(`QR Scanner ${componentIndex} cleared`);
                } catch (clearError) {
                    console.warn(`Clear error for QR scanner ${componentIndex}:`, clearError);
                }
                
                qrScannersMap.delete(componentIndex);
                setQRScannerState(componentIndex, QR_SCANNER_STATES.IDLE);
            }, 200);
            
        }).catch(err => {
            console.error(`Error stopping QR scanner ${componentIndex}:`, err);
            
            // Force cleanup
            setTimeout(() => {
                const scannerElement = document.getElementById(`barcode_scanner_${componentIndex}`);
                if (scannerElement) {
                    scannerElement.innerHTML = '';
                }
                qrScannersMap.delete(componentIndex);
                setQRScannerState(componentIndex, QR_SCANNER_STATES.IDLE);
            }, 200);
        });
    } else {
        setQRScannerState(componentIndex, QR_SCANNER_STATES.IDLE);
    }
    
    resetQRScannerUI(componentIndex);
}

// Reset QR scanner UI
function resetQRScannerUI(componentIndex) {
    const scannerElement = document.getElementById(`barcode_scanner_${componentIndex}`);
    const startButton = document.getElementById(`start_scan_${componentIndex}`);
    const stopButton = document.getElementById(`stop_scan_${componentIndex}`);
    
    if (scannerElement) scannerElement.style.display = 'none';
    if (startButton) startButton.style.display = 'inline-block';
    if (stopButton) stopButton.style.display = 'none';
}


function resetWorkflowFormEnhanced() {
    console.log('Resetting workflow form...');
    
    
    if (barcodeScannersMap && barcodeScannersMap.size > 0) {
        console.log('Stopping all active scanners...');
        
        const cleanupPromises = [];
        barcodeScannersMap.forEach((scanner, index) => {
            const cleanupPromise = new Promise((resolve) => {
                try {
                    if (scanner && scannerInitialized.get(index)) {
                        scanner.stop().then(() => {
                            setTimeout(() => {
                                try {
                                    scanner.clear();
                                } catch (e) {
                                    console.warn('Error clearing scanner:', e);
                                }
                                resolve();
                            }, 200);
                        }).catch(() => {
                            resolve(); // Resolve anyway to not block cleanup
                        });
                    } else {
                        resolve();
                    }
                } catch (e) {
                    console.error('Error stopping scanner:', e);
                    resolve();
                }
            });
            cleanupPromises.push(cleanupPromise);
        });
        
        Promise.all(cleanupPromises).then(() => {
            barcodeScannersMap.clear();
            scannerInitialized.clear();
            console.log('All scanners cleaned up');
        });
    }

    // Reset global variables
    workflowStartTime = null;
    currentWorkflowData = {};
    isWorkflowStarted = false;
    selectedWorkflow = '';
    workflowComponents = [];
    currentStep = 1;
    totalSteps = 1;
    workflowEntryId = null;
    isExistingWorkflow = false;
    currentStepId = '1';
    nextStepId = '1';
    
    // Hide forms and show initial button
    const workflowForm = document.getElementById('workflowForm');
    const workflowSelection = document.getElementById('workflowSelection');
    const stepIndicator = document.getElementById('stepIndicator');
    const initialStartButton = document.getElementById('initialStartButton');
    
    if (workflowForm) workflowForm.style.display = 'none';
    if (workflowSelection) workflowSelection.style.display = 'none';
    if (stepIndicator) stepIndicator.style.display = 'none';
    if (initialStartButton) initialStartButton.style.display = 'block';
    
    // SHOW status sections when returning to main dashboard
    showStatusSections();
    
    // Reset form elements
    const formContainer = document.getElementById('formContainer');
    const workflowSelect = document.getElementById('workflowSelect');
    
    if (formContainer) formContainer.innerHTML = '';
    if (workflowSelect) workflowSelect.value = '';
    
    clearMessage();
}


window.addEventListener('beforeunload', function() {
    console.log('Window closing, cleaning up scanners...');
    
    if (barcodeScannersMap && barcodeScannersMap.size > 0) {
        barcodeScannersMap.forEach((scanner, index) => {
            try {
                if (scanner && scannerInitialized.get(index)) {
                    scanner.stop();
                    setTimeout(() => {
                        try {
                            scanner.clear();
                        } catch (e) {
                            console.warn('Cleanup error:', e);
                        }
                    }, 100);
                }
            } catch (e) {
                console.error('Error cleanup scanner:', e);
            }
        });
        
        barcodeScannersMap.clear();
        scannerInitialized.clear();
    }
});


// Clear QR input
function clearBarcodeInput(componentIndex) {
    const inputField = document.getElementById(`field_${componentIndex}`);
    if (inputField) {
        inputField.value = '';
        
        // Clear validation styling
        inputField.style.borderColor = '';
        inputField.style.backgroundColor = '';
        
        const errorDiv = inputField.parentNode.querySelector('.validation-error');
        if (errorDiv) errorDiv.remove();
        
        setQRScannerState(componentIndex, QR_SCANNER_STATES.IDLE, 'Input dibersihkan');
    }
}

function toggleDropdownList(componentIndex) {
    const listElement = document.getElementById(`dropbox_list_${componentIndex}`);
    const field = document.getElementById(`field_${componentIndex}`);
    const component = workflowComponents[componentIndex];
    
    if (!listElement || !field) return;
    
    // Close all other dropdowns first
    document.querySelectorAll('.dropbox-list').forEach(list => {
        if (list.id !== `dropbox_list_${componentIndex}`) {
            list.style.display = 'none';
        }
    });
    
    if (listElement.style.display === 'none') {
        const currentOptions = component.dropdown_options || [];
        
        if (currentOptions.length === 0) {
           
            console.log(`No options found for ${component.name}, CompCondition: ${component.compcondition || 'EMPTY'}`);
            
            listElement.innerHTML = '<div style="padding: 10px; text-align: center; color: #666;">Loading options...</div>';
            listElement.style.display = 'block';
            
            loadDropdownOptions(componentIndex)
                .then(options => {
                    if (options && options.length > 0) {
                        component.dropdown_options = options;
                        listElement.innerHTML = generateDropdownListHTML(options, componentIndex);
                        console.log(`Loaded ${options.length} options for ${component.name}`);
                    } else {
                    
                        listElement.innerHTML = `
    <div style="padding: 10px; color: #999; text-align: center;">
        ⚠️ No options available<br>
        <small><strong>Workflow:</strong> ${selectedWorkflow}</small><br>
        <small><strong>DataList CompName:</strong> ${component.compcondition || 'Not set'}</small><br>
        <small style="color: #dc3545;">💡 Check query:<br>
        <code>SELECT comp_value FROM data_list<br>
        WHERE workflow_name='${selectedWorkflow}'<br>
        AND comp_name='${component.compcondition}'<br>
        AND is_active=1</code></small>
    </div>`;
                    }
                })
                .catch(error => {
                    console.error('Error loading dropdown options:', error);
                    listElement.innerHTML = `
                        <div style="padding: 10px; color: #dc3545; text-align: center;">
                             Error loading options<br>
                            <small>${error.message}</small><br>
                            <small>CompCondition: ${component.compcondition}</small>
                        </div>`;
                });
        } else {
            // Options already loaded, show them
            listElement.innerHTML = generateDropdownListHTML(currentOptions, componentIndex);
            listElement.style.display = 'block';
        }
        
        // Setup fuzzy search if manual input is allowed
        const allowManual = field.getAttribute('data-allow-manual') === 'true';
        if (allowManual) {
            setupFuzzySearch(componentIndex);
        }
    } else {
        listElement.style.display = 'none';
    }
}


function loadDropdownOptions(componentIndex) {
    const component = workflowComponents[componentIndex];
    const field = document.getElementById(`field_${componentIndex}`);
    
    if (!component || !field) {
        return Promise.reject(new Error('Component or field not found'));
    }
    
    const workflowName = field.getAttribute('data-workflow-name') || selectedWorkflow;
    const datalistCompName = component.compcondition || component.COMPCONDITION || ''; // ✅ Ini adalah comp_name di data_list
    
    console.log(`📥 Loading dropdown options:`);
    console.log(`   Workflow: "${workflowName}"`);
    console.log(`   DataList CompName: "${datalistCompName}"`);
    console.log(`   Component: "${component.name}"`);
    
    return fetch('workflow_form.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: new URLSearchParams({
            action: 'get_dropdown_options',
            workflow_name: workflowName,
            comp_condition: datalistCompName // ✅ Kirim sebagai comp_name
        })
    })
    .then(response => response.json())
    .then(data => {
        console.log('✅ Dropdown options response:', data);
        console.log(`   Loaded ${data.count || 0} option(s) from DataList CompName: "${datalistCompName}"`);
        
        if (data.success) {
            return data.options || [];
        } else {
            throw new Error(data.message || 'Failed to load options');
        }
    });
}

function selectDropboxOption(componentIndex, value) {
    const field = document.getElementById(`field_${componentIndex}`);
    const listElement = document.getElementById(`dropbox_list_${componentIndex}`);
    const component = workflowComponents[componentIndex];
    
    if (field) {
        field.value = value;
        currentWorkflowData[component.name] = value;
        
        // Trigger change event
        const changeEvent = new Event('change', { bubbles: true });
        field.dispatchEvent(changeEvent);
        
        // Clear validation styling
        clearValidationStyling(field);
        
        // Success feedback
        field.style.borderColor = '#28a745';
        field.style.backgroundColor = '#f0fff0';
        setTimeout(() => {
            field.style.borderColor = '';
            field.style.backgroundColor = '';
        }, 1000);
        
        console.log(`✅ Dropdown selected:`, {
    component: component.name,
    datalistCompName: component.compcondition || 'N/A',
    selectedValue: value,
    workflow: selectedWorkflow
});

// Existing auto-fill trigger
const sourceCompName = component.compcondition || component.COMPCONDITION || '';

if (sourceCompName) {
    console.log(`🔗 Triggering auto-fill from DataList CompName: "${sourceCompName}" = "${value}"`);
    triggerAutoFillForRelatedFields(sourceCompName, value);
}
        
  
        if (component.name === 'Product_ID' || field.name === 'Product_ID') {
            console.log('Product_ID changed to:', value, '- Reloading tables...');
            reloadDynamicTables();
        }
    }
    
    // Close dropdown
    if (listElement) {
        listElement.style.display = 'none';
    }
}

function reloadDynamicTables() {
    console.log('🔄 Reloading all dynamic tables...');
    
    // ✅ UPDATED: Use global variables + fallback to DOM fields
    if (!selectedMachineId) {
        const machineField = document.querySelector('[name="MachineID"]');
        selectedMachineId = machineField ? machineField.value.trim() : null;
    }
    
    if (!selectedProductId) {
        const productField = document.querySelector('[name="PartNumber"]'); // ✅ FIXED: Use PartNumber field
        selectedProductId = productField ? productField.value.trim() : null;
    }
    
    console.log('   Selected MachineID:', selectedMachineId || 'EMPTY');
    console.log('   Selected ProductID:', selectedProductId || 'EMPTY');
    
    if (!selectedMachineId || !selectedProductId) {
        console.log('⚠️ Cannot reload tables: Required field(s) not selected');
        showEmptyTablePlaceholders();
        return;
    }
    
    if (!selectedWorkflow || selectedWorkflow.trim() === '') {
        console.error('Cannot reload tables: selectedWorkflow is empty');
        showMessage('Workflow not detected. Please refresh the page.', 'error');
        return;
    }
    
    let tableCount = 0;
    
    workflowComponents.forEach((component, index) => {
        const componentType = (component.type || '').toUpperCase();
        
        if (componentType === 'INPUT_TABLE') {
            tableCount++;
            console.log(`   Reloading table ${tableCount}: ${component.name}`);
            
            const tableConfig = component.table_config || {};
            const allowNotes = component.allow_notes || false;
            
            // Show loading state immediately
            const container = document.getElementById(`table_container_${index}`);
            if (container) {
                container.innerHTML = `
                    <div style="padding: 20px; text-align: center; color: #666;">
                        <div class="spinner" style="display: inline-block; width: 40px; height: 40px; border: 4px solid #f3f3f3; border-top: 4px solid #007bff; border-radius: 50%; animation: spin 1s linear infinite;"></div>
                        <div style="margin-top: 10px;">Reloading table...</div>
                        <small style="display: block; margin-top: 8px; color: #999;">
                            MachineID: <strong>${escapeHtml(selectedMachineId)}</strong><br>
                            ProductID: <strong>${escapeHtml(selectedProductId)}</strong>
                        </small>
                    </div>`;
            }
            
            // Reload with delay for better UX
            setTimeout(() => {
                initializeTable(index, component.name, tableConfig, allowNotes);
            }, 300 * tableCount);
        }
    });
    
    if (tableCount === 0) {
        console.log('⚠️ No INPUT_TABLE components found in form');
    } else {
        console.log(`✅ Triggered reload for ${tableCount} table(s)`);
    }
}

function setupTableDependencyListeners() {
    console.log('Setting up DYNAMIC table dependency listeners...');
    
    // ✅ DYNAMIC: Get all INPUT_TABLE components and their dependencies
    const tableDependencies = [];
    
    workflowComponents.forEach((component, index) => {
        if ((component.type || '').toUpperCase() === 'INPUT_TABLE') {
            const tableConfig = component.table_config || {};
            const rowRefField = tableConfig.row_reference_field || '';
            const colRefField = tableConfig.column_reference_field || '';
            
            if (rowRefField) tableDependencies.push(rowRefField);
            if (colRefField) tableDependencies.push(colRefField);
            
            console.log(`   Table "${component.name}" depends on:`, {
                row: rowRefField || 'None',
                column: colRefField || 'None'
            });
        }
    });
    
    // Remove duplicates
    const uniqueDependencies = [...new Set(tableDependencies)];
    console.log('   Unique dependency fields:', uniqueDependencies);
    
    // ✅ DYNAMIC: Setup listeners for each dependency field
    uniqueDependencies.forEach(fieldName => {
        const field = findFieldByName(fieldName);
        
        if (field) {
            console.log(`   Setting up listener for: ${fieldName}`);
            
            // Remove old listener if exists
            if (field.getAttribute('data-table-listener') === 'true') {
                const newField = field.cloneNode(true);
                field.parentNode.replaceChild(newField, field);
            }
            
            // Get fresh reference after clone
            const freshField = findFieldByName(fieldName);
            if (!freshField) return;
            
            freshField.setAttribute('data-table-listener', 'true');
            
            freshField.addEventListener('change', function(e) {
                const selectedValue = e.target.value.trim();
                console.log(`${fieldName} changed to:`, selectedValue);
                
                // ✅ UPDATE GLOBAL VARIABLES:
                if (fieldName === 'MachineID') {
                    selectedMachineId = selectedValue;
                } else if (fieldName === 'PartNumber') {
                    selectedProductId = selectedValue;
                } else if (fieldName === 'PartName' || fieldName === 'ProductName') {
                    selectedProductName = selectedValue;
                }
                
                if (selectedValue) {
                    setTimeout(() => reloadDynamicTables(), 300);
                } else {
                    showEmptyTablePlaceholders();
                }
            });
            
            console.log(`   ✓ Listener set for ${fieldName}`);
        } else {
            console.warn(`   ✗ Field "${fieldName}" not found, skipping listener`);
        }
    });
    
    // ✅ TRIGGER: If all dependency fields already have values, load tables immediately
    const allFieldsReady = uniqueDependencies.every(fieldName => {
        const field = findFieldByName(fieldName);
        const hasValue = field && field.value.trim();
        
        // ✅ UPDATE GLOBAL VARIABLES on initial load:
        if (hasValue) {
            const value = field.value.trim();
            if (fieldName === 'MachineID') {
                selectedMachineId = value;
            } else if (fieldName === 'PartNumber') {
                selectedProductId = value;
            } else if (fieldName === 'PartName' || fieldName === 'ProductName') {
                selectedProductName = value;
            }
        }
        
        return hasValue;
    });
    
    if (allFieldsReady) {
        console.log('✅ All dependency fields already have values, triggering immediate table load...');
        console.log('   Global vars set:', { selectedMachineId, selectedProductId, selectedProductName });
        setTimeout(() => reloadDynamicTables(), 800);
    } else {
        console.log('⏳ Waiting for dependency fields to be filled...');
    }
    
    console.log('✅ Dynamic table dependency listeners setup complete');
}

function showEmptyTablePlaceholders() {
    workflowComponents.forEach((component, index) => {
        const componentType = (component.type || '').toUpperCase();
        
        if (componentType === 'INPUT_TABLE') {
            const container = document.getElementById(`table_container_${index}`);
            if (container) {
                container.innerHTML = `
                    <div style="padding: 30px; text-align: center; color: #666; background: #f8f9fa; border-radius: 6px; border: 2px dashed #dee2e6;">
                        <div style="font-size: 48px; margin-bottom: 15px;">📋</div>
                        <div style="font-size: 16px; font-weight: 600; margin-bottom: 10px;">Please select a Product ID first</div>
                        <small style="color: #999;">Table will load automatically after selection</small>
                    </div>`;
            }
        }
    });
}

function showTablePlaceholders() {
    console.log('Showing table placeholders (no Product_ID)');
    
    workflowComponents.forEach((component, index) => {
        const componentType = (component.type || '').toUpperCase();
        
        if (componentType === 'INPUT_TABLE') {
            const container = document.getElementById(`table_container_${index}`);
            if (container) {
                container.innerHTML = `
                    <div style="padding: 30px; text-align: center; color: #666; background: #f8f9fa; border-radius: 6px; border: 2px dashed #dee2e6;">
                        <div style="font-size: 48px; margin-bottom: 15px;">📋</div>
                        <div style="font-size: 16px; font-weight: 600; margin-bottom: 10px;">Please select a Product ID first</div>
                        <small style="color: #999;">Table will load automatically after selection</small>
                    </div>`;
            }
        }
    });
}

function findProductIdComponentIndex() {

    for (let i = 0; i < workflowComponents.length; i++) {
        const comp = workflowComponents[i];
        
        // Pattern 1: Exact name match
        if (comp.name === 'Product_ID') {
            console.log('Found Product_ID at index:', i, '(exact name match)');
            return i;
        }
        
        // Pattern 2: Title match
        if (comp.title && comp.title.toLowerCase().includes('product id')) {
            console.log('Found Product_ID at index:', i, '(title match)');
            return i;
        }
        
        // Pattern 3: Name contains 'product'
        if (comp.name && comp.name.toLowerCase().includes('product')) {
            console.log('Found Product_ID at index:', i, '(name contains "product")');
            return i;
        }
    }
    
    console.log('Product_ID component not found in workflowComponents');
    return -1;
}

function triggerAutoFillForRelatedFields(sourceCompName, selectedValue) {
    // 
    console.log(`🔍 Triggering auto-fill from CompCondition: "${sourceCompName}" = "${selectedValue}"`);
    console.log(`   Current workflow: ${selectedWorkflow}`);
    
    const autoFillTargets = document.querySelectorAll('input[data-auto-fill="true"]');
    
    console.log(`Found ${autoFillTargets.length} total auto-fill target(s) in current form`);
    
    let matchCount = 0;
    
    autoFillTargets.forEach((targetField, idx) => {
        const targetSourceComp = targetField.getAttribute('data-source-comp-name');
        const targetColumn = targetField.getAttribute('data-target-column');
        const targetCompName = targetField.getAttribute('data-component-name');
        
        console.log(`  Target ${idx + 1}:`, {
            component: targetCompName,
            sourceComp: targetSourceComp,
            targetColumn: targetColumn,
            matches: targetSourceComp === sourceCompName
        });
        
        if (targetSourceComp === sourceCompName) {
            matchCount++;
            console.log(`  MATCH! Auto-filling ${targetCompName} from ${sourceCompName}`);
            
            fetchRefValueAndFill(targetField, sourceCompName, selectedValue, targetColumn, targetCompName);
        }
    });
    
    if (matchCount === 0) {
        console.warn(`⚠️ No auto-fill targets found for source "${sourceCompName}"`);
        console.log(`   Available targets:`, Array.from(autoFillTargets).map(t => ({
            comp: t.getAttribute('data-component-name'),
            source: t.getAttribute('data-source-comp-name')
        })));
    } else {
        console.log(`Triggered ${matchCount} auto-fill operation(s)`);
    }
}

function fetchRefValueAndFill(targetField, sourceCompName, selectedValue, targetColumn, targetCompName) {
   
    if (!selectedWorkflow || selectedWorkflow.trim() === '') {
        console.error('Cannot fetch RefValue: selectedWorkflow is empty');
        targetField.value = '';
        targetField.style.color = '#dc3545';
        updateScannerStatus(componentIndex, 'Error: Workflow not found');
        return;
    }
    
    targetField.value = 'Loading...';
    targetField.style.color = '#666';
    
    console.log(`📡 Fetching RefValue:`, {
        workflow: selectedWorkflow,
        sourceComp: sourceCompName,
        selectedValue: selectedValue,
        targetColumn: targetColumn,
        targetComp: targetCompName
    });
    
    
    fetch('workflow_form.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: new URLSearchParams({
            action: 'get_ref_value',
            workflow_name: selectedWorkflow,
            source_comp_name: sourceCompName,
            selected_value: selectedValue,
            target_column: targetColumn
        })
    })
    .then(response => response.json())
    .then(data => {
        console.log('RefValue response:', data);
        
        if (data.success) {
    targetField.value = data.ref_value;
    targetField.style.color = '#155724';
    targetField.style.backgroundColor = '#d4edda';
    targetField.style.borderColor = '#28a745';
    
    currentWorkflowData[targetCompName] = data.ref_value;
    
    
    const changeEvent = new Event('change', { 
        bubbles: true,
        cancelable: true 
    });
    targetField.dispatchEvent(changeEvent);
    
    console.log(`Auto-filled ${targetCompName} = ${data.ref_value}`);
    console.log(`Change event triggered for ${targetCompName}`);
    
    showMessage(`Auto-filled: ${targetCompName} = ${data.ref_value}`, 'success');
    

    if (targetCompName === 'Product_ID') {
        setTimeout(() => {
            console.log('🔄 Force reloading tables after Product_ID auto-fill...');
            reloadDynamicTables();
        }, 500);
    }
    
    setTimeout(() => {
        targetField.style.backgroundColor = '#f0f8ff';
        targetField.style.borderColor = '#007bff';
        targetField.style.color = '';
    }, 2000);

            
        } else {
            targetField.value = '';
            targetField.style.color = '#dc3545';
            showMessage(`⚠️ Could not auto-fill ${targetCompName}: ${data.message}`, 'warning');
            
           
            console.error('Auto-fill failed:', {
                sourceComp: sourceCompName,
                selectedValue: selectedValue,
                targetColumn: targetColumn,
                error: data.message,
                workflow: selectedWorkflow
            });
            
          
            console.log(`   Debug: Check data_list table:`);
            console.log(`   SELECT ${targetColumn} FROM data_list`);
            console.log(`   WHERE workflow_name='${selectedWorkflow}'`);
            console.log(`   AND comp_name='${sourceCompName}'`);
            console.log(`   AND comp_value='${selectedValue}'`);
        }
    })
    .catch(error => {
        console.error('Error fetching RefValue:', error);
        targetField.value = '';
        targetField.style.color = '#dc3545';
        showMessage(`Error auto-filling ${targetCompName}`, 'error');
    });
}

function setupFuzzySearch(componentIndex) {
    const field = document.getElementById(`field_${componentIndex}`);
    const listElement = document.getElementById(`dropbox_list_${componentIndex}`);
    const component = workflowComponents[componentIndex];
    const dropdownOptions = component.dropdown_options || [];

    // Di setupFuzzySearch():
console.log(`Setting up fuzzy search for CompName: ${component.name}`);  

    
    if (!field || !listElement) return;
    
    // Remove existing listener if any
    const oldListener = field.getAttribute('data-search-listener');
    if (oldListener === 'true') return;
    
    field.setAttribute('data-search-listener', 'true');
    
    field.addEventListener('input', function(e) {
        const searchTerm = e.target.value.toLowerCase().trim();
        
        if (searchTerm === '') {
            // Show all options
            listElement.innerHTML = generateDropdownListHTML(dropdownOptions, componentIndex);
            listElement.style.display = 'block';
            return;
        }
        
       
        const filteredOptions = dropdownOptions.filter(option => {
            const optionLower = option.toLowerCase();
            
            // Exact match (highest priority)
            if (optionLower === searchTerm) return true;
            
            // Starts with (high priority)
            if (optionLower.startsWith(searchTerm)) return true;
            
            // Contains (medium priority)
            if (optionLower.includes(searchTerm)) return true;
            
            // Fuzzy match - check if all characters exist in order (lowest priority)
            let searchIndex = 0;
            for (let i = 0; i < optionLower.length && searchIndex < searchTerm.length; i++) {
                if (optionLower[i] === searchTerm[searchIndex]) {
                    searchIndex++;
                }
            }
            return searchIndex === searchTerm.length;
        });
        
        // Sort filtered options by relevance
        filteredOptions.sort((a, b) => {
            const aLower = a.toLowerCase();
            const bLower = b.toLowerCase();
            
            // Exact match first
            if (aLower === searchTerm) return -1;
            if (bLower === searchTerm) return 1;
            
            // Starts with next
            const aStarts = aLower.startsWith(searchTerm);
            const bStarts = bLower.startsWith(searchTerm);
            if (aStarts && !bStarts) return -1;
            if (!aStarts && bStarts) return 1;
            
            // Alphabetical for rest
            return a.localeCompare(b);
        });
        
        // Update list
        if (filteredOptions.length > 0) {
            listElement.innerHTML = generateDropdownListHTML(filteredOptions, componentIndex);
            listElement.style.display = 'block';
        } else {
            listElement.innerHTML = `
                <div style="padding: 10px; color: #999; text-align: center;">
                    🔍 No matches found for "${escapeHtml(searchTerm)}"
                    <br><small>Try different keywords</small>
                </div>`;
            listElement.style.display = 'block';
        }
    });
}

function setupDropboxValidation(field, component) {
    const allowManual = (component.option || '').toLowerCase().includes('allow_manual_input');
    const dropdownOptions = component.dropdown_options || [];
    
    field.addEventListener('change', function(e) {
        const value = e.target.value.trim();
        
        if (component.mandatory && !value) {
            e.target.style.borderColor = '#ff4444';
            e.target.style.backgroundColor = '#fff5f5';
            showMessage(`${component.title || component.name} is required`, 'error');
            return;
        }
        
        if (!allowManual && value && !dropdownOptions.includes(value)) {
            e.target.style.borderColor = '#ff9800';
            e.target.style.backgroundColor = '#fff8e1';
            showMessage(`Please select a valid option for ${component.title || component.name}. Value "${value}" not found in CompName: ${component.name}`, 'warning');  // ENHANCED
        } else {
            clearValidationStyling(e.target);
        }
    });
    
    // Close dropdown when clicking outside
    document.addEventListener('click', function(event) {
        const componentIndex = field.getAttribute('data-component-index');
        const listElement = document.getElementById(`dropbox_list_${componentIndex}`);
        const dropdownContainer = field.closest('.dropbox-container');
        
        if (listElement && !dropdownContainer.contains(event.target)) {
            listElement.style.display = 'none';
        }
    });
}

function generateIDPreview(componentIndex) {
    const component = workflowComponents[componentIndex];
    const field = document.getElementById(`field_${componentIndex}`);
    const generatorType = component.compcondition || 'TYPE=1';
    const compOption = component.option || '';
    
    
    if (!selectedWorkflow || selectedWorkflow.trim() === '') {
        console.error('generateIDPreview - selectedWorkflow is empty!');
        showMessage('No active workflow detected. Please refresh and try again.', 'error');
        return;
    }
    
    console.log('generateIDPreview - selectedWorkflow:', selectedWorkflow);
    console.log('generateIDPreview - component:', component.name);
    
    // Show loading state
    if (field) {
        field.value = 'Generating...';
        field.style.color = '#666';
    }
    
    
    let workflowToSend = selectedWorkflow;
    
  
    if (!workflowToSend && typeof(Storage) !== "undefined") {
        workflowToSend = sessionStorage.getItem('current_workflow') || '';
    }
    
    
    if (!workflowToSend && component.workflow_name) {
        workflowToSend = component.workflow_name;
    }
    
    if (!workflowToSend) {
        showMessage('Cannot determine current workflow', 'error');
        if (field) {
            field.value = '';
            field.style.color = '';
        }
        return;
    }
    
    console.log('Sending workflow_name to backend:', workflowToSend);
    
    fetch('workflow_form.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({
            action: 'generate_id_preview',
            component_name: component.name,
            generator_type: generatorType,
            comp_option: compOption,
            workflow_name: workflowToSend, 
            current_workflow: workflowToSend 
        })
    })
    .then(response => response.json())
    .then(data => {
        console.log('ID Preview response:', data);
        
        if (data.success) {
            if (field) {
                field.value = data.preview_id;
                field.style.color = '#155724';
            }
            
            // Update currentWorkflowData
            currentWorkflowData[component.name] = data.preview_id;
            
           
            const scopeText = data.config?.scope === 'GLOBAL' ? '(Global Counter)' : '(Local Counter)';
            const scopeIcon = data.config?.scope === 'GLOBAL' ? '🌐' : '📍';
            const workflowUsed = data.workflow_name_used || workflowToSend;
            showMessage(`${scopeIcon} ID Generated: ${data.preview_id} ${scopeText} for workflow "${workflowUsed}"`, 'success');
            
            
            const infoDiv = field.parentNode.querySelector('.id-generator-info');
            if (infoDiv) {
                let infoHTML = `
                    <strong>Type:</strong> ${data.generator_type}<br>
                    <strong>Scope:</strong> <span style="color: ${data.config?.scope === 'GLOBAL' ? '#007bff' : '#28a745'}; font-weight: bold;">${data.config?.scope || 'LOCAL'}</span><br>
                    <strong>Generated:</strong> ${data.preview_id}<br>
                    <strong>Workflow:</strong> "${workflowUsed}"<br>
                    <strong>Time:</strong> ${data.timestamp}<br>
                `;
                
                if (data.context_info && data.config?.scope === 'GLOBAL') {
                    infoHTML += `
                        <hr style="margin: 8px 0; border: none; border-top: 1px solid #ddd;">
                        <strong>Global Counter Info:</strong><br>
                        <small>• Last value in system: ${data.context_info.last_global_value || 0}</small><br>
                        <small>• Next number used: ${data.context_info.next_number}</small><br>
                        <small>• Counter shared across all workflows globally</small><br>
                        <small>• Table: global_variables.${workflowUsed}.${component.name}</small><br>
                    `;
                } else {
                    infoHTML += `
                        <hr style="margin: 8px 0; border: none; border-top: 1px solid #ddd;">
                        <small>• Counter is specific to this workflow only</small><br>
                    `;
                }
                
                infoHTML += `<small><strong>Note:</strong> This ID will be saved when form is submitted</small>`;
                infoDiv.innerHTML = infoHTML;
            }
            
        } else {
            console.error('Backend error:', data);
            showMessage('Error generating ID: ' + data.message, 'error');
            if (field) {
                field.value = '';
                field.style.color = '';
            }
        }
    })
    .catch(error => {
        console.error('Error generating ID preview:', error);
        showMessage('Error generating ID preview: ' + error.message, 'error');
        if (field) {
            field.value = '';
            field.style.color = '';
        }
    });
}

function clearIDGenerator(componentIndex) {
    const field = document.getElementById(`field_${componentIndex}`);
    const component = workflowComponents[componentIndex];
    
    if (field) {
        field.value = '';
        field.style.color = '';
    }
    
    // Remove from workflow data
    delete currentWorkflowData[component.name];
    
    
    const infoDiv = field.parentNode.querySelector('.id-generator-info');
    if (infoDiv) {
        const generatorType = component.compcondition || 'TYPE=1';
        const generatorConfig = component.generator_config || {};
        const scopeDisplay = generatorConfig.scope || 'LOCAL';
        const scopeColor = scopeDisplay === 'GLOBAL' ? '#007bff' : '#28a745';
        
        infoDiv.innerHTML = `
            <strong>Type:</strong> ${generatorType}<br>
            <strong>Scope:</strong> <span style="color: ${scopeColor}; font-weight: bold;">${scopeDisplay}</span><br>
            ${scopeDisplay === 'GLOBAL' 
                ? '<small>🌐 ID will be unique across all workflows globally</small>' 
                : '<small>📍 ID will be unique within this workflow only</small>'}
        `;
        
        // Update container border color
        const container = infoDiv.closest('.id-generator-container');
        if (container) {
            container.style.borderColor = scopeColor;
            container.style.background = scopeDisplay === 'GLOBAL' ? '#f0f8ff' : '#f8fff8';
        }
    }
}

function initializeIDGenerators() {
   
    if (!selectedWorkflow || selectedWorkflow.trim() === '') {
        console.warn('initializeIDGenerators called but selectedWorkflow is empty');
        
      
        if (typeof(Storage) !== "undefined") {
            const sessionWorkflow = sessionStorage.getItem('current_workflow');
            if (sessionWorkflow) {
                selectedWorkflow = sessionWorkflow;
                console.log('Using workflow from session storage:', selectedWorkflow);
            }
        }
        
       
        if (!selectedWorkflow) {
            console.log('Delaying ID Generator initialization until workflow is available');
            setTimeout(initializeIDGenerators, 2000); // Coba lagi setelah 2 detik
            return;
        }
    }
    
    workflowComponents.forEach((component, index) => {
        if ((component.type || '').toUpperCase() === 'INPUT_IDGENERATOR') {
            const field = document.getElementById(`field_${index}`);
            const generatorConfig = component.generator_config || {};
            const scopeDisplay = generatorConfig.scope || 'LOCAL';
            
            // Update visual styling based on scope
            if (field) {
                const container = field.closest('.id-generator-container');
                const scopeColor = scopeDisplay === 'GLOBAL' ? '#007bff' : '#28a745';
                
                if (container) {
                    container.style.borderColor = scopeColor;
                    container.style.background = scopeDisplay === 'GLOBAL' ? '#f0f8ff' : '#f8fff8';
                }
                
                field.style.backgroundColor = scopeDisplay === 'GLOBAL' ? '#f0f8ff' : '#f0f8f0';
                field.style.borderColor = scopeColor;
                
                
                if (!field.value) {
                    setTimeout(() => {
                        console.log(`Auto-initializing ${scopeDisplay} ID for: ${component.name} in workflow: ${selectedWorkflow}`);
                        generateIDPreview(index);
                    }, 1000 + (index * 200)); 
                }
            }
        }
    });
}

function cleanupAllQRScanners() {
    console.log('Cleaning up all QR scanners');
    
    qrScannersMap.forEach((scanner, componentIndex) => {
        const currentState = getQRScannerState(componentIndex);
        
        if (currentState === QR_SCANNER_STATES.RUNNING || currentState === QR_SCANNER_STATES.STARTING) {
            try {
                scanner.stop().then(() => {
                    setTimeout(() => {
                        try {
                            scanner.clear();
                        } catch (e) {
                            console.warn('QR scanner cleanup error:', e);
                        }
                    }, 100);
                }).catch(() => {
                    // Ignore cleanup errors
                });
            } catch (e) {
                console.warn('QR scanner stop error:', e);
            }
        }
    });
    
    
    setTimeout(() => {
        qrScannersMap.clear();
        scannerStates.clear();
    }, 500);
}

function generateImagePreview(images, index, isMultiple) {
    if (isMultiple) {
        return `
            <div class="multiple-images">
                ${images.map((base64, i) => `
                    <div class="image-item" style="display: inline-block; margin: 5px; position: relative;">
                        <img src="${base64}" alt="Image ${i + 1}" style="width: 100px; height: 100px; object-fit: cover; border-radius: 4px;">
                        <button type="button" class="remove-image" onclick="removeImage(${index}, ${i})" 
                                style="position: absolute; top: -5px; right: -5px; background: red; color: white; border: none; border-radius: 50%; width: 20px; height: 20px; font-size: 12px; cursor: pointer;" 
                                title="Remove image">×</button>
                    </div>
                `).join('')}
            </div>
            <div class="camera-info" style="margin-top: 10px; font-size: 12px; color: #666;">
                ${images.length} image(s) captured
            </div>
        `;
    } else {
        return `
            <div class="image-item" style="display: inline-block; margin: 5px; position: relative;">
                <img src="${images[0]}" alt="Captured image" style="width: 150px; height: 150px; object-fit: cover; border-radius: 4px;">
                <button type="button" class="remove-image" onclick="removeImage(${index}, 0)" 
                        style="position: absolute; top: -5px; right: -5px; background: red; color: white; border: none; border-radius: 50%; width: 20px; height: 20px; font-size: 12px; cursor: pointer;" 
                        title="Remove image">×</button>
            </div>
        `;
    }
}

function generateDropdownListHTML(options, componentIndex) {
    if (!options || options.length === 0) {
        return `
            <div style="padding: 15px; color: #999; text-align: center;">
                <div style="font-size: 24px; margin-bottom: 10px;">📋</div>
                <div><strong>No options available</strong></div>
                <small>Please check data_list table</small>
            </div>`;
    }
    
    return options.map((option, idx) => `
        <div class="dropbox-option" 
             onclick="selectDropboxOption(${componentIndex}, '${escapeHtml(option).replace(/'/g, "\\'")}')"
             style="padding: 10px 12px; cursor: pointer; border-bottom: 1px solid #f0f0f0; transition: all 0.2s;"
             onmouseover="this.style.backgroundColor='#e3f2fd'; this.style.paddingLeft='16px'"
             onmouseout="this.style.backgroundColor='white'; this.style.paddingLeft='12px'">
            ${escapeHtml(option)}
        </div>
    `).join('');
}

function generateMobileKeyboardAttributes(component) {
    const condition = (component.compcondition || component.COMPCONDITION || '').toUpperCase();
    const componentType = (component.type || '').toUpperCase();
    
    let attributes = {
        inputType: 'text',
        inputMode: '',
        pattern: '',
        autocomplete: 'autocomplete="off"',
        spellcheck: 'spellcheck="false"',
        autocapitalize: 'autocapitalize="off"',
        placeholder: '',
        title: ''
    };
    
    // Handle INPUT_DATETIME with specific CompCondition
    if (componentType === 'INPUT_DATETIME') {
        switch (condition) {
            case 'DATETIME':
                attributes.inputType = 'datetime-local';
                attributes.placeholder = 'Select date and time';
                attributes.title = 'Please select both date and time';
                break;
                
            case 'DATE':
                attributes.inputType = 'date';
                attributes.placeholder = 'Select date';
                attributes.title = 'Please select a date';
                break;
                
            case 'TIME':
                attributes.inputType = 'time';
                attributes.placeholder = 'Select time';
                attributes.title = 'Please select a time';
                break;
                
            default:
                attributes.inputType = 'datetime-local';
                attributes.placeholder = 'Select date and time';
                attributes.title = 'Please select date and time';
        }
        return attributes;
    }
    
      switch (condition) {
        case 'NUM':
            attributes.inputType = 'number';
            attributes.inputMode = 'inputmode="decimal"';  // Changed from "numeric" to "decimal"
            attributes.pattern = 'pattern="[0-9]*\\.?[0-9]*"';  // Allow decimal point
            attributes.placeholder = 'Enter numbers (decimal allowed)';  // Updated text
            attributes.title = 'Please enter numbers (decimal allowed)';  // Updated text
            break;
            
        case 'ALPHA':
            attributes.inputType = 'text';
            attributes.inputMode = 'inputmode="text"';
            attributes.pattern = 'pattern="[A-Za-z\\s]*"';
            attributes.spellcheck = 'spellcheck="true"';
            attributes.autocapitalize = 'autocapitalize="words"';
            attributes.placeholder = 'Enter letters only';
            attributes.title = 'Please enter letters only';
            break;
            
        case 'EMAIL':
            attributes.inputType = 'email';
            attributes.inputMode = 'inputmode="email"';
            attributes.pattern = 'pattern="[a-z0-9._%+-]+@[a-z0-9.-]+\\.[a-z]{2,}$"';
            attributes.autocomplete = 'autocomplete="email"';
            attributes.placeholder = 'Enter email address';
            attributes.title = 'Please enter a valid email address';
            break;
            
        case 'PHONE':
            attributes.inputType = 'tel';
            attributes.inputMode = 'inputmode="tel"';
            attributes.pattern = 'pattern="[0-9+\\-\\s\\(\\)]*"';
            attributes.autocomplete = 'autocomplete="tel"';
            attributes.placeholder = 'Enter phone number';
            attributes.title = 'Please enter a valid phone number';
            break;
            
        case 'URL':
            attributes.inputType = 'url';
            attributes.inputMode = 'inputmode="url"';
            attributes.pattern = 'pattern="https?://.+"';
            attributes.autocomplete = 'autocomplete="url"';
            attributes.placeholder = 'Enter URL';
            attributes.title = 'Please enter a valid URL';
            break;
            
        case 'DECIMAL':
            attributes.inputType = 'number';
            attributes.inputMode = 'inputmode="decimal"';
            attributes.pattern = 'pattern="[0-9]*\\.?[0-9]*"';
            attributes.placeholder = 'Enter decimal number';
            attributes.title = 'Please enter a decimal number';
            break;
            
        default:
            attributes.inputType = 'text';
            attributes.inputMode = 'inputmode="text"';
            attributes.spellcheck = 'spellcheck="true"';
            attributes.autocapitalize = 'autocapitalize="sentences"';
            attributes.placeholder = 'Enter text';
            attributes.title = 'Enter alphanumeric text';
    }
    
    return attributes;
}

// FIXED: Enhanced handleCameraCapture function with proper MULTIPLE support
function handleCameraCapture(input, index, cameraMode) {
    const files = input.files;
    const previewContainer = document.getElementById(`preview_${index}`);
    const cameraContainer = document.getElementById(`camera_container_${index}`);
    const component = workflowComponents[index];
    
    if (!files || files.length === 0) {
        return;
    }
    
    const isMultiple = cameraMode === 'MULTIPLE';
    const maxFiles = isMultiple ? 10 : 1;
    
    // Get existing images
    let existingImages = [];
    if (currentWorkflowData[component.name]) {
        if (Array.isArray(currentWorkflowData[component.name])) {
            existingImages = [...currentWorkflowData[component.name]];
        } else {
            existingImages = [currentWorkflowData[component.name]];
        }
    }
    
    // Check total limit for multiple mode
    if (isMultiple && (existingImages.length + files.length) > maxFiles) {
        showMessage(`Maximum ${maxFiles} images allowed. You currently have ${existingImages.length} images.`, 'error');
        input.value = ''; // Clear file input
        return;
    }
    
    // For single mode, replace existing
    if (!isMultiple) {
        existingImages = [];
    }
    
    // Process new files
    const imagePromises = [];
    
    for (let i = 0; i < files.length; i++) {
        const file = files[i];
        
        // Validate file type
        if (!file.type.startsWith('image/')) {
            showMessage('Only image files are allowed', 'error');
            continue;
        }
        
        // Validate file size (5MB limit)
        if (file.size > 5 * 1024 * 1024) {
            showMessage('Image size must be less than 5MB', 'error');
            continue;
        }
        
        imagePromises.push(convertFileToBase64(file));
    }
    
    Promise.all(imagePromises)
        .then(newBase64Images => {
            if (newBase64Images.length === 0) {
                input.value = ''; // Clear file input
                return;
            }
            
            // Combine existing and new images for multiple mode
            const allImages = isMultiple ? [...existingImages, ...newBase64Images] : newBase64Images;
            
            // Store in workflow data
            if (isMultiple) {
                currentWorkflowData[component.name] = allImages;
            } else {
                currentWorkflowData[component.name] = allImages[0];
            }
            
            // Update preview
            updateImagePreview(previewContainer, allImages, index, isMultiple);
            
            // Update container styling
            cameraContainer.classList.add('has-image');
            
            // Update button text to show current count for multiple mode
            if (isMultiple) {
                const button = cameraContainer.querySelector('.camera-button');
                if (button) {
                    button.textContent = `📷 Add More Photos (${allImages.length}/${maxFiles}) ${component.mandatory ? '*' : ''}`;
                }
            }
            
            console.log(`Captured ${newBase64Images.length} new image(s). Total: ${allImages.length} for ${component.name}`);
            
            // Clear file input to allow selecting same files again
            input.value = '';
        })
        .catch(error => {
            console.error('Error processing images:', error);
            showMessage('Error processing images: ' + error.message, 'error');
            input.value = ''; // Clear file input
        });
}

function convertFileToBase64(file) {
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => {
            // Compress image if needed
            const img = new Image();
            img.onload = () => {
                const canvas = document.createElement('canvas');
                const ctx = canvas.getContext('2d');
                
                // Calculate new dimensions (max 800x800)
                let { width, height } = img;
                const maxSize = 800;
                
                if (width > maxSize || height > maxSize) {
                    if (width > height) {
                        height = (height * maxSize) / width;
                        width = maxSize;
                    } else {
                        width = (width * maxSize) / height;
                        height = maxSize;
                    }
                }
                
                canvas.width = width;
                canvas.height = height;
                
                // Draw and compress
                ctx.drawImage(img, 0, 0, width, height);
                const compressedBase64 = canvas.toDataURL('image/jpeg', 0.8);
                resolve(compressedBase64);
            };
            img.onerror = () => reject(new Error('Failed to load image'));
            img.src = reader.result;
        };
        reader.onerror = () => reject(new Error('Failed to read file'));
        reader.readAsDataURL(file);
    });
}

function updateImagePreview(container, base64Images, index, isMultiple) {
    if (isMultiple) {
        container.innerHTML = `
            <div class="multiple-images">
                ${base64Images.map((base64, i) => `
                    <div class="image-item">
                        <img src="${base64}" alt="Captured image ${i + 1}">
                        <button type="button" class="remove-image" onclick="removeImage(${index}, ${i})" title="Remove image">×</button>
                    </div>
                `).join('')}
            </div>
            <div class="camera-info">${base64Images.length} image(s) captured</div>
        `;
    } else {
        container.innerHTML = `
            <div class="image-item">
                <img src="${base64Images[0]}" alt="Captured image">
                <button type="button" class="remove-image" onclick="removeImage(${index}, 0)" title="Remove image">×</button>
            </div>
        `;
    }
}

function removeImage(componentIndex, imageIndex) {
    const component = workflowComponents[componentIndex];
    const cameraMode = (component.compcondition || component.COMPCONDITION || 'SINGLE').toUpperCase();
    const isMultiple = cameraMode === 'MULTIPLE';
    
    if (isMultiple) {
        const images = currentWorkflowData[component.name] || [];
        images.splice(imageIndex, 1);
        currentWorkflowData[component.name] = images;
        
        // Update preview
        const previewContainer = document.getElementById(`preview_${componentIndex}`);
        if (images.length > 0) {
            updateImagePreview(previewContainer, images, componentIndex, true);
        } else {
            previewContainer.innerHTML = '';
            document.getElementById(`camera_container_${componentIndex}`).classList.remove('has-image');
        }
    } else {
        // Single mode - remove the only image
        delete currentWorkflowData[component.name];
        document.getElementById(`preview_${componentIndex}`).innerHTML = '';
        document.getElementById(`camera_container_${componentIndex}`).classList.remove('has-image');
        document.getElementById(`field_${componentIndex}`).value = '';
    }
}

function setupInputValidation() {
    workflowComponents.forEach((component, index) => {
        const field = document.getElementById(`field_${index}`);
        const componentType = (component.type || '').toUpperCase();
        const condition = (component.compcondition || component.COMPCONDITION || '').toUpperCase();
        
        // Skip header
        if (componentType === 'HEADER') {
            return;
        }

        // INPUT_DATETIME
        if (field && componentType === 'INPUT_DATETIME') {
            setupDateTimeValidation(field, condition, component);

        // INPUT_IDGENERATOR
        } else if (field && componentType === 'INPUT_IDGENERATOR') {
            setupIDGeneratorValidation(field, component);

        // INPUTBOX (semua tipe yang mengandung "INPUTBOX")
        } else if (field && component.type && component.type.includes('INPUTBOX')) {
            setupRegularInputValidation(field, condition);

        // INPUT_DROPBOX
        } else if (field && componentType === 'INPUT_DROPBOX') {
            setupDropboxValidation(field, component);

        
        } else if (componentType === 'INPUT_CHECKBOX') {

            // Ambil hidden input (karena checkbox mainnya di UI custom)
            const hiddenInput = document.getElementById(`checkbox_${index}`);

            if (hiddenInput && component.mandatory) {

                // Cari wrapper div untuk highlight
                const container = hiddenInput.closest('.checkbox-container');

                if (container) {
                    container.style.borderColor = '#ffc107';   // warna kuning mandatory
                    container.title = 'This checkbox is required';
                }
            }
        }
        // =========================================================

    });
}



function setupIDGeneratorValidation(field, component) {
    // ID generators are readonly, but validate format if manually changed
    field.addEventListener('input', function(e) {
        const value = e.target.value.trim();
        if (value && !validateIDFormat(value)) {
            e.target.style.borderColor = '#ff4444';
            e.target.style.backgroundColor = '#fff5f5';
            showMessage('Invalid ID format', 'error');
        } else {
            e.target.style.borderColor = '#28a745';
            e.target.style.backgroundColor = '#f0f8f0';
        }
    });
}

function validateIDFormat(value) {
    // Basic ID format validation
    return /^[A-Za-z0-9\-_\.]+$/.test(value) && value.length <= 100;
}

function setupDateTimeValidation(field, condition, component) {
    // Add validation for datetime inputs
    field.addEventListener('change', function(e) {
        validateDateTimeInput(e.target, condition, component);
    });
    
    field.addEventListener('blur', function(e) {
        validateDateTimeInput(e.target, condition, component);
    });
}

function setupRegularInputValidation(field, condition) {
    // Add real-time validation for regular inputs
    field.addEventListener('input', function(e) {
        validateInput(e.target, condition);
    });
    
    field.addEventListener('paste', function(e) {
        setTimeout(() => {
            validateInput(e.target, condition);
        }, 10);
    });
}

function validateDateTimeInput(element, condition, component) {
    const value = element.value;
    let isValid = true;
    let errorMessage = '';
    
    if (!value) {
        // Empty value - validation depends on mandatory status
        if (component.mandatory) {
            isValid = false;
            errorMessage = `${component.title || component.name} is required`;
        } else {
            // Clear any existing validation styling
            clearValidationStyling(element);
            return true;
        }
    } else {
        // Validate based on condition
        switch (condition) {
            case 'DATETIME':
                // For datetime-local input, browser handles most validation
                if (element.type === 'datetime-local') {
                    // datetime-local returns format: YYYY-MM-DDTHH:MM or YYYY-MM-DDTHH:MM:SS
                    // Browser already validates the format, so we just check if it's not empty
                    isValid = value.length >= 16; // Minimum length for YYYY-MM-DDTHH:MM
                    errorMessage = 'Please select both date and time';
                } else {
                    // Fallback for text input - accept various datetime formats
                    const datetimePatterns = [
                        /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/,           // YYYY-MM-DDTHH:MM
                        /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}$/,     // YYYY-MM-DDTHH:MM:SS
                        /^\d{4}-\d{2}-\d{2}\s\d{2}:\d{2}$/,          // YYYY-MM-DD HH:MM
                        /^\d{4}-\d{2}-\d{2}\s\d{2}:\d{2}:\d{2}$/,    // YYYY-MM-DD HH:MM:SS
                        /^\d{2}\/\d{2}\/\d{4}\s\d{2}:\d{2}$/,        // DD/MM/YYYY HH:MM
                        /^\d{2}\/\d{2}\/\d{4}\s\d{2}:\d{2}:\d{2}$/   // DD/MM/YYYY HH:MM:SS
                    ];
                    
                    isValid = datetimePatterns.some(pattern => pattern.test(value));
                    errorMessage = 'Please enter date and time in valid format';
                }
                break;
                
            case 'DATE':
                // For date input, browser handles format validation
                if (element.type === 'date') {
                    // date input returns format: YYYY-MM-DD
                    isValid = value.length === 10 && /^\d{4}-\d{2}-\d{2}$/.test(value);
                    errorMessage = 'Please select a valid date';
                } else {
                    // Fallback for text input - accept various date formats
                    const datePatterns = [
                        /^\d{4}-\d{2}-\d{2}$/,      // YYYY-MM-DD
                        /^\d{2}\/\d{2}\/\d{4}$/,    // DD/MM/YYYY
                        /^\d{2}-\d{2}-\d{4}$/       // DD-MM-YYYY
                    ];
                    
                    isValid = datePatterns.some(pattern => pattern.test(value));
                    errorMessage = 'Please enter date in valid format';
                }
                break;
                
            case 'TIME':
                // For time input, browser handles format validation
                if (element.type === 'time') {
                    // time input returns format: HH:MM
                    isValid = value.length >= 5 && /^\d{2}:\d{2}(:\d{2})?$/.test(value);
                    errorMessage = 'Please select a valid time';
                } else {
                    // Fallback for text input
                    isValid = /^\d{2}:\d{2}(:\d{2})?$/.test(value);
                    errorMessage = 'Please enter time in HH:MM format';
                }
                break;
                
            default:
                // Default validation - accept any datetime format
                isValid = true;
        }
    }
    
    // Apply validation styling
    applyValidationStyling(element, isValid, errorMessage);
    
    return isValid;
}

// Add after validateDateTime function (around line 280)
function formatDateTimeForDisplay(datetimeValue) {
    if (!datetimeValue) return '';
    
    // Replace T with space for display
    return datetimeValue.replace('T', ' ');
}

function formatDateTimeForInput(datetimeValue) {
    if (!datetimeValue) return '';
    
    // Replace space with T for input field
    return datetimeValue.replace(' ', 'T');
}

function validateInput(element, condition) {
    const value = element.value;
    let isValid = true;
    let errorMessage = '';
    
    if (!value) {
        clearValidationStyling(element);
        return true;
    }
    
    switch (condition) {
        case 'NUM':
            // FIXED: Allow decimal numbers (integer and decimal)
            isValid = /^-?[0-9]+(\.[0-9]+)?$/.test(value);
            errorMessage = 'Only numbers are allowed (decimal allowed)';
            break;
            
        case 'ALPHA':
            isValid = /^[A-Za-z\s]*$/.test(value);
            errorMessage = 'Only letters are allowed';
            break;
            
        case 'EMAIL':
            isValid = value === '' || /^[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}$/i.test(value);
            errorMessage = 'Please enter a valid email address';
            break;
            
        case 'PHONE':
            isValid = /^[0-9+\-\s\(\)]*$/.test(value);
            errorMessage = 'Only phone number characters are allowed';
            break;
            
        case 'DECIMAL':
            isValid = /^[0-9]*\.?[0-9]*$/.test(value);
            errorMessage = 'Only decimal numbers are allowed';
            break;
            
        default:
            isValid = true;
    }
    
    applyValidationStyling(element, isValid, errorMessage);
    return isValid;
}

function applyValidationStyling(element, isValid, errorMessage) {
    if (isValid) {
        clearValidationStyling(element);
    } else {
        element.style.borderColor = '#ff4444';
        element.style.backgroundColor = '#fff5f5';
        element.title = errorMessage;
        
        // Add error message if not exists
        let errorDiv = element.parentNode.querySelector('.validation-error');
        if (!errorDiv) {
            errorDiv = document.createElement('div');
            errorDiv.className = 'validation-error';
            errorDiv.style.cssText = 'color: #ff4444; font-size: 12px; margin-top: 4px;';
            element.parentNode.appendChild(errorDiv);
        }
        errorDiv.textContent = errorMessage;
    }
}

function clearValidationStyling(element) {
    element.style.borderColor = '';
    element.style.backgroundColor = '';
    element.title = '';
    
    // Remove any existing error message
    const existingError = element.parentNode.querySelector('.validation-error');
    if (existingError) {
        existingError.remove();
    }
}

function submitWorkflowEnhanced(status) {
    const workflowData = {};
    let hasError = false;
    
    workflowComponents.forEach((component, index) => {
        const field = document.getElementById(`field_${index}`);
        if (field) {
            const condition = (component.compcondition || component.COMPCONDITION || '').toUpperCase();
            
            // Check if field is mandatory and empty
            if (status === 'SUBMIT' && component.mandatory && !field.value.trim()) {
                showMessage(`Please fill in: ${component.title || component.name}`, 'error');
                field.focus();
                hasError = true;
                return;
            }
            
             if (field.value && condition) {
                let isValid = true;
                let errorMessage = '';
                
                switch (condition) {
                    case 'NUM':
                        // FIXED: Allow decimal numbers
                        isValid = /^-?[0-9]+(\.[0-9]+)?$/.test(field.value);
                        errorMessage = `${component.title || component.name} must contain only numbers (decimal allowed)`;
                        break;
                        
                    case 'ALPHA':
                        isValid = /^[A-Za-z\s]+$/.test(field.value);
                        errorMessage = `${component.title || component.name} must contain only letters`;
                        break;
                        
                    case 'EMAIL':
                        isValid = /^[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}$/i.test(field.value);
                        errorMessage = `${component.title || component.name} must be a valid email address`;
                        break;
                        
                    case 'PHONE':
                        isValid = /^[0-9+\-\s\(\)]+$/.test(field.value);
                        errorMessage = `${component.title || component.name} must be a valid phone number`;
                        break;
                        
                    case 'DECIMAL':
                        isValid = /^[0-9]+\.?[0-9]*$/.test(field.value);
                        errorMessage = `${component.title || component.name} must be a valid decimal number`;
                        break;
                }
                
                if (!isValid) {
                    showMessage(errorMessage, 'error');
                    field.focus();
                    hasError = true;
                    return;
                }
            }
            
            workflowData[component.name] = field.value;
        }
    });
    
    if (hasError) return;
    
    // Continue with existing submission logic...
    submitWorkflow(status);
}

// Update the renderWorkflowForm call to include validation setup
const originalRenderWorkflowForm = renderWorkflowForm;
renderWorkflowForm = function() {
    originalRenderWorkflowForm.call(this);
    // Setup validation after form is rendered
    setTimeout(() => {
        setupInputValidation();
    }, 100);
};

function cancelWorkflow() {
            if (confirm('Are you sure you want to cancel this workflow? All unsaved data will be lost.')) {
                resetWorkflowForm();
            }
        }

function resetWorkflowForm() {
    // Cleanup scanners
    if (window.qrScannersMap && qrScannersMap.size > 0) {
        console.log('Stopping all active scanners...');
        qrScannersMap.forEach((scanner, index) => {
            try {
                stopBarcodeScanner(index);
            } catch (e) {
                console.error('Error stopping scanner:', e);
            }
        });
        qrScannersMap.clear();
        scannerStates.clear();
    }

    if (typeof(Storage) !== "undefined") {
        sessionStorage.removeItem('current_workflow');
    }

    // Reset globals
    workflowStartTime = null;
    currentWorkflowData = {};
    isWorkflowStarted = false;
    selectedWorkflow = '';
    workflowComponents = [];
    currentStep = 1;
    totalSteps = 1;
    workflowEntryId = null;
    isExistingWorkflow = false;
    currentStepId = '1';
    nextStepId = '1';
    
    // Hide forms
    const workflowForm = document.getElementById('workflowForm');
    const workflowSelection = document.getElementById('workflowSelection');
    const stepIndicator = document.getElementById('stepIndicator');
    const initialStartButton = document.getElementById('initialStartButton');
    
    if (workflowForm) {
        workflowForm.style.display = 'none';
        const formContainer = document.getElementById('formContainer');
        if (formContainer) formContainer.innerHTML = '';
    }
    
    if (workflowSelection) workflowSelection.style.display = 'none';
    if (stepIndicator) stepIndicator.style.display = 'none';
    if (initialStartButton) initialStartButton.style.display = 'block';
    
    // SHOW status sections and check for no-workflow message
    showStatusSections();
    
    // Show no-workflow message only if no workflows available
    const workflowSelect = document.getElementById('workflowSelect');
    if (workflowSelect && workflowSelect.options.length <= 1) {
        showNoWorkflowMessage();
    } else {
        hideNoWorkflowMessage();
    }
    
    // Reset select
    if (workflowSelect) workflowSelect.value = '';
    
    clearMessage();
    
    console.log('Workflow form reset completed');
}


document.addEventListener('DOMContentLoaded', function() {
    console.log('Multi-Step Digital Form Workflow initialized');
    console.log('User Groups:', userGroups);
    console.log('Backend Features: Global Variables Table, ID Generator Scoping');

    
    let lastSelectedWorkflow = '';
    setInterval(() => {
        if (selectedWorkflow !== lastSelectedWorkflow) {
            console.log('selectedWorkflow changed:', lastSelectedWorkflow, '->', selectedWorkflow);
            lastSelectedWorkflow = selectedWorkflow;
            
            // Update session storage ketika selectedWorkflow berubah
            if (typeof(Storage) !== "undefined" && selectedWorkflow) {
                sessionStorage.setItem('current_workflow', selectedWorkflow);
            }
        }
    }, 1000);
    
  
    const initialButton = document.getElementById('initialStartButton');
    if (initialButton) {
        initialButton.focus();
    }

    // Auto-refresh workflows every 30 seconds (only when not in form filling mode)
    setInterval(() => {
        if (!isWorkflowStarted) {
            refreshWorkflows('progress');
            refreshWorkflows('pending');
        }
    }, 30000);

    // Initial refresh of available workflows to ensure sync with backend
    setTimeout(() => {
        if (!isWorkflowStarted) {
            refreshAvailableWorkflows();
        }
    }, 1000);
});

 
function showMessage(message, type = 'error') {
    const errorDiv = document.getElementById('errorMessage');
    const successDiv = document.getElementById('successMessage');
    
    // Clear existing messages
    if (errorDiv) {
        errorDiv.style.display = 'none';
        errorDiv.style.backgroundColor = '';
        errorDiv.style.color = '';
        errorDiv.style.borderColor = '';
    }
    if (successDiv) {
        successDiv.style.display = 'none';
    }
    
    
    if (type === 'error' && errorDiv) {
        errorDiv.textContent = message;
        errorDiv.style.display = 'block';
        errorDiv.style.backgroundColor = '#f8d7da';
        errorDiv.style.color = '#721c24';
        errorDiv.style.borderColor = '#f5c6cb';
    } 
    else if (type === 'info' && errorDiv) {
        errorDiv.textContent = message;
        errorDiv.style.display = 'block';
        errorDiv.style.backgroundColor = '#d1ecf1';
        errorDiv.style.color = '#0c5460';
        errorDiv.style.borderColor = '#bee5eb';
    } 
    else if (type === 'success' && successDiv) {
        successDiv.textContent = message;
        successDiv.style.display = 'block';
        successDiv.style.backgroundColor = '#d4edda';
        successDiv.style.color = '#155724';
        successDiv.style.borderColor = '#c3e6cb';
    } 
    else if (type === 'warning' && errorDiv) {
        errorDiv.textContent = message;
        errorDiv.style.display = 'block';
        errorDiv.style.backgroundColor = '#fff3cd';
        errorDiv.style.color = '#856404';
        errorDiv.style.borderColor = '#ffeaa7';
    }

    // Auto-hide after delay (except for important messages)
    const autoHideDelay = message.includes('completed') || message.includes('finished') ? 3000 : 5000;
    
    setTimeout(() => {
        if (errorDiv) {
            errorDiv.style.display = 'none';
            errorDiv.style.backgroundColor = '';
            errorDiv.style.color = '';
            errorDiv.style.borderColor = '';
        }
        if (successDiv) {
            successDiv.style.display = 'none';
        }
    }, autoHideDelay);
}
        function clearMessage() {
            const errorDiv = document.getElementById('errorMessage');
            const successDiv = document.getElementById('successMessage');
            
            if (errorDiv) {
                errorDiv.style.display = 'none';
                errorDiv.style.backgroundColor = '';
                errorDiv.style.color = '';
                errorDiv.style.borderColor = '';
            }
            if (successDiv) successDiv.style.display = 'none';
        }

       function escapeHtml(text) {
    
    if (text === null || text === undefined) {
        return '';
    }
    
    // Convert to string if not already
    if (typeof text !== 'string') {
        text = String(text);
    }
    
    const map = {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    };
    return text.replace(/[&<>"']/g, function(m) { return map[m]; });
}

function getFontSizeValue(size) {
    const sizeMap = {
        'small': '14px',
        'medium': '18px',
        'large': '24px'
    };
    
    // If already in px format, return as-is
    if (size && size.includes('px')) {
        return size;
    }
    
    return sizeMap[size] || '18px';
}
        function formatDate(dateString) {
            try {
                const date = new Date(dateString);
                return date.toLocaleDateString('en-US', {
                    month: 'short',
                    day: 'numeric',
                    year: 'numeric',
                    hour: '2-digit',
                    minute: '2-digit'
                });
            } catch (e) {
                return dateString;
            }
        }

        function logout() {
            if (confirm('Are you sure you want to logout?')) {
                window.location.href = 'logout.php';
            }
        }

        // ==================== INITIALIZATION ====================

document.addEventListener('input', function(e) {
    if (e.target.classList.contains('field-error-highlight')) {
        e.target.classList.remove('field-error-highlight');
    }
});

document.addEventListener('change', function(e) {
    if (e.target.classList.contains('field-error-highlight')) {
        e.target.classList.remove('field-error-highlight');
    }
});

document.addEventListener('DOMContentLoaded', function() {
    console.log('Multi-Step Digital Form Workflow initialized');
    console.log('User Groups:', userGroups);
    console.log('Backend Features: Global Variables Table, ID Generator Scoping');

    
    let lastSelectedWorkflow = '';
    setInterval(() => {
        if (selectedWorkflow !== lastSelectedWorkflow) {
            console.log('selectedWorkflow changed:', lastSelectedWorkflow, '->', selectedWorkflow);
            lastSelectedWorkflow = selectedWorkflow;
        }
    }, 1000);
    
   
    const initialButton = document.getElementById('initialStartButton');
    if (initialButton) {
        initialButton.focus();
    }

    // Auto-refresh workflows every 30 seconds (only when not in form filling mode)
    setInterval(() => {
        if (!isWorkflowStarted) {
            refreshWorkflows('progress');
            refreshWorkflows('pending');
        }
    }, 30000);

    // Initial refresh of available workflows to ensure sync with backend
    setTimeout(() => {
        if (!isWorkflowStarted) {
            refreshAvailableWorkflows();
        }
    }, 1000);
});


function initializeAllTables() {
    console.log('Initializing all tables in form...');
    
    let tableCount = 0;
    
    workflowComponents.forEach((component, index) => {
        if (component._needsTableInit) {
            tableCount++;
            console.log(`Initializing table ${tableCount}: ${component.name}`);
            
            initializeTable(
                component._tableIndex,
                component.name,
                component._tableConfig,
                component._allowNotes
            );
        }
    });
    
    if (tableCount === 0) {
        console.log('No tables found in this form');
    } else {
        console.log(` ${tableCount} table(s) initialized`);
    }
}

function initializeTable(componentIndex, componentName, tableConfig, allowNotes) {
    const container = document.getElementById(`table_container_${componentIndex}`);
    
    if (!container) {
        console.error('Table container not found for:', componentName);
        return;
    }
    
    console.log('📊 Initializing table:', componentName);
    console.log('   Workflow:', selectedWorkflow);
    console.log('   Config:', tableConfig);
    console.log('   Allow Notes:', allowNotes);
    
    // ✅ PARSE CompCondition JSON - extract field names
    const rowSource = tableConfig.row_source || ''; // "Mold_Temperature"
    const rowRefField = tableConfig.row_reference_field || ''; // "MachineID"
    const colSource = tableConfig.column_reference || ''; // "PartID"
    const colRefField = tableConfig.column_reference_field || ''; // "PartNumber"
    
    console.log('   📋 Dynamic config from CompCondition:');
    console.log('      row_source:', rowSource);
    console.log('      row_reference_field:', rowRefField);
    console.log('      column_reference:', colSource);
    console.log('      column_reference_field:', colRefField);
    
    // ✅ Find fields dynamically
    const referenceValues = {};
    let missingFields = [];
    
    // Find row reference field value
    if (rowRefField) {
        const rowField = findFieldByName(rowRefField);
        if (rowField && rowField.value.trim()) {
            referenceValues['machine_id'] = rowField.value.trim();
            console.log(`   ✓ Found ${rowRefField}:`, referenceValues['machine_id']);
        } else {
            missingFields.push(rowRefField);
            console.log(`   ✗ ${rowRefField} not found or empty`);
        }
    }
    
    // Find column reference field value
    if (colRefField) {
        const colField = findFieldByName(colRefField);
        if (colField && colField.value.trim()) {
            referenceValues['product_id'] = colField.value.trim();
            console.log(`   ✓ Found ${colRefField}:`, referenceValues['product_id']);
        } else {
            missingFields.push(colRefField);
            console.log(`   ✗ ${colRefField} not found or empty`);
        }
    }
    
    // ✅ Show which fields are needed if missing
    if (missingFields.length > 0) {
        container.innerHTML = `
            <div style="padding: 30px; text-align: center; color: #666; background: #f8f9fa; border-radius: 6px; border: 2px dashed #dee2e6;">
                <div style="font-size: 48px; margin-bottom: 15px;">📋</div>
                <div style="font-size: 16px; font-weight: 600; margin-bottom: 10px;">
                    Please select required field(s):
                </div>
                <ul style="list-style: none; padding: 0; margin: 10px 0; text-align: left; display: inline-block;">
                    ${rowRefField ? `
                        <li style="margin: 5px 0; padding: 8px; background: ${referenceValues['machine_id'] ? '#d4edda' : '#fff3cd'}; border-radius: 4px;">
                            ${referenceValues['machine_id'] ? '✅' : '❌'} 
                            <strong>${escapeHtml(rowRefField)}</strong>: 
                            ${referenceValues['machine_id'] ? escapeHtml(referenceValues['machine_id']) : '<em>Not selected</em>'}
                        </li>
                    ` : ''}
                    ${colRefField ? `
                        <li style="margin: 5px 0; padding: 8px; background: ${referenceValues['product_id'] ? '#d4edda' : '#fff3cd'}; border-radius: 4px;">
                            ${referenceValues['product_id'] ? '✅' : '❌'} 
                            <strong>${escapeHtml(colRefField)}</strong>: 
                            ${referenceValues['product_id'] ? escapeHtml(referenceValues['product_id']) : '<em>Not selected</em>'}
                        </li>
                    ` : ''}
                </ul>
                <small style="color: #999; display: block; margin-top: 15px;">
                    📊 Will load table with:<br>
                    <strong>Rows:</strong> ${escapeHtml(rowSource)} (filtered by ${escapeHtml(rowRefField)})<br>
                    <strong>Columns:</strong> ${escapeHtml(colSource)} (filtered by ${escapeHtml(colRefField)})
                </small>
            </div>`;
        console.log('⚠️ Required fields not selected:', missingFields);
        return;
    }
    
    console.log('✅ All required fields selected, loading table...');
    
    // Show loading state with detailed info
    const loadingInfo = `
        <strong>${rowRefField}:</strong> ${escapeHtml(referenceValues['machine_id'])}<br>
        <strong>${colRefField}:</strong> ${escapeHtml(referenceValues['product_id'])}<br>
        <small style="color: #999;">
            Loading <strong>${rowSource}</strong> × <strong>${colSource}</strong>
        </small>
    `;
    
    container.innerHTML = `
        <div style="padding: 20px; text-align: center; color: #666;">
            <div class="spinner" style="display: inline-block; width: 40px; height: 40px; border: 4px solid #f3f3f3; border-top: 4px solid #007bff; border-radius: 50%; animation: spin 1s linear infinite;"></div>
            <div style="margin-top: 10px; font-weight: 600;">Loading dynamic table...</div>
            <div style="margin-top: 8px; padding: 10px; background: #e7f3ff; border-radius: 4px; text-align: left; display: inline-block;">
                ${loadingInfo}
            </div>
        </div>`;
    
    // Fetch table data from backend
    fetch('workflow_form.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: new URLSearchParams({
            action: 'get_table_data',
            workflow_name: selectedWorkflow,
            table_config: JSON.stringify(tableConfig),
            reference_values: JSON.stringify(referenceValues)
        })
    })
    .then(response => response.json())
    .then(data => {
        console.log('📥 Table data response:', data);
        
        if (data.success) {
            console.log(`   ✅ Rows received: ${data.rows?.length || 0}`);
            console.log(`   ✅ Columns received: ${data.columns?.length || 0}`);
            
            if (data.rows && data.rows.length > 0 && data.columns && data.columns.length > 0) {
                renderTableHTML(container, data.rows, data.columns, componentIndex, componentName, allowNotes, referenceValues);
            } else {
                container.innerHTML = `
                    <div style="padding: 30px; text-align: center; color: #dc3545; background: #fff5f5; border-radius: 6px; border: 2px solid #f8d7da;">
                        <div style="font-size: 48px; margin-bottom: 15px;">⚠️</div>
                        <div style="font-size: 16px; font-weight: 600; margin-bottom: 10px;">No data found in DataList</div>
                        <div style="margin: 15px 0; padding: 10px; background: white; border-radius: 4px; text-align: left; display: inline-block;">
                            ${loadingInfo}
                        </div>
                        <small style="color: #666; display: block; margin-top: 10px;">
                            💡 Please check <code>data_list</code> table:<br>
                            <code>WHERE workflow_name='${escapeHtml(selectedWorkflow)}'</code><br>
                            <code>AND comp_name='CheckList_Process_17'</code><br>
                            <code>AND comp_value IN ('${escapeHtml(rowSource)}', '${escapeHtml(colSource)}')</code>
                        </small>
                    </div>`;
            }
        } else {
            container.innerHTML = `
                <div style="padding: 20px; text-align: center; color: #dc3545;">
                    ❌ <strong>Error loading table data</strong><br>
                    <small>${escapeHtml(data.message || 'Unknown error')}</small><br><br>
                    <div style="background: #fff3cd; padding: 10px; border-radius: 4px; margin-top: 10px;">
                        ${loadingInfo}
                    </div>
                </div>`;
        }
    })
    .catch(error => {
        console.error('❌ Error fetching table data:', error);
        container.innerHTML = `
            <div style="padding: 20px; text-align: center; color: #dc3545;">
                ❌ <strong>Network Error</strong><br>
                <small>${escapeHtml(error.message)}</small>
            </div>`;
    });
}

/**
 * ✅ HELPER: Find field by name (case-insensitive, multiple patterns)
 */
function findFieldByName(fieldName) {
    if (!fieldName) return null;
    
    // Pattern 1: Exact name match
    let field = document.querySelector(`[name="${fieldName}"]`);
    if (field) {
        console.log(`   Found field by name="${fieldName}"`);
        return field;
    }
    
    // Pattern 2: data-component-name attribute
    field = document.querySelector(`[data-component-name="${fieldName}"]`);
    if (field) {
        console.log(`   Found field by data-component-name="${fieldName}"`);
        return field;
    }
    
    // Pattern 3: Case-insensitive search
    const allInputs = document.querySelectorAll('input, select, textarea');
    for (const input of allInputs) {
        const inputName = input.getAttribute('name') || input.getAttribute('data-component-name') || '';
        if (inputName.toLowerCase() === fieldName.toLowerCase()) {
            console.log(`   Found field by case-insensitive match: ${inputName}`);
            return input;
        }
    }
    
    // Pattern 4: Partial match (if exact not found)
    for (const input of allInputs) {
        const inputName = input.getAttribute('name') || input.getAttribute('data-component-name') || '';
        if (inputName.toLowerCase().includes(fieldName.toLowerCase())) {
            console.log(`   Found field by partial match: ${inputName}`);
            return input;
        }
    }
    
    console.warn(`   Field "${fieldName}" not found in DOM`);
    return null;
}

function renderTableHTML(container, rows, columns, componentIndex, componentName, allowNotes, referenceValues) {
    
    if (!rows || rows.length === 0 || !columns || columns.length === 0) {
        container.innerHTML = `
            <div style="padding: 20px; text-align: center; color: #999;">
                ⚠️ No data available for this table<br>
                <small><strong>Product ID:</strong> ${escapeHtml(selectedProductId || 'Not selected')}</small><br>
                <small>Please check data_list table configuration</small>
            </div>`;
        return;
    }
    
    // ✅ DEBUG: Log backend response structure
    console.log('📊 TABLE DATA RECEIVED FROM BACKEND:');
    console.log('   Total rows:', rows.length);
    console.log('   Total columns:', columns.length);
    console.log('   First row sample:', rows[0]);
    
    // ✅ DEBUG: Check if RefValue#03 parsing worked
    rows.forEach((row, idx) => {
        if (idx < 3) { // Log first 3 rows only
            console.log(`   Row ${idx}:`, {
                label: row.row_label,
                input_type: row.input_type,
                validation: row.validation,
                default_value: row.default_value,
                dropdown_options: row.dropdown_options
            });
        }
    });
    
    // ... rest of the function
    
    // ✅ PRE-FILTER: Hitung rows dan columns yang BENAR-BENAR akan ditampilkan
    const filteredRows = rows.filter(row => 
        !row.reference_value || 
        row.reference_value === selectedMachineId || 
        row.reference_value === referenceValues['machine_id']
    );
    
    const filteredColumns = columns.filter(col => 
        !col.reference_value || 
        col.reference_value === selectedProductId || 
        col.reference_value === referenceValues['product_id']
    );
    
    console.log('🎯 Filtered table dimensions:', {
        original_rows: rows.length,
        filtered_rows: filteredRows.length,
        original_columns: columns.length,
        filtered_columns: filteredColumns.length,
        selectedMachineId,
        selectedProductId
    });
    
    // ✅ Gunakan filtered data untuk perhitungan layout
    const totalColumns = filteredColumns.length + 1; // +1 untuk label column
    const screenWidth = window.innerWidth;
    const isMobile = screenWidth < 768;
    
    // Load existing data
    let existingData = currentWorkflowData[componentName] || {};
    if (typeof existingData === 'string') {
        try {
            existingData = JSON.parse(existingData);
        } catch (e) {
            existingData = {};
        }
    }
    
    // ✅ Layout calculation berdasarkan FILTERED columns
    let tableLayout = 'auto';
    let containerMaxHeight = '70vh';
    let fontSize = '13px';
    let cellPadding = '8px';
    
    if (totalColumns <= 5) {
        tableLayout = 'auto';
        containerMaxHeight = '80vh';
        fontSize = '14px';
        cellPadding = '10px';
    } else if (totalColumns <= 8) {
        fontSize = '13px';
        cellPadding = '8px';
    } else {
        fontSize = '12px';
        cellPadding = '6px';
        containerMaxHeight = '65vh';
    }
    
    if (isMobile) {
        fontSize = '11px';
        cellPadding = '4px';
        containerMaxHeight = '60vh';
    }
    
    const labelColumnWidth = isMobile ? '80px' : (totalColumns > 8 ? '100px' : '120px');
    const minColumnWidth = isMobile ? '50px' : (totalColumns > 8 ? '60px' : '70px');
    
    let tableHTML = `
        <div class="table-responsive" style="
            overflow-x: ${totalColumns <= 8 ? 'hidden' : 'auto'}; 
            overflow-y: auto; 
            max-height: ${containerMaxHeight}; 
            border: 1px solid #dee2e6; 
            border-radius: 6px;
            -webkit-overflow-scrolling: touch;
        ">
            <table class="inspection-table" style="
                width: 100%; 
                border-collapse: collapse; 
                margin: 0;
                font-size: ${fontSize};
                table-layout: ${tableLayout};
            ">
                <thead style="position: sticky; top: 0; z-index: 10; background: #f8f9fa;">
                    <tr>
                        <th style="
                            border: 1px solid #dee2e6; 
                            padding: ${cellPadding}; 
                            font-weight: bold;
                            background: #e9ecef;
                            text-align: center;
                            width: ${labelColumnWidth};
                            position: sticky;
                            left: 0;
                            z-index: 11;
                            white-space: nowrap;
                        ">
                            Product / Cavity
                        </th>
    `;
    
    // ✅ Column width calculation - berdasarkan jumlah kolom yang filtered
    let columnWidth = 'auto';
    
    // ✅ Column headers - GUNAKAN filteredColumns
    filteredColumns.forEach(col => {
        tableHTML += `
            <th style="
                border: 1px solid #dee2e6; 
                padding: ${cellPadding}; 
                text-align: center; 
                background: #e9ecef;
                white-space: nowrap;
            ">
                <div style="font-weight: 600; margin-bottom: 2px;" title="${escapeHtml(col.column_label)}">
                    ${escapeHtml(col.column_label)}
                </div>
                ${col.reference_value ? `<small style="color: #666; font-weight: normal; display: block; white-space: nowrap;" title="${escapeHtml(col.reference_value)}">${escapeHtml(col.reference_value)}</small>` : ''}
            </th>
        `;
    });
    
    tableHTML += `</tr></thead><tbody>`;
    
    // ✅ Table rows - GUNAKAN filteredRows dan filteredColumns
    filteredRows.forEach((row, rowIndex) => {
        tableHTML += `
            <tr style="border-bottom: 1px solid #dee2e6;">
                <td style="
                    border: 1px solid #dee2e6; 
                    padding: ${cellPadding}; 
                    font-weight: 500; 
                    background: #f8f9fa;
                    position: sticky;
                    left: 0;
                    z-index: 9;
                    white-space: nowrap;
                " title="${escapeHtml(row.row_label)}${row.reference_value ? ' - ' + escapeHtml(row.reference_value) : ''}">
                    <div style="font-weight: 600; margin-bottom: 2px;">
                        ${escapeHtml(row.row_label)}
                    </div>
                    ${row.reference_value ? `<small style="color: #666; font-weight: normal; display: block; white-space: nowrap;">${escapeHtml(row.reference_value)}</small>` : ''}
                </td>
        `;
        

// ===== REPLACE WITH THIS =====
filteredColumns.forEach((col, colIndex) => {
    const cellKey = `R${rowIndex}_C${colIndex}`;
    
    // ✅ Get existing value from saved data
    const existingValue = existingData[cellKey] || '';
    
    // ✅ Get row configuration from DataList
    const cellType = row.input_type || 'INPUTBOX';
    const validation = row.validation || '';
    const defaultValue = row.default_value || '';
    const dropdownOptions = row.dropdown_options || [];
    
    // ✅ DEBUG: Log cell config (only first column for brevity)
    if (colIndex === 0) {
        console.log(`   Cell ${cellKey}:`, {
            type: cellType,
            validation: validation,
            default: defaultValue,
            options: dropdownOptions
        });
    }
    
    // ✅ RENDER BASED ON TYPE:
    if (cellType === 'CHECKBOX') {
        // ========== CHECKBOX MODE ==========
        const isChecked = (existingValue === 'checked' || existingValue === 'TICK') ? 'checked' : '';
        
        tableHTML += `
            <td style="border: 1px solid #dee2e6; padding: ${cellPadding}; text-align: center; background: white; vertical-align: middle;">
                <input type="checkbox" 
                       class="table-checkbox" 
                       id="cell_${componentIndex}_${cellKey}" 
                       name="${componentName}_${cellKey}" 
                       data-cell-key="${cellKey}"
                       data-component-name="${componentName}"
                       data-cell-type="checkbox"
                       ${isChecked}
                       onchange="handleTableCellChange(${componentIndex}, '${componentName}', '${cellKey}', this.checked ? 'checked' : '', 'checkbox')"
                       style="width: 18px; height: 18px; cursor: pointer; margin: 0;">
            </td>
        `;
        
    } else if (cellType === 'DROPDOWN') {
        // ========== DROPDOWN MODE (NEW) ==========
        const selectId = `cell_${componentIndex}_${cellKey}`;
        const displayValue = existingValue || defaultValue || '';
        
        tableHTML += `
            <td style="border: 1px solid #dee2e6; padding: ${cellPadding}; text-align: center; background: white; vertical-align: middle;">
                <select class="table-cell-dropdown" 
                        id="${selectId}" 
                        name="${componentName}_${cellKey}" 
                        data-cell-key="${cellKey}"
                        data-component-name="${componentName}"
                        data-cell-type="dropdown"
                        onchange="handleTableCellChange(${componentIndex}, '${componentName}', '${cellKey}', this.value, 'dropdown')"
                        style="width: 100%; max-width: 120px; padding: 4px 6px; border: 1px solid #ddd; border-radius: 3px; font-size: ${fontSize}; box-sizing: border-box;">
                     <option value="" disabled selected>-- Select --</option>
                    ${dropdownOptions.map(opt => 
                        `<option value="${escapeHtml(opt)}" ${displayValue === opt ? 'selected' : ''}>${escapeHtml(opt)}</option>`
                    ).join('')}
                </select>
            </td>
        `;
        
    } else {
        // ========== INPUT MODE (NUMBER or TEXT) ==========
        const inputType = validation === 'NUM' ? 'number' : 
                         validation === 'ALPHA' ? 'text' : 'text';
        const inputStep = inputType === 'number' ? '0.01' : '';
        const inputPattern = validation === 'NUM' ? '[0-9]*\\.?[0-9]*' : 
                           validation === 'ALPHA' ? '[A-Za-z\\s]*' : '';
        const displayValue = existingValue || defaultValue || '';
        
        tableHTML += `
            <td style="border: 1px solid #dee2e6; padding: ${cellPadding}; text-align: center; background: white; vertical-align: middle;">
                <input type="${inputType}" 
                       class="table-cell-input" 
                       id="cell_${componentIndex}_${cellKey}" 
                       name="${componentName}_${cellKey}" 
                       data-cell-key="${cellKey}"
                       data-component-name="${componentName}"
                       data-cell-type="input"
                       data-validation="${validation}"
                       value="${escapeHtml(displayValue)}"
                       ${inputStep ? `step="${inputStep}"` : ''}
                       ${inputPattern ? `pattern="${inputPattern}"` : ''}
                       placeholder="${defaultValue || (inputType === 'number' ? '0' : '')}"
                       onchange="handleTableCellChange(${componentIndex}, '${componentName}', '${cellKey}', this.value, 'input')"
                       oninput="validateTableInput(this)"
                       style="width: 100%; max-width: 80px; padding: 4px 6px; border: 1px solid #ddd; border-radius: 3px; text-align: ${inputType === 'number' ? 'right' : 'left'}; font-size: ${fontSize}; box-sizing: border-box;">
            </td>
        `;
    }
});
        
        tableHTML += `</tr>`;
    });
    
    tableHTML += `</tbody></table></div>`;
    
    // Notes field
    if (allowNotes) {
        const notesValue = existingData.notes || '';
        tableHTML += `
            <div class="table-notes" style="margin-top: 15px;">
                <label for="notes_${componentIndex}" style="display: block; margin-bottom: 5px; font-weight: 500;">
                    Notes:
                </label>
                <textarea id="notes_${componentIndex}" 
                          name="${componentName}_notes" 
                          data-component-name="${componentName}"
                          onchange="handleTableNotesChange(${componentIndex}, '${componentName}', this.value)"
                          style="width: 100%; min-height: 80px; padding: 8px; border: 1px solid #dee2e6; border-radius: 4px; resize: vertical; font-size: 14px;"
                          placeholder="Add optional notes here...">${escapeHtml(notesValue)}</textarea>
            </div>
        `;
    }
    
    const layoutMode = totalColumns <= 5 ? 'Fit to screen (≤5 columns)' : 
                       totalColumns <= 8 ? 'Fit to screen (≤8 columns)' : 
                       'Scrollable (>8 columns)';
    
    const refInfo = Object.entries(referenceValues)
        .map(([key, value]) => `<strong>${key}:</strong> ${escapeHtml(value)}`)
        .join(' | ');
    
    // ✅ Update info dengan FILTERED count
    // Tidak menampilkan info apa pun
tableHTML += ``;

    
    container.innerHTML = tableHTML;
    
    if (!currentWorkflowData[componentName]) {
        currentWorkflowData[componentName] = existingData;
    }
    
    console.log(`✅ Table rendered: ${filteredRows.length} rows × ${filteredColumns.length} columns for ${componentName}`);
    console.log(`   Layout mode: ${layoutMode}`);
}

// ===== REPLACE WITH THIS =====
function handleTableCellChange(componentIndex, componentName, cellKey, value, cellType = 'input') {
    if (!currentWorkflowData[componentName]) {
        currentWorkflowData[componentName] = {};
    }
    
    // ✅ Store value based on cell type
    if (cellType === 'checkbox') {
        // Checkbox mode: store 'checked' or delete
        if (value === 'checked' || value === true) {
            currentWorkflowData[componentName][cellKey] = 'checked';
            console.log(`✅ Checkbox checked: ${componentName}.${cellKey}`);
        } else {
            delete currentWorkflowData[componentName][cellKey];
            console.log(`☐ Checkbox unchecked: ${componentName}.${cellKey}`);
        }
        
    } else if (cellType === 'dropdown') {
        // ✅ NEW: Dropdown mode
        const trimmedValue = typeof value === 'string' ? value.trim() : value;
        
        if (trimmedValue !== '' && trimmedValue !== null && trimmedValue !== undefined) {
            currentWorkflowData[componentName][cellKey] = trimmedValue;
            console.log(`✅ Dropdown selected: ${componentName}.${cellKey} = "${trimmedValue}"`);
        } else {
            delete currentWorkflowData[componentName][cellKey];
            console.log(`🗑️ Dropdown cleared: ${componentName}.${cellKey}`);
        }
        
    } else {
        // Input mode: store numeric/text value
        const trimmedValue = typeof value === 'string' ? value.trim() : value;
        
        if (trimmedValue !== '' && trimmedValue !== null && trimmedValue !== undefined) {
            currentWorkflowData[componentName][cellKey] = trimmedValue;
            console.log(`✅ Input value: ${componentName}.${cellKey} = "${trimmedValue}"`);
        } else {
            delete currentWorkflowData[componentName][cellKey];
            console.log(`🗑️ Input cleared: ${componentName}.${cellKey}`);
        }
    }
    
    // Count filled cells
    const totalFilled = Object.keys(currentWorkflowData[componentName])
        .filter(k => k.startsWith('R')).length;
    
    console.log(`📊 Total filled cells in ${componentName}: ${totalFilled}`);
}

// ===== ADD THIS NEW FUNCTION =====
function validateTableInput(inputElement) {
    const validation = inputElement.getAttribute('data-validation');
    const value = inputElement.value.trim();
    
    // Real-time validation with visual feedback
    if (value) {
        if (validation === 'NUM') {
            // Validate number
            const numValue = parseFloat(value);
            if (!isNaN(numValue)) {
                // Valid number
                inputElement.style.borderColor = '#28a745';
                inputElement.style.background = '#f0fff0';
                inputElement.title = 'Valid number';
            } else {
                // Invalid number
                inputElement.style.borderColor = '#dc3545';
                inputElement.style.background = '#fff5f5';
                inputElement.title = 'Invalid number format';
            }
        } else {
            // Valid text input
            inputElement.style.borderColor = '#28a745';
            inputElement.style.background = '#f0fff0';
            inputElement.title = 'Valid input';
        }
    } else {
        // Empty - reset to default
        inputElement.style.borderColor = '#ddd';
        inputElement.style.background = 'white';
        inputElement.title = '';
    }
}

function handleTableNotesChange(componentIndex, componentName, notesValue) {
    
    if (!currentWorkflowData[componentName]) {
        currentWorkflowData[componentName] = {};
    }
    
    
    if (notesValue.trim()) {
        currentWorkflowData[componentName].notes = notesValue.trim();
    } else {
        delete currentWorkflowData[componentName].notes;
    }
    
    console.log(`Table notes updated: ${componentName}.notes`);
}


// ==================== OCR FUNCTIONS ====================


function startOCRScan(componentIndex) {
    const component = workflowComponents[componentIndex];
    const field = document.getElementById(`field_${componentIndex}`);
    const statusDiv = document.getElementById(`ocr_status_${componentIndex}`);
    const scanButton = document.getElementById(`btn_ocr_${componentIndex}`);
    
    if (!component || !field) {
        showMessage('OCR component not found', 'error');
        return;
    }
    
    const machineType = component.compcondition || 'MachineParameter1';
    
    // Update UI - show loading state
    if (statusDiv) {
        statusDiv.innerHTML = '⏳ Sending OCR request...';
        statusDiv.style.background = '#fff3cd';
        statusDiv.style.color = '#856404';
    }
    
    if (scanButton) {
        scanButton.disabled = true;
        scanButton.innerHTML = '⏳ Processing...';
    }
    
    console.log('🔍 Starting OCR scan:', {
        component: component.name,
        machineType: machineType,
        workflow: selectedWorkflow,
        timestamp: new Date().toISOString()
    });
    
    // Send request to backend
    fetch('workflow_form.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: new URLSearchParams({
            action: 'start_ocr',
            component_name: component.name,
            machine_type: machineType,
            workflow_name: selectedWorkflow,
            timestamp: new Date().toISOString()
        })
    })
    .then(response => response.json())
    .then(data => {
        console.log('📥 OCR Response:', data);
        
        if (data.success) {
            handleOCRSuccess(componentIndex, data);
        } else {
            handleOCRError(componentIndex, data.message || 'OCR request failed');
        }
    })
    .catch(error => {
        console.error('OCR Error:', error);
        handleOCRError(componentIndex, error.message);
    });
}


function handleOCRSuccess(componentIndex, data) {
    const field = document.getElementById(`field_${componentIndex}`);
    const statusDiv = document.getElementById(`ocr_status_${componentIndex}`);
    const scanButton = document.getElementById(`btn_ocr_${componentIndex}`);
    const component = workflowComponents[componentIndex];
    
    // Update field value
    if (field && data.ocr_result) {
        field.value = data.ocr_result;
        currentWorkflowData[component.name] = data.ocr_result;
        
        // Success styling
        field.style.borderColor = '#28a745';
        field.style.backgroundColor = '#d4edda';
    }
    
    // Update status
    if (statusDiv) {
        statusDiv.innerHTML = 'OCR completed successfully';
        statusDiv.style.background = '#d4edda';
        statusDiv.style.color = '#155724';
    }
    
    // Reset button
    if (scanButton) {
        scanButton.disabled = false;
        scanButton.innerHTML = '📷 Scan Machine Parameters';
    }
    
    showMessage('OCR scan completed successfully!', 'success');
    
    console.log('OCR Success:', {
        component: component.name,
        result: data.ocr_result
    });
}


function handleOCRError(componentIndex, errorMessage) {
    const statusDiv = document.getElementById(`ocr_status_${componentIndex}`);
    const scanButton = document.getElementById(`btn_ocr_${componentIndex}`);
    
    // Update status
    if (statusDiv) {
        statusDiv.innerHTML = `Error: ${errorMessage}`;
        statusDiv.style.background = '#f8d7da';
        statusDiv.style.color = '#721c24';
    }
    
    // Reset button
    if (scanButton) {
        scanButton.disabled = false;
        scanButton.innerHTML = '📷 Scan Machine Parameters';
    }
    
    showMessage(`OCR Error: ${errorMessage}`, 'error');
    
    console.error('OCR Error:', errorMessage);
}


function clearOCRInput(componentIndex) {
    const field = document.getElementById(`field_${componentIndex}`);
    const statusDiv = document.getElementById(`ocr_status_${componentIndex}`);
    const component = workflowComponents[componentIndex];
    
    if (field) {
        field.value = '';
        field.style.borderColor = '';
        field.style.backgroundColor = '#f0f8ff';
    }
    
    if (statusDiv) {
        statusDiv.innerHTML = 'Ready to scan';
        statusDiv.style.background = '#f8f9fa';
        statusDiv.style.color = '#666';
    }
    
    // Remove from workflow data
    delete currentWorkflowData[component.name];
    
    console.log('🗑️ OCR input cleared:', component.name);
}

// ==================== IMAGE MODAL FUNCTIONS ====================

function openImageModal(imagePath) {
    // Remove existing modal if any
    const existingModal = document.querySelector('.image-modal-overlay');
    if (existingModal) {
        document.body.removeChild(existingModal);
    }
    
    // Create modal overlay
    const modal = document.createElement('div');
    modal.className = 'image-modal-overlay';
    modal.style.cssText = `
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background-color: rgba(0, 0, 0, 0.9);
        z-index: 9999;
        display: flex;
        justify-content: center;
        align-items: center;
        cursor: pointer;
    `;
    
    // Create modal content
    modal.innerHTML = `
        <div class="image-modal-content" style="position: relative; max-width: 90%; max-height: 90%; text-align: center;">
            <span class="image-modal-close" style="
                position: absolute;
                top: -40px;
                right: 0;
                color: #fff;
                font-size: 40px;
                font-weight: bold;
                cursor: pointer;
                z-index: 10000;
                user-select: none;
            ">&times;</span>
            
            <img src="${escapeHtml(imagePath)}" 
                 alt="Full size image" 
                 style="
                    max-width: 100%;
                    max-height: 85vh;
                    object-fit: contain;
                    border-radius: 8px;
                    box-shadow: 0 4px 20px rgba(0,0,0,0.5);
                 ">
            
            <div class="image-modal-info" style="
                color: #fff;
                margin-top: 15px;
                padding: 10px;
                background-color: rgba(0,0,0,0.7);
                border-radius: 5px;
                font-size: 14px;
            ">
                <p style="margin: 5px 0;"><strong>File:</strong> ${escapeHtml(imagePath.split('/').pop())}</p>
                <p style="margin: 5px 0;"><strong>Path:</strong> ${escapeHtml(imagePath)}</p>
            </div>
        </div>
    `;
    
    // Add to body
    document.body.appendChild(modal);
    
    // Close on click
    modal.onclick = function(e) {
        if (e.target === modal || e.target.className === 'image-modal-close') {
            document.body.removeChild(modal);
        }
    };
    
    // Close on ESC key
    const handleEscape = function(e) {
        if (e.key === 'Escape') {
            const currentModal = document.querySelector('.image-modal-overlay');
            if (currentModal) {
                document.body.removeChild(currentModal);
            }
            document.removeEventListener('keydown', handleEscape);
        }
    };
    document.addEventListener('keydown', handleEscape);
    
    console.log('📸 Image modal opened:', imagePath);
}

// ==================== CHECKBOX FUNCTIONS ====================

function toggleCheckbox(componentIndex) {
    const component = workflowComponents[componentIndex];
    const checkboxId = `checkbox_${componentIndex}`;
    const hiddenInput = document.getElementById(checkboxId);
    const tickElement = document.getElementById(`${checkboxId}_tick`);
    const boxElement = document.getElementById(`${checkboxId}_box`);
    
    if (!hiddenInput || !tickElement || !boxElement) {
        console.error('❌ Checkbox elements not found for index:', componentIndex);
        return;
    }
    
    // Toggle state
    const currentValue = hiddenInput.value;
    const isCurrentlyChecked = (currentValue === '1');
    const newValue = isCurrentlyChecked ? '0' : '1';
    const isChecked = newValue === '1';
    
    // Update hidden input
    hiddenInput.value = newValue;
    
    // Animate tick appearance/disappearance
    if (isChecked) {
        tickElement.style.display = 'block';
        tickElement.style.animation = 'tickAppear 0.3s ease';
        
        boxElement.style.borderColor = '#28a745';
        boxElement.style.background = '#d4edda';
        boxElement.style.transform = 'scale(1.1)';
        
        setTimeout(() => {
            boxElement.style.transform = 'scale(1)';
            boxElement.style.borderColor = '#333';
            boxElement.style.background = 'white';
        }, 300);
    } else {
        tickElement.style.display = 'none';
        boxElement.style.borderColor = '#333';
        boxElement.style.background = 'white';
    }
    
    // ✅ FIX BARU: Store boolean true/false, bukan '1'/'0'
    // Frontend store sebagai boolean, backend akan convert ke 'TICK'/''
    currentWorkflowData[component.name] = isChecked; // true atau false
    
    clearCheckboxValidationError(componentIndex);
    
    console.log(`✓ Checkbox toggled: ${component.name} = ${isChecked ? 'CHECKED ✓ (true)' : 'UNCHECKED ☐ (false)'}`);
}

function clearCheckboxValidationError(componentIndex) {
    const hiddenInput = document.getElementById(`checkbox_${componentIndex}`);
    if (!hiddenInput) return;
    
    const container = hiddenInput.closest('.checkbox-row');
    if (container) {
        container.style.borderColor = '';
        container.style.background = 'white';
    }
    
    const parentGroup = hiddenInput.closest('.checkbox-container-group');
    if (parentGroup) {
        const errorDiv = parentGroup.querySelector('.validation-error');
        if (errorDiv) {
            errorDiv.remove();
        }
    }
}

/**
 * Render checkbox component - handles both editable and readonly
 */
function renderCheckboxComponent(component, value = '', isReadonly = false) {
    const isChecked = (value === 'TICK' || value === true);
    const componentName = component.name;
    const title = component.title || componentName;
    const isMandatory = component.mandatory;
    
    // Create checkbox with box styling
    let html = `
        <div class="form-group checkbox-component" data-component="${componentName}">
            <label class="component-label">
                ${title}
                ${isMandatory ? '<span class="required-mark">*</span>' : ''}
            </label>
            <div class="checkbox-box-container">
    `;
    
    if (isReadonly) {
        // READONLY: Show box with checkmark or empty (NO ✗ symbol)
        html += `
                <div class="checkbox-box readonly ${isChecked ? 'checked' : ''}" 
                     data-component="${componentName}">
                    <div class="checkbox-display">
                        ${isChecked ? '✓' : ''}
                    </div>
                </div>
                <input type="hidden" 
                       id="${componentName}" 
                       name="${componentName}" 
                       value="${isChecked ? 'TICK' : ''}" 
                       data-checkbox="true">
                <span class="checkbox-label-text">${isChecked ? 'Checked' : 'Not Checked'}</span>
        `;
    } else {
        // EDITABLE: Interactive checkbox
        html += `
                <div class="checkbox-box editable ${isChecked ? 'checked' : ''}" 
                     data-component="${componentName}"
                     onclick="toggleCheckboxValue('${componentName}')">
                    <div class="checkbox-display">
                        ${isChecked ? '✓' : ''}
                    </div>
                </div>
                <input type="hidden" 
                       id="${componentName}" 
                       name="${componentName}" 
                       value="${isChecked ? 'TICK' : ''}" 
                       data-checkbox="true"
                       ${isMandatory ? 'required' : ''}>
                <span class="checkbox-label-text">${isChecked ? 'Checked' : 'Click to check'}</span>
        `;
    }
    
    html += `
            </div>
        </div>
    `;
    
    return html;
}

/**
 * Toggle checkbox value (for editable mode)
 */
function toggleCheckboxValue(componentName) {
    const hiddenInput = document.getElementById(componentName);
    const checkboxBox = document.querySelector(`.checkbox-box[data-component="${componentName}"]`);
    const displayDiv = checkboxBox.querySelector('.checkbox-display');
    const labelText = checkboxBox.parentElement.querySelector('.checkbox-label-text');
    
    if (!hiddenInput || !checkboxBox) return;
    
    // Toggle value
    const currentValue = hiddenInput.value;
    const newValue = (currentValue === 'TICK') ? '' : 'TICK';
    const isChecked = (newValue === 'TICK');
    
    // Update hidden input
    hiddenInput.value = newValue;
    
    // Update display
    if (isChecked) {
        checkboxBox.classList.add('checked');
        displayDiv.textContent = '✓';
        labelText.textContent = 'Checked';
    } else {
        checkboxBox.classList.remove('checked');
        displayDiv.textContent = ''; // Empty, NO ✗ symbol
        labelText.textContent = 'Click to check';
    }
    
    console.log(`Checkbox ${componentName} toggled to: ${newValue}`);
}

function normalizeDateTimeValue(inputElement) {
    if (!inputElement || !inputElement.value) return;
    
    const inputType = inputElement.type;
    let value = inputElement.value;
    
    // For datetime-local input, convert T to space for storage
    if (inputType === 'datetime-local' && value.includes('T')) {
        const normalizedValue = value.replace('T', ' ');
        
        // Store normalized value in workflow data (with space)
        const componentName = inputElement.getAttribute('data-component-name') || inputElement.name;
        if (componentName) {
            currentWorkflowData[componentName] = normalizedValue;
            console.log(`✅ Datetime normalized for storage: ${componentName} = "${normalizedValue}"`);
        }
    } else {
        // For date/time inputs, store as-is
        const componentName = inputElement.getAttribute('data-component-name') || inputElement.name;
        if (componentName) {
            currentWorkflowData[componentName] = value;
        }
    }
}

</script>


    <style>

:root {
    --primary: #007cba;
    --primary-hover: #005a8a;
    --success: #28a745;
    --success-bg: #f0f8f0;
    --danger: #dc3545;
    --danger-hover: #c82333;
    --warning-bg: #fff3cd;
    --warning-text: #856404;
    --info-bg: #cce5ff;
    --info-text: #0066cc;
    --muted: #6c757d;
    --light-bg: #f8f9fa;
    --border: #dee2e6;
}

.camera-container {
    margin: 10px 0;
    padding: 15px;
    border: 2px dashed #ccc;
    border-radius: 8px;
    text-align: center;
    background: #f9f9f9;
    transition: all 0.3s ease;
}

.camera-container.has-image {
    border-color: var(--success);
    background: var(--success-bg);
}

.camera-input {
    display: none;
}

.camera-button {
    display: inline-block;
    padding: 10px 20px;
    background: var(--primary);
    color: white;
    border: none;
    border-radius: 5px;
    cursor: pointer;
    font-size: 14px;
    margin: 5px;
    transition: all 0.2s ease;
}

.camera-button:hover {
    background: var(--primary-hover);
}

.camera-button:disabled {
    background: #ccc;
    cursor: not-allowed;
}

.image-preview {
    margin: 10px 0;
    max-width: 100%;
}

.image-preview img {
    max-width: 200px;
    max-height: 200px;
    border-radius: 5px;
    border: 1px solid #ddd;
    margin: 5px;
    object-fit: cover;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.multiple-images {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    justify-content: center;
}

.image-item {
    position: relative;
    display: inline-block;
}

.remove-image {
    position: absolute;
    top: -5px;
    right: -5px;
    background: var(--danger);
    color: white;
    border: none;
    border-radius: 50%;
    width: 20px;
    height: 20px;
    cursor: pointer;
    font-size: 12px;
    line-height: 1;
    font-weight: bold;
    transition: all 0.2s ease;
}

.remove-image:hover {
    background: var(--danger-hover);
}

.camera-info {
    font-size: 12px;
    color: var(--muted);
    margin-top: 5px;
    font-style: italic;
}

.header {
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.brand {
    display: flex;
    align-items: center;
    gap: 10px; /* jarak logo dan teks */
}

.brand .logo {
    height: 50px;
}

.section-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 15px;
}

.refresh-btn {
    background: var(--light-bg);
    border: 1px solid var(--border);
    padding: 8px 12px;
    border-radius: 4px;
    cursor: pointer;
    font-size: 14px;
    display: flex;
    align-items: center;
    gap: 5px;
    transition: all 0.2s ease;
}

.refresh-btn:hover {
    background: #e9ecef;
    border-color: #adb5bd;
}

.refresh-btn span {
    font-size: 12px;
}

.loading-text {
    text-align: center;
    padding: 20px;
    color: var(--muted);
    font-style: italic;
}

.error {
    color: var(--danger);
    padding: 15px;
    background: #f8d7da;
    border: 1px solid #f5c6cb;
    border-radius: 4px;
    margin: 10px 0;
}

.workflow-item {
    cursor: pointer;
    transition: all 0.2s ease;
    border: 1px solid var(--border);
    border-radius: 6px;
    margin-bottom: 10px;
    padding: 15px;
    background: white;
}

.workflow-item:hover {
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    border-color: var(--primary);
}

.workflow-title {
    font-weight: bold;
    margin-bottom: 10px;
    color: #333;
}

.workflow-progress {
    margin-top: 10px;
}

.progress-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 8px;
}

.progress-bar {
    width: 100%;
    height: 8px;
    background: #e9ecef;
    border-radius: 4px;
    overflow: hidden;
    margin-bottom: 8px;
}

.progress-fill {
    height: 100%;
    background: linear-gradient(90deg, var(--success), #20c997);
    transition: width 0.3s ease;
}

.workflow-status {
    padding: 4px 8px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: bold;
    text-transform: uppercase;
}

.status-progress {
    background: var(--info-bg);
    color: var(--info-text);
}

.status-pending {
    background: var(--warning-bg);
    color: var(--warning-text);
}

.status-draft {
    background: #f8d7da;
    color: #721c24;
}

.status-completed {
    background: #d1eddd;
    color: #155724;
}

.workflow-info {
    font-size: 13px;
    color: var(--muted);
    line-height: 1.4;
}

.workflow-details {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.no-workflows {
    text-align: center;
    padding: 30px;
    color: var(--muted);
    background: var(--light-bg);
    border: 1px dashed var(--border);
    border-radius: 6px;
}

.no-workflows small {
    display: block;
    margin-top: 5px;
    font-size: 12px;
    color: #adb5bd;
}

.slide-down {
    animation: slideDown 0.3s ease;
}

@keyframes slideDown {
    from {
        opacity: 0;
        transform: translateY(-10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.step-indicator {
    display: flex;
    justify-content: center;
    align-items: center;
    margin: 20px 0;
    padding: 15px;
    background: var(--light-bg);
    border-radius: 8px;
    border: 1px solid var(--border);
}

.step {
    display: flex;
    flex-direction: column;
    align-items: center;
    position: relative;
}

.step-number {
    width: 32px;
    height: 32px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
    font-size: 14px;
    margin-bottom: 5px;
}

.step-pending {
    background: #e9ecef;
    color: var(--muted);
    border: 2px solid var(--border);
}

.step-current {
    background: var(--primary);
    color: white;
    border: 2px solid var(--primary);
    animation: pulse 1.5s infinite;
}

.step-completed {
    background: var(--success);
    color: white;
    border: 2px solid var(--success);
}

.step-label {
    font-size: 12px;
    font-weight: bold;
    margin-bottom: 2px;
}

.step-status {
    font-size: 10px;
    color: var(--muted);
}

.step-connector {
    position: absolute;
    top: 16px;
    left: 32px;
    width: 60px;
    height: 2px;
    background: var(--border);
}

.step-connector.completed {
    background: var(--success);
}

@keyframes pulse {
    0% {
        box-shadow: 0 0 0 0 rgba(0, 124, 186, 0.7);
    }
    70% {
        box-shadow: 0 0 0 10px rgba(0, 124, 186, 0);
    }
    100% {
        box-shadow: 0 0 0 0 rgba(0, 124, 186, 0);
    }
}

.section {
    transition: all 0.3s ease;
}

.section.hidden {
    display: none !important;
}

.workflow-form {
    transition: all 0.3s ease;
}

.workflow-form.focused {
    box-shadow: 0 4px 20px rgba(0, 124, 186, 0.1);
    border: 1px solid var(--primary);
    border-radius: 8px;
    padding: 20px;
    background: #fafbfc;
}

.form-group {
    margin-bottom: 20px;
}

.form-label {
    display: block;
    margin-bottom: 8px;
    font-weight: 600;
    color: #333;
}

.form-control {
    width: 100%;
    padding: 10px 12px;
    border: 1px solid var(--border);
    border-radius: 4px;
    font-size: 14px;
    transition: border-color 0.2s ease, box-shadow 0.2s ease;
}

.form-control:focus {
    outline: none;
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(0, 124, 186, 0.1);
}

.form-control.required {
    border-left: 3px solid var(--danger);
}

.btn-row {
    display: flex;
    gap: 10px;
    justify-content: center;
    margin-top: 30px;
    padding: 20px 0;
    border-top: 1px solid var(--border);
}

.btn-row .btn {
    flex: 1;
    min-width: 100px;
}

.btn-submit {
    background: var(--primary);
    color: white;
}

.btn-submit:hover {
    background: #0056b3;
    transform: translateY(-1px);
    box-shadow: 0 2px 8px rgba(0, 124, 186, 0.3);
}

.btn-draft {
    background: #6c757d;
    color: white;
}

.btn-draft:hover {
    background: #545b62;
    transform: translateY(-1px);
    box-shadow: 0 2px 8px rgba(108, 117, 125, 0.3);
}

.btn-cancel {
    background: var(--danger);
    color: white;
}

.btn-cancel:hover {
    background: var(--danger-hover);
    transform: translateY(-1px);
    box-shadow: 0 2px 8px rgba(220, 53, 69, 0.3);
}

@media (max-width: 768px) {
    .section-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 10px;
    }

    .step-indicator {
        flex-wrap: wrap;
        gap: 10px;
    }

    .step-connector {
        display: none;
    }

    .workflow-details {
        flex-direction: column;
        align-items: flex-start;
        gap: 10px;
    }
.id-generator-container {
    position: relative;
}

.id-generator-input {
    background-color: #f8f9fa;
    border: 2px dashed #6c757d;
    color: #495057;
    font-family: 'Courier New', monospace;
    font-weight: bold;
}

.id-generator-preview {
    position: absolute;
    right: 10px;
    top: 50%;
    transform: translateY(-50%);
    background: #28a745;
    color: white;
    padding: 2px 8px;
    border-radius: 12px;
    font-size: 0.75em;
}

.id-generator-info {
    font-size: 0.85em;
    color: #6c757d;
    margin-top: 4px;
}
}

/* Auto-fill target styling */
.auto-fill-target {
    background-color: #f0f8ff !important;
    border: 2px dashed #007bff !important;
    cursor: not-allowed;
}

.auto-fill-info {
    font-size: 12px;
    color: #007bff;
    margin-top: 5px;
    padding: 5px;
    background: #e7f3ff;
    border-radius: 3px;
    border-left: 4px solid #007bff;
}

.auto-fill-target:focus {
    box-shadow: 0 0 0 0.2rem rgba(0, 123, 255, 0.25);
}

.inspection-table {
    font-size: 14px;
}

.inspection-table th {
    background: #f8f9fa !important;
    font-weight: 600;
}

.inspection-table td {
    transition: background-color 0.2s;
}

.inspection-table tbody tr:hover {
    background-color: #f8f9fa;
}

.table-checkbox:hover {
    transform: scale(1.1);
}

.table-checkbox:checked {
    accent-color: #28a745;
}

.table-notes textarea:focus {
    outline: none;
    border-color: #007bff;
    box-shadow: 0 0 0 0.2rem rgba(0,123,255,.25);
}


@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}


.table-responsive {
    scroll-behavior: smooth;
}

.table-responsive::-webkit-scrollbar {
    width: 8px;
    height: 8px;
}

.table-responsive::-webkit-scrollbar-track {
    background: #f1f1f1;
    border-radius: 4px;
}

.table-responsive::-webkit-scrollbar-thumb {
    background: #888;
    border-radius: 4px;
}

.table-responsive::-webkit-scrollbar-thumb:hover {
    background: #555;
}

/* Responsive adjustments */
@media (max-width: 768px) {y
    .inspection-table th,
    .inspection-table td {
        font-size: 11px !important;
        padding: 4px !important;
    }
    
    .table-checkbox {
        width: 16px !important;
        height: 16px !important;
    }
}

.header-component {
    display: block;
    width: 100%;
    margin: 15px 0;
    padding: 12px 15px;
    font-weight: bold;
    border-radius: 4px;
    transition: all 0.3s ease;
}

.header-component:hover {
    transform: translateX(2px);
    box-shadow: 0 2px 6px rgba(0,0,0,0.15);
}

/* ==================== INPUT_CHECKBOX STYLES ==================== */

/* Checkbox Container */
.checkbox-item-wrapper {
    margin-bottom: 15px;
}

.checkbox-container {
    transition: all 0.2s ease;
}

.checkbox-container:active {
    transform: scale(0.98);
}

/* Checkbox Box */
.checkbox-box {
    transition: all 0.2s ease;
    box-shadow: 0 2px 4px rgba(0,0,0,0.05);
}

.checkbox-box:hover {
    border-color: #28a745 !important;
    box-shadow: 0 0 0 3px rgba(40, 167, 69, 0.15);
}

/* Tick Animation */
@keyframes tickAppear {
    0% {
        transform: scale(0);
        opacity: 0;
    }
    50% {
        transform: scale(1.2);
    }
    100% {
        transform: scale(1);
        opacity: 1;
    }
}

.checkbox-box span {
    animation: tickAppear 0.3s ease;
}

/* Checkbox States */
.checkbox-container.error {
    border-color: #dc3545 !important;
    background-color: #f8d7da !important;
}

.checkbox-container.success {
    border-color: #28a745 !important;
}

/* Responsive Design for Mobile and Tablet */
@media (max-width: 768px) {
    .checkbox-container {
        padding: 12px !important;
        min-height: 50px !important;
    }
    
    .checkbox-label {
        font-size: 14px !important;
    }
    
    .checkbox-box {
        min-width: 35px !important;
        width: 35px !important;
        height: 35px !important;
    }
    
    .checkbox-box span {
        font-size: 24px !important;
    }
}

/* Extra small screens (phones in portrait) */
@media (max-width: 480px) {
    .checkbox-container {
        padding: 10px !important;
        min-height: 45px !important;
        gap: 10px !important;
    }
    
    .checkbox-label {
        font-size: 13px !important;
        line-height: 1.4 !important;
    }
    
    .checkbox-box {
        min-width: 32px !important;
        width: 32px !important;
        height: 32px !important;
    }
    
    .checkbox-box span {
        font-size: 22px !important;
    }
}

/* Image Modal Animation */
.image-modal-overlay {
    animation: fadeIn 0.3s ease-in-out;
}

@keyframes fadeIn {
    from {
        opacity: 0;
    }
    to {
        opacity: 1;
    }
}

.image-modal-content img {
    animation: zoomIn 0.3s ease-in-out;
}

@keyframes zoomIn {
    from {
        transform: scale(0.8);
        opacity: 0;
    }
    to {
        transform: scale(1);
        opacity: 1;
    }
}

.image-modal-close:hover {
    color: #ff6b6b !important;
    transform: scale(1.2);
    transition: all 0.2s;
}

/* Responsive image display grid */
@media (max-width: 768px) {
    .image-display-grid {
        grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)) !important;
    }
}

/* Checkbox Box Component Styling */
.checkbox-component {
    margin-bottom: 20px;
}

.checkbox-box-container {
    display: flex;
    align-items: center;
    gap: 12px;
}

.checkbox-box {
    width: 40px;
    height: 40px;
    border: 2px solid #333;
    border-radius: 4px;
    display: flex;
    align-items: center;
    justify-content: center;
    background-color: white;
    transition: all 0.2s ease;
    cursor: pointer;
    position: relative;
}

.checkbox-box.readonly {
    cursor: default;
    background-color: #f5f5f5;
    border-color: #999;
}

.checkbox-box.editable:hover {
    border-color: #007bff;
    background-color: #f0f8ff;
}

.checkbox-box.checked {
    background-color: #e8f4fd;
    border-color: #007bff;
}

.checkbox-box.readonly.checked {
    background-color: #e8f4fd;
    border-color: #28a745;
}

.checkbox-display {
    font-size: 28px;
    font-weight: bold;
    color: #28a745;
    line-height: 1;
    user-select: none;
}

.checkbox-box:not(.checked) .checkbox-display {
    /* Empty box - no content, no ✗ symbol */
    content: '';
}

.checkbox-label-text {
    font-size: 14px;
    color: #666;
    user-select: none;
}



.checkbox-component .required-mark {
    color: red;
    margin-left: 4px;
}

/* Responsive */
@media (max-width: 768px) {
    .checkbox-box {
        width: 36px;
        height: 36px;
    }
    
    .checkbox-display {
        font-size: 24px;
    }
}
    </style>
</body>
</html>