<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: POST, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

session_start();

if (!isset($_SESSION['user'])) {
    echo json_encode(['success' => false, 'message' => 'Not logged in']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$username = $_SESSION['user']['username'];
$service_key = $input['service'] ?? '';
$amount = floatval($input['amount'] ?? 0);

if (empty($service_key) || $amount <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit;
}

// Check account status and wallet hold BEFORE processing
$security = json_decode(file_get_contents('security.json'), true) ?? [];
$can_proceed = true;
$block_reason = '';

if (isset($security['users'][$username])) {
    $user_security = $security['users'][$username];
    
    // Check if banned
    if (($user_security['status'] ?? 'active') === 'banned') {
        $can_proceed = false;
        $block_reason = 'Account banned: ' . ($user_security['ban_reason'] ?? 'Violation of terms');
    }
    // Check if suspended
    elseif (($user_security['status'] ?? 'active') === 'suspended') {
        if (isset($user_security['suspended_until'])) {
            $suspended_until = strtotime($user_security['suspended_until']);
            if (time() < $suspended_until) {
                $can_proceed = false;
                $block_reason = 'Account suspended: ' . ($user_security['suspension_reason'] ?? 'Security concerns');
            }
        }
    }
    
    // Check wallet hold
    if ($user_security['wallet_held'] ?? false) {
        $can_proceed = false;
        $block_reason = 'Wallet funds are held by administration';
    }
}

if (!$can_proceed) {
    echo json_encode(['success' => false, 'message' => $block_reason]);
    exit;
}

try {
    // Read services to verify amount
    $services = json_decode(file_get_contents('services.json'), true) ?? [];
    $service = null;
    
    foreach ($services as $s) {
        if (($s['key'] ?? '') === $service_key) {
            $service = $s;
            break;
        }
    }
    
    if (!$service) {
        echo json_encode(['success' => false, 'message' => 'Service not found']);
        exit;
    }
    
    $service_price = $service['price'] ?? 0;
    
    if ($amount != $service_price) {
        echo json_encode(['success' => false, 'message' => 'Amount mismatch']);
        exit;
    }
    
    // Check wallet balance
    $accounts = json_decode(file_get_contents('accounts.json'), true) ?? [];
    $user_account = null;
    
    foreach ($accounts as &$account) {
        if ($account['username'] === $username) {
            $user_account = &$account;
            break;
        }
    }
    
    if (!$user_account || !isset($user_account['wallet'])) {
        echo json_encode(['success' => false, 'message' => 'Wallet not found']);
        exit;
    }
    
    $wallet_balance = $user_account['wallet']['balance'] ?? 0;
    
    if ($wallet_balance < $amount) {
        echo json_encode(['success' => false, 'message' => 'Insufficient wallet balance']);
        exit;
    }
    
    // Deduct from wallet
    $user_account['wallet']['balance'] -= $amount;
    
    // Record transaction
    $transactions = json_decode(file_get_contents('wallet_transactions.json'), true) ?? [];
    $transactions[] = [
        'id' => uniqid(),
        'username' => $username,
        'type' => 'payment',
        'amount' => -$amount,
        'previous_balance' => $wallet_balance,
        'new_balance' => $user_account['wallet']['balance'],
        'service' => $service_key,
        'description' => 'Payment for ' . ($service['label'] ?? $service_key),
        'created_at' => gmdate('c')
    ];
    
    // Generate ticket
    $tickets = json_decode(file_get_contents('tickets.json'), true) ?? [];
    $ticket_id = 'SUB-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
    
    $ticket = [
        'ticket' => $ticket_id,
        'service' => $service_key,
        'status' => 'active',
        'createdAt' => gmdate('c'),
        'expiresAt' => gmdate('c', time() + 30 * 86400), // 30 days
        'payment_method' => 'wallet',
        'payment_amount' => $amount,
        'username' => $username
    ];
    
    $tickets[] = $ticket;
    
    // Save all data
    file_put_contents('accounts.json', json_encode($accounts, JSON_PRETTY_PRINT));
    file_put_contents('wallet_transactions.json', json_encode($transactions, JSON_PRETTY_PRINT));
    file_put_contents('tickets.json', json_encode($tickets, JSON_PRETTY_PRINT));
    
    echo json_encode([
        'success' => true,
        'message' => 'Payment successful',
        'ticket' => $ticket_id,
        'new_balance' => $user_account['wallet']['balance']
    ]);
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Payment failed: ' . $e->getMessage()]);
}
?>