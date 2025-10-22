<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: POST, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

function json_read($file, $fallback = []) {
    if (!file_exists($file)) return $fallback;
    $raw = file_get_contents($file);
    if ($raw === false || $raw === '') return $fallback;
    $data = json_decode($raw, true);
    return is_array($data) ? $data : $fallback;
}

function json_write($file, $data) {
    $tmp = $file . '.tmp';
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if (file_put_contents($tmp, $json) === false) return false;
    return rename($tmp, $file);
}

function sendAccountCreatedEmail($email, $name, $username) {
    $emailData = [
        'email' => $email,
        'name' => $name,
        'username' => $username,
        'type' => 'account_created'
    ];
    
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => 'http://' . $_SERVER['HTTP_HOST'] . '/send_thankyou.php',
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($emailData),
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10
    ]);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    return $httpCode === 200;
}

$input = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    echo json_encode(['success' => false, 'message' => 'Invalid input']);
    exit;
}

$username = trim($input['username'] ?? '');
$email = trim($input['email'] ?? '');
$password = $input['password'] ?? '';
$whatsapp = trim($input['whatsapp'] ?? '');
$nickname = trim($input['nickname'] ?? '');

// Validation
if (empty($username) || empty($email) || empty($password) || empty($whatsapp)) {
    echo json_encode(['success' => false, 'message' => 'All fields except nickname are required']);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'message' => 'Invalid email format']);
    exit;
}

if (strlen($password) < 6) {
    echo json_encode(['success' => false, 'message' => 'Password must be at least 6 characters']);
    exit;
}

// Read existing accounts
$accounts = json_read('accounts.json');

// Check for duplicates
foreach ($accounts as $account) {
    if ($account['username'] === $username) {
        echo json_encode(['success' => false, 'message' => 'Username already exists']);
        exit;
    }
    if ($account['email'] === $email) {
        echo json_encode(['success' => false, 'message' => 'Email already registered']);
        exit;
    }
}

// Create new account
$newAccount = [
    'username' => $username,
    'email' => $email,
    'password' => password_hash($password, PASSWORD_DEFAULT),
    'whatsapp' => $whatsapp,
    'nickname' => $nickname,
    'created_at' => date('c'),
    'last_login' => null
];

$accounts[] = $newAccount;

if (json_write('accounts.json', $accounts)) {
    // Send welcome email
    $name = !empty($nickname) ? $nickname : $username;
    $emailSent = sendAccountCreatedEmail($email, $name, $username);
    
    $response = [
        'success' => true, 
        'message' => 'Account created successfully'
    ];
    
    if (!$emailSent) {
        $response['email_sent'] = false;
        $response['email_message'] = 'Account created but welcome email failed to send';
    } else {
        $response['email_sent'] = true;
        $response['email_message'] = 'Welcome email sent successfully';
    }
    
    echo json_encode($response);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to save account']);
}
?>