<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

// Extended session configuration for maximum persistence
define('SESSION_LIFETIME', 31536000); // 1 year
define('INACTIVITY_TIMEOUT', 7776000); // 90 days of inactivity

// Set session configuration BEFORE session_start()
ini_set('session.cookie_lifetime', SESSION_LIFETIME);
ini_set('session.gc_maxlifetime', SESSION_LIFETIME);
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_secure', 0);
ini_set('session.use_strict_mode', 0);

// Use very permissive session settings
$cookieParams = session_get_cookie_params();
session_set_cookie_params([
    'lifetime' => SESSION_LIFETIME,
    'path' => '/',
    'domain' => $cookieParams["domain"],
    'secure' => false,
    'httponly' => true,
    'samesite' => 'Lax'
]);

session_start();

// Helper functions
function json_read($file, $fallback = []) {
    $path = __DIR__ . DIRECTORY_SEPARATOR . $file;
    if (!file_exists($path)) return $fallback;
    $content = file_get_contents($path);
    if ($content === false) return $fallback;
    $data = json_decode($content, true);
    return is_array($data) ? $data : $fallback;
}

function json_write($file, $data) {
    $path = __DIR__ . DIRECTORY_SEPARATOR . $file;
    $temp = $path . '.tmp';
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if (file_put_contents($temp, $json, LOCK_EX) !== false) {
        return rename($temp, $path);
    }
    return false;
}

// Restore session from persistent token
function restore_session_from_token($token) {
    $persistent_sessions = json_read('persistent_sessions.json', []);
    $accounts = json_read('accounts.json', []);
    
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
    
    // Find user account
    $user_account = null;
    foreach ($accounts as $account) {
        if ($account['username'] === $session_data['username']) {
            $user_account = $account;
            break;
        }
    }
    
    if (!$user_account) {
        return false;
    }
    
    // Regenerate session
    session_regenerate_id(true);
    
    $_SESSION['user'] = [
        'username' => $user_account['username'],
        'email' => $user_account['email'],
        'whatsapp' => $user_account['whatsapp'],
        'nickname' => $user_account['nickname'] ?? '',
        'created_at' => $user_account['created_at'],
        'logged_in_at' => date('c'),
        'warnings' => [],
        'restored' => true // Mark as restored session
    ];
    
    $_SESSION['initialized'] = true;
    $_SESSION['ip_address'] = $_SERVER['REMOTE_ADDR'];
    $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'];
    $_SESSION['created_at'] = time();
    $_SESSION['last_activity'] = time();
    $_SESSION['session_token'] = bin2hex(random_bytes(32));
    $_SESSION['ip_changes'] = 0;
    $_SESSION['remember_me'] = true;
    $_SESSION['persistent'] = true;
    $_SESSION['last_file_write'] = time();
    
    // Update user sessions
    $sessions = json_read('user_sessions.json', []);
    $sessions[$user_account['username']] = $sessions[$user_account['username']] ?? [];
    $sessions[$user_account['username']][session_id()] = [
        'created' => time(),
        'ip' => $_SERVER['REMOTE_ADDR'],
        'user_agent' => $_SERVER['HTTP_USER_AGENT'],
        'last_activity' => time(),
        'active' => true,
        'persistent' => true
    ];
    json_write('user_sessions.json', $sessions);
    
    return true;
}

// Check for persistent token in request
if (isset($_GET['persistent_token']) && !empty($_GET['persistent_token'])) {
    $token = $_GET['persistent_token'];
    if (restore_session_from_token($token)) {
        // Redirect to avoid token in URL
        header('Location: validate_session.php');
        exit;
    }
}

// EXTREMELY relaxed IP validation
function validate_ip_consistency($current_ip, $stored_ip) {
    if (empty($current_ip) || empty($stored_ip)) return true;
    if ($current_ip === $stored_ip) return true;
    if ($current_ip === '127.0.0.1' || $stored_ip === '127.0.0.1') return true;
    
    // Allow any IP changes - NO RESTRICTIONS
    return true;
}

// Initialize session security on first visit
if (!isset($_SESSION['initialized'])) {
    $_SESSION['ip_address'] = $_SERVER['REMOTE_ADDR'];
    $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'];
    $_SESSION['created_at'] = time();
    $_SESSION['last_activity'] = time();
    $_SESSION['session_token'] = bin2hex(random_bytes(32));
    $_SESSION['initialized'] = true;
    $_SESSION['ip_changes'] = 0;
    $_SESSION['remember_me'] = true;
}

// Validate session consistency
if (isset($_SESSION['user']) && !empty($_SESSION['user'])) {
    $current_ip = $_SERVER['REMOTE_ADDR'];
    $stored_ip = $_SESSION['ip_address'];
    
    // Always update IP and allow changes
    if ($current_ip !== $stored_ip) {
        $_SESSION['ip_changes'] = ($_SESSION['ip_changes'] ?? 0) + 1;
        $_SESSION['ip_address'] = $current_ip;
    }
    
    // Always update user agent
    $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'];
    
    // Check session expiration (1 year from creation OR 90 days inactivity)
    $current_time = time();
    $time_since_creation = $current_time - $_SESSION['created_at'];
    $time_since_activity = $current_time - $_SESSION['last_activity'];
    
    if ($time_since_creation > SESSION_LIFETIME) {
        session_destroy();
        echo json_encode([
            'valid' => false, 
            'message' => 'Session expired (1 year limit)',
            'code' => 'SESSION_EXPIRED'
        ]);
        exit;
    }
    
    if ($time_since_activity > INACTIVITY_TIMEOUT) {
        session_destroy();
        echo json_encode([
            'valid' => false, 
            'message' => 'Session expired due to long inactivity',
            'code' => 'INACTIVITY_TIMEOUT'
        ]);
        exit;
    }
    
    // Check if session was invalidated by multi-device management
    $sessions = json_read('user_sessions.json', []);
    $username = $_SESSION['user']['username'];
    $session_id = session_id();
    
    if (!isset($sessions[$username][$session_id]) || !$sessions[$username][$session_id]['active']) {
        session_destroy();
        echo json_encode([
            'valid' => false, 
            'message' => 'Session terminated (logged in elsewhere)',
            'code' => 'SESSION_TERMINATED'
        ]);
        exit;
    }
    
    // Update session activity - only update if it's been more than 1 hour
    if ($current_time - $_SESSION['last_activity'] > 3600) {
        $_SESSION['last_activity'] = $current_time;
        
        // Update session record
        $sessions[$username][$session_id]['last_activity'] = $current_time;
        
        // Only write to file every 12 hours to reduce disk I/O
        $last_write = $_SESSION['last_file_write'] ?? 0;
        if ($current_time - $last_write > 43200) {
            json_write('user_sessions.json', $sessions);
            $_SESSION['last_file_write'] = $current_time;
        }
    }
    
    echo json_encode([
        'valid' => true,
        'user' => $_SESSION['user'],
        'session_id' => session_id(),
        'session_age' => $time_since_creation,
        'inactivity_time' => $time_since_activity,
        'ip_changes' => $_SESSION['ip_changes'] ?? 0,
        'restored' => $_SESSION['user']['restored'] ?? false
    ]);
} else {
    echo json_encode([
        'valid' => false,
        'message' => 'Please sign in to continue',
        'code' => 'NO_SESSION',
        'can_restore' => true
    ]);
}
?>