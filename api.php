<?php
      
/**
      
 * VVIP Control API (single-file)
      
 * - Flat JSON storage (same directory)
      
 * - All admin controls used by hero.html
      
 * - Minimal auth gate via passphrase token
      
 *
      
 * NOTE:
      
 *  - Keep this file in the same folder as your HTML + JSON files.
      
 *  - Edit PASS_PHRASE below.
      
 */
      

      
header('Content-Type: application/json; charset=utf-8');
      
// Basic CORS (optional, you can restrict to your domain)
      
header('Access-Control-Allow-Origin: *');
      
header('Access-Control-Allow-Headers: Content-Type, X-Auth');
      
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
      
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }
      

      
const PASS_PHRASE = '5555';   // <-- CHANGE THIS
      
const TICKET_PREFIX = 'SUB-';
      
const DEF_VALID_DAYS = 30;
      

      
$action = $_GET['action'] ?? '';
      
$auth   = $_SERVER['HTTP_X_AUTH'] ?? '';
      

      
/* ---------------- JSON helpers ---------------- */
      

      
function path_join($file){ return __DIR__ . DIRECTORY_SEPARATOR . $file; }
      

      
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
      
  $fp = fopen($tmp, 'c+');
      
  if(!$fp) return false;
      
  if(!flock($fp, LOCK_EX)) { fclose($fp); return false; }
      
  ftruncate($fp, 0);
      
  fwrite($fp, $raw);
      
  fflush($fp);
      
  flock($fp, LOCK_UN);
      
  fclose($fp);
      
  // rotate old as .bak
      
  if(file_exists($p)) { @copy($p, $p . '.bak'); }
      
  return @rename($tmp, $p);
      
}
      

      
function ok($obj = []){ echo json_encode(array_merge(['ok'=>true], $obj), JSON_UNESCAPED_SLASHES); exit; }
      
function err($msg, $code=400){ http_response_code(200); echo json_encode(['ok'=>false,'error'=>$msg,'code'=>$code], JSON_UNESCAPED_SLASHES); exit; }
      
function need_auth(){
      
  global $action;
      
  // Public actions allowed without admin token (used by other PHP endpoints)
      
  $public = ['hello','get_services','get_payment','get_popups','get_site','check_id','redeem_ticket','issue_ticket','set_contact'];
      
  if(in_array($action, $public, true)) return false;
      
  return true;
      
}
      

      
function require_auth(){
      
  global $auth;
      
  if(!need_auth()) return;
      
  if(!$auth || $auth === '') err('Unauthorized', 401);
      
  // very simple: accept any non-empty token once hello succeeded
      
  // You can tighten this to require matching PASS_PHRASE
      
  return;
      
}
      

      
function now_iso(){ return gmdate('c'); }
      
function add_days($d){ return gmdate('c', time() + $d*86400); }
      
function uid($len=6){ return strtoupper(substr(bin2hex(random_bytes(8)), 0, $len)); }
      
function ticket_new(){ return TICKET_PREFIX . uid(6); }
      

      
/* ---------------- IP Security Functions ---------------- */
      
function get_client_ip() {
    if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
        return $_SERVER['HTTP_CLIENT_IP'];
    } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        return $_SERVER['HTTP_X_FORWARDED_FOR'];
    } else {
        return $_SERVER['REMOTE_ADDR'];
    }
}

function cleanup_expired_bans() {
    $bans = json_read('bans.json', []);
    $now = time();
    $original_count = count($bans);
    
    $bans = array_filter($bans, function($ban) use ($now) {
        if (isset($ban['until'])) {
            $until = strtotime($ban['until']);
            return $until > $now; // Keep only active bans
        }
        return true; // Keep bans without expiry
    });
    
    if (count($bans) !== $original_count) {
        json_write('bans.json', array_values($bans));
    }
    
    return $bans;
}

function check_ip_limits($action_type) {
    $ip = get_client_ip();
    $attempts = json_read('attempts.json', []);
    $bans = cleanup_expired_bans();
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
    
    // Count recent attempts for this action type
    $recent_attempts = array_filter($attempts, function($a) use ($ip, $action_type, $now) {
        return ($a['ip'] === $ip && 
                $a['action'] === $action_type && 
                ($now - strtotime($a['time'])) < 86400); // Last 24 hours
    });
    
    return count($recent_attempts);
}

function record_attempt($action, $success = false, $meta = []) {
    $attempts = json_read('attempts.json', []);
    $attempts[] = [
        'ip' => get_client_ip(),
        'action' => $action,
        'time' => now_iso(),
        'success' => $success,
        'meta' => $meta
    ];
    json_write('attempts.json', $attempts);
    
    // Check for too many failures and apply bans
    if (!$success) {
        $failures = array_filter($attempts, function($a) use ($action) {
            return ($a['ip'] === get_client_ip() && 
                   $a['action'] === $action && 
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
                'reason' => 'Too many failed attempts (6+)'
            ];
            json_write('bans.json', $bans);
        } elseif (count($failures) >= 3) {
            // Ban for 15 minutes
            $bans[] = [
                'type' => 'ip',
                'value' => $ip,
                'until' => gmdate('c', time() + 900),
                'reason' => 'Multiple failed attempts (3+)'
            ];
            json_write('bans.json', $bans);
        }
    }
}

/* ---------------- Activity log ---------------- */
      

      
function activity_add($action, $ticket=null, $meta=[]){
      
  $rows = json_read('activity.json', []);
      
  $rows[] = ['time'=>now_iso(), 'action'=>$action, 'ticket'=>$ticket, 'meta'=>$meta];
      
  json_write('activity.json', $rows);
      
}
      

      
/* ---------------- Tiny search helpers ---------------- */
      

      
function match_q($row, $q){
      
  if(!$q) return true;
      
  $hay = json_encode($row);
      
  return stripos($hay, $q) !== false;
      
}
      

      
/* ---------------- ACTIONS ---------------- */
      

      
$input = json_decode(file_get_contents('php://input') ?: '[]', true) ?? [];
      

      
/* Hello / auth handshake */
      
if($action === 'hello'){
      
  $pass = $input['pass'] ?? '';
      
  if($pass === PASS_PHRASE){
      
    ok(['token'=>$pass, 'ts'=>now_iso()]);
      
  } else {
      
    err('Wrong passphrase', 403);
      
  }
      
}
      

      
/* ---- Tickets ---- */
      

      
if($action === 'list_tickets'){ require_auth();
      
  $q = trim($input['q'] ?? '');
      
  $filter = $input['filter'] ?? '';
      
  $sort = $input['sort'] ?? 'created_desc';
      

      
  $tickets = json_read('tickets.json', []);
      
  $bans = json_read('bans.json', []);
      
  // Add computed flags
      
  foreach($tickets as &$t){
      
    $t['status'] = $t['status'] ?? 'active';
      
    // banned?
      
    $t['banned'] = false;
      
    foreach($bans as $b){
      
      if(($b['type']??'')==='ticket' && strcasecmp($b['value']??'', $t['ticket']??'')===0){
      
        $until = strtotime($b['until'] ?? ''); if($until && $until > time()){ $t['banned']=true; $t['ban_until']=$b['until']; }
      
      }
      
    }
      
  }
      
  unset($t);
      

      
  $tickets = array_values(array_filter($tickets, fn($r)=>match_q($r,$q)));
      

      
  if($filter==='active'){
      
    $tickets = array_values(array_filter($tickets, fn($t)=>(($t['status']??'')==='active')));
      
  } elseif($filter==='expired'){
      
    $tickets = array_values(array_filter($tickets, fn($t)=> (isset($t['expiresAt']) && strtotime($t['expiresAt']) < time())));
      
  } elseif($filter==='banned'){
      
    $tickets = array_values(array_filter($tickets, fn($t)=> !empty($t['banned'])));
      
  } elseif($filter==='email_pending'){
      
    $tickets = array_values(array_filter($tickets, fn($t)=> (($t['email']??'')!=='' && (($t['email_status']??'pending')!=='verified')) ));
      
  }
      

      
  usort($tickets, function($a,$b) use($sort){
      
    $ka = strtotime($a['createdAt'] ?? ''); $kb = strtotime($b['createdAt'] ?? '');
      
    if($sort==='created_asc') return $ka <=> $kb;
      
    if($sort==='created_desc') return $kb <=> $ka;
      
    $ea = strtotime($a['expiresAt'] ?? ''); $eb = strtotime($b['expiresAt'] ?? '');
      
    if($sort==='expires_asc') return $ea <=> $eb;
      
    if($sort==='expires_desc') return $eb <=> $ea;
      
    return 0;
      
  });
      

      
  ok(['tickets'=>$tickets]);
      
}
      

      
if($action === 'issue_ticket_admin'){ require_auth();
      
  $service = trim($input['service'] ?? '');
      
  $days = intval($input['days'] ?? DEF_VALID_DAYS);
      
  if($service==='') err('service required');
      

      
  $tickets = json_read('tickets.json', []);
      
  $ticket = ticket_new();
      
  $row = [
      
    'ticket'=>$ticket,
      
    'service'=>$service,
      
    'status'=>'active',
      
    'createdAt'=>now_iso(),
      
    'expiresAt'=>add_days($days),
      
  ];
      
  if(!empty($input['email'])){ $row['email'] = trim($input['email']); $row['email_status']='pending'; }
      

      
  $tickets[] = $row;
      
  if(!json_write('tickets.json', $tickets)) err('write failed');
      
  activity_add('issue_admin', $ticket, ['service'=>$service, 'days'=>$days]);
      

      
  ok(['ticket'=>$ticket, 'expiresAt'=>$row['expiresAt']]);
      
}
      

      
if($action === 'renew_ticket'){ require_auth();
      
  $ticket = $input['ticket'] ?? '';
      
  $days = intval($input['days'] ?? DEF_VALID_DAYS);
      
  $tickets = json_read('tickets.json', []);
      
  $found = false;
      
  foreach($tickets as &$t){
      
    if(($t['ticket']??'') === $ticket){
      
      $t['expiresAt'] = add_days($days);
      
      $t['status'] = 'active';
      
      $found = true; break;
      
    }
      
  }
      
  unset($t);
      
  if(!$found) err('not found',404);
      
  json_write('tickets.json', $tickets);
      
  activity_add('renew', $ticket, ['days'=>$days]);
      
  ok();
      
}
      

      
if($action === 'expire_ticket'){ require_auth();
      
  $ticket = $input['ticket'] ?? '';
      
  $tickets = json_read('tickets.json', []);
      
  $found=false;
      
  foreach($tickets as &$t){
      
    if(($t['ticket']??'') === $ticket){
      
      $t['expiresAt'] = now_iso();
      
      $t['status'] = 'expired';
      
      $found=true; break;
      
    }
      
  } unset($t);
      
  if(!$found) err('not found',404);
      
  json_write('tickets.json', $tickets);
      
  activity_add('expire', $ticket);
      
  ok();
      
}
      

      
if($action === 'revoke_ticket'){ require_auth();
      
  $ticket = $input['ticket'] ?? '';
      
  $tickets = json_read('tickets.json', []);
      
  $found=false;
      
  foreach($tickets as &$t){
      
    if(($t['ticket']??'') === $ticket){ $t['status']='revoked'; $found=true; break; }
      
  } unset($t);
      
  if(!$found) err('not found',404);
      
  json_write('tickets.json', $tickets);
      
  activity_add('revoke', $ticket);
      
  ok();
      
}
      

      
if($action === 'delete_ticket'){ require_auth();
      
  $ticket = $input['ticket'] ?? '';
      
  $tickets = json_read('tickets.json', []);
      
  $n = count($tickets);
      
  $tickets = array_values(array_filter($tickets, fn($t)=> ($t['ticket']??'') !== $ticket));
      
  if(count($tickets)===$n) err('not found',404);
      
  json_write('tickets.json', $tickets);
      
  activity_add('delete_ticket', $ticket);
      
  ok();
      
}
      

      
/* ---- Assign / Unassign credentials ---- */
      

      
if($action === 'assign_pool_cred'){ require_auth();
      
  $ticket = trim($input['ticket'] ?? '');
      
  $credKey = trim($input['cred_key'] ?? ($input['cred_id'] ?? ''));
      
  if($ticket==='' || $credKey==='') err('ticket and cred_key required');
      

      
  $tickets = json_read('tickets.json', []);
      
  $services = json_read('services.json', []);
      
  $credsMap = json_read('creds.json', []);
      

      
  // find ticket
      
  $tix = null; $ti = -1;
      
  foreach($tickets as $i=>$t){ if(($t['ticket']??'')===$ticket){ $tix=$t; $ti=$i; break; } }
      
  if(!$tix) err('ticket not found',404);
      
  $svcKey = $tix['service'] ?? '';
      
  if($svcKey==='') err('ticket missing service');
      

      
  // service must be pool or shared (we enforce pool here)
      
  $svc = null; foreach($services as $s){ if(($s['key']??'') === $svcKey){ $svc=$s; break; } }
      
  if(!$svc) err('service not found',404);
      
  if(($svc['mode']??'pool') !== 'pool') err('service not pool mode');
      

      
  $pool = $credsMap[$svcKey]['pool'] ?? [];
      
  // locate cred by 'key' or by username
      
  $ci = -1;
      
  foreach($pool as $i=>$c){
      
    if(($c['key']??'')===$credKey || ($c['username']??'')===$credKey){ $ci=$i; break; }
      
  }
      
  if($ci<0) err('cred not found',404);
      

      
  
  // capacity check: a credential can be assigned to at most 5 active subscriptions
  $assignedKey = null;
  if($ci>=0){
    $assignedKey = $pool[$ci]['key'] ?? ($pool[$ci]['username'] ?? ('idx-'.$ci));
    $activeCount = 0;
    foreach($tickets as $tt){
      if(($tt['service']??'') !== $svcKey) continue;
      if(($tt['status']??'') !== 'active') continue;
      $a = $tt['assigned'] ?? null;
      if(!$a) continue;
      $k = $a['key'] ?? null;
      if($k && $k === $assignedKey){ $activeCount++; }
    }
    if($activeCount >= 5){ err('cred_at_capacity'); }
  }
// mark assigned in ticket
      
  $tickets[$ti]['assigned'] = ['key'=>$pool[$ci]['key'] ?? ($pool[$ci]['username'] ?? ('idx-'.$ci)), 'i'=>$ci];
      
  json_write('tickets.json', $tickets);
      
  activity_add('assign_cred', $ticket, ['service'=>$svcKey, 'cred'=>$tickets[$ti]['assigned']]);
      

      
  ok();
      
}
      

      
if($action === 'unassign_pool_cred'){ require_auth();
      
  $ticket = trim($input['ticket'] ?? '');
      
  $tickets = json_read('tickets.json', []);
      
  $found=false;
      
  foreach($tickets as &$t){ if(($t['ticket']??'')===$ticket){ unset($t['assigned']); $found=true; break; } }
      
  unset($t);
      
  if(!$found) err('ticket not found',404);
      
  json_write('tickets.json', $tickets);
      
  activity_add('unassign_cred', $ticket);
      
  ok();
      
}
      

      
/* ---- Services ---- */
      

      
if($action === 'get_services'){ // public
      
  $services = json_read('services.json', []);
      
  // add pool_count for admin convenience
      
  $creds = json_read('creds.json', []);
      
  foreach($services as &$s){
      
    $key = $s['key'] ?? '';
      
    $pool = $creds[$key]['pool'] ?? [];
      
    $s['pool_count'] = is_array($pool) ? count($pool) : 0;
      
  } unset($s);
      
  ok(['services'=>$services]);
      
}
      

      
if($action === 'save_services'){ require_auth();
      
  $upsert = $input['upsert'] ?? null;
      
  $delete = $input['delete'] ?? null;
      

      
  $services = json_read('services.json', []);
      
  if($upsert){
      
    $key = trim($upsert['key'] ?? '');
      
    if($key==='') err('key required');
      
    $exists=false;
      
    foreach($services as &$s){
      
      if(($s['key']??'') === $key){ $s = array_merge($s, $upsert); $exists=true; break; }
      
    } unset($s);
      
    if(!$exists){ $services[] = $upsert; }
      
  }
      
  if($delete){
      
    $services = array_values(array_filter($services, fn($s)=> ($s['key']??'') !== $delete));
      
  }
      
  if(!json_write('services.json', $services)) err('write failed');
      
  ok();
      
}
      

      
/* ---- Credentials ---- */
      

      
if($action === 'get_creds'){
      
  $service = $input['service'] ?? '';
      
  $map = json_read('creds.json', []);
      
  if($service){
      
    $data = $map[$service] ?? ['pool'=>[],'shared'=>new stdClass()];
      
    ok($data);
      
  } else {
      
    ok(['creds'=>$map]);
      
  }
      
}
      

      
if($action === 'save_creds'){ require_auth();
      
  $service = $input['service'] ?? '';
      
  if($service==='') err('service required');
      
  $pool = $input['pool'] ?? [];
      
  $shared = $input['shared'] ?? new stdClass();
      

      
  // ensure pool entries have unique 'key'
      
  foreach($pool as $i=>&$c){
      
    if(empty($c['key'])) $c['key'] = 'C' . strtoupper(substr(md5($service.'#'.$i.'#'.json_encode($c)),0,8));
      
  } unset($c);
      

      
  $map = json_read('creds.json', []);
      
  $map[$service] = ['pool'=>$pool, 'shared'=>$shared];
      
  if(!json_write('creds.json', $map)) err('write failed');
      
  activity_add('save_creds', null, ['service'=>$service, 'pool'=>count($pool)]);
      
  ok();
      
}
      

      
/* ---- Payment IDs & Attempts ---- */
      

      
if($action === 'list_ids'){ require_auth();
      
  $q = trim($input['q'] ?? '');
      
  $ids = json_read('ids.json', []);
      
  if($q!==''){ $ids = array_filter($ids, fn($v,$k)=>stripos($k,$q)!==false, ARRAY_FILTER_USE_BOTH); }
      
  $attempts = json_read('attempts.json', []);
      
  ok(['ids'=>$ids, 'attempts'=>$attempts]);
      
}
      

      
if($action === 'save_id'){ require_auth();
      
  $id = trim($input['id'] ?? '');
      
  $status = $input['status'] ?? '';
      
  if($id==='') err('id required');
      
  $ids = json_read('ids.json', []);
      
  $ids[$id] = ['status'=>$status, 'ts'=>now_iso()];
      
  if(!json_write('ids.json', $ids)) err('write failed');
      
  activity_add('save_id', null, ['id'=>$id,'status'=>$status]);
      
  ok();
      
}
      

      
if($action === 'delete_id'){ require_auth();
      
  $id = trim($input['id'] ?? '');
      
  $ids = json_read('ids.json', []);
      
  if(!isset($ids[$id])) err('not found',404);
      
  unset($ids[$id]);
      
  json_write('ids.json', $ids);
      
  activity_add('delete_id', null, ['id'=>$id]);
      
  ok();
      
}
      

      
if($action === 'prune_attempts'){ require_auth();
      
  $attempts = json_read('attempts.json', []);
      
  $cut = time() - 7*86400;
      
  $out = [];
      
  foreach($attempts as $a){
      
    $ts = strtotime($a['ts'] ?? now_iso());
      
    if($ts >= $cut) $out[] = $a;
      
  }
      
  json_write('attempts.json', $out);
      
  ok(['kept'=>count($out)]);
      
}
      

      
if($action === 'rate_limits_save'){ require_auth();
      
  $max = intval($input['max_bad'] ?? 3);
      
  $hrs = intval($input['block_hours'] ?? 24);
      
  $site = json_read('site.json', []);
      
  $site['rate_limits'] = ['max_bad'=>$max, 'block_hours'=>$hrs];
      
  json_write('site.json', $site);
      
  ok();
      
}
      

      
/* ---- Messages / Popups / Payment ---- */
      

      
if($action === 'get_messages'){
      
  $m = json_read('messages.json', []);
      
  ok(['messages'=>$m]);
      
}
      
if($action === 'save_messages'){ require_auth();
      
  $messages = json_read('messages.json', []);
      
  if(isset($input['messages'])){ // replace all
      
    $messages = $input['messages'];
      
  }
      
  if(isset($input['upsert'])){
      
    $it = $input['upsert'];
      
    $key = strval($it['id'] ?? $it['key'] ?? $it['title'] ?? uid(6));
      
    $it['id'] = $key;
      
    $found=false;
      
    foreach($messages as &$m){ if(strval($m['id']??$m['key'])===$key){ $m = array_merge($m, $it); $found=true; break; } }
      
    unset($m);
      
    if(!$found) $messages[] = $it;
      
  }
      
  if(isset($input['delete'])){
      
    $key = strval($input['delete']);
      
    $messages = array_values(array_filter($messages, fn($m)=> strval($m['id']??$m['key']) !== $key));
      
  }
      
  json_write('messages.json', $messages);
      
  ok();
      
}
      

      
if($action === 'get_popups'){
      
  $p = json_read('popups.json', []);
      
  ok(['popups'=>$p]);
      
}
      
if($action === 'save_popups'){ require_auth();
      
  $p = $input['popups'] ?? [];
      
  json_write('popups.json', $p);
      
  ok();
      
}
      

      
if($action === 'get_payment'){
      
  $p = json_read('payment.json', []);
      
  ok(['payment'=>$p]);
      
}
      
if($action === 'save_payment'){ require_auth();
      
  $p = $input['payment'] ?? [];
      
  json_write('payment.json', $p);
      
  ok();
      
}
      

      
/* ---- Bans ---- */
      

      
if($action === 'list_bans'){
      
  $b = cleanup_expired_bans();
      
  ok(['bans'=>$b]);
      
}
      
if($action === 'ban_entity'){ require_auth();
      
  $type = $input['type'] ?? 'ticket';
      
  $value = $input['value'] ?? '';
      
  $until = $input['until'] ?? '';
      
  $reason = $input['reason'] ?? '';
      
  if($type!=='global' && $value==='') err('value required');
      

      
  $b = json_read('bans.json', []);
      
  $exists=false;
      
  foreach($b as &$x){
      
    if(($x['type']??'')===$type && strcasecmp($x['value']??'', $value)===0){
      
      $x['until']=$until; $x['reason']=$reason; $exists=true; break;
      
    }
      
  } unset($x);
      
  if(!$exists){ $b[] = ['type'=>$type,'value'=>$value,'until'=>$until,'reason'=>$reason]; }
      
  json_write('bans.json', $b);
      

      
  // mirror on ticket short-flag
      
  if($type==='ticket'){
      
    $tickets = json_read('tickets.json', []);
      
    foreach($tickets as &$t){ if(($t['ticket']??'')===$value){ $t['status']='banned'; } }
      
    unset($t); json_write('tickets.json', $tickets);
      
  }
      

      
  activity_add('ban', $type==='ticket'?$value:null, ['type'=>$type,'value'=>$value,'until'=>$until]);
      
  ok();
      
}
      
if($action === 'unban_entity'){ require_auth();
      
  $type = $input['type'] ?? 'ticket';
      
  $value = $input['value'] ?? '';
      
  $b = json_read('bans.json', []);
      
  $n = count($b);
      
  $b = array_values(array_filter($b, fn($x)=> !(($x['type']??'')===$type && strcasecmp($x['value']??'', $value)===0)));
      
  if($n===count($b)) err('not found',404);
      
  json_write('bans.json', $b);
      

      
  if($type==='ticket'){
      
    $tickets = json_read('tickets.json', []);
      
    foreach($tickets as &$t){ if(($t['ticket']??'')===$value){ $t['status']='active'; } }
      
    unset($t); json_write('tickets.json', $tickets);
      
  }
      

      
  activity_add('unban', $type==='ticket'?$value:null, ['type'=>$type,'value'=>$value]);
      
  ok();
      
}
      

      
/* ---- Activity ---- */
      

      
if($action === 'recent_activity'){ require_auth();
      
  $q = trim($input['q'] ?? '');
      
  $limit = intval($input['limit'] ?? 200);
      
  $rows = array_reverse(json_read('activity.json', []));
      
  $rows = array_values(array_filter($rows, fn($r)=>match_q($r, $q)));
      
  $rows = array_slice($rows, 0, $limit);
      
  ok(['activity'=>$rows]);
      
}
      

      
/* ---- Site settings ---- */
      

      
if($action === 'get_site'){
      
  $s = json_read('site.json', []);
      
  ok(['site'=>$s]);
      
}
      
if($action === 'save_site'){ require_auth();
      
  $site = $input['site'] ?? [];
      
  // Ensure we have the basic structure
  if(!isset($site['site_name'])) $site['site_name'] = 'RedeemSub';
  if(!isset($site['theme_switcher'])) $site['theme_switcher'] = true;
  if(!isset($site['scan_redeem'])) $site['scan_redeem'] = false;
  if(!isset($site['maintenance_mode'])) $site['maintenance_mode'] = false;
  if(!isset($site['default_theme'])) $site['default_theme'] = 'default';
  if(!isset($site['qr_enabled'])) $site['qr_enabled'] = false;
  if(!isset($site['low_pool_threshold'])) $site['low_pool_threshold'] = 3;
  if(!isset($site['schema'])) $site['schema'] = 'v1';
      
  if(!json_write('site.json', $site)) err('write failed');
      
  ok();
      
}
      

      
/* ---- Contacts/Email Status ---- */
      
if($action === 'get_contacts'){ require_auth();
    $q = trim($input['q'] ?? '');
    $contacts = json_read('contacts.json', []);
    
    if ($q) {
        $contacts = array_filter($contacts, function($c) use ($q) {
            return (stripos($c['email'] ?? '', $q) !== false || 
                   stripos($c['ticket'] ?? '', $q) !== false);
        });
    }
    
    ok(['contacts' => array_values($contacts)]);
}

if($action === 'update_contact_status'){ require_auth();
    $email = trim($input['email'] ?? '');
    $ticket = trim($input['ticket'] ?? '');
    $status = trim($input['status'] ?? '');
    
    if (!$email || !$ticket || !in_array($status, ['pending', 'verified'])) {
        err('Invalid parameters');
    }
    
    $contacts = json_read('contacts.json', []);
    $found = false;
    
    foreach ($contacts as &$c) {
        if ($c['email'] === $email && $c['ticket'] === $ticket) {
            $c['status'] = $status;
            $found = true;
            break;
        }
    }
    
    if (!$found) {
        err('Contact not found');
    }
    
    json_write('contacts.json', $contacts);
    ok();
}

if($action === 'delete_contact'){ require_auth();
    $email = trim($input['email'] ?? '');
    $ticket = trim($input['ticket'] ?? '');
    $contacts = json_read('contacts.json', []);
    
    $contacts = array_filter($contacts, function($c) use ($email, $ticket) {
        return !($c['email'] === $email && $c['ticket'] === $ticket);
    });
    
    json_write('contacts.json', array_values($contacts));
    ok();
}

if($action === 'save_contacts'){ require_auth();
    $contacts = $input['contacts'] ?? [];
    json_write('contacts.json', $contacts);
    ok();
}

/* ---- Check ID with IP Security ---- */
if($action === 'check_id'){
    cleanup_expired_bans();
    
    $id = trim($input['id'] ?? '');
    $service = trim($input['service'] ?? '');
    
    if($id === '') err('Id required', 400);
    
    // Check IP limits
    $attempts = check_ip_limits('check_id');
    if ($attempts >= 10) {
        err('Too many attempts. Try again later.', 429);
    }
    
    $ids = json_read('ids.json', []);
    $entry = $ids[$id] ?? null;
    
    $now = time();
    
    /* Block if used */
    if( strtolower(strval($entry['status'] ?? '')) === 'used' ){
        record_attempt('check_id', false, ['id' => $id, 'reason' => 'already used']);
        err('Id already used', 409);
    }
    
    /* If reserved and not expired, block */
    if( strtolower(strval($entry['status'] ?? '')) === 'reserved' ){
        $exp = intval($entry['exp'] ?? 0);
        if($exp > $now){
            record_attempt('check_id', false, ['id' => $id, 'reason' => 'already reserved']);
            err('Id already reserved', 409);
        }
    }
    
    /* Reserve the ID */
    $expires_ts = $now + 600; // 10 minutes
    $ids[$id] = [
        'status' => 'reserved',
        'ts' => now_iso(),
        'exp' => $expires_ts,
        'service' => $service,
    ];
    
    if(!json_write('ids.json', $ids)){
        err('Failed to write reservation', 500);
    }
    
    record_attempt('check_id', true, ['id' => $id]);
    activity_add('reserve_id', null, ['id' => $id, 'service' => $service]);
    
    ok([
        'status' => 'reserved',
        'id' => $id,
        'service' => $service,
        'reserve_expiresAt' => gmdate('c', $expires_ts),
        'reserve_ttl' => 600,
        'code' => 'OK-RESERVED'
    ]);
}

/* ---- Set Contact Email ---- */
if($action === 'set_contact'){
    $ticket = trim($input['ticket'] ?? '');
    $email = trim($input['email'] ?? '');
    
    if(!$ticket || !$email) err('Ticket and email required');
    
    $contacts = json_read('contacts.json', []);
    $tickets = json_read('tickets.json', []);
    
    // Update ticket
    foreach($tickets as &$t){
        if(($t['ticket']??'') === $ticket){
            $t['email'] = $email;
            $t['email_status'] = 'pending';
            break;
        }
    }
    json_write('tickets.json', $tickets);
    
    // Add to contacts
    $contacts[] = [
        'ticket' => $ticket,
        'email' => $email,
        'status' => 'pending',
        'createdAt' => now_iso()
    ];
    json_write('contacts.json', $contacts);
    
    ok();
}

/* ---- Chatbot KB ---- */
if($action === 'get_chatbot_kb'){
  $kb = json_read('chatbot_kb.json', ['fallback'=>'I couldn\'t find a clear answer for that. For direct assistance, please chat with our support team on WhatsApp at +92 311 9135204. They\'re available 24/7!', 'kb'=>[]]);
  ok(['chatbot_kb'=>$kb]);
}

if($action === 'save_chatbot_kb'){ require_auth();
  $kb = $input['chatbot_kb'] ?? ['fallback'=>'', 'kb'=>[]];
  if(!json_write('chatbot_kb.json', $kb)) err('write failed');
  ok();
}

/* ---- Wallet Transactions ---- */
if($action === 'get_wallet_transactions'){ require_auth();
  $q = trim($input['q'] ?? '');
  $tx = json_read('wallet_transactions.json', []);
  
  if($q){
    $tx = array_filter($tx, function($t) use ($q) {
      return (stripos($t['username'] ?? '', $q) !== false ||
              stripos($t['type'] ?? '', $q) !== false ||
              stripos($t['transaction_id'] ?? '', $q) !== false ||
              stripos($t['description'] ?? '', $q) !== false);
    });
  }
  
  ok(['wallet_transactions'=>array_values($tx)]);
}

if($action === 'save_wallet_transactions'){ require_auth();
  $tx = $input['wallet_transactions'] ?? [];
  if(!json_write('wallet_transactions.json', $tx)) err('write failed');
  ok();
}

/* ---- Raw getters for Backup ---- */
      
if($action === 'get_services'){ /* already above */ }
      
if($action === 'get_creds'){ /* already above */ }
      
if($action === 'get_tickets'){ require_auth(); $x=json_read('tickets.json', []); ok(['tickets'=>$x]); }
      
if($action === 'get_ids'){ require_auth(); $x=json_read('ids.json', []); ok(['ids'=>$x]); }
      
if($action === 'get_bans'){ require_auth(); $x=json_read('bans.json', []); ok(['bans'=>$x]); }
      
if($action === 'get_attempts'){ require_auth(); $x=json_read('attempts.json', []); ok(['attempts'=>$x]); }
      
if($action === 'get_messages'){ /* already above */ }
      
if($action === 'get_activity'){ require_auth(); $x=json_read('activity.json', []); ok(['activity'=>$x]); }
      
if($action === 'get_payment'){ /* already above */ }
      
if($action === 'get_popups'){ /* already above */ }
      
if($action === 'get_site'){ /* already above */ }
      
if($action === 'get_contacts'){ /* already above */ }
if($action === 'get_chatbot_kb'){ /* already above */ }
if($action === 'get_wallet_transactions'){ /* already above */ }
      

      
/* ---- Restore JSON (dangerous) ---- */
      

      
if($action === 'restore_json'){ require_auth();
      
  $file = $input['file'] ?? '';
      
  $map = [
      
    'tickets'=>'tickets.json',
      
    'ids'=>'ids.json',
      
    'services'=>'services.json',
      
    'creds'=>'creds.json',
      
    'bans'=>'bans.json',
      
    'messages'=>'messages.json',
      
    'activity'=>'activity.json',
      
    'payment'=>'payment.json',
      
    'popups'=>'popups.json',
      
    'site'=>'site.json',
      
    'attempts'=>'attempts.json',
      
    'contacts'=>'contacts.json',
    'chatbot_kb'=>'chatbot_kb.json',
    'wallet_transactions'=>'wallet_transactions.json',
      
  ];
      
  if(!isset($map[$file])) err('invalid file');
      
  $json = $input['json'] ?? null;
      
  if($json===null) err('json missing');
      
  if(!json_write($map[$file], $json)) err('write failed');
      
  activity_add('restore_json', null, ['file'=>$file]);
      
  ok();
      
}
      

      
/* ---- Fallback ---- */
      
err('unknown action', 404);
?>