<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: POST, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Extended session configuration for maximum persistence
define('SESSION_LIFETIME', 31536000); // 1 year

// Set very permissive session configuration
ini_set('session.cookie_lifetime', SESSION_LIFETIME);
ini_set('session.gc_maxlifetime', SESSION_LIFETIME);
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_secure', 0);
ini_set('session.use_strict_mode', 0);

// Use maximum lifetime session settings
session_set_cookie_params([
    'lifetime' => SESSION_LIFETIME,
    'path' => '/',
    'domain' => '',
    'secure' => false,
    'httponly' => true,
    'samesite' => 'Lax'
]);

session_start();

function json_read($file, $fallback = []) {
    if (!file_exists($file)) return $fallback;
    $raw = file_get_contents($file);
    if ($raw === false || $raw === '') return $fallback;
    $data = json_decode($raw, true);
    return is_array($data) ? $data : $fallback;
}

function json_write($file, $data) {
    $temp = $file . '.tmp';
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if (file_put_contents($temp, $json, LOCK_EX) !== false) {
        return rename($temp, $file);
    }
    return false;
}

function check_account_status($username) {
    $security = json_read('security.json', []);
    $users = $security['users'] ?? [];
    
    if (!isset($users[$username])) return 'active';
    
    $user = $users[$username];
    $now = time();
    
    if ($user['status'] === 'banned') {
        return 'banned';
    }
    
    if ($user['status'] === 'suspended' && isset($user['suspended_until'])) {
        if ($now < strtotime($user['suspended_until'])) {
            return 'suspended';
        } else {
            $users[$username]['status'] = 'active';
            unset($users[$username]['suspended_until']);
            $security['users'] = $users;
            file_put_contents('security.json', json_encode($security, JSON_PRETTY_PRINT));
            return 'active';
        }
    }
    
    return 'active';
}

function get_user_warnings($username) {
    $security = json_read('security.json', []);
    $users = $security['users'] ?? [];
    
    if (!isset($users[$username])) return [];
    
    return $users[$username]['warnings'] ?? [];
}

function update_user_sessions($username, $session_id, $action = 'add') {
    $sessions = json_read('user_sessions.json', []);
    
    if ($action === 'add') {
        $sessions[$username] = $sessions[$username] ?? [];
        $sessions[$username][$session_id] = [
            'created' => time(),
            'ip' => $_SERVER['REMOTE_ADDR'],
            'user_agent' => $_SERVER['HTTP_USER_AGENT'],
            'last_activity' => time(),
            'active' => true,
            'persistent' => true // Mark as persistent session
        ];
    } elseif ($action === 'update') {
        if (isset($sessions[$username][$session_id])) {
            $sessions[$username][$session_id]['last_activity'] = time();
        }
    }
    
    // Clean up old sessions (older than 180 days)
    foreach ($sessions as $user => $user_sessions) {
        foreach ($user_sessions as $sid => $session_data) {
            if (time() - $session_data['last_activity'] > 15552000) { // 180 days
                unset($sessions[$user][$sid]);
            }
        }
        if (empty($sessions[$user])) {
            unset($sessions[$user]);
        }
    }
    
    json_write('user_sessions.json', $sessions);
}

// Create persistent session token
function create_persistent_session($username) {
    $persistent_sessions = json_read('persistent_sessions.json', []);
    
    // Generate unique token
    $token = bin2hex(random_bytes(32));
    $expires = time() + (365 * 24 * 60 * 60); // 1 year
    
    $persistent_sessions[$token] = [
        'username' => $username,
        'created' => time(),
        'expires' => $expires,
        'ip' => $_SERVER['REMOTE_ADDR'],
        'user_agent' => $_SERVER['HTTP_USER_AGENT']
    ];
    
    // Clean up expired tokens
    foreach ($persistent_sessions as $existing_token => $data) {
        if (time() > $data['expires']) {
            unset($persistent_sessions[$existing_token]);
        }
    }
    
    json_write('persistent_sessions.json', $persistent_sessions);
    
    return $token;
}

// Restore session from persistent token
function restore_persistent_session($token) {
    $persistent_sessions = json_read('persistent_sessions.json', []);
    
    if (!isset($persistent_sessions[$token])) {
        return false;
    }
    
    $session_data = $persistent_sessions[$token];
    
    // Check if token expired
    if (time() > $session_data['expires']) {
        unset($persistent_sessions[$token]);
        json_write('persistent_sessions.json', $persistent_sessions);
        return false;
    }
    
    return $session_data;
}

$input = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    echo json_encode(['success' => false, 'message' => 'Invalid input']);
    exit;
}

$username = trim($input['username'] ?? '');
$password = $input['password'] ?? '';
$remember_me = filter_var($input['remember_me'] ?? true, FILTER_VALIDATE_BOOLEAN);

if (empty($username) || empty($password)) {
    echo json_encode(['success' => false, 'message' => 'Username and password are required']);
    exit;
}

$accounts = json_read('accounts.json');

foreach ($accounts as $account) {
    if (($account['username'] === $username || $account['email'] === $username) && 
        password_verify($password, $account['password'])) {
        
        // Check account status
        $status = check_account_status($account['username']);
        
        if ($status === 'banned') {
            echo json_encode(['success' => false, 'message' => 'Your account is permanently banned. Contact support for more information.']);
            exit;
        }
        
        if ($status === 'suspended') {
            $security = json_read('security.json', []);
            $suspended_until = $security['users'][$account['username']]['suspended_until'] ?? '';
            $until = date('F j, Y, g:i a', strtotime($suspended_until));
            echo json_encode(['success' => false, 'message' => "Your account is suspended until $until."]);
            exit;
        }
        
        // Check for warnings
        $warnings = get_user_warnings($account['username']);
        $unacknowledged_warnings = array_filter($warnings, function($warning) {
            return !($warning['acknowledged'] ?? false);
        });

        // Regenerate session ID
        session_regenerate_id(true);

        // Initialize comprehensive session data
        $_SESSION['user'] = [
            'username' => $account['username'],
            'email' => $account['email'],
            'whatsapp' => $account['whatsapp'],
            'nickname' => $account['nickname'] ?? '',
            'created_at' => $account['created_at'],
            'logged_in_at' => date('c'),
            'warnings' => $unacknowledged_warnings
        ];
        
        $_SESSION['initialized'] = true;
        $_SESSION['ip_address'] = $_SERVER['REMOTE_ADDR'];
        $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'];
        $_SESSION['created_at'] = time();
        $_SESSION['last_activity'] = time();
        $_SESSION['session_token'] = bin2hex(random_bytes(32));
        $_SESSION['ip_changes'] = 0;
        $_SESSION['remember_me'] = $remember_me;
        $_SESSION['persistent'] = true; // Mark as persistent session
        $_SESSION['last_file_write'] = time();
        
        // Create persistent session token for browser restart recovery
        $persistent_token = create_persistent_session($account['username']);
        
        // Store session for multi-device management
        update_user_sessions($account['username'], session_id(), 'add');
        
        // Update last login in accounts file
        $updatedAccounts = [];
        foreach ($accounts as $acc) {
            if ($acc['username'] === $account['username']) {
                $acc['last_login'] = date('c');
                $acc['last_login_ip'] = $_SERVER['REMOTE_ADDR'];
                $acc['active_sessions'] = ($acc['active_sessions'] ?? 0) + 1;
            }
            $updatedAccounts[] = $acc;
        }
        file_put_contents('accounts.json', json_encode($updatedAccounts, JSON_PRETTY_PRINT));
        
        $response = [
            'success' => true, 
            'message' => 'Login successful',
            'user' => $_SESSION['user'],
            'session_id' => session_id(),
            'remember_me' => $remember_me,
            'persistent_token' => $persistent_token // Send token to client
        ];
        
        if (count($unacknowledged_warnings) > 0) {
            $response['warning'] = 'You have unacknowledged warnings from administrators.';
        }
        
        echo json_encode($response);
        exit;
    }
}

echo json_encode(['success' => false, 'message' => 'Invalid username or password']);
?>