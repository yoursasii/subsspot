<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

session_start();

if (!isset($_SESSION['user'])) {
    echo json_encode(['success' => false, 'message' => 'Not logged in']);
    exit;
}

$username = $_SESSION['user']['username'];

// Read accounts data
$accounts = json_decode(file_get_contents('accounts.json'), true) ?? [];
$userAccount = null;

foreach ($accounts as &$account) {
    if ($account['username'] === $username) {
        $userAccount = &$account;
        break;
    }
}

// Initialize wallet if not exists
if ($userAccount && !isset($userAccount['wallet'])) {
    $year = date('y'); // Last 2 digits of year
    $part1 = strtoupper(bin2hex(random_bytes(2))); // 4 characters
    $part2 = strtoupper(bin2hex(random_bytes(2))); // 4 characters
    
    $userAccount['wallet'] = [
        'wallet_number' => "WLT-PK-{$year}-{$part1}-{$part2}",
        'balance' => 0,
        'created_at' => gmdate('c')
    ];
    
    // Save updated accounts
    file_put_contents('accounts.json', json_encode($accounts, JSON_PRETTY_PRINT));
}

// Check account status and wallet hold
$security = json_decode(file_get_contents('security.json'), true) ?? [];
$account_status = 'active';
$wallet_held = false;
$suspension_reason = '';
$ban_reason = '';

if (isset($security['users'][$username])) {
    $user_security = $security['users'][$username];
    
    // Check if banned
    if (($user_security['status'] ?? 'active') === 'banned') {
        $account_status = 'banned';
        $ban_reason = $user_security['ban_reason'] ?? 'Violation of terms';
    }
    // Check if suspended
    elseif (($user_security['status'] ?? 'active') === 'suspended') {
        if (isset($user_security['suspended_until'])) {
            $suspended_until = strtotime($user_security['suspended_until']);
            if (time() < $suspended_until) {
                $account_status = 'suspended';
                $suspension_reason = $user_security['suspension_reason'] ?? 'Security concerns';
            } else {
                // Auto-unsuspend if suspension period is over
                $security['users'][$username]['status'] = 'active';
                unset($security['users'][$username]['suspended_until']);
                file_put_contents('security.json', json_encode($security, JSON_PRETTY_PRINT));
            }
        }
    }
    
    // Check wallet hold
    $wallet_held = $user_security['wallet_held'] ?? false;
}

echo json_encode([
    'success' => true,
    'wallet' => $userAccount['wallet'] ?? ['wallet_number' => 'WLT-PK-ERROR', 'balance' => 0],
    'wallet_held' => $wallet_held,
    'account_status' => $account_status,
    'suspension_reason' => $suspension_reason,
    'ban_reason' => $ban_reason
]);
?>