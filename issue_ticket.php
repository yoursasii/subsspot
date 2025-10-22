<?php
/**
 * Issue Ticket (after successful local OCR + server ID reserve)
 * Input  (JSON): { "id":"12345678901", "service":"netflix", "email":"optional@x.com", "days":30 }
 * Output (JSON): { ok:true, ticket:"SUB-ABC123", expiresAt:"ISO8601" }
 *
 * Rules
 * - IDs starting with TESTID- simulate success but NEVER write to disk.
 * - Writes to tickets.json (array) and marks id as "used" in ids.json (map).
 * - Adds activity entry into activity.json.
 * - Stores captured email (if provided) as { email, email_status:"pending" } on the ticket.
 * - Custom validity days (default: 30).
 * - Requires the service key to exist in services.json (so admin controls the catalog).
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: POST, OPTIONS');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

/* ---------------- helpers ---------------- */
function path_join($f){ return __DIR__ . DIRECTORY_SEPARATOR . $f; }
function now_iso(){ return gmdate('c'); }
function add_days($d){ return gmdate('c', time() + $d*86400); }
function uid($len=6){ return strtoupper(substr(bin2hex(random_bytes(8)), 0, $len)); }
function ticket_new(){ return 'SUB-' . uid(6); }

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
function ok($obj=[]){ echo json_encode(array_merge(['ok'=>true], $obj), JSON_UNESCAPED_SLASHES); exit; }
function err($msg,$code=400){ http_response_code(200); echo json_encode(['ok'=>false,'error'=>$msg,'code'=>$code], JSON_UNESCAPED_SLASHES); exit; }

function activity_add($action, $ticket=null, $meta=[]){
  $rows = json_read('activity.json', []);
  $rows[] = ['time'=>now_iso(), 'action'=>$action, 'ticket'=>$ticket, 'meta'=>$meta];
  json_write('activity.json', $rows);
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
                err("IP temporarily banned. Try again after " . gmdate('H:i:s', $remaining), 429);
            }
        }
    }
    
    // Count recent ticket issues for this IP
    $recent_issues = array_filter($attempts, function($a) use ($ip, $now) {
        return ($a['ip'] === $ip && 
                $a['action'] === 'issue_ticket' && 
                ($now - strtotime($a['time'])) < 86400); // Last 24 hours
    });
    
    if (count($recent_issues) >= 4) {
        // Ban for 20 hours if 4+ tickets issued in 24 hours
        $bans = json_read('bans.json', []);
        $bans[] = [
            'type' => 'ip',
            'value' => $ip,
            'until' => gmdate('c', time() + 72000), // 20 hours
            'reason' => 'Too many tickets issued (4+) in 24 hours'
        ];
        json_write('bans.json', $bans);
        err('Too many tickets issued. IP banned for 20 hours.', 429);
    }
    
    return count($recent_issues);
}

function record_attempt($success = false, $meta = []) {
    $attempts = json_read('attempts.json', []);
    $attempts[] = [
        'ip' => get_client_ip(),
        'action' => 'issue_ticket',
        'time' => now_iso(),
        'success' => $success,
        'meta' => $meta
    ];
    json_write('attempts.json', $attempts);
}

/* ---------------- read input ---------------- */
$in = json_decode(file_get_contents('php://input') ?: '[]', true) ?? [];
$id      = trim($in['id']      ?? '');
$service = trim($in['service'] ?? '');
$email   = trim($in['email']   ?? '');
$days    = intval($in['days']  ?? 30); // Custom days with default 30

/* ---------------- check login ---------------- */
session_start();
if (!isset($_SESSION['user'])) {
    err('You must be logged in to issue tickets', 401);
}
$current_username = $_SESSION['user']['username'];

/* ---------------- validate ---------------- */
if($service === '') err('service required');
if($id === '')      err('id required');

// Check IP limits
$ticket_count = check_ip_limits();

$is_test = (stripos($id, 'TESTID-') === 0);

// service must exist
$services = json_read('services.json', []);
$svc = null;
foreach($services as $s){ if( ($s['key']??'') === $service ){ $svc = $s; break; } }
if(!$svc){ err('unknown service'); }

/* ---------------- test path ---------------- */
if($is_test){
  $ticket = 'TEST-' . uid(6);
  $expires = add_days($days);
  activity_add('issue_test', $ticket, ['service'=>$service, 'id'=>$id, 'days'=>$days]);
  ok(['ticket'=>$ticket, 'expiresAt'=>$expires, 'test'=>true]);
}

/* ---------------- normal flow ---------------- */
$ids = json_read('ids.json', []);
$state = strtolower(strval($ids[$id]['status'] ?? ''));

// Block reused IDs
if($state === 'used'){
  err('payment id already used', 409);
}

/* Ensure tickets.json array exists */
$tickets = json_read('tickets.json', []);

/* Unique ticket generator */
$ticket = ticket_new();
$exists = function($code) use ($tickets){ foreach($tickets as $t){ if(($t['ticket']??'') === $code) return true; } return false; };
$spin=0;
while($exists($ticket) && $spin<5){ $ticket = ticket_new(); $spin++; }

/* Compose ticket row */
$row = [
  'ticket'    => $ticket,
  'service'   => $service,
  'status'    => 'active',
  'createdAt' => now_iso(),
  'expiresAt' => add_days($days),
  'id'        => $id, // store payment/txn id for audit
  'username'  => $current_username, // Add this line to store who created the ticket
];
if($email !== ''){
  $row['email'] = $email;
  $row['email_status'] = 'pending';
}

/* Auto-assign pool credential (round-robin with capacity <=1) */
if(($svc['mode'] ?? 'pool') === 'pool'){
  $credsMap = json_read('creds.json', []);
  $pool = $credsMap[$service]['pool'] ?? [];
  if(is_array($pool) && count($pool) > 0){
    // count current active assignments per cred key for this service
    $counts = [];
    foreach($tickets as $t){
      if(($t['service']??'') !== $service) continue;
      if(($t['status']??'') !== 'active') continue;
      if(isset($t['assigned']['key'])){
        $k = $t['assigned']['key'];
        $counts[$k] = ($counts[$k] ?? 0) + 1;
      }
    }
    // choose cred with smallest count (<1 preferred)
    $bestI = -1; $bestK = null; $bestCnt = PHP_INT_MAX;
    // first pass: only consider <1
    foreach($pool as $i=>$c){
      $k = $c['key'] ?? ($c['username'] ?? ('idx-'.$i));
      $cnt = $counts[$k] ?? 0;
      if($cnt < 1 && $cnt < $bestCnt){
        $bestCnt = $cnt; $bestI = $i; $bestK = $k;
      }
    }
    // if all at capacity, pick the minimal anyway (graceful degrade)
    if($bestI < 0){
      foreach($pool as $i=>$c){
        $k = $c['key'] ?? ($c['username'] ?? ('idx-'.$i));
        $cnt = $counts[$k] ?? 0;
        if($cnt < $bestCnt){ $bestCnt = $cnt; $bestI = $i; $bestK = $k; }
      }
    }
    if($bestI >= 0){
      $row['assigned'] = ['key'=>$bestK, 'i'=>$bestI];
    }
  }
}
/* Persist */
$tickets[] = $row;
if(!json_write('tickets.json', $tickets)) err('write tickets failed', 500);

/* Update id as used */
$ids[$id] = ['status'=>'used', 'ts'=>now_iso()];
if(!json_write('ids.json', $ids)) err('write ids failed', 500);

/* Add to contacts if email provided */
if($email !== ''){
  $contacts = json_read('contacts.json', []);
  $contacts[] = [
    'ticket' => $ticket,
    'email' => $email,
    'status' => 'pending',
    'createdAt' => now_iso()
  ];
  json_write('contacts.json', $contacts);
}

/* Activity */
activity_add('issue', $ticket, ['service'=>$service, 'id'=>$id, 'email'=>($email!==''?'set':''), 'days'=>$days]);

/* Record attempt */
record_attempt(true, ['ticket' => $ticket, 'service' => $service, 'days' => $days]);

/* Done */
ok([
  'ticket'=>$ticket, 
  'expiresAt'=>$row['expiresAt'],
  'tickets_remaining' => max(0, 4 - $ticket_count - 1)
]);