<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: GET, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

session_start();

// Check if user is logged in (optional - remove if you want public access)
if (!isset($_SESSION['user'])) {
    echo json_encode(['success' => false, 'message' => 'Not logged in']);
    exit;
}

try {
    // Read payment methods from JSON file
    $paymentMethodsFile = 'payment_methods.json';
    
    if (!file_exists($paymentMethodsFile)) {
        // Create default payment methods if file doesn't exist
        $defaultMethods = [
            [
                'id' => 'abl',
                'bank_name' => 'Habib sBank Limited (HBL)',
                'account_holder' => 'Rozina Kiyani',
                'account_number' => '0152jynygn84-01',
                'iban' => 'PK00HABB0001527901678401',
                'type' => 'Current Account',
                'branch' => 'Main Branch, Karachi',
                'routing_code' => 'HABBPKKA',
                'swift_code' => 'HABBPKKA',
                'notes' => '24/7 transfers accepted. Include transaction ID in remarks. Processing time: 2-15 minutes.',
                'qr_code' => 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMjAwIiBoZWlnaHQ9IjIwMCIgdmlld0JveD0iMCAwIDIwMCAyMDAiIGZpbGw9Im5vbmUiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+PHJlY3Qgd2lkdGg9IjIwMCIgaGVpZ2h0PSIyMDAiIGZpbGw9IiNmZmYiLz48dGV4dCB4PSIxMDAiIHk9IjEwMCIgZm9udC1mYW1pbHk9IkFyaWFsIiBmb250LXNpemU9IjEyIiB0ZXh0LWFuY2hvcj0ibWlkZGxlIiBmaWxsPSIjMDAwIj5IQkwgQmFuayBRUiBDb2RlPC90ZXh0Pjwvc3ZnPg==',
                'logo_color' => '#3b82f6',
                'is_active' => true,
                'created_at' => date('c'),
                'updated_at' => date('c')
            ],
            [
                'id' => 'ubl',
                'bank_name' => 'Unitebtbfb nk Limited (UBL)',
                'account_holder' => 'Rbbtbf iyani',
                'account_number' => '1234ngng-9012-34',
                'iban' => 'PK00UNIL000ngyngn7890123',
                'type' => 'Savings Account',
                'branch' => 'Gulshan Branch, Lahore',
                'routing_code' => 'UNILPKLA',
                'swift_code' => 'UNILPKKA',
                'notes' => 'Fast processing. Transaction ID mandatory. Include purpose as "Wallet Recharge".',
                'qr_code' => 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMjAwIiBoZWlnaHQ9IjIwMCIgdmlld0JveD0iMCAwIDIwMCAyMDAiIGZpbGw9Im5vbmUiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+PHJlY3Qgd2lkdGg9IjIwMCIgaGVpZ2h0PSIyMDAiIGZpbGw9IiNmZmYiLz48dGV4dCB4PSIxMDAiIHk9IjEwMCIgZm9udC1mYW1pbHk9IkFyaWFsIiBmb250LXNpemU9IjEyIiB0ZXh0LWFuY2hvcj0ibWlkZGxlIiBmaWxsPSIjMDAwIj5VQkwgQmFuayBRUiBDb2RlPC90ZXh0Pjwvc3ZnPg==',
                'logo_color' => '#8b5cf6',
                'is_active' => true,
                'created_at' => date('c'),
                'updated_at' => date('c')
            ],
            [
                'id' => 'mcb',
                'bank_name' => 'MCB Bank 1 Limited',
                'account_holder' => 'Rozina Kiyani',
                'account_number' => '0000000000',
                'iban' => 'PK00MCBL0005678901234567',
                'type' => 'Current Account',
                'branch' => 'Blue Area, Islamabad',
                'routing_code' => 'MCBLPKIS',
                'swift_code' => 'MCBLPKKA',
                'notes' => 'Instant transfers preferred. Include purpose. Minimum transfer: PKR 100.',
                'qr_code' => 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMjAwIiBoZWlnaHQ9IjIwMCIgdmlld0JveD0iMCAwIDIwMCAyMDAiIGZpbGw9Im5vbmUiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+PHJlY3Qgd2lkdGg9IjIwMCIgaGVpZ2h0PSIyMDAiIGZpbGw9IiNmZmYiLz48dGV4dCB4PSIxMDAiIHk9IjEwMCIgZm9udC1mYW1pbHk9IkFyaWFsIiBmb250LXNpemU9IjEyIiB0ZXh0LWFuY2hvcj0ibWlkZGxlIiBmaWxsPSIjMDAwIj5NQ0IgQmFuayBRUiBDb2RlPC90ZXh0Pjwvc3ZnPg==',
                'logo_color' => '#ef4444',
                'is_active' => true,
                'created_at' => date('c'),
                'updated_at' => date('c')
            ]
        ];
        
        if (!file_put_contents($paymentMethodsFile, json_encode($defaultMethods, JSON_PRETTY_PRINT))) {
            throw new Exception('Failed to create payment methods file');
        }
        
        $paymentMethods = $defaultMethods;
    } else {
        $paymentMethods = json_decode(file_get_contents($paymentMethodsFile), true);
        
        if ($paymentMethods === null) {
            throw new Exception('Invalid payment methods data');
        }
        
        // Filter only active methods
        $paymentMethods = array_filter($paymentMethods, function($method) {
            return ($method['is_active'] ?? true) === true;
        });
        
        // Reset array keys
        $paymentMethods = array_values($paymentMethods);
    }
    
    echo json_encode([
        'success' => true,
        'payment_methods' => $paymentMethods,
        'count' => count($paymentMethods)
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Failed to load payment methods: ' . $e->getMessage()
    ]);
}
?>