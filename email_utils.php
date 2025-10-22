<?php
// email_utils.php - Additional email utility functions

/**
 * Send notification email for various system events
 */
function sendSystemNotification($type, $data) {
    $emailData = [
        'email' => $data['email'],
        'name' => $data['name'] ?? '',
        'type' => $type
    ];
    
    switch ($type) {
        case 'wallet_recharged':
            $emailData = array_merge($emailData, [
                'amount' => $data['amount'],
                'balance' => $data['balance'],
                'ticket' => $data['transaction_id']
            ]);
            break;
            
        case 'transfer_completed':
            $emailData = array_merge($emailData, [
                'amount' => $data['amount'],
                'balance' => $data['balance'],
                'username' => $data['from_username'],
                'service' => $data['to_wallet']
            ]);
            break;
            
        case 'ticket_redeemed':
            $emailData = array_merge($emailData, [
                'ticket' => $data['ticket'],
                'service' => $data['service'],
                'duration' => $data['expires_at']
            ]);
            break;
            
        case 'account_created':
            $emailData = array_merge($emailData, [
                'username' => $data['username']
            ]);
            break;
            
        case 'login_detected':
            $emailData = array_merge($emailData, [
                'offense' => $data['ip_address'],
                'action' => $data['action'] ?? 'New login detected'
            ]);
            break;
            
        case 'ban':
        case 'suspend':
            $emailData = array_merge($emailData, [
                'reason' => $data['reason'],
                'duration' => $data['duration'] ?? 'Permanent'
            ]);
            break;
            
        case 'ticket_banned':
            $emailData = array_merge($emailData, [
                'ticket' => $data['ticket'],
                'service' => $data['service'],
                'reason' => $data['reason']
            ]);
            break;
            
        case 'funds_held':
        case 'wallet_held':
            $emailData = array_merge($emailData, [
                'amount' => $data['amount'],
                'balance' => $data['balance'],
                'reason' => $data['reason']
            ]);
            break;
            
        case 'warning':
            $emailData = array_merge($emailData, [
                'offense' => $data['offense'],
                'action' => $data['action'],
                'reason' => $data['reason']
            ]);
            break;
    }
    
    // Send via cURL to the main email script
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, 'http://' . $_SERVER['HTTP_HOST'] . '/send_thankyou.php');
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($emailData));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
    ]);
    
    $result = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    // Log email sending attempt
    error_log("Email sent to {$data['email']} for type: $type - HTTP Code: $httpCode");
    
    return $httpCode === 200;
}

/**
 * Get user email by username
 */
function getUserEmail($username) {
    $accounts = json_decode(file_get_contents('accounts.json'), true) ?? [];
    foreach ($accounts as $account) {
        if ($account['username'] === $username) {
            return $account['email'];
        }
    }
    return null;
}

/**
 * Get user name by username
 */
function getUserName($username) {
    $accounts = json_decode(file_get_contents('accounts.json'), true) ?? [];
    foreach ($accounts as $account) {
        if ($account['username'] === $username) {
            return $account['nickname'] ?? $account['username'];
        }
    }
    return $username;
}
?>