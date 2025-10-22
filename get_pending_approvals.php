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

// Simple admin check - you can enhance this
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    echo json_encode(['success' => false, 'message' => 'Admin authentication required']);
    exit;
}

try {
    $approvals = json_decode(file_get_contents('approvals.json'), true) ?? [];
    
    // Filter only pending recharge approvals
    $pending_approvals = array_filter($approvals, function($approval) {
        return $approval['status'] === 'pending' && $approval['type'] === 'wallet_recharge';
    });
    
    echo json_encode([
        'success' => true,
        'approvals' => array_values($pending_approvals)
    ]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Failed to load pending approvals']);
}
?>