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
$users = $security['users'] ?? [];

if (!isset($users[$username])) {
    echo json_encode([
        'success' => true,
        'status' => 'active',
        'security_info' => ['status' => 'active', 'wallet_held' => false]
    ]);
    exit;
}

$user = $users[$username];
$now = time();

if ($user['status'] === 'banned') {
    $banReason = $user['ban_reason'] ?? 'Violation of terms of service';
    echo json_encode([
        'success' => true,
        'status' => 'banned',
        'message' => "Your account has been permanently banned. Reason: $banReason",
        'security_info' => $user
    ]);
    exit;
}

if ($user['status'] === 'suspended' && isset($user['suspended_until'])) {
    if ($now < strtotime($user['suspended_until'])) {
        $until = date('F j, Y, g:i a', strtotime($user['suspended_until']));
        $reason = $user['suspension_reason'] ?? 'Security concerns';
        echo json_encode([
            'success' => true,
            'status' => 'suspended',
            'message' => "Your account is suspended until $until. Reason: $reason",
            'security_info' => $user
        ]);
        exit;
    } else {
        // Suspension period over, update status to active
        $users[$username]['status'] = 'active';
        unset($users[$username]['suspended_until']);
        $security['users'] = $users;
        file_put_contents('security.json', json_encode($security, JSON_PRETTY_PRINT));
    }
}

echo json_encode([
    'success' => true,
    'status' => 'active',
    'security_info' => $user
]);
?>