<?php
/**
 * Admin Security Functions
 */

require_once 'admin_auth.php';

// Security configurations
define('AUTO_APPROVAL_LIMIT', 500);
define('SUSPENSION_DAYS', 7);

function check_account_status($username) {
    $security = json_read('security.json', []);
    $users = $security['users'] ?? [];
    
    if (!isset($users[$username])) return 'active';
    
    $user = $users[$username];
    $now = time();
    
    // Check permanent ban
    if ($user['status'] === 'banned') {
        return 'banned';
    }
    
    // Check temporary suspension
    if ($user['status'] === 'suspended' && isset($user['suspended_until'])) {
        if ($now < strtotime($user['suspended_until'])) {
            return 'suspended';
        } else {
            // Auto-unsuspend
            $users[$username]['status'] = 'active';
            unset($users[$username]['suspended_until']);
            $security['users'] = $users;
            json_write('security.json', $security);
            return 'active';
        }
    }
    
    return 'active';
}

function is_wallet_held($username) {
    $security = json_read('security.json', []);
    $users = $security['users'] ?? [];
    
    return isset($users[$username]) && 
           isset($users[$username]['wallet_held']) && 
           $users[$username]['wallet_held'] === true;
}

function set_wallet_hold($username, $hold = true, $reason = '') {
    $security = json_read('security.json', []);
    
    if (!isset($security['users'][$username])) {
        $security['users'][$username] = ['status' => 'active'];
    }
    
    $security['users'][$username]['wallet_held'] = $hold;
    
    if ($hold) {
        $security['users'][$username]['hold_reason'] = $reason;
        $security['users'][$username]['hold_since'] = date('c');
    } else {
        unset($security['users'][$username]['hold_reason']);
        unset($security['users'][$username]['hold_since']);
    }
    
    // Log the action
    log_security_action($_SESSION['admin_user'] ?? 'SYSTEM', $username, $hold ? 'WALLET_HOLD' : 'WALLET_RELEASE', $reason);
    
    return json_write('security.json', $security);
}

function suspend_account($username, $days = SUSPENSION_DAYS, $reason = '') {
    $security = json_read('security.json', []);
    
    $security['users'][$username] = [
        'status' => 'suspended',
        'suspended_at' => date('c'),
        'suspended_until' => date('c', strtotime("+$days days")),
        'suspension_reason' => $reason
    ];
    
    log_security_action($_SESSION['admin_user'] ?? 'SYSTEM', $username, 'SUSPEND', $reason);
    
    return json_write('security.json', $security);
}

function ban_account($username, $reason = '') {
    $security = json_read('security.json', []);
    
    $security['users'][$username] = [
        'status' => 'banned',
        'banned_at' => date('c'),
        'ban_reason' => $reason
    ];
    
    log_security_action($_SESSION['admin_user'] ?? 'SYSTEM', $username, 'BAN', $reason);
    
    return json_write('security.json', $security);
}

function warn_account($username, $reason = '') {
    $security = json_read('security.json', []);
    
    if (!isset($security['users'][$username])) {
        $security['users'][$username] = ['status' => 'active'];
    }
    
    $security['users'][$username]['warnings'] = $security['users'][$username]['warnings'] ?? [];
    $security['users'][$username]['warnings'][] = [
        'reason' => $reason,
        'issued_at' => date('c'),
        'acknowledged' => false
    ];
    
    log_security_action($_SESSION['admin_user'] ?? 'SYSTEM', $username, 'WARN', $reason);
    
    return json_write('security.json', $security);
}

function needs_approval($amount) {
    return $amount > AUTO_APPROVAL_LIMIT;
}

function create_approval_request($type, $username, $amount, $details = []) {
    $security = json_read('security.json', []);
    $approvals = $security['approval_requests'] ?? [];
    
    $request_id = uniqid('REQ_');
    
    $approvals[$request_id] = [
        'id' => $request_id,
        'type' => $type, // 'credit', 'debit', 'withdrawal'
        'username' => $username,
        'amount' => $amount,
        'details' => $details,
        'status' => 'pending',
        'created_at' => date('c'),
        'approved_by' => null,
        'approved_at' => null
    ];
    
    $security['approval_requests'] = $approvals;
    json_write('security.json', $security);
    
    return $request_id;
}

function log_security_action($admin_user, $target_user, $action, $details = '') {
    $security = json_read('security.json', []);
    $logs = $security['action_logs'] ?? [];
    
    $logs[] = [
        'admin' => $admin_user,
        'target_user' => $target_user,
        'action' => $action,
        'details' => $details,
        'timestamp' => date('c'),
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ];
    
    // Keep only last 1000 logs
    if (count($logs) > 1000) {
        $logs = array_slice($logs, -1000);
    }
    
    $security['action_logs'] = $logs;
    json_write('security.json', $security);
}

function ban_ticket($ticket_code, $reason = '') {
    $bans = json_read('bans.json', []);
    
    $bans[] = [
        'type' => 'ticket',
        'value' => strtoupper($ticket_code),
        'until' => null, // permanent
        'reason' => $reason,
        'banned_at' => date('c'),
        'banned_by' => $_SESSION['admin_user'] ?? 'SYSTEM'
    ];
    
    log_security_action($_SESSION['admin_user'] ?? 'SYSTEM', 'TICKET:' . $ticket_code, 'TICKET_BAN', $reason);
    
    return json_write('bans.json', $bans);
}

function get_user_security_info($username) {
    $security = json_read('security.json', []);
    return $security['users'][$username] ?? null;
}

function get_pending_approvals() {
    $security = json_read('security.json', []);
    $approvals = $security['approval_requests'] ?? [];
    
    return array_filter($approvals, function($req) {
        return $req['status'] === 'pending';
    });
}

function approve_request($request_id) {
    $security = json_read('security.json', []);
    
    if (!isset($security['approval_requests'][$request_id])) {
        return false;
    }
    
    $request = $security['approval_requests'][$request_id];
    $request['status'] = 'approved';
    $request['approved_by'] = $_SESSION['admin_user'];
    $request['approved_at'] = date('c');
    
    // Process the approved request
    if ($request['type'] === 'credit') {
        $wallets = json_read('wallets.json', []);
        $username = $request['username'];
        
        if (!isset($wallets[$username])) {
            $wallets[$username] = ['balance' => 0, 'wallet_number' => 'WAL-' . strtoupper(uniqid())];
        }
        
        $wallets[$username]['balance'] += $request['amount'];
        
        // Record transaction
        $transactions = json_read('wallet_transactions.json', []);
        $transactions[] = [
            'username' => $username,
            'type' => 'credit',
            'amount' => $request['amount'],
            'balance_after' => $wallets[$username]['balance'],
            'description' => 'Manual credit (Approved)',
            'created_at' => date('c'),
            'status' => 'completed',
            'approved_by' => $_SESSION['admin_user']
        ];
        
        json_write('wallet_transactions.json', $transactions);
        json_write('wallets.json', $wallets);
    }
    
    $security['approval_requests'][$request_id] = $request;
    $result = json_write('security.json', $security);
    
    if ($result) {
        log_security_action($_SESSION['admin_user'], $username, 'APPROVAL_APPROVED', "Request: $request_id, Amount: {$request['amount']}");
    }
    
    return $result;
}

function reject_request($request_id, $reason = '') {
    $security = json_read('security.json', []);
    
    if (!isset($security['approval_requests'][$request_id])) {
        return false;
    }
    
    $request = $security['approval_requests'][$request_id];
    $request['status'] = 'rejected';
    $request['rejected_by'] = $_SESSION['admin_user'];
    $request['rejected_at'] = date('c');
    $request['rejection_reason'] = $reason;
    
    $security['approval_requests'][$request_id] = $request;
    $result = json_write('security.json', $security);
    
    if ($result) {
        log_security_action($_SESSION['admin_user'], $request['username'], 'APPROVAL_REJECTED', "Request: $request_id, Reason: $reason");
    }
    
    return $result;
}

function get_security_logs($limit = 100) {
    $security = json_read('security.json', []);
    $logs = $security['action_logs'] ?? [];
    
    // Sort by timestamp descending (newest first)
    usort($logs, function($a, $b) {
        return strtotime($b['timestamp']) - strtotime($a['timestamp']);
    });
    
    return array_slice($logs, 0, $limit);
}
?>
