<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

// Standardized session configuration
define('SESSION_LIFETIME', 31536000); // 1 year

// Set permissive session configuration
ini_set('session.cookie_lifetime', SESSION_LIFETIME);
ini_set('session.gc_maxlifetime', SESSION_LIFETIME);
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_secure', 0);
ini_set('session.use_strict_mode', 0);

session_set_cookie_params([
    'lifetime' => SESSION_LIFETIME,
    'path' => '/',
    'domain' => '',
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

// Check if user session exists and is valid
if (isset($_SESSION['user']) && !empty($_SESSION['user'])) {
    $username = $_SESSION['user']['username'];
    $session_id = session_id();
    
    // Update session activity (without strict validation)
    $_SESSION['last_activity'] = time();
    
    // Verify session is still valid in multi-session management
    $sessions = json_read('user_sessions.json', []);
    
    if (isset($sessions[$username][$session_id]) && $sessions[$username][$session_id]['active']) {
        // Update session activity (less frequently)
        $current_time = time();
        if ($current_time - ($sessions[$username][$session_id]['last_activity'] ?? 0) > 3600) {
            $sessions[$username][$session_id]['last_activity'] = $current_time;
            json_write('user_sessions.json', $sessions);
        }
        
        echo json_encode([
            'valid' => true, 
            'user' => $_SESSION['user'],
            'session_id' => $session_id,
            'session_age' => time() - $_SESSION['created_at'],
            'mobile_device' => $_SESSION['mobile_device'] ?? false
        ]);
    } else {
        // Session was invalidated by multi-device management
        session_destroy();
        echo json_encode([
            'valid' => false,
            'message' => 'Session was terminated (logged in elsewhere)',
            'session_id' => $session_id
        ]);
    }
} else {
    echo json_encode([
        'valid' => false,
        'message' => 'No active session',
        'session_id' => session_id()
    ]);
}
?>