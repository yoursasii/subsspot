<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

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

// Check authentication
if (!isset($_SESSION['user']) || empty($_SESSION['user'])) {
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit;
}

$username = $_SESSION['user']['username'];
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $_GET['action'] ?? $input['action'] ?? '';

switch ($action) {
    case 'get_sessions':
        // Get all active sessions for the user
        $sessions = json_read('user_sessions.json', []);
        $user_sessions = $sessions[$username] ?? [];
        
        $current_session_id = session_id();
        $session_list = [];
        
        foreach ($user_sessions as $session_id => $session_data) {
            $session_list[] = [
                'session_id' => $session_id,
                'current' => $session_id === $current_session_id,
                'ip' => $session_data['ip'],
                'user_agent' => $session_data['user_agent'],
                'created' => date('Y-m-d H:i:s', $session_data['created']),
                'last_activity' => date('Y-m-d H:i:s', $session_data['last_activity']),
                'active' => $session_data['active'],
                'age' => time() - $session_data['created']
            ];
        }
        
        echo json_encode([
            'success' => true,
            'sessions' => $session_list,
            'total_sessions' => count($session_list)
        ]);
        break;
        
    case 'terminate_session':
        // Terminate a specific session
        $target_session = $input['session_id'] ?? '';
        
        if (empty($target_session)) {
            echo json_encode(['success' => false, 'message' => 'Session ID required']);
            exit;
        }
        
        $sessions = json_read('user_sessions.json', []);
        
        if (isset($sessions[$username][$target_session])) {
            // Don't allow terminating current session via this method
            if ($target_session === session_id()) {
                echo json_encode(['success' => false, 'message' => 'Cannot terminate current session']);
                exit;
            }
            
            $sessions[$username][$target_session]['active'] = false;
            json_write('user_sessions.json', $sessions);
            
            echo json_encode(['success' => true, 'message' => 'Session terminated']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Session not found']);
        }
        break;
        
    case 'terminate_all_other_sessions':
        // Terminate all sessions except current one
        $sessions = json_read('user_sessions.json', []);
        $current_session = session_id();
        
        if (isset($sessions[$username])) {
            foreach ($sessions[$username] as $session_id => $session_data) {
                if ($session_id !== $current_session) {
                    $sessions[$username][$session_id]['active'] = false;
                }
            }
            json_write('user_sessions.json', $sessions);
            
            echo json_encode([
                'success' => true, 
                'message' => 'All other sessions terminated',
                'current_session' => $current_session
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'No sessions found']);
        }
        break;
        
    case 'logout':
        // Logout current session
        $sessions = json_read('user_sessions.json', []);
        $current_session = session_id();
        
        if (isset($sessions[$username][$current_session])) {
            $sessions[$username][$current_session]['active'] = false;
            json_write('user_sessions.json', $sessions);
        }
        
        session_destroy();
        
        echo json_encode([
            'success' => true,
            'message' => 'Logged out successfully'
        ]);
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        break;
}
?>