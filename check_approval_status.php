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
$approval_id = $input['approval_id'] ?? '';

if (empty($approval_id)) {
    echo json_encode(['success' => false, 'message' => 'Approval ID required']);
    exit;
}

try {
    $approvals = json_decode(file_get_contents('approvals.json'), true) ?? [];
    
    if (!isset($approvals[$approval_id])) {
        echo json_encode(['success' => false, 'message' => 'Approval request not found']);
        exit;
    }
    
    $approval = $approvals[$approval_id];
    
    // Check if auto-approval time has passed
    $current_time = time();
    $auto_approve_time = strtotime($approval['auto_approve_at']);
    
    if ($current_time >= $auto_approve_time && $approval['status'] === 'pending') {
        // Auto-approve the request
        require_once 'process_approval.php';
        $result = process_approval($approval_id, 'auto', 'Auto-approved after 30 minutes');
        
        if ($result['success']) {
            echo json_encode([
                'success' => true,
                'status' => 'approved',
                'message' => 'Payment approved automatically!',
                'new_balance' => $result['new_balance'] ?? 0
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'status' => 'error',
                'message' => 'Auto-approval failed'
            ]);
        }
        exit;
    }
    
    // If manually approved by admin
    if ($approval['status'] === 'approved') {
        // Get the current wallet balance to return
        $accounts = json_decode(file_get_contents('accounts.json'), true) ?? [];
        $new_balance = 0;
        
        foreach ($accounts as $account) {
            if ($account['username'] === $approval['username'] && isset($account['wallet'])) {
                $new_balance = $account['wallet']['balance'];
                break;
            }
        }
        
        echo json_encode([
            'success' => true,
            'status' => 'approved',
            'message' => 'Payment approved by admin!',
            'new_balance' => $new_balance
        ]);
    } else if ($approval['status'] === 'rejected') {
        echo json_encode([
            'success' => true,
            'status' => 'rejected',
            'message' => 'Payment request was rejected'
        ]);
    } else {
        // Still pending
        $time_remaining = $auto_approve_time - $current_time;
        echo json_encode([
            'success' => true,
            'status' => 'pending',
            'time_remaining' => max(0, $time_remaining),
            'auto_approve_at' => $approval['auto_approve_at'],
            'message' => 'Waiting for admin approval...'
        ]);
    }
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Check failed: ' . $e->getMessage()]);
}
?>