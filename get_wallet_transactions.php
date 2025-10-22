<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

session_start();

if (!isset($_SESSION['user'])) {
    echo json_encode(['success' => false, 'message' => 'Not logged in']);
    exit;
}

$username = $_SESSION['user']['username'];

try {
    $transactions = json_decode(file_get_contents('wallet_transactions.json'), true) ?? [];
    
    // Filter transactions for current user
    $user_transactions = array_filter($transactions, function($txn) use ($username) {
        return $txn['username'] === $username;
    });
    
    // Sort by date (newest first)
    usort($user_transactions, function($a, $b) {
        return strtotime($b['created_at']) - strtotime($a['created_at']);
    });
    
    // Limit to last 20 transactions
    $user_transactions = array_slice($user_transactions, 0, 20);
    
    echo json_encode([
        'success' => true,
        'transactions' => $user_transactions
    ]);
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Failed to load transactions']);
}
?>