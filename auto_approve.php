<?php
// Function to send recharge email
function sendRechargeEmail($user_email, $username, $amount, $new_balance, $transaction_id, $approved_by = 'system') {
    try {
        $subject = "Wallet Recharge Auto-Approved - RedeemSub";
        
        $message = "
        <html>
        <head>
            <style>
                body { font-family: Arial, sans-serif; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: linear-gradient(90deg, #f59e0b, #eab308); color: white; padding: 20px; text-align: center; border-radius: 10px 10px 0 0; }
                .content { background: #f9f9f9; padding: 20px; border-radius: 0 0 10px 10px; }
                .amount { font-size: 24px; font-weight: bold; color: #16a34a; }
                .balance { font-size: 20px; font-weight: bold; color: #1d4ed8; }
                .details { background: white; padding: 15px; border-radius: 8px; margin: 15px 0; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>⏰ Wallet Recharge Auto-Approved!</h1>
                </div>
                <div class='content'>
                    <p>Hello <strong>$username</strong>,</p>
                    
                    <p>Your wallet recharge request has been automatically approved after 30 minutes.</p>
                    
                    <div class='details'>
                        <p><strong>Amount Added:</strong> <span class='amount'>PKR $amount</span></p>
                        <p><strong>New Balance:</strong> <span class='balance'>PKR $new_balance</span></p>
                        <p><strong>Transaction ID:</strong> $transaction_id</p>
                        <p><strong>Approved By:</strong> Auto-System</p>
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
        // Log error but don't affect the auto-approval process
        error_log("Email sending failed: " . $e->getMessage());
        return false;
    }
}

function process_auto_approval($approval_id) {
    try {
        $approvals_file = 'approvals.json';
        $approvals = json_decode(file_get_contents($approvals_file), true) ?? [];
        
        if (!isset($approvals[$approval_id])) {
            return ['success' => false, 'message' => 'Approval not found'];
        }
        
        $approval = $approvals[$approval_id];
        
        if ($approval['status'] !== 'pending') {
            return ['success' => false, 'message' => 'Approval already processed'];
        }
        
        // Process the approval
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
                    'description' => 'Wallet recharge (Auto-Approved)',
                    'created_at' => gmdate('c'),
                    'status' => 'completed',
                    'approved_by' => 'system'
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
                    'approved_by' => 'system'
                ];
                
                // Update approval status
                $approval['status'] = 'approved';
                $approval['approved_at'] = gmdate('c');
                $approval['approved_by'] = 'system';
                $approval['notes'] = 'Auto-approved after 30 minutes';
                $approvals[$approval_id] = $approval;
                
                // Save all data
                if (!file_put_contents($accounts_file, json_encode($accounts, JSON_PRETTY_PRINT))) {
                    return ['success' => false, 'message' => 'Failed to save accounts'];
                }
                if (!file_put_contents($transactions_file, json_encode($transactions, JSON_PRETTY_PRINT))) {
                    return ['success' => false, 'message' => 'Failed to save transactions'];
                }
                if (!file_put_contents($ids_file, json_encode($ids, JSON_PRETTY_PRINT))) {
                    return ['success' => false, 'message' => 'Failed to save IDs'];
                }
                if (!file_put_contents($approvals_file, json_encode($approvals, JSON_PRETTY_PRINT))) {
                    return ['success' => false, 'message' => 'Failed to save approvals'];
                }
                
                // Send auto-approval email (don't let email failure affect the process)
                sendRechargeEmail($user_email, $approval['username'], $approval['amount'], $new_balance, $approval['transaction_id'], 'system');
                
                return [
                    'success' => true,
                    'message' => 'Auto-approval processed successfully',
                    'new_balance' => $new_balance
                ];
            }
        }
        
        if (!$user_found) {
            return ['success' => false, 'message' => 'User account not found'];
        }
        
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Auto-approval failed: ' . $e->getMessage()];
    }
}

// For cron job execution
if (php_sapi_name() === 'cli') {
    $approvals_file = 'approvals.json';
    $approvals = json_decode(file_get_contents($approvals_file), true) ?? [];
    $current_time = time();
    $processed = 0;
    
    foreach ($approvals as $approval_id => $approval) {
        if ($approval['status'] === 'pending' && isset($approval['auto_approve_at'])) {
            $auto_approve_time = strtotime($approval['auto_approve_at']);
            
            if ($current_time >= $auto_approve_time) {
                $result = process_auto_approval($approval_id);
                if ($result['success']) {
                    $processed++;
                }
            }
        }
    }
    
    echo "Auto-approved $processed requests\n";
}
?>