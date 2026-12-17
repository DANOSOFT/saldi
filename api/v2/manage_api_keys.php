<?php
// API keys give access to a ledger's data, so only a logged-in administrator of the master database may manage them (SD-661).

/**
 * Injected by ../../includes/connect.php, included below:
 * @var string $sqdb
 * Injected by ../../includes/online.php, included below:
 * @var string $db
 * @var string $brugernavn_raw
 */

@session_start();
$s_id = session_id();
$webservice = true; // online.php returns 'Session expired' instead of printing its login redirect

ob_start(); // online.php may print page output; this page answers JSON only
require_once(__DIR__ . '/../../includes/connect.php');
require_once(__DIR__ . '/../../includes/db_query.php');

// A session of a ledger is refused here, before online.php: for a ledger it records activity, can close the
// ledger, and for a closed one prints a page and exits, none of which belongs on this page.
$sessionRow = db_fetch_array(db_select("SELECT db FROM online WHERE session_id = '" . db_escape_string($s_id) . "'", __FILE__ . " linje " . __LINE__));
if (!$sessionRow || $sessionRow['db'] != $sqdb) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json');
    http_response_code($sessionRow ? 403 : 401);
    echo json_encode(['error' => true, 'message' => 'Access denied']);
    exit;
}

$online_result = include(__DIR__ . '/../../includes/online.php');
require_once __DIR__ . '/../../includes/stdFunc/masterAdminRight.php';
while (ob_get_level()) { ob_end_clean(); }

// Set headers
header('Content-Type: application/json');

if ($online_result === 'Session expired' || $db != $sqdb || !masterUserHasAdminRights($brugernavn_raw)) {
    http_response_code($online_result === 'Session expired' ? 401 : 403);
    echo json_encode(['error' => true, 'message' => 'Access denied']);
    exit;
}

// Helper function to generate a secure API key
function generateApiKey() {
    return bin2hex(random_bytes(32)); // Generates a 64-character hex string
}

// Function to create a new API key
function createApiKey($database, $description = '', $createdBy = 'system') {
    // First check if the database exists
    if (!db_exists($database)) {
        return [
            'error' => true,
            'message' => "Database '$database' does not exist"
        ];
    }

    // Generate new API key
    $apiKey = generateApiKey();
    
    // Insert into api_keys table
    $query = "INSERT INTO api_keys (api_key, database, description, created_by) VALUES (
        '" . db_escape_string($apiKey) . "',
        '" . db_escape_string($database) . "',
        '" . db_escape_string($description) . "',
        '" . db_escape_string($createdBy) . "'
    )";
    
    if (db_modify($query, __FILE__ . " linje " . __LINE__)) {
        return [
            'error' => false,
            'message' => 'API key created successfully',
            'api_key' => $apiKey
        ];
    } else {
        return [
            'error' => true,
            'message' => 'Failed to create API key'
        ];
    }
}

// Function to list all API keys
function listApiKeys() {
    $query = "SELECT id, api_key, database, description, active, created_at, last_used_at, created_by 
              FROM api_keys 
              ORDER BY created_at DESC";
    
    $result = db_select($query, __FILE__ . " linje " . __LINE__);
    $keys = [];
    
    while ($row = db_fetch_array($result)) {
        // Mask the API key for security
        $row['api_key'] = substr($row['api_key'], 0, 8) . '...' . substr($row['api_key'], -8);
        $keys[] = $row;
    }
    
    return [
        'error' => false,
        'keys' => $keys
    ];
}

// Function to deactivate an API key
function deactivateApiKey($apiKey) {
    $query = "UPDATE api_keys SET active = false WHERE api_key = '" . db_escape_string($apiKey) . "'";
    
    if (db_modify($query, __FILE__ . " linje " . __LINE__)) {
        return [
            'error' => false,
            'message' => 'API key deactivated successfully'
        ];
    } else {
        return [
            'error' => true,
            'message' => 'Failed to deactivate API key'
        ];
    }
}

// Handle different actions based on request method and parameters
$method = $_SERVER['REQUEST_METHOD'];
$action = isset($_GET['action']) ? $_GET['action'] : '';

// Initialize response array
$response = [
    'error' => true,
    'message' => 'Invalid request'
];

switch ($method) {
    case 'POST':
        if ($action === 'create') {
            $database = $_POST['database'] ?? '';
            $description = $_POST['description'] ?? '';
            $createdBy = $_POST['created_by'] ?? 'system';
            
            if (empty($database)) {
                $response = [
                    'error' => true,
                    'message' => 'Database name is required'
                ];
            } else {
                $response = createApiKey($database, $description, $createdBy);
            }
        }
        break;
        
    case 'GET':
        if ($action === 'list') {
            $response = listApiKeys();
        }
        break;
        
    case 'PUT':
        if ($action === 'deactivate') {
            $input = file_get_contents('php://input');
            $data = json_decode($input, true);
            
            if ($data === null) {
                $response = [
                    'error' => true,
                    'message' => 'Invalid JSON input'
                ];
            } else {
                $apiKey = $data['api_key'] ?? '';
                
                if (empty($apiKey)) {
                    $response = [
                        'error' => true,
                        'message' => 'API key is required'
                    ];
                } else {
                    $response = deactivateApiKey($apiKey);
                }
            }
        }
        break;
}

// Ensure we always output valid JSON
header('Content-Type: application/json');
echo json_encode($response);
exit; 