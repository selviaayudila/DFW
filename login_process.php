<?php
// login_process.php
session_start();

// Database configuration
$host = 'localhost';
$dbname = 'sanwa_intec';
$db_username = 'root';
$db_password = '';

// Create connection
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $db_username, $db_password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit();
}

// Check if request is POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit();
}

// Get input data
$username = trim($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';

// Validate input
if (empty($username) || empty($password)) {
    echo json_encode(['success' => false, 'message' => 'Username and password are required']);
    exit();
}

try {
    // Step 1: Check if user exists and is active
    $stmt = $pdo->prepare("SELECT id, username, password, email, status FROM users WHERE (username = ? OR email = ?) AND status = 1");
    $stmt->execute([$username, $username]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$user) {
        echo json_encode(['success' => false, 'message' => 'User not found or account is inactive']);
        exit();
    }
    
    // Step 2: Verify password
    if (!password_verify($password, $user['password'])) {
        echo json_encode(['success' => false, 'message' => 'Invalid password']);
        exit();
    }
    
    // Login successful - Support multiple user groups
    $user_id = $user['id'];
    
    // Step 3: Get ALL user groups from user_groups table
    $group_stmt = $pdo->prepare("SELECT group_name FROM user_groups WHERE user_id = ? ORDER BY group_name ASC");
    $group_stmt->execute([$user_id]);
    $user_groups = $group_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (!$user_groups || count($user_groups) === 0) {
        echo json_encode(['success' => false, 'message' => 'User groups not found. Please contact administrator']);
        exit();
    }
    
    // Extract group names into array
    $user_group_names = array_column($user_groups, 'group_name');
    
    // Step 4: Filter workflows by ALL user groups from workflow_steps table
    $placeholders = str_repeat('?,', count($user_group_names) - 1) . '?';
    $workflow_stmt = $pdo->prepare("
        SELECT DISTINCT WorkFlowName 
        FROM workflow_steps 
        WHERE UserGroup IN ($placeholders) 
        ORDER BY WorkFlowName ASC
    ");
    $workflow_stmt->execute($user_group_names);
    $workflows = $workflow_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Step 5: Prepare workflow data for dropdown
    $workflow_options = [];
    if ($workflows) {
        foreach ($workflows as $workflow) {
            $workflow_options[] = [
                'value' => $workflow['WorkFlowName'],
                'text' => $workflow['WorkFlowName']
            ];
        }
    }
    
    // Step 6: Store session data with multiple groups support
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['email'] = $user['email'];
    $_SESSION['user_groups'] = $user_group_names; // Array of all groups
    $_SESSION['primary_group'] = $user_group_names[0]; // First group as primary
    $_SESSION['available_workflows'] = array_column($workflow_options, 'value');
    $_SESSION['login_time'] = time();
    
    // Step 7: Update last login time
    try {
        $update_stmt = $pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
        $update_stmt->execute([$user['id']]);
    } catch(PDOException $e) {
        error_log("Failed to update last_login: " . $e->getMessage());
    }
    
    // Step 8: Return success response with dropdown-ready data and multiple groups info
    echo json_encode([
        'success' => true, 
        'message' => 'Login successful! Redirecting...',
        'user' => [
            'id' => $user['id'],
            'username' => $user['username'],
            'email' => $user['email'],
            'groups' => $user_group_names, // All groups
            'primary_group' => $user_group_names[0], // Primary group
            'group_count' => count($user_group_names)
        ],
        'workflow_dropdown' => [
            'options' => $workflow_options,
            'count' => count($workflow_options),
            'default_text' => 'Select Workflow...'
        ]
    ]);
    
} catch(PDOException $e) {
    error_log("Login Process Database Error: " . $e->getMessage());
    
    // Return user-friendly error message (remove debug info in production)
    echo json_encode([
        'success' => false, 
        'message' => 'Database error occurred. Please try again later.'
    ]);
}
?>