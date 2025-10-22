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
$amount = floatval($input['amount'] ?? 0);
$transaction_id = trim($input['transaction_id'] ?? '');

if ($amount < 100) {
    echo json_encode(['success' => false, 'message' => 'Minimum recharge amount is PKR 100']);
    exit;
}

if (empty($transaction_id)) {
    echo json_encode(['success' => false, 'message' => 'Transaction ID is required']);
    exit;
}

// Function to send recharge email
function sendRechargeEmail($user_email, $username, $amount, $new_balance, $transaction_id, $approval_required = false) {
    try {
        $subject = "Wallet Recharge " . ($approval_required ? "Request Submitted" : "Completed");
        
        if ($approval_required) {
            $message = "
            <html>
            <head>
                <style>
                    body { font-family: Arial, sans-serif; color: #333; }
                    .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                    .header { background: linear-gradient(90deg, #3b82f6, #22c55e); color: white; padding: 20px; text-align: center; border-radius: 10px 10px 0 0; }
                    .content { background: #f9f9f9; padding: 20px; border-radius: 0 0 10px 10px; }
                    .amount { font-size: 24px; font-weight: bold; color: #16a34a; }
                    .details { background: white; padding: 15px; border-radius: 8px; margin: 15px 0; }
                </style>
            </head>
            <body>
                <div class='container'>
                    <div class='header'>
                        <h1>💰 Wallet Recharge Request Submitted</h1>
                    </div>
                    <div class='content'>
                        <p>Hello <strong>$username</strong>,</p>
                        
                        <p>Your wallet recharge request has been submitted and is pending admin approval.</p>
                        
                        <div class='details'>
                            <p><strong>Amount:</strong> <span class='amount'>PKR $amount</span></p>
                            <p><strong>Transaction ID:</strong> $transaction_id</p>
                            <p><strong>Status:</strong> ⏳ Pending Approval</p>
                        </div>
                        
                        <p><strong>What happens next?</strong></p>
                        <ul>
                            <li>Our team will review your transaction</li>
                            <li>You'll receive another email once approved</li>
                            <li>Approval usually takes 2-5 minutes</li>
                            <li>Auto-approval in 30 minutes if no manual action</li>
                        </ul>
                        
                        <p>Thank you for choosing RedeemSub!</p>
                    </div>
                </div>
            </body>
            </html>
            ";
        } else {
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
                        <h1>✅ Wallet Recharge Successful!</h1>
                    </div>
                    <div class='content'>
                        <p>Hello <strong>$username</strong>,</p>
                        
                        <p>Your wallet has been successfully recharged!</p>
                        
                        <div class='details'>
                            <p><strong>Amount Added:</strong> <span class='amount'>PKR $amount</span></p>
                            <p><strong>New Balance:</strong> <span class='balance'>PKR $new_balance</span></p>
                            <p><strong>Transaction ID:</strong> $transaction_id</p>
                            <p><strong>Status:</strong> ✅ Completed</p>
                        </div>
                        
                        <p>You can now use your wallet balance to purchase subscriptions and services.</p>
                        
                        <p>Thank you for choosing RedeemSub!</p>
                    </div>
                </div>
            </body>
            </html>
            ";
        }
        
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
        // Log error but don't affect the recharge process
        error_log("Email sending failed: " . $e->getMessage());
        return false;
    }
}

try {
    // Read accounts
    $accounts = json_decode(file_get_contents('accounts.json'), true) ?? [];
    
    // Find user account
    foreach ($accounts as &$account) {
        if ($account['username'] === $username) {
            $user_email = $account['email'];
            
            // Check if amount requires approval
            $requires_approval = $amount >= 500;
            
            if ($requires_approval) {
                // Create pending approval request
                $approval_id = uniqid('APP_');
                
                // Read or create approvals file
                $approvals = json_decode(file_get_contents('approvals.json'), true) ?? [];
                $approvals[$approval_id] = [
                    'id' => $approval_id,
                    'username' => $username,
                    'amount' => $amount,
                    'transaction_id' => $transaction_id,
                    'status' => 'pending',
                    'created_at' => gmdate('c'),
                    'auto_approve_at' => gmdate('c', time() + 1800), // 30 minutes from now
                    'type' => 'wallet_recharge'
                ];
                
                // Update IDs.json to mark as pending
                $ids = json_decode(file_get_contents('ids.json'), true) ?? [];
                $ids[$transaction_id] = [
                    'status' => 'pending_approval',
                    'ts' => gmdate('c'),
                    'type' => 'wallet_recharge',
                    'amount' => $amount,
                    'username' => $username,
                    'approval_id' => $approval_id
                ];
                
                // Save all data
                if (!file_put_contents('approvals.json', json_encode($approvals, JSON_PRETTY_PRINT))) {
                    throw new Exception('Failed to save approval request');
                }
                if (!file_put_contents('ids.json', json_encode($ids, JSON_PRETTY_PRINT))) {
                    throw new Exception('Failed to save transaction ID');
                }
                
                // Send pending approval email
                sendRechargeEmail($user_email, $username, $amount, 0, $transaction_id, true);
                
                echo json_encode([
                    'success' => true,
                    'pending_approval' => true,
                    'approval_id' => $approval_id,
                    'message' => 'Recharge request submitted for admin approval. Amount will be credited within 30 minutes after approval.',
                    'auto_approve_time' => gmdate('c', time() + 1800)
                ]);
                exit;
            } else {
                // Process immediate recharge for amounts under 500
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
                $account['wallet']['balance'] += $amount;
                $new_balance = $account['wallet']['balance'];
                
                // Record transaction
                $transactions = json_decode(file_get_contents('wallet_transactions.json'), true) ?? [];
                $transactions[] = [
                    'id' => uniqid(),
                    'username' => $username,
                    'type' => 'recharge',
                    'amount' => $amount,
                    'previous_balance' => $previous_balance,
                    'new_balance' => $new_balance,
                    'transaction_id' => $transaction_id,
                    'description' => 'Wallet recharge via bank transfer',
                    'created_at' => gmdate('c'),
                    'status' => 'completed'
                ];
                
                // Update IDs.json to mark as used
                $ids = json_decode(file_get_contents('ids.json'), true) ?? [];
                $ids[$transaction_id] = [
                    'status' => 'used',
                    'ts' => gmdate('c'),
                    'type' => 'wallet_recharge',
                    'amount' => $amount,
                    'username' => $username
                ];
                
                // Save all data
                if (!file_put_contents('accounts.json', json_encode($accounts, JSON_PRETTY_PRINT))) {
                    throw new Exception('Failed to save accounts');
                }
                if (!file_put_contents('wallet_transactions.json', json_encode($transactions, JSON_PRETTY_PRINT))) {
                    throw new Exception('Failed to save transactions');
                }
                if (!file_put_contents('ids.json', json_encode($ids, JSON_PRETTY_PRINT))) {
                    throw new Exception('Failed to save IDs');
                }
                
                // Send success email
                sendRechargeEmail($user_email, $username, $amount, $new_balance, $transaction_id, false);
                
                echo json_encode([
                    'success' => true,
                    'message' => 'Wallet recharged successfully',
                    'new_balance' => $new_balance,
                    'wallet_number' => $account['wallet']['wallet_number']
                ]);
                exit;
            }
        }
    }
    
    echo json_encode(['success' => false, 'message' => 'User account not found']);
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Recharge failed: ' . $e->getMessage()]);
}
?>