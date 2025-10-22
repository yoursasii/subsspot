<?php
/**
 * Redeem a ticket → return credentials / status
 * Input : { "ticket":"SUB-XXXXXX" }
 * Output: {
 *   ok:true,
 *   service:"netflix", service_label:"Netflix Premium",
 *   expiresAt:"ISO",
 *   daysLeft: 17,
 *   delivery_mode:"pool"|"shared"|"email",
 *   require_email:true|false,
 *   email:"user@x.com", email_status:"pending"|"verified",
 *   creds:{ ... }                    // for pool/shared modes
 * }
 *
 * If banned, returns:
 *   { ok:true, banned:true, ban_until:"ISO", reason:"..." }
 *
 * Notes:
 * - Tickets status: active|expired|void
 * - Pool creds auto-assign fair (least-used; capacity <=1)
 */

header('Content-Type: application/json; charset=utf-8');

/* ------------- anti-abuse config ------------- */
if (!defined('BAN_DISTINCT_TICKETS'))     define('BAN_DISTINCT_TICKETS', 4);      // ban after 4 different tickets in window
if (!defined('BAN_WINDOW_SECONDS'))       define('BAN_WINDOW_SECONDS', 86400);    // look at last 24h
if (!defined('BAN_DURATION_SECONDS'))     define('BAN_DURATION_SECONDS', 3600);   // ban length = 1 hour

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: POST, OPTIONS');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

/* ------------- helpers ------------- */
function path_join($f){ return __DIR__ . DIRECTORY_SEPARATOR . $f; }
function now_iso(){ return gmdate('c'); }
function ok($data){ echo json_encode(array_merge(['ok'=>true], $data), JSON_UNESCAPED_SLASHES); exit; }
function err($msg, $code=400){ http_response_code(200); echo json_encode(['ok'=>false,'error'=>$msg,'code'=>$code], JSON_UNESCAPED_SLASHES); exit; }

function json_read($file, $fallback){
  $p = path_join($file);
  if(!file_exists($p)) return $fallback;
  $txt = @file_get_contents($p);
  if($txt === false || $txt === '') return $fallback;
  $j = json_decode($txt, true);
  return is_array($j) || is_object($j) ? $j : $fallback;
}
function json_write($file, $data){
  $p = path_join($file);
  $tmp = $p.'.tmp';
  $raw = json_encode($data, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);
  $fp = fopen($tmp, 'c+'); if(!$fp) return false;
  if(!flock($fp, LOCK_EX)) { fclose($fp); return false; }
  ftruncate($fp, 0); fwrite($fp, $raw); fflush($fp);
  flock($fp, LOCK_UN); fclose($fp);
  if(file_exists($p)) { @copy($p, $p.'.bak'); }
  return @rename($tmp, $p);
}
function days_left($iso){
  $ts = strtotime($iso ?: '');
  if(!$ts) return 0;
  $diff = $ts - time();
  return max(0, (int)floor($diff/86400));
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

/* ------------- Email Notification Function ------------- */
function send_ticket_redeemed_email($ticket_data, $service_data, $user_data, $redeem_email = null) {
    // Determine which email to use (priority: redeem_email > ticket email > account email)
    $email_to = $redeem_email;
    if (empty($email_to) && isset($ticket_data['email']) && !empty($ticket_data['email'])) {
        $email_to = $ticket_data['email'];
    }
    if (empty($email_to) && isset($user_data['email']) && !empty($user_data['email'])) {
        $email_to = $user_data['email'];
    }
    
    if (empty($email_to)) {
        error_log("No email available for ticket redemption notification - Ticket: " . ($ticket_data['ticket'] ?? 'Unknown'));
        return false;
    }
    
    $ticket_code = $ticket_data['ticket'] ?? 'Unknown';
    $service_name = $service_data['label'] ?? ($service_data['key'] ?? 'Unknown Service');
    $username = $user_data['username'] ?? 'Unknown User';
    $expires_at = $ticket_data['expiresAt'] ?? '';
    $days_left = days_left($expires_at);
    
    $subject = "🎉 Ticket Redeemed: {$ticket_code} for {$service_name}";
    
    $message = "
<html>
<head>
    <style>
        body { font-family: Arial, sans-serif; background: #f6f6f6; padding: 20px; }
        .container { max-width: 600px; margin: 0 auto; background: white; border-radius: 10px; padding: 30px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 20px; border-radius: 10px 10px 0 0; text-align: center; }
        .content { padding: 20px; }
        .ticket-info { background: #f8f9fa; border-left: 4px solid #667eea; padding: 15px; margin: 15px 0; border-radius: 5px; }
        .footer { text-align: center; margin-top: 20px; padding-top: 20px; border-top: 1px solid #eee; color: #666; font-size: 12px; }
        .badge { display: inline-block; background: #28a745; color: white; padding: 5px 10px; border-radius: 15px; font-size: 12px; font-weight: bold; }
    </style>
</head>
<body>
    <div class='container'>
        <div class='header'>
            <h1>🎉 Ticket Successfully Redeemed!</h1>
        </div>
        <div class='content'>
            <p>Hello <strong>{$username}</strong>,</p>
            <p>Your ticket has been successfully redeemed! Here are the details:</p>
            
            <div class='ticket-info'>
                <h3>📋 Redemption Details</h3>
                <p><strong>Ticket Code:</strong> {$ticket_code}</p>
                <p><strong>Service:</strong> {$service_name}</p>
                <p><strong>Redeemed By:</strong> {$username}</p>
                <p><strong>Expires:</strong> " . ($expires_at ? date('F j, Y', strtotime($expires_at)) : 'Not specified') . "</p>
                <p><strong>Days Remaining:</strong> <span class='badge'>{$days_left} days</span></p>
                <p><strong>Redeemed On:</strong> " . date('F j, Y \a\t g:i A') . "</p>
            </div>
            
            <p>If you have any questions or need support, please don't hesitate to contact us.</p>
            
            <p>Best regards,<br>Your Service Team</p>
        </div>
        <div class='footer'>
            <p>This is an automated notification. Please do not reply to this email.</p>
        </div>
    </div>
</body>
</html>
";
    
    $headers = "MIME-Version: 1.0" . "\r\n";
    $headers .= "Content-type: text/html; charset=utf-8" . "\r\n";
    $headers .= "From: \"Ticket Redemption System\" <noreply@" . $_SERVER['HTTP_HOST'] . ">" . "\r\n";
    $headers .= "Reply-To: noreply@" . $_SERVER['HTTP_HOST'] . "\r\n";
    $headers .= "X-Mailer: PHP/" . phpversion();
    
    $sent = mail($email_to, $subject, $message, $headers);
    
    if ($sent) {
        error_log("Ticket redemption email sent successfully to: {$email_to} - Ticket: {$ticket_code}");
    } else {
        error_log("Failed to send ticket redemption email to: {$email_to} - Ticket: {$ticket_code}");
    }
    
    return $sent;
}

/* ------------- helpers: add an IP ban ------------- */
function add_ip_ban($ip, $seconds, $reason='Abuse') {
  $bans = json_read('bans.json', []);
  $until = gmdate('c', time() + max(60, (int)$seconds));
  // If an active ban already exists, extend to the later end time
  $updated = false;
  foreach ($bans as &$b) {
    if (($b['type'] ?? '') === 'ip' && ($b['value'] ?? '') === $ip) {
      $currentUntil = strtotime($b['until'] ?? '') ?: 0;
      $newUntil = strtotime($until);
      if ($newUntil > $currentUntil) {
        $b['until'] = $until;
      }
      $b['reason'] = $reason;
      $updated = true;
      break;
    }
  }
  unset($b);
  if (!$updated) {
    $bans[] = ['type'=>'ip','value'=>$ip,'until'=>$until,'reason'=>$reason];
  }
  json_write('bans.json', $bans);
  return $until;
}
function check_ip_limits() {
    $ip = get_client_ip();
    $attempts = json_read('attempts.json', []);
    $bans = json_read('bans.json', []);
    $now = time();

    // If IP already banned and still active → error
    foreach ($bans as $ban) {
        if (($ban['type'] ?? '') === 'ip' && ($ban['value'] ?? '') === $ip) {
            $until = strtotime($ban['until'] ?? '');
            if ($until && $until > $now) {
                $remaining = $until - $now;
                err("IP temporarily banned. Try again after " . gmdate('H:i:s', $remaining), 429);
            }
        }
    }

    // Collect recent attempts (within window) for this IP
    $recent = array_filter($attempts, function($a) use ($ip, $now) {
        $okIp = ($a['ip'] ?? '') === $ip;
        $okAction = ($a['action'] ?? '') === 'redeem_ticket';
        $t = strtotime($a['time'] ?? '') ?: 0;
        return $okIp && $okAction && ($now - $t) < BAN_WINDOW_SECONDS;
    });

    // Count DISTINCT tickets only (same ticket retried doesn't add)
    $distinct = [];
    foreach ($recent as $a) {
        $tix = strtoupper(trim($a['meta']['ticket'] ?? ''));
        if ($tix !== '') { $distinct[$tix] = true; }
    }
    $distinct_count = count($distinct);

    // If threshold reached/exceeded → add/extend ban and error
    if ($distinct_count >= BAN_DISTINCT_TICKETS) {
        $untilIso = add_ip_ban($ip, BAN_DURATION_SECONDS, BAN_DISTINCT_TICKETS . " different tickets in last " . (BAN_WINDOW_SECONDS/3600) . "h");
        $remaining = strtotime($untilIso) - time();
        err("Too many different tickets tried. You are temporarily banned. Try again after " . gmdate('H:i:s', $remaining), 429);
    }

    return $distinct_count;
}


function record_redeem_attempt($success = false, $meta = []) {
    $attempts = json_read('attempts.json', []);
    $attempts[] = [
        'ip' => get_client_ip(),
        'action' => 'redeem_ticket',
        'time' => now_iso(),
        'success' => $success,
        'meta' => $meta
    ];
    json_write('attempts.json', $attempts);
}

/* ------------- input ------------- */
$in = json_decode(file_get_contents('php://input') ?: '[]', true) ?? [];
$ticket = strtoupper(trim($in['ticket'] ?? ''));
if($ticket === '') err('ticket required');

/* ------------- check login ------------- */
session_start();
if (!isset($_SESSION['user'])) {
    err('You must be logged in to redeem tickets', 401);
}
$current_username = $_SESSION['user']['username'];

/* ------------- IP Security Check ------------- */
$redeem_count = check_ip_limits();
if ($redeem_count >= 4) {
    err('Too many redemption attempts. Try again later.', 429);
}

/* ------------- data ------------- */
$tickets  = json_read('tickets.json', []);
$services = json_read('services.json', []);
$credsMap = json_read('creds.json',   []);
$bans     = json_read('bans.json',    []);
$accounts = json_read('accounts.json', []);

/* ------------- find ticket ------------- */
$T = null;
foreach($tickets as $t){ if(strtoupper($t['ticket'] ?? '') === $ticket){ $T = $t; break; } }
if(!$T) {
    record_redeem_attempt(false, ['ticket' => $ticket, 'reason' => 'invalid ticket']);
    err('invalid ticket', 404);
}


/* ------------- check ticket ownership ------------- */
if (!isset($T['username']) || $T['username'] !== $current_username) {
    $ticket_owner = $T['username'] ?? 'Unknown';
    record_redeem_attempt(false, [
        'ticket' => $ticket, 
        'reason' => 'ownership mismatch', 
        'current_user' => $current_username,
        'ticket_owner' => $ticket_owner
    ]);
    err("This ticket was issued for account: $ticket_owner. You are logged in as: $current_username", 403);
}

$svcKey = $T['service'] ?? '';
$svcKey = is_string($svcKey) ? trim($svcKey) : '';
if($svcKey === '') err('ticket missing service', 500);

/* ------------- ban check ------------- */
$ban = null;
foreach($bans as $b){
  $type  = $b['type']  ?? '';
  $value = $b['value'] ?? '';
  $until = $b['until'] ?? '';
  $tUntil = strtotime($until ?: '');
  if(!$tUntil || $tUntil <= time()) continue;
  if($type === 'global'){ $ban = $b; break; }
  if($type === 'ticket'  && strtoupper($value) === $ticket){ $ban = $b; break; }
  if($type === 'service' && $value === $svcKey){ $ban = $b; break; }
  if($type === 'ip' && $value === get_client_ip()){ $ban = $b; break; }
}
if($ban){
  ok(['banned'=>true, 'ban_until'=>$ban['until'] ?? '', 'reason'=>$ban['reason'] ?? 'Banned']);
}

/* ------------- service meta ------------- */
$S=null; foreach($services as $s){ if(($s['key']??'')===$svcKey){ $S=$s; break; } }
$label = $S['label'] ?? $svcKey;

/* ------------- base output ------------- */
$out = [
  'ok' => true,
  'service' => $svcKey,
  'service_label' => $label,
  'expiresAt' => $T['expiresAt'] ?? '',
  'daysLeft' => days_left($T['expiresAt'] ?? ''),
  'delivery_mode' => $S['mode'] ?? 'pool',
  'require_email' => (bool)($S['email_capture'] ?? false),
  'redeems_remaining' => max(0, 4 - $redeem_count - 1)
];
if(isset($T['email'])){ $out['email'] = $T['email']; $out['email_status'] = $T['email_status'] ?? 'pending'; }

$status = $T['status'] ?? 'active';
// Check if ticket is expired based on expiration date
$isExpired = $out['daysLeft'] <= 0;
if($status !== 'active' || $isExpired){
    // Update status to expired if it's still marked as active but has expired
    $effectiveStatus = $isExpired ? 'expired' : $status;
    record_redeem_attempt(false, ['ticket' => $ticket, 'reason' => 'inactive status: ' . $effectiveStatus]);
    ok($out + ['status' => $effectiveStatus]); 
}

/* ------------- mode handling ------------- */
$mode = $S['mode'] ?? 'pool';

if($mode === 'shared'){
  $out['creds'] = (object)($credsMap[$svcKey]['shared'] ?? []);

}elseif($mode === 'email'){
  // nothing to attach; client should look at email_status

}else{ // pool
  $pool = $credsMap[$svcKey]['pool'] ?? [];
  $chosen = null;

  // Honor explicit admin assignment if present
  if(isset($T['assigned'])){
    $ass = $T['assigned'];
    foreach($pool as $i=>$c){
      if( (isset($ass['i']) && $ass['i']===$i) ||
          (isset($ass['key']) && ($c['key']??'')===$ass['key']) ||
          (isset($ass['username']) && ($c['username']??'')===$ass['username']) ){
        $chosen = $c; break;
      }
    }
  }

  // Auto-assign fairly if not assigned yet
  if(!$chosen){
    // compute counts across tickets for THIS service
    $counts = [];
    foreach($tickets as $tt){
      if( ($tt['service'] ?? '') !== $svcKey ) continue;
      if( ($tt['status']  ?? '') !== 'active' ) continue;
      if(isset($tt['assigned']['key'])){
        $k = $tt['assigned']['key'];
        $counts[$k] = ($counts[$k] ?? 0) + 1;
      }
    }

    // pick least-used cred, preferring capacity < 1 (unique)
    $bestI = -1; $bestK = null; $bestCnt = PHP_INT_MAX;
    // pass 1: only consider creds with count < 1
    foreach($pool as $i=>$c){
      $k = $c['key'] ?? ($c['username'] ?? ('idx-'.$i));
      $cnt = $counts[$k] ?? 0;
      if($cnt < 1 && $cnt < $bestCnt){ $bestCnt = $cnt; $bestI = $i; $bestK = $k; }
    }
    // pass 2: if all at capacity, still take minimal (graceful)
    if($bestI < 0){
      foreach($pool as $i=>$c){
        $k = $c['key'] ?? ($c['username'] ?? ('idx-'.$i));
        $cnt = $counts[$k] ?? 0;
        if($cnt < $bestCnt){ $bestCnt = $cnt; $bestI = $i; $bestK = $k; }
      }
    }
    if($bestI >= 0){
      $chosen = $pool[$bestI];
      // persist assignment to the specific ticket
      foreach($tickets as &$tt){
        if( ($tt['ticket'] ?? '') === $ticket ){
          $tt['assigned'] = ['key'=>$bestK, 'i'=>$bestI];
          break;
        }
      }
      unset($tt);
      json_write('tickets.json', $tickets);
    }
  }

  if($chosen){ $out['creds'] = $chosen; }
}

/* ------------- SEND EMAIL NOTIFICATION ------------- */
try {
    // Get user data from accounts
    $user_data = null;
    foreach ($accounts as $acc) {
        if (($acc['username'] ?? '') === $current_username) {
            $user_data = $acc;
            break;
        }
    }
    
    if ($user_data) {
        // Get optional email from request (if user provided one in placeholder)
        $redeem_email = $in['redeem_email'] ?? null;
        
        // Send email notification
        send_ticket_redeemed_email($T, $S ?? ['key' => $svcKey, 'label' => $label], $user_data, $redeem_email);
    }
} catch (Exception $e) {
    // Log error but don't interrupt the redemption flow
    error_log("Email notification failed for ticket {$ticket}: " . $e->getMessage());
}

/* ------------- record successful redeem ------------- */
record_redeem_attempt(true, ['ticket' => $ticket, 'service' => $svcKey]);

/* ------------- done ------------- */
echo json_encode($out, JSON_UNESCAPED_SLASHES);