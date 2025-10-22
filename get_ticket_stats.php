<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

session_start();

if (!isset($_SESSION['user'])) {
    echo json_encode([
        'success' => false, 
        'message' => 'Not logged in'
    ]);
    exit;
}

$current_username = $_SESSION['user']['username'];

try {
    $tickets = json_decode(file_get_contents('tickets.json'), true) ?? [];
    $userTickets = array_filter($tickets, function($ticket) use ($current_username) {
        return isset($ticket['username']) && $ticket['username'] === $current_username;
    });
    
    // Reset array keys
    $userTickets = array_values($userTickets);
    
    $stats = [
        'total' => count($userTickets),
        'active' => 0,
        'expiring_soon' => 0,
        'expired' => 0
    ];
    
    $now = new DateTime();
    
    foreach ($userTickets as $ticket) {
        $expiresAt = new DateTime($ticket['expiresAt']);
        $daysLeft = $now->diff($expiresAt)->days;
        $isExpired = $expiresAt < $now;
        
        if ($ticket['status'] === 'active' && !$isExpired) {
            $stats['active']++;
            if ($daysLeft <= 3) {
                $stats['expiring_soon']++;
            }
        } else {
            $stats['expired']++;
        }
    }
    
    echo json_encode([
        'success' => true,
        'stats' => $stats,
        'tickets' => $userTickets
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error loading ticket data',
        'stats' => ['total' => 0, 'active' => 0, 'expiring_soon' => 0, 'expired' => 0],
        'tickets' => []
    ]);
}
?>