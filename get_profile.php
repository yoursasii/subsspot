<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

session_start();

// Set session parameters
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_secure', 0);
ini_set('session.use_strict_mode', 1);

if (!isset($_SESSION['user'])) {
    echo json_encode([
        'success' => false, 
        'message' => 'Not logged in',
        'redirect' => 'login.html'
    ]);
    exit;
}

// Get user stats from tickets
$stats = [
    'tickets' => 0,
    'active' => 0
];

try {
    $tickets = json_decode(file_get_contents('tickets.json'), true) ?? [];
    $userTickets = array_filter($tickets, function($ticket) {
        return isset($ticket['user']) && $ticket['user'] === $_SESSION['user']['username'];
    });
    
    $stats['tickets'] = count($userTickets);
    $stats['active'] = count(array_filter($userTickets, function($ticket) {
        return ($ticket['status'] ?? '') === 'active';
    }));
} catch (Exception $e) {
    // Ignore errors for stats
}

echo json_encode([
    'success' => true,
    'user' => $_SESSION['user'],
    'stats' => $stats
]);
?>