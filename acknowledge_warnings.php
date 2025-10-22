<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');

session_start();

function json_read($file, $fallback = []) {
    if (!file_exists($file)) return $fallback;
    $raw = file_get_contents($file);
    if ($raw === false || $raw === '') return $fallback;
    $data = json_decode($raw, true);
    return is_array($data) ? $data : $fallback;
}

if (!isset($_SESSION['user'])) {
    echo json_encode(['success' => false, 'message' => 'Not logged in']);
    exit;
}

$username = $_SESSION['user']['username'];
$security = json_read('security.json', []);

if (isset($security['users'][$username]) && isset($security['users'][$username]['warnings'])) {
    foreach ($security['users'][$username]['warnings'] as &$warning) {
        $warning['acknowledged'] = true;
    }
    
    if (file_put_contents('security.json', json_encode($security, JSON_PRETTY_PRINT))) {
        // Update session warnings
        $_SESSION['user']['warnings'] = array_map(function($warning) {
            $warning['acknowledged'] = true;
            return $warning;
        }, $_SESSION['user']['warnings'] ?? []);
        
        echo json_encode(['success' => true, 'message' => 'Warnings acknowledged']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to acknowledge warnings']);
    }
} else {
    echo json_encode(['success' => true, 'message' => 'No warnings to acknowledge']);
}
?>