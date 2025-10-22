<?php
/**
 * Reserve/verify a payment ID before issuing a ticket.
 * Request (JSON): { "id": "12345678901", "service": "netflix" }
 * Response (success):
 *   { ok:true, status:"reserved", id:"...", service:"...", reserve_expiresAt:"ISO", reserve_ttl:600, code:"OK-RESERVED" }
 * Response (error):
 *   { ok:false, error:"Id already used", error_code:"ERR-001", code:409 }
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: POST, OPTIONS');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

/* ---------- config ---------- */
const RESERVE_TTL_SECONDS = 600; // 10 minutes

/* ---------- helpers ---------- */
function path_join($f){ return __DIR__ . DIRECTORY_SEPARATOR . $f; }
function now_iso(){ return gmdate('c'); }
function now_ts(){ return time(); }
function add_seconds_iso($s){ return gmdate('c', now_ts() + $s); }

function json_read($file, $fallback){
  $p = path_join($file);
  if(!file_exists($p)) return $fallback;
  $raw = @file_get_contents($p);
  if($raw === false || $raw === '') return $fallback;
  $j = json_decode($raw, true);
  return is_array($j) || is_object($j) ? $j : $fallback;
}
function json_write($file, $data){
  $p = path_join($file);
  $tmp = $p . '.tmp';
  $raw = json_encode($data, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);
  $fp = fopen($tmp, 'c+'); if(!$fp) return false;
  if(!flock($fp, LOCK_EX)) { fclose($fp); return false; }
  ftruncate($fp, 0); fwrite($fp, $raw); fflush($fp);
  flock($fp, LOCK_UN); fclose($fp);
  if(file_exists($p)) { @copy($p, $p.'.bak'); }
  return @rename($tmp, $p);
}

function ok($obj=[]){
  echo json_encode(array_merge(['ok'=>true], $obj), JSON_UNESCAPED_SLASHES);
  exit;
}
function err_code($error_code, $msg, $http_code=200, $app_code=null){
  // $app_code is a numeric-ish code if you want to keep parity with previous shape
  http_response_code(200); // keep 200 transport; expose semantic code in body
  $payload = ['ok'=>false, 'error'=>$msg, 'error_code'=>$error_code];
  if($app_code !== null){ $payload['code'] = $app_code; }
  echo json_encode($payload, JSON_UNESCAPED_SLASHES);
  exit;
}

/* IP Security Functions */
function get_client_ip() {
    if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
        return $_SERVER['HTTP_CLIENT_IP'];
    } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        return $_SERVER['HTTP_X_FORWARDED_FOR'];
    } else {
        return $_SERVER['REMOTE_ADDR'];
    }
}

function check_ip_limits() {
    $ip = get_client_ip();
    $attempts = json_read('attempts.json', []);
    $bans = json_read('bans.json', []);
    $now = time();
    
    // Check if IP is banned
    foreach ($bans as $ban) {
        if ($ban['type'] === 'ip' && $ban['value'] === $ip) {
            $until = strtotime($ban['until']);
            if ($until > $now) {
                $remaining = $until - $now;
                err_code('ERR-009', 'IP temporarily banned. Try again after ' . gmdate('H:i:s', $remaining), 429);
            }
        }
    }
    
    // Count recent attempts for this IP
    $recent_attempts = array_filter($attempts, function($a) use ($ip, $now) {
        return ($a['ip'] === $ip && ($now - strtotime($a['time'])) < 86400); // Last 24 hours
    });
    
    return count($recent_attempts);
}

function record_attempt($success = false, $meta = []) {
    $attempts = json_read('attempts.json', []);
    $attempts[] = [
        'ip' => get_client_ip(),
        'action' => 'check_id',
        'time' => now_iso(),
        'success' => $success,
        'meta' => $meta
    ];
    json_write('attempts.json', $attempts);
    
    // Check for too many failures and apply bans
    if (!$success) {
        $failures = array_filter($attempts, function($a) {
            return ($a['ip'] === get_client_ip() && 
                   $a['action'] === 'check_id' && 
                   !$a['success'] &&
                   (time() - strtotime($a['time'])) < 86400);
        });
        
        $bans = json_read('bans.json', []);
        $ip = get_client_ip();
        
        if (count($failures) >= 6) {
            // Ban for 1 hour
            $bans[] = [
                'type' => 'ip',
                'value' => $ip,
                'until' => gmdate('c', time() + 3600),
                'reason' => 'Too many failed check_id attempts (6+)'
            ];
            json_write('bans.json', $bans);
        } elseif (count($failures) >= 3) {
            // Ban for 15 minutes
            $bans[] = [
                'type' => 'ip',
                'value' => $ip,
                'until' => gmdate('c', time() + 900),
                'reason' => 'Multiple failed check_id attempts (3+)'
            ];
            json_write('bans.json', $bans);
        }
    }
}

/* Validate transaction ID format */
function validate_transaction_id($id) {
    // Check if ID starts with '03' (fake ID)
    if (substr($id, 0, 2) === '03') {
        return ['valid' => false, 'reason' => 'Fake ID detected (starts with 03)'];
    }
    
    // Check if ID is numeric
    if (!preg_match('/^\d+$/', $id)) {
        return ['valid' => false, 'reason' => 'ID must contain only numbers'];
    }
    
    // Check length
    $len = strlen($id);
    if ($len < 10 || $len > 12) {
        return ['valid' => false, 'reason' => 'ID must be between 10-12 digits'];
    }
    
    return ['valid' => true];
}

/* ---------- input ---------- */
$in = json_decode(file_get_contents('php://input') ?: '[]', true) ?? [];
$id      = trim($in['id']      ?? '');
$service = trim($in['service'] ?? ''); // keep optional; set to required if you want

if($id === '')              err_code('ERR-007', 'Id required', 400, 400);

// Validate transaction ID format
$id_validation = validate_transaction_id($id);
if (!$id_validation['valid']) {
    err_code('ERR-018', $id_validation['reason'], 400, 400);
}

/* ---------- IP Security Check ---------- */
$attempt_count = check_ip_limits();
if ($attempt_count >= 10) {
    err_code('ERR-009', 'Too many attempts. Try again later.', 429);
}

// If you want service to be required, uncomment the next line:
// if($service === '')         err_code('ERR-008', 'Service required', 400, 400);

/* ---------- optional: service existence check ---------- */
if($service !== ''){
  $services = json_read('services.json', []);
  $svc = null;
  foreach($services as $s){ if( ($s['key']??'') === $service ){ $svc = $s; break; } }
  if(!$svc){ err_code('ERR-004', 'Unknown service', 404, 404); }
}

/* ---------- read ids ---------- */
$ids = json_read('ids.json', []);
$entry = $ids[$id] ?? null;

/*
 * States we recognize:
 *   - used:     final, cannot be reused
 *   - reserved: temporary hold; has ts (created) and exp (expiry ts)
 */

$now = now_ts();

/* Block if used */
if( strtolower(strval($entry['status'] ?? '')) === 'used' ){
  record_attempt(false, ['id' => $id, 'reason' => 'already used']);
  err_code('ERR-001', 'Id already used', 409, 409);
}

/* If reserved and not expired, block */
if( strtolower(strval($entry['status'] ?? '')) === 'reserved' ){
  $exp = intval($entry['exp'] ?? 0);
  if($exp > $now){
    record_attempt(false, ['id' => $id, 'reason' => 'already reserved']);
    err_code('ERR-002', 'Id already reserved', 409, 409);
  }
  // expired reservation → fall through and rewrite reservation
}

/* ---------- reserve ---------- */
$expires_ts  = $now + RESERVE_TTL_SECONDS;
$ids[$id] = [
  'status' => 'reserved',
  'ts'     => now_iso(),     // reserved at (ISO)
  'exp'    => $expires_ts,   // epoch for quick checks
  'service'=> $service,      // optional metadata
];

if(!json_write('ids.json', $ids)){
  err_code('ERR-006', 'Failed to write reservation', 500, 500);
}

/* ---------- activity (optional) ---------- */
$activity = json_read('activity.json', []);
$activity[] = ['time'=>now_iso(), 'action'=>'reserve_id', 'meta'=>['id'=>$id, 'service'=>$service]];
json_write('activity.json', $activity);

/* ---------- success ---------- */
record_attempt(true, ['id' => $id, 'service' => $service]);
ok([
  'status'            => 'reserved',
  'id'                => $id,
  'service'           => $service,
  'reserve_expiresAt' => add_seconds_iso(RESERVE_TTL_SECONDS),
  'reserve_ttl'       => RESERVE_TTL_SECONDS,
  'code'              => 'OK-RESERVED',
  'attempts_remaining' => max(0, 10 - $attempt_count - 1)
]);
