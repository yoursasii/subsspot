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
$sender_username = $_SESSION['user']['username'];
$target_wallet = $input['target_wallet'] ?? '';
$amount = floatval($input['amount'] ?? 0);

if (empty($target_wallet)) {
    echo json_encode(['success' => false, 'message' => 'Target wallet is required']);
    exit;
}

if ($amount <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid amount']);
    exit;
}

// Function to send transfer email notification
function sendTransferEmail($toEmail, $senderName, $receiverName, $amount, $walletNumber, $transactionType) {
    try {
        $subject = "Funds Transfer Notification - RedeemSub";
        
        if ($transactionType === 'sent') {
            $message = "
            <html>
            <head>
                <style>
                    body { font-family: Arial, sans-serif; background-color: #f4f4f4; padding: 20px; }
                    .container { background: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
                    .header { background: linear-gradient(90deg, #3b82f6, #22c55e); color: white; padding: 20px; border-radius: 8px; text-align: center; }
                    .content { padding: 20px; }
                    .amount { font-size: 24px; font-weight: bold; color: #ef4444; }
                    .details { background: #f8f9fa; padding: 15px; border-radius: 8px; margin: 15px 0; }
                </style>
            </head>
            <body>
                <div class='container'>
                    <div class='header'>
                        <h1>💰 Funds Transfer Successful</h1>
                    </div>
                    <div class='content'>
                        <p>Hello <strong>$senderName</strong>,</p>
                        <p>Your funds transfer has been completed successfully.</p>
                        
                        <div class='details'>
                            <p><strong>Amount Sent:</strong> <span class='amount'>PKR $amount</span></p>
                            <p><strong>Recipient Wallet:</strong> $walletNumber</p>
                            <p><strong>Transaction Type:</strong> Wallet Transfer</p>
                            <p><strong>Date:</strong> " . date('F j, Y g:i A') . "</p>
                        </div>
                        
                        <p>If you did not initiate this transfer, please contact our support team immediately.</p>
                        <br>
                        <p>Best regards,<br><strong>RedeemSub Team</strong></p>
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
                    body { font-family: Arial, sans-serif; background-color: #f4f4f4; padding: 20px; }
                    .container { background: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
                    .header { background: linear-gradient(90deg, #3b82f6, #22c55e); color: white; padding: 20px; border-radius: 8px; text-align: center; }
                    .content { padding: 20px; }
                    .amount { font-size: 24px; font-weight: bold; color: #16a34a; }
                    .details { background: #f8f9fa; padding: 15px; border-radius: 8px; margin: 15px 0; }
                </style>
            </head>
            <body>
                <div class='container'>
                    <div class='header'>
                        <h1>💰 Funds Received Successfully</h1>
                    </div>
                    <div class='content'>
                        <p>Hello <strong>$receiverName</strong>,</p>
                        <p>You have received funds in your wallet.</p>
                        
                        <div class='details'>
                            <p><strong>Amount Received:</strong> <span class='amount'>PKR $amount</span></p>
                            <p><strong>Sender Wallet:</strong> $walletNumber</p>
                            <p><strong>Transaction Type:</strong> Wallet Transfer</p>
                            <p><strong>Date:</strong> " . date('F j, Y g:i A') . "</p>
                        </div>
                        
                        <p>The amount has been credited to your wallet balance and is available for immediate use.</p>
                        <br>
                        <p>Best regards,<br><strong>RedeemSub Team</strong></p>
                    </div>
                </div>
            </body>
            </html>
            ";
        }
        
        $headers = "MIME-Version: 1.0" . "\r\n";
        $headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";
        $headers .= "From: RedeemSub <noreply@redeemsub.com>" . "\r\n";
        $headers .= "Reply-To: support@redeemsub.com" . "\r\n";
        $headers .= "X-Mailer: PHP/" . phpversion();
        
        return mail($toEmail, $subject, $message, $headers);
    } catch (Exception $e) {
        // Log error but don't affect the transfer
        error_log("Email sending failed: " . $e->getMessage());
        return false;
    }
}

// Function to get user profile data including email
function getUserProfile($username) {
    $accounts = json_decode(file_get_contents('accounts.json'), true) ?? [];
    foreach ($accounts as $account) {
        if ($account['username'] === $username) {
            return [
                'email' => $account['email'] ?? '',
                'nickname' => $account['nickname'] ?? $username,
                'whatsapp' => $account['whatsapp'] ?? ''
            ];
        }
    }
    return null;
}

try {
    $accounts = json_decode(file_get_contents('accounts.json'), true) ?? [];
    $sender_account = null;
    $receiver_account = null;
    
    // Find sender and receiver
    foreach ($accounts as &$account) {
        if ($account['username'] === $sender_username) {
            $sender_account = &$account;
        }
        if (isset($account['wallet']['wallet_number']) && $account['wallet']['wallet_number'] === $target_wallet) {
            $receiver_account = &$account;
        }
    }
    
    if (!$sender_account) {
        echo json_encode(['success' => false, 'message' => 'Sender account not found']);
        exit;
    }
    
    if (!$receiver_account) {
        echo json_encode(['success' => false, 'message' => 'Receiver wallet not found']);
        exit;
    }
    
    if ($sender_account['username'] === $receiver_account['username']) {
        echo json_encode(['success' => false, 'message' => 'Cannot transfer to your own wallet']);
        exit;
    }
    
    // Check sender balance
    $sender_balance = $sender_account['wallet']['balance'] ?? 0;
    if ($sender_balance < $amount) {
        echo json_encode(['success' => false, 'message' => 'Insufficient balance']);
        exit;
    }
    
    // Perform transfer
    $sender_account['wallet']['balance'] -= $amount;
    $receiver_account['wallet']['balance'] += $amount;
    
    // Record transactions
    $transactions = json_decode(file_get_contents('wallet_transactions.json'), true) ?? [];
    
    // Sender transaction
    $transactions[] = [
        'id' => uniqid(),
        'username' => $sender_username,
        'type' => 'transfer_sent',
        'amount' => -$amount,
        'previous_balance' => $sender_balance,
        'new_balance' => $sender_account['wallet']['balance'],
        'target_wallet' => $target_wallet,
        'description' => 'Transfer to ' . $target_wallet,
        'created_at' => gmdate('c')
    ];
    
    // Receiver transaction
    $receiver_previous = $receiver_account['wallet']['balance'] - $amount;
    $transactions[] = [
        'id' => uniqid(),
        'username' => $receiver_account['username'],
        'type' => 'transfer_received',
        'amount' => $amount,
        'previous_balance' => $receiver_previous,
        'new_balance' => $receiver_account['wallet']['balance'],
        'source_wallet' => $sender_account['wallet']['wallet_number'],
        'description' => 'Transfer from ' . $sender_account['wallet']['wallet_number'],
        'created_at' => gmdate('c')
    ];
    
    // Save data
    file_put_contents('accounts.json', json_encode($accounts, JSON_PRETTY_PRINT));
    file_put_contents('wallet_transactions.json', json_encode($transactions, JSON_PRETTY_PRINT));
    
    // Send email notifications (non-blocking - don't affect transfer if email fails)
    try {
        // Get sender and receiver profile data
        $senderProfile = getUserProfile($sender_username);
        $receiverProfile = getUserProfile($receiver_account['username']);
        
        // Send email to sender
        if ($senderProfile && !empty($senderProfile['email'])) {
            sendTransferEmail(
                $senderProfile['email'],
                $senderProfile['nickname'],
                $receiverProfile['nickname'] ?? $receiver_account['username'],
                $amount,
                $target_wallet,
                'sent'
            );
        }
        
        // Send email to receiver
        if ($receiverProfile && !empty($receiverProfile['email'])) {
            sendTransferEmail(
                $receiverProfile['email'],
                $senderProfile['nickname'] ?? $sender_username,
                $receiverProfile['nickname'],
                $amount,
                $sender_account['wallet']['wallet_number'],
                'received'
            );
        }
    } catch (Exception $emailError) {
        // Log email error but don't affect the transfer
        error_log("Transfer email notification failed: " . $emailError->getMessage());
    }
    
    echo json_encode([
        'success' => true,
        'message' => 'Transfer completed successfully',
        'new_balance' => $sender_account['wallet']['balance']
    ]);
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Transfer failed: ' . $e->getMessage()]);
}
?>