<?php
/**
 * Set contact email for a ticket
 * Input (JSON): { "ticket": "SUB-ABC123", "email": "user@example.com" }
 * Output (JSON): { ok:true, message:"Email saved" } or { ok:false, error:"Error message" }
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: POST, OPTIONS');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

/* ---------- helpers ---------- */
function path_join($f){ return __DIR__ . DIRECTORY_SEPARATOR . $f; }
function now_iso(){ return gmdate('c'); }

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
function err($msg,$code=400){ http_response_code(200); echo json_encode(['ok'=>false,'error'=>$msg,'code'=>$code], JSON_UNESCAPED_SLASHES); exit; }

/* ---------- input ---------- */
$in = json_decode(file_get_contents('php://input') ?: '[]', true) ?? [];
$ticket = strtoupper(trim($in['ticket'] ?? ''));
$email  = trim($in['email'] ?? '');

if($ticket === '') err('Ticket required');
if($email === '')  err('Email required');
if(!filter_var($email, FILTER_VALIDATE_EMAIL)) err('Invalid email format');

/* ---------- find ticket ---------- */
$tickets = json_read('tickets.json', []);
$found = false;

foreach($tickets as &$t){
  if(strtoupper($t['ticket'] ?? '') === $ticket){
    $t['email'] = $email;
    $t['email_status'] = 'pending';
    $found = true;
    break;
  }
}

if(!$found) err('Ticket not found', 404);

/* ---------- update contacts ---------- */
$contacts = json_read('contacts.json', []);
$contactFound = false;

foreach($contacts as &$c){
  if(strtoupper($c['ticket'] ?? '') === $ticket){
    $c['email'] = $email;
    $c['status'] = 'pending';
    $c['updatedAt'] = now_iso();
    $contactFound = true;
    break;
  }
}

if(!$contactFound){
  $contacts[] = [
    'ticket' => $ticket,
    'email' => $email,
    'status' => 'pending',
    'createdAt' => now_iso()
  ];
}

/* ---------- persist ---------- */
if(!json_write('tickets.json', $tickets)) err('Failed to update tickets', 500);
if(!json_write('contacts.json', $contacts)) err('Failed to update contacts', 500);

/* ---------- success ---------- */
ok(['message' => 'Email saved successfully']);