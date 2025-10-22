<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

// Standardized session configuration
define('SESSION_LIFETIME', 31536000); // 1 year

// Set session configuration BEFORE session_start()
ini_set('session.cookie_lifetime', SESSION_LIFETIME);
ini_set('session.gc_maxlifetime', SESSION_LIFETIME);
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_secure', 0);
ini_set('session.use_strict_mode', 1);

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

if (isset($_SESSION['user']['username'])) {
    $username = $_SESSION['user']['username'];
    $session_id = session_id();
    
    // COMPLETELY REMOVE USER FROM ALL SESSION FILES
    
    // 1. Remove from user_sessions.json (all devices)
    $sessions = json_read('user_sessions.json', []);
    if (isset($sessions[$username])) {
        unset($sessions[$username]); // Remove ALL sessions for this user
        json_write('user_sessions.json', $sessions);
    }
    
    // 2. Remove from persistent_sessions.json (all persistent tokens)
    $persistent_sessions = json_read('persistent_sessions.json', []);
    $tokens_removed = 0;
    foreach ($persistent_sessions as $token => $session_data) {
        if ($session_data['username'] === $username) {
            unset($persistent_sessions[$token]);
            $tokens_removed++;
        }
    }
    if ($tokens_removed > 0) {
        json_write('persistent_sessions.json', $persistent_sessions);
    }
    
    // 3. Update accounts.json - reset active_sessions to 0
    $accounts = json_read('accounts.json', []);
    foreach ($accounts as &$account) {
        if ($account['username'] === $username) {
            $account['active_sessions'] = 0; // Reset session count
            break;
        }
    }
    json_write('accounts.json', $accounts);
    
    // Log the logout action
    log_logout_action($username, $session_id, $tokens_removed);
}

// Clear all session data
session_destroy();

// Clear session cookie completely
setcookie(session_name(), '', time() - 3600, '/');

echo json_encode([
    'success' => true, 
    'message' => 'Logged out successfully from all devices',
    'sessions_terminated' => true
]);

function log_logout_action($username, $session_id, $tokens_removed) {
    $security = json_read('security.json', []);
    $logs = $security['logout_logs'] ?? [];
    
    $logs[] = [
        'username' => $username,
        'session_id' => $session_id,
        'action' => 'complete_logout_all_devices',
        'tokens_removed' => $tokens_removed,
        'timestamp' => date('c'),
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ];
    
    // Keep only last 100 logout logs
    if (count($logs) > 100) {
        $logs = array_slice($logs, -100);
    }
    
    $security['logout_logs'] = $logs;
    json_write('security.json', $security);
}
?>