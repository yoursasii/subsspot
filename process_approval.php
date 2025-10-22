<?php

// Error logging function
function log_approval_error($message, $approval_id = '') {
    $log_file = 'approval_errors.log';
    $timestamp = gmdate('Y-m-d H:i:s');
    $log_message = "[$timestamp] ApprovalID: $approval_id - $message\n";
    file_put_contents($log_file, $log_message, FILE_APPEND | LOCK_EX);
}

// Function to send recharge email
function sendRechargeEmail($user_email, $username, $amount, $new_balance, $transaction_id, $approved_by = 'admin') {
    try {
        $subject = "Wallet Recharge Approved - RedeemSub";
        
        $message = "
        <html>
        <head>
            <style>
                body { font-family: Arial, sans-serif; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: linear-gradient(90deg, #16a34a, #22c55e); color: white; padding: 20px; text-align: center; border-radius: 10px 10px 0 0; }
                .content { background: #f9f9f9; padding: 20px; border-radius: 0 0 10px 10px; }
                .amount { font-size: 24px; font-weight: bold; color: #16a34a; }
                .balance { font-size: 20px; font-weight: bold; color: #1d4ed8; }
                .details { background: white; padding: 15px; border-radius: 8px; margin: 15px 0; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>✅ Wallet Recharge Approved!</h1>
                </div>
                <div class='content'>
                    <p>Hello <strong>$username</strong>,</p>
                    
                    <p>Your wallet recharge request has been approved!</p>
                    
                    <div class='details'>
                        <p><strong>Amount Added:</strong> <span class='amount'>PKR $amount</span></p>
                        <p><strong>New Balance:</strong> <span class='balance'>PKR $new_balance</span></p>
                        <p><strong>Transaction ID:</strong> $transaction_id</p>
                        <p><strong>Approved By:</strong> " . ucfirst($approved_by) . "</p>
                        <p><strong>Status:</strong> ✅ Completed</p>
                    </div>
                    
                    <p>You can now use your wallet balance to purchase subscriptions and services.</p>
                    
                    <p>Thank you for choosing RedeemSub!</p>
                </div>
            </div>
        </body>
        </html>
        ";
        
        // Use existing send_thankyou.php functionality
        $email_data = [
            'to' => $user_email,
            'subject' => $subject,
            'message' => $message,
            'username' => $username
        ];
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, 'https://redeemsub.com/send_thankyou.php');
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($email_data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10); // 10 second timeout
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        return $http_code === 200;
        
    } catch (Exception $e) {
        // Log error but don't affect the approval process
        error_log("Email sending failed: " . $e->getMessage());
        return false;
    }
}

function process_approval($approval_id, $approved_by = 'admin', $notes = '') {
    try {
        // Read approvals
        $approvals_file = 'approvals.json';
        $approvals = json_decode(file_get_contents($approvals_file), true) ?? [];
        
        if (!isset($approvals[$approval_id])) {
            return ['success' => false, 'message' => 'Approval not found'];
        }
        
        $approval = $approvals[$approval_id];
        
        if ($approval['status'] !== 'pending') {
            return ['success' => false, 'message' => 'Approval already processed'];
        }
        
        // Read accounts
        $accounts_file = 'accounts.json';
        $accounts = json_decode(file_get_contents($accounts_file), true) ?? [];
        $user_found = false;
        $user_email = '';
        
        foreach ($accounts as &$account) {
            if ($account['username'] === $approval['username']) {
                $user_found = true;
                $user_email = $account['email'];
                
                // Initialize wallet if not exists
                if (!isset($account['wallet'])) {
                    $year = date('y');
                    $part1 = strtoupper(bin2hex(random_bytes(2)));
                    $part2 = strtoupper(bin2hex(random_bytes(2)));
                    
                    $account['wallet'] = [
                        'wallet_number' => "WLT-PK-{$year}-{$part1}-{$part2}",
                        'balance' => 0,
                        'created_at' => gmdate('c')
                    ];
                }
                
                // Update balance
                $previous_balance = $account['wallet']['balance'];
                $account['wallet']['balance'] += $approval['amount'];
                $new_balance = $account['wallet']['balance'];
                
                // Record transaction
                $transactions_file = 'wallet_transactions.json';
                $transactions = json_decode(file_get_contents($transactions_file), true) ?? [];
                $transactions[] = [
                    'id' => uniqid(),
                    'username' => $approval['username'],
                    'type' => 'recharge',
                    'amount' => $approval['amount'],
                    'previous_balance' => $previous_balance,
                    'new_balance' => $new_balance,
                    'transaction_id' => $approval['transaction_id'],
                    'description' => 'Wallet recharge (Admin Approved)',
                    'created_at' => gmdate('c'),
                    'status' => 'completed',
                    'approved_by' => $approved_by
                ];
                
                // Update IDs.json to mark as used
                $ids_file = 'ids.json';
                $ids = json_decode(file_get_contents($ids_file), true) ?? [];
                $ids[$approval['transaction_id']] = [
                    'status' => 'used',
                    'ts' => gmdate('c'),
                    'type' => 'wallet_recharge',
                    'amount' => $approval['amount'],
                    'username' => $approval['username'],
                    'approved_by' => $approved_by
                ];
                
                // Update approval status to APPROVED
                $approval['status'] = 'approved';
                $approval['approved_at'] = gmdate('c');
                $approval['approved_by'] = $approved_by;
                $approval['notes'] = $notes;
                
                // Update approvals array with the modified approval
                $approvals[$approval_id] = $approval;
                
                // Save all data with error handling
                $save_success = true;
                $error_message = '';
                
                if (!file_put_contents($accounts_file, json_encode($accounts, JSON_PRETTY_PRINT))) {
                    $save_success = false;
                    $error_message = 'Failed to save accounts';
                }
                if ($save_success && !file_put_contents($transactions_file, json_encode($transactions, JSON_PRETTY_PRINT))) {
                    $save_success = false;
                    $error_message = 'Failed to save transactions';
                }
                if ($save_success && !file_put_contents($ids_file, json_encode($ids, JSON_PRETTY_PRINT))) {
                    $save_success = false;
                    $error_message = 'Failed to save IDs';
                }
                if ($save_success && !file_put_contents($approvals_file, json_encode($approvals, JSON_PRETTY_PRINT))) {
                    $save_success = false;
                    $error_message = 'Failed to save approvals';
                }
                
                if (!$save_success) {
                    return ['success' => false, 'message' => $error_message];
                }
                
                // Send approval email (don't let email failure affect the process)
                sendRechargeEmail($user_email, $approval['username'], $approval['amount'], $new_balance, $approval['transaction_id'], $approved_by);
                
                return [
                    'success' => true,
                    'message' => 'Approval processed successfully',
                    'new_balance' => $new_balance
                ];
            }
        }
        
        if (!$user_found) {
            return ['success' => false, 'message' => 'User account not found'];
        }
        
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Processing failed: ' . $e->getMessage()];
    }
}

// Handle direct API calls
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    
    $input = json_decode(file_get_contents('php://input'), true);
    $approval_id = $input['approval_id'] ?? '';
    $action = $input['action'] ?? 'approve';
    
    if (empty($approval_id)) {
        echo json_encode(['success' => false, 'message' => 'Approval ID required']);
        exit;
    }
    
    if ($action === 'approve') {
        $result = process_approval($approval_id, 'admin', $input['notes'] ?? '');
        echo json_encode($result);
    } else {
        // Handle rejection
        $approvals_file = 'approvals.json';
        $approvals = json_decode(file_get_contents($approvals_file), true) ?? [];
        if (isset($approvals[$approval_id])) {
            $approvals[$approval_id]['status'] = 'rejected';
            $approvals[$approval_id]['rejected_at'] = gmdate('c');
            $approvals[$approval_id]['rejected_by'] = 'admin';
            $approvals[$approval_id]['rejection_reason'] = $input['reason'] ?? '';
            
            if (file_put_contents($approvals_file, json_encode($approvals, JSON_PRETTY_PRINT))) {
                echo json_encode(['success' => true, 'message' => 'Approval rejected']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to save rejection']);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'Approval not found']);
        }
    }
    exit;
}
?>