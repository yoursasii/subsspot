<?php
/**
 * Admin Authentication System
 */

session_start();

// Admin configuration
define('ADMIN_SESSION_TIMEOUT', 3600); // 1 hour

function is_admin_logged_in() {
    if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
        return false;
    }
    
    // Check session timeout
    if (isset($_SESSION['admin_last_activity']) && 
        (time() - $_SESSION['admin_last_activity']) > ADMIN_SESSION_TIMEOUT) {
        admin_logout();
        return false;
    }
    
    $_SESSION['admin_last_activity'] = time();
    return true;
}

function require_admin_auth() {
    if (!is_admin_logged_in()) {
        if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest') {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Admin authentication required']);
            exit;
        } else {
            header('Location: admin.php?action=login');
            exit;
        }
    }
}

function admin_login($username, $password) {
    $admins = json_read('admin_users.json', []);
    
    foreach ($admins as $admin) {
        if ($admin['username'] === $username && password_verify($password, $admin['password'])) {
            $_SESSION['admin_logged_in'] = true;
            $_SESSION['admin_user'] = $username;
            $_SESSION['admin_permissions'] = $admin['permissions'] ?? ['all'];
            $_SESSION['admin_last_activity'] = time();
            return true;
        }
    }
    
    return false;
}

function admin_logout() {
    session_destroy();
    return true;
}

function has_admin_permission($permission) {
    if (!isset($_SESSION['admin_permissions'])) return false;
    
    $permissions = $_SESSION['admin_permissions'];
    return in_array('all', $permissions) || in_array($permission, $permissions);
}

// Helper functions
function json_read($file, $fallback = []) {
    if (!file_exists($file)) return $fallback;
    $raw = file_get_contents($file);
    if ($raw === false || $raw === '') return $fallback;
    $data = json_decode($raw, true);
    return is_array($data) ? $data : $fallback;
}

function json_write($file, $data) {
    $tmp = $file . '.tmp';
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if (file_put_contents($tmp, $json) === false) return false;
    return rename($tmp, $file);
}
?>