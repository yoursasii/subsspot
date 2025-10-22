<?php
/**
 * VVIP Admin API Backend
 * Handles all admin operations via AJAX calls from admin.html
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: POST, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

session_start();

// Admin configuration
define('ADMIN_SESSION_TIMEOUT', 3600); // 1 hour
define('AUTO_APPROVAL_LIMIT', 500);
define('SUSPENSION_DAYS', 7);

// Include email utilities
require_once 'email_utils.php';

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
        echo json_encode(['success' => false, 'message' => 'Admin authentication required', 'code' => 401]);
        exit;
    }
}

function admin_login($username, $password) {
    $admins = json_read('admin_users.json', [
        [
            'username' => 'admin',
            'password' => '$2y$10$8S9z9V8T7R6E5D4C3B2A1uYxWvUtSrQpOnMlKjIhGfEdCbAaZzYxX', // admin123
            'permissions' => ['all']
        ]
    ]);
    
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

// Security functions
function check_account_status($username) {
    $security = json_read('security.json', []);
    $users = $security['users'] ?? [];
    
    if (!isset($users[$username])) return 'active';
    
    $user = $users[$username];
    $now = time();
    
    if ($user['status'] === 'banned') {
        return 'banned';
    }
    
    if ($user['status'] === 'suspended' && isset($user['suspended_until'])) {
        if ($now < strtotime($user['suspended_until'])) {
            return 'suspended';
        } else {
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
        'until' => null,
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

// NEW FUNCTION: Get user email and details for email notifications
function get_user_email_data($username) {
    $accounts = json_read('accounts.json', []);
    foreach ($accounts as $account) {
        if ($account['username'] === $username) {
            return [
                'email' => $account['email'],
                'name' => $account['nickname'] ?? $account['username']
            ];
        }
    }
    return null;
}

// NEW FUNCTION: Send email notification for admin actions
function send_admin_action_email($username, $action_type, $data = []) {
    $user_data = get_user_email_data($username);
    if (!$user_data) {
        error_log("Could not find user data for: $username");
        return false;
    }
    
    $email_data = array_merge($user_data, $data);
    
    try {
        $result = sendSystemNotification($action_type, $email_data);
        return $result !== false;
    } catch (Exception $e) {
        error_log("Email sending failed for $username ($action_type): " . $e->getMessage());
        return false;
    }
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
        'type' => $type,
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

function get_pending_approvals() {
    $security = json_read('security.json', []);
    $approvals = $security['approval_requests'] ?? [];
    
    return array_filter($approvals, function($req) {
        return $req['status'] === 'pending';
    });
}

// NEW FUNCTION: Get pending wallet recharge approvals
function get_pending_wallet_approvals() {
    $approvals = json_read('approvals.json', []);
    $pending = array_filter($approvals, function($approval) {
        return $approval['status'] === 'pending' && $approval['type'] === 'wallet_recharge';
    });
    return array_values($pending);
}

// NEW FUNCTION: Auto-approve pending requests that have passed their auto-approval time
function process_auto_approvals() {
    $approvals = json_read('approvals.json', []);
    $current_time = time();
    $processed = 0;
    
    foreach ($approvals as $approval_id => $approval) {
        if ($approval['status'] === 'pending' && isset($approval['auto_approve_at'])) {
            $auto_approve_time = strtotime($approval['auto_approve_at']);
            
            if ($current_time >= $auto_approve_time) {
                // Auto-approve this request
                require_once 'process_approval.php';
                $result = process_approval($approval_id, 'system', 'Auto-approved after 30 minutes');
                
                if ($result['success']) {
                    $processed++;
                }
            }
        }
    }
    
    return $processed;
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

// Handle POST actions
$input = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    echo json_encode(['success' => false, 'message' => 'Invalid input']);
    exit;
}

$action = $input['action'] ?? '';

switch ($action) {
    case 'login':
        $username = $input['username'] ?? '';
        $password = $input['password'] ?? '';
        
        if (admin_login($username, $password)) {
            echo json_encode(['success' => true, 'message' => 'Login successful']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Invalid credentials']);
        }
        exit;
        
    case 'logout':
        admin_logout();
        echo json_encode(['success' => true, 'message' => 'Logged out successfully']);
        exit;
        
    case 'check_auth':
        if (is_admin_logged_in()) {
            echo json_encode([
                'success' => true, 
                'authenticated' => true,
                'user' => $_SESSION['admin_user'] ?? 'Unknown'
            ]);
        } else {
            echo json_encode([
                'success' => true,
                'authenticated' => false
            ]);
        }
        exit;
        
    case 'get_stats':
        require_admin_auth();
        $accounts = json_read('accounts.json', []);
        $security = json_read('security.json', []);
        $tickets = json_read('tickets.json', []);
        $transactions = json_read('wallet_transactions.json', []);
        
        $suspended_count = 0;
        $banned_count = 0;
        $wallet_held_count = 0;
        
        foreach ($security['users'] ?? [] as $user) {
            if ($user['status'] === 'suspended') $suspended_count++;
            if ($user['status'] === 'banned') $banned_count++;
            if (($user['wallet_held'] ?? false) === true) $wallet_held_count++;
        }
        
        $pending_approvals = count(get_pending_approvals());
        
        echo json_encode([
            'success' => true,
            'stats' => [
                'total_users' => count($accounts),
                'suspended_users' => $suspended_count,
                'banned_users' => $banned_count,
                'wallet_held_users' => $wallet_held_count,
                'pending_approvals' => $pending_approvals,
                'total_tickets' => count($tickets),
                'total_transactions' => count($transactions)
            ]
        ]);
        exit;
        
    case 'get_users':
    require_admin_auth();
    $accounts = json_read('accounts.json', []);
    $security = json_read('security.json', []);
    
    $users = [];
    foreach ($accounts as $account) {
        $username = $account['username'];
        $security_info = get_user_security_info($username);
        
        // Get wallet balance from account data
        $wallet_balance = 0;
        $wallet_number = 'N/A';
        
        if (isset($account['wallet'])) {
            $wallet_balance = $account['wallet']['balance'] ?? 0;
            $wallet_number = $account['wallet']['wallet_number'] ?? 'N/A';
        }
        
        $users[] = [
            'username' => $username,
            'email' => $account['email'],
            'whatsapp' => $account['whatsapp'],
            'nickname' => $account['nickname'] ?? '',
            'created_at' => $account['created_at'],
            'last_login' => $account['last_login'] ?? 'Never',
            'wallet_balance' => $wallet_balance,
            'wallet_number' => $wallet_number,
            'security_status' => $security_info['status'] ?? 'active',
            'warnings' => $security_info['warnings'] ?? [],
            'wallet_held' => $security_info['wallet_held'] ?? false,
            'hold_reason' => $security_info['hold_reason'] ?? '',
            'suspension_reason' => $security_info['suspension_reason'] ?? '',
            'ban_reason' => $security_info['ban_reason'] ?? ''
        ];
    }
    
    echo json_encode(['success' => true, 'users' => $users]);
    exit;
        
    case 'suspend_user':
        require_admin_auth();
        $username = $input['username'] ?? '';
        $days = intval($input['days'] ?? 7);
        $reason = $input['reason'] ?? '';
        
        if (empty($username)) {
            echo json_encode(['success' => false, 'message' => 'Username required']);
            exit;
        }
        
        $result = suspend_account($username, $days, $reason);
        
        // Send email notification
        if ($result) {
            $email_sent = send_admin_action_email($username, 'suspend', [
                'reason' => $reason,
                'duration' => $days . ' days'
            ]);
            
            if (!$email_sent) {
                error_log("Failed to send suspension email to: $username");
            }
        }
        
        echo json_encode(['success' => $result, 'message' => $result ? 'User suspended successfully' : 'Failed to suspend user']);
        exit;
        
    case 'ban_user':
        require_admin_auth();
        $username = $input['username'] ?? '';
        $reason = $input['reason'] ?? '';
        
        if (empty($username)) {
            echo json_encode(['success' => false, 'message' => 'Username required']);
            exit;
        }
        
        $result = ban_account($username, $reason);
        
        // Send email notification
        if ($result) {
            $email_sent = send_admin_action_email($username, 'ban', [
                'reason' => $reason
            ]);
            
            if (!$email_sent) {
                error_log("Failed to send ban email to: $username");
            }
        }
        
        echo json_encode(['success' => $result, 'message' => $result ? 'User banned successfully' : 'Failed to ban user']);
        exit;
        
    case 'warn_user':
        require_admin_auth();
        $username = $input['username'] ?? '';
        $reason = $input['reason'] ?? '';
        
        if (empty($username)) {
            echo json_encode(['success' => false, 'message' => 'Username required']);
            exit;
        }
        
        $result = warn_account($username, $reason);
        
        // Send email notification for warning
        if ($result) {
            $email_sent = send_admin_action_email($username, 'warning', [
                'reason' => $reason,
                'offense' => 'Policy violation',
                'action' => 'Warning issued'
            ]);
            
            if (!$email_sent) {
                error_log("Failed to send warning email to: $username");
            }
        }
        
        echo json_encode(['success' => $result, 'message' => $result ? 'User warned successfully' : 'Failed to warn user']);
        exit;
        
    case 'hold_wallet':
        require_admin_auth();
        $username = $input['username'] ?? '';
        $reason = $input['reason'] ?? '';
        
        if (empty($username)) {
            echo json_encode(['success' => false, 'message' => 'Username required']);
            exit;
        }
        
        // Get wallet balance before holding
        $accounts = json_read('accounts.json', []);
        $wallet_balance = 0;
        foreach ($accounts as $account) {
            if ($account['username'] === $username && isset($account['wallet'])) {
                $wallet_balance = $account['wallet']['balance'] ?? 0;
                break;
            }
        }
        
        $result = set_wallet_hold($username, true, $reason);
        
        // Send email notification
        if ($result) {
            $email_sent = send_admin_action_email($username, 'wallet_held', [
                'reason' => $reason,
                'amount' => $wallet_balance,
                'balance' => $wallet_balance
            ]);
            
            if (!$email_sent) {
                error_log("Failed to send wallet hold email to: $username");
            }
        }
        
        echo json_encode(['success' => $result, 'message' => $result ? 'Wallet held successfully' : 'Failed to hold wallet']);
        exit;
        
    case 'release_wallet':
        require_admin_auth();
        $username = $input['username'] ?? '';
        
        if (empty($username)) {
            echo json_encode(['success' => false, 'message' => 'Username required']);
            exit;
        }
        
        $result = set_wallet_hold($username, false);
        echo json_encode(['success' => $result, 'message' => $result ? 'Wallet released successfully' : 'Failed to release wallet']);
        exit;
        
    case 'get_approvals':
        require_admin_auth();
        $approvals = get_pending_approvals();
        echo json_encode(['success' => true, 'approvals' => array_values($approvals)]);
        exit;
        
    case 'approve_request':
        require_admin_auth();
        $request_id = $input['request_id'] ?? '';
        
        if (empty($request_id)) {
            echo json_encode(['success' => false, 'message' => 'Request ID required']);
            exit;
        }
        
        $result = approve_request($request_id);
        echo json_encode(['success' => $result, 'message' => $result ? 'Request approved successfully' : 'Failed to approve request']);
        exit;
        
    case 'reject_request':
        require_admin_auth();
        $request_id = $input['request_id'] ?? '';
        $reason = $input['reason'] ?? 'Rejected by admin';
        
        if (empty($request_id)) {
            echo json_encode(['success' => false, 'message' => 'Request ID required']);
            exit;
        }
        
        $result = reject_request($request_id, $reason);
        echo json_encode(['success' => $result, 'message' => $result ? 'Request rejected successfully' : 'Failed to reject request']);
        exit;
        
    case 'ban_ticket':
        require_admin_auth();
        $ticket_code = $input['ticket_code'] ?? '';
        $reason = $input['reason'] ?? '';
        
        if (empty($ticket_code)) {
            echo json_encode(['success' => false, 'message' => 'Ticket code required']);
            exit;
        }
        
        $result = ban_ticket($ticket_code, $reason);
        
        // For ticket bans, we need to find which user owns this ticket to send email
        if ($result) {
            $tickets = json_read('tickets.json', []);
            $user_email_data = null;
            
            foreach ($tickets as $ticket) {
                if (($ticket['ticket_code'] ?? '') === $ticket_code) {
                    $username = $ticket['user'] ?? '';
                    if ($username) {
                        $user_email_data = get_user_email_data($username);
                        break;
                    }
                }
            }
            
            if ($user_email_data) {
                $email_data = array_merge($user_email_data, [
                    'ticket' => $ticket_code,
                    'service' => 'Unknown Service',
                    'reason' => $reason
                ]);
                
                $email_result = sendSystemNotification('ticket_banned', $email_data);
                if (!$email_result) {
                    error_log("Failed to send ticket ban email for ticket: $ticket_code");
                }
            }
        }
        
        echo json_encode(['success' => $result, 'message' => $result ? 'Ticket banned successfully' : 'Failed to ban ticket']);
        exit;
        
    case 'get_logs':
        require_admin_auth();
        $logs = get_security_logs(100);
        echo json_encode(['success' => true, 'logs' => $logs]);
        exit;
        
    case 'get_pending_approvals':
        require_admin_auth();
        $approvals = get_pending_wallet_approvals();
        echo json_encode(['success' => true, 'approvals' => $approvals]);
        exit;

    case 'process_auto_approvals':
        require_admin_auth();
        $processed = process_auto_approvals();
        echo json_encode(['success' => true, 'message' => "Auto-approved $pending requests", 'processed' => $processed]);
        exit;

    case 'approve_recharge':
        require_admin_auth();
        $approval_id = $input['approval_id'] ?? '';
        $notes = $input['notes'] ?? '';
        
        if (empty($approval_id)) {
            echo json_encode(['success' => false, 'message' => 'Approval ID required']);
            exit;
        }
        
        require_once 'process_approval.php';
        $result = process_approval($approval_id, $_SESSION['admin_user'], $notes);
        
        if ($result['success']) {
            // Log the approval action
            log_security_action($_SESSION['admin_user'], 'RECHARGE_APPROVAL', "Approved recharge: $approval_id, Amount: {$result['new_balance']}");
        }
        
        echo json_encode($result);
        exit;

    case 'reject_recharge':
        require_admin_auth();
        $approval_id = $input['approval_id'] ?? '';
        $reason = $input['reason'] ?? '';
        
        if (empty($approval_id)) {
            echo json_encode(['success' => false, 'message' => 'Approval ID required']);
            exit;
        }
        
        $approvals = json_read('approvals.json', []);
        if (isset($approvals[$approval_id])) {
            $approvals[$approval_id]['status'] = 'rejected';
            $approvals[$approval_id]['rejected_at'] = date('c');
            $approvals[$approval_id]['rejected_by'] = $_SESSION['admin_user'];
            $approvals[$approval_id]['rejection_reason'] = $reason;
            json_write('approvals.json', $approvals);
            echo json_encode(['success' => true, 'message' => 'Recharge request rejected']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Approval not found']);
        }
        exit;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Unknown action']);
        exit;
}
?>