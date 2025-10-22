<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: POST, PUT, DELETE, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

session_start();

// Check admin privileges (you might want to add proper admin authentication)
if (!isset($_SESSION['user']) || ($_SESSION['user']['role'] ?? 'user') !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Admin access required']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$action = $input['action'] ?? '';

try {
    $paymentMethodsFile = 'payment_methods.json';
    
    switch ($action) {
        case 'create':
            $newMethod = $input['method'] ?? [];
            
            if (empty($newMethod)) {
                throw new Exception('Method data is required');
            }
            
            // Generate ID if not provided
            if (empty($newMethod['id'])) {
                $newMethod['id'] = strtolower(substr($newMethod['bank_name'], 0, 3)) . '_' . uniqid();
            }
            
            $newMethod['created_at'] = date('c');
            $newMethod['updated_at'] = date('c');
            $newMethod['is_active'] = $newMethod['is_active'] ?? true;
            
            $paymentMethods = file_exists($paymentMethodsFile) ? 
                json_decode(file_get_contents($paymentMethodsFile), true) : [];
            
            $paymentMethods[] = $newMethod;
            
            if (!file_put_contents($paymentMethodsFile, json_encode($paymentMethods, JSON_PRETTY_PRINT))) {
                throw new Exception('Failed to save payment method');
            }
            
            echo json_encode(['success' => true, 'method' => $newMethod]);
            break;
            
        case 'update':
            $methodId = $input['id'] ?? '';
            $updatedMethod = $input['method'] ?? [];
            
            if (empty($methodId)) {
                throw new Exception('Method ID is required');
            }
            
            $paymentMethods = file_exists($paymentMethodsFile) ? 
                json_decode(file_get_contents($paymentMethodsFile), true) : [];
            
            $found = false;
            foreach ($paymentMethods as &$method) {
                if ($method['id'] === $methodId) {
                    $method = array_merge($method, $updatedMethod);
                    $method['updated_at'] = date('c');
                    $found = true;
                    break;
                }
            }
            
            if (!$found) {
                throw new Exception('Payment method not found');
            }
            
            if (!file_put_contents($paymentMethodsFile, json_encode($paymentMethods, JSON_PRETTY_PRINT))) {
                throw new Exception('Failed to update payment method');
            }
            
            echo json_encode(['success' => true, 'method' => $updatedMethod]);
            break;
            
        case 'delete':
            $methodId = $input['id'] ?? '';
            
            if (empty($methodId)) {
                throw new Exception('Method ID is required');
            }
            
            $paymentMethods = file_exists($paymentMethodsFile) ? 
                json_decode(file_get_contents($paymentMethodsFile), true) : [];
            
            $paymentMethods = array_filter($paymentMethods, function($method) use ($methodId) {
                return $method['id'] !== $methodId;
            });
            
            // Reset array keys
            $paymentMethods = array_values($paymentMethods);
            
            if (!file_put_contents($paymentMethodsFile, json_encode($paymentMethods, JSON_PRETTY_PRINT))) {
                throw new Exception('Failed to delete payment method');
            }
            
            echo json_encode(['success' => true]);
            break;
            
        default:
            throw new Exception('Invalid action');
    }
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Operation failed: ' . $e->getMessage()
    ]);
}
?>