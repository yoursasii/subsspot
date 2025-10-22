<?php
// send_thankyou.php — Professional Email System with Multiple Templates (Dark Theme)
header('Content-Type: application/json');

// Enable error reporting for debugging (disable in production)
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/email_errors.log');

// -------- Read input --------
$raw = file_get_contents('php://input');
$in  = $raw ? json_decode($raw, true) : $_POST;

if (json_last_error() !== JSON_ERROR_NONE && $raw) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON: ' . json_last_error_msg()]);
    exit;
}

$email    = isset($in['email']) ? filter_var($in['email'], FILTER_VALIDATE_EMAIL) : null;
$ticket   = isset($in['ticket']) ? preg_replace('/[^A-Za-z0-9\-]/', '', $in['ticket']) : '';
$service  = isset($in['service']) ? htmlspecialchars($in['service'], ENT_QUOTES, 'UTF-8') : '';
$name     = isset($in['name']) ? trim(preg_replace('/[\r\n]+/', ' ', $in['name'])) : '';
$type     = isset($in['type']) ? $in['type'] : 'thankyou';
$amount   = isset($in['amount']) ? htmlspecialchars($in['amount'], ENT_QUOTES, 'UTF-8') : '';
$reason   = isset($in['reason']) ? htmlspecialchars($in['reason'], ENT_QUOTES, 'UTF-8') : '';
$duration = isset($in['duration']) ? htmlspecialchars($in['duration'], ENT_QUOTES, 'UTF-8') : 'Permanent';
$offense  = isset($in['offense']) ? htmlspecialchars($in['offense'], ENT_QUOTES, 'UTF-8') : '';
$action   = isset($in['action']) ? htmlspecialchars($in['action'], ENT_QUOTES, 'UTF-8') : '';
$message  = isset($in['message']) ? htmlspecialchars($in['message'], ENT_QUOTES, 'UTF-8') : '';
$username = isset($in['username']) ? htmlspecialchars($in['username'], ENT_QUOTES, 'UTF-8') : '';
$balance  = isset($in['balance']) ? htmlspecialchars($in['balance'], ENT_QUOTES, 'UTF-8') : '';

if (!$email) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Valid email address is required']);
    exit;
}

if ($type === 'thankyou' && !$ticket) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Ticket code is required for confirmation emails']);
    exit;
}

// -------- Idempotency (don't send twice per ticket) --------
if ($type === 'thankyou') {
    $sentFile = __DIR__ . '/sent_thanks.json';
    $sent = file_exists($sentFile) ? (json_decode(@file_get_contents($sentFile), true) ?: []) : [];
    if (isset($sent[$ticket])) {
        echo json_encode(['ok' => true, 'dedup' => true]);
        exit;
    }
}

// -------- Build content based on type --------
$host = $_SERVER['HTTP_HOST'] ?? 'redeemsub.com';
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
$redeemUrl = $scheme . $host . '/redeem.html?t=' . urlencode($ticket);
$appealUrl = $scheme . $host . '/appeal';
$supportUrl = $scheme . $host . '/support';
$securityUrl = $scheme . $host . '/security';
$loginUrl = $scheme . $host . '/login.html';
$walletUrl = $scheme . $host . '/wallet.html';

$currentDate = date('M j, Y, g:i A T');
$currentYear = date('Y');

// Set subject based on email type (NO EMOJIS - Reduced Spam)
switch ($type) {
    case 'thankyou':
        $subject = "Order Confirmed: Your $service Subscription";
        break;
    case 'ban':
        $subject = "Account Banned - Immediate Action Required";
        break;
    case 'suspend':
        $subject = "Account Suspended - Action Required";
        break;
    case 'ticket_banned':
        $subject = "Ticket Banned - Access Revoked";
        break;
    case 'login_detected':
        $subject = "New Login Detected on Your Account";
        break;
    case 'recharge_complete':
        $subject = "Wallet Recharge Successful - PKR $amount Added";
        break;
    case 'transfer_completed':
        $subject = "Transfer Completed - PKR $amount";
        break;
    case 'funds_held':
        $subject = "Funds Temporarily Held - Review Required";
        break;
    case 'wallet_held':
        $subject = "Wallet Access Restricted";
        break;
    case 'ticket_redeemed':
        $subject = "Ticket Successfully Redeemed - $service";
        break;
    case 'account_created':
        $subject = "Welcome to RedeemSub - Account Created";
        break;
    case 'warning':
        $subject = "Security Alert: $offense Detected";
        break;
    default:
        $subject = "Notification from RedeemSub";
        break;
}

// Website-themed dark mode HTML template with your colors
$html = <<<HTML
<!doctype html>
<html lang="en" dir="ltr">
<head>
  <meta charset="utf-8">
  <meta name="x-apple-disable-message-reformatting">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="color-scheme" content="dark">
  <meta name="supported-color-schemes" content="dark">
  <title>RedeemSub Notification</title>
  <link rel="icon" type="image/png" href="https://i.ibb.co/r2MZCh7x/Black-White-and-Yellow-Bold-Sports-Club-Logo-20251009-183712-0000.png">
  <style>
    /* Base dark theme styles matching website */
    @import url('https://fonts.googleapis.com/css2?family=Sora:wght@700;800&family=Manrope:wght@500;600;700&display=swap');
    
    :root {
      --bg: #090807;
      --card: #11100e;
      --ink: #fff;
      --muted: #b0a89a;
      --bd: #2a261d;
      --gold: #facc15;
      --ring: rgba(250,204,21,.22);
      --ok: #16a34a;
      --err: #ef4444;
      --warn: #f59e0b;
      --pri: #1d4ed8;
      --glow1: rgba(250,204,21,.12);
      --glow2: rgba(29,78,216,.18);
      --shadow: 0 10px 30px rgba(0,0,0,.75);
    }

    body, table, td, div, p {
      margin: 0;
      padding: 0;
    }
    body {
      -webkit-font-smoothing: antialiased;
      -webkit-text-size-adjust: 100%;
      text-size-adjust: 100%;
      background: var(--bg);
      color: var(--ink);
      font-family: 'Manrope', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, 'Open Sans', 'Helvetica Neue', sans-serif;
      line-height: 1.6;
    }
    .container {
      width: 100%;
      max-width: 600px;
      margin: 0 auto;
      background: var(--card);
      border: 1px solid var(--bd);
      border-radius: 16px;
      overflow: hidden;
    }
    .header {
      background: 
        radial-gradient(1200px 600px at 85% -10%, var(--glow1) 0%, rgba(0,0,0,0) 40%),
        radial-gradient(900px 450px at -5% 0%, var(--glow2) 0%, rgba(0,0,0,0) 45%),
        linear-gradient(135deg, #090807, #1a1201);
      padding: 40px 20px 30px;
      text-align: center;
      color: white;
      border-bottom: 1px solid var(--bd);
    }
    .logo {
      width: 60px;
      height: 60px;
      margin: 0 auto 15px;
      border-radius: 14px;
      background: conic-gradient(from 220deg, #1d4ed8, #16a34a, #facc15, #1d4ed8);
      display: flex;
      align-items: center;
      justify-content: center;
      box-shadow: 0 0 0 2px #000 inset, 0 8px 20px rgba(0,0,0,.45);
    }
    .content {
      padding: 30px 25px;
    }
    .footer {
      background: rgba(10,10,10,.9);
      padding: 25px 20px;
      text-align: center;
      font-size: 13px;
      color: var(--muted);
      border-top: 1px solid var(--bd);
    }
    .button {
      display: inline-block;
      padding: 14px 28px;
      background: linear-gradient(90deg, var(--pri), var(--gold));
      color: #111 !important;
      text-decoration: none;
      border-radius: 12px;
      font-weight: 700;
      font-family: 'Manrope', sans-serif;
      border: none;
      font-size: 15px;
      box-shadow: 0 8px 22px rgba(0,0,0,.25);
    }
    .details-box {
      background: rgba(255,255,255,.05);
      padding: 20px;
      border-radius: 12px;
      margin: 20px 0;
      border: 1px solid var(--bd);
    }
    .warning-box {
      background: rgba(239,68,68,.08);
      border: 1px solid rgba(239,68,68,.3);
      border-left: 4px solid var(--err);
      padding: 20px;
      margin: 20px 0;
      border-radius: 12px;
    }
    .success-box {
      background: rgba(34,197,94,.08);
      border: 1px solid rgba(34,197,94,.3);
      border-left: 4px solid var(--ok);
      padding: 20px;
      margin: 20px 0;
      border-radius: 12px;
    }
    .info-box {
      background: rgba(59,130,246,.08);
      border: 1px solid rgba(59,130,246,.3);
      border-left: 4px solid var(--pri);
      padding: 20px;
      margin: 20px 0;
      border-radius: 12px;
    }
    .alert-box {
      background: rgba(245,158,11,.08);
      border: 1px solid rgba(245,158,11,.3);
      border-left: 4px solid var(--warn);
      padding: 20px;
      margin: 20px 0;
      border-radius: 12px;
    }
    h1 {
      font: 800 32px/1.2 'Sora', sans-serif;
      margin: 0 0 10px;
      background: linear-gradient(90deg, #facc15, #f59e0b);
      -webkit-background-clip: text;
      background-clip: text;
      -webkit-text-fill-color: transparent;
    }
    h2 {
      font: 800 24px/1.3 'Sora', sans-serif;
      margin: 0 0 15px;
      color: var(--ink);
    }
    h3 {
      font: 700 18px/1.4 'Manrope', sans-serif;
      margin: 20px 0 10px;
      color: var(--ink);
    }
    p {
      margin: 0 0 15px;
      color: var(--muted);
    }
    .highlight {
      color: var(--ink);
      font-weight: 600;
    }
    .icon {
      width: 64px;
      height: 64px;
      margin: 0 auto 20px;
      border-radius: 16px;
      display: flex;
      align-items: center;
      justify-content: center;
    }
    /* Mobile */
    @media (max-width:600px){
      .container{ width:100%!important; border-radius: 0; }
      .content{ padding:20px 15px!important; }
      .header{ padding:30px 15px 20px!important; }
    }
  </style>
</head>
<body>
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#090807">
    <tr>
      <td align="center" style="padding: 20px 10px;">
        <table role="presentation" width="600" cellpadding="0" cellspacing="0" class="container">
          
          <tr>
            <td class="header">
              <div class="logo">
                <span style="color: #000; font-weight: 800; font-size: 12px;">RS</span>
              </div>
              <h1>RedeemSub</h1>
              <p style="margin:0; opacity:0.9; color: var(--muted);">Premium Digital Subscriptions</p>
            </td>
          </tr>

          <tr>
            <td class="content">
HTML;

// Add type-specific content (Using SVGs instead of emojis)
switch ($type) {
    case 'thankyou':
        $html .= <<<HTML
              <div style="text-align:center; margin-bottom:25px;">
                <div class="icon" style="background: linear-gradient(135deg, #16a34a, #22c55e);">
                  <svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="M22 4 12 14.01l-3-3"/></svg>
                </div>
                <h2>Your Order Is Confirmed</h2>
              </div>
              <p>Dear <span class="highlight">{$name}</span>,</p>
              <p>Thank you for purchasing <span class="highlight">{$service}</span>. Your order has been confirmed and your ticket has been generated successfully.</p>
              
              <div class="details-box">
                <h3>Order Details</h3>
                <p style="margin:8px 0;"><span class="highlight">Ticket Code:</span> {$ticket}</p>
                <p style="margin:8px 0;"><span class="highlight">Service:</span> {$service}</p>
                <p style="margin:8px 0;"><span class="highlight">Amount Paid:</span> PKR {$amount}</p>
                <p style="margin:8px 0;"><span class="highlight">Issued On:</span> {$currentDate}</p>
              </div>
              
              <p>To activate your service, please click the button below:</p>
              
              <div style="text-align:center; margin:30px 0;">
                <a href="{$redeemUrl}" class="button">Activate Your Service</a>
              </div>
              
              <p style="text-align:center; font-size:14px; color:var(--muted);">
                Or copy this link:<br>
                <a href="{$redeemUrl}" style="color:var(--gold); word-break:break-all; text-decoration:none;">{$redeemUrl}</a>
              </p>
HTML;
        break;

    case 'ban':
        $html .= <<<HTML
              <div style="text-align:center; margin-bottom:25px;">
                <div class="icon" style="background: linear-gradient(135deg, #ef4444, #dc2626);">
                  <svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><circle cx="12" cy="12" r="10"/><path d="m4.9 4.9 14.2 14.2"/></svg>
                </div>
                <h2>Account Banned</h2>
              </div>
              <p>Dear <span class="highlight">{$name}</span>,</p>
              <p>We're writing to inform you that your account has been permanently banned due to violations of our Terms of Service.</p>
              
              <div class="warning-box">
                <h3>Ban Details</h3>
                <p style="margin:8px 0;"><span class="highlight">Status:</span> Permanently Banned</p>
                <p style="margin:8px 0;"><span class="highlight">Reason:</span> {$reason}</p>
                <p style="margin:8px 0;"><span class="highlight">Effective Date:</span> {$currentDate}</p>
              </div>
              
              <p>The following violations were identified:</p>
              <ul style="color:var(--muted); margin:15px 0; padding-left:20px;">
                <li>Terms of Service violation</li>
                <li>Unauthorized access attempts</li>
                <li>Multiple policy violations</li>
              </ul>
              
              <p>This decision is final and cannot be appealed.</p>
HTML;
        break;

    case 'suspend':
        $html .= <<<HTML
              <div style="text-align:center; margin-bottom:25px;">
                <div class="icon" style="background: linear-gradient(135deg, #f59e0b, #d97706);">
                  <svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg>
                </div>
                <h2>Account Suspended</h2>
              </div>
              <p>Dear <span class="highlight">{$name}</span>,</p>
              <p>Your account has been temporarily suspended pending review of recent activity.</p>
              
              <div class="alert-box">
                <h3>Suspension Details</h3>
                <p style="margin:8px 0;"><span class="highlight">Status:</span> Suspended</p>
                <p style="margin:8px 0;"><span class="highlight">Reason:</span> {$reason}</p>
                <p style="margin:8px 0;"><span class="highlight">Duration:</span> {$duration}</p>
                <p style="margin:8px 0;"><span class="highlight">Effective Date:</span> {$currentDate}</p>
              </div>
              
              <p>If you believe this action has been taken in error, you may appeal this decision.</p>
              
              <div style="text-align:center; margin:30px 0;">
                <a href="{$appealUrl}" class="button">Appeal Suspension</a>
              </div>
HTML;
        break;

    case 'ticket_banned':
        $html .= <<<HTML
              <div style="text-align:center; margin-bottom:25px;">
                <div class="icon" style="background: linear-gradient(135deg, #ef4444, #dc2626);">
                  <svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M15 5H9M15 19H9m12-7a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                </div>
                <h2>Ticket Banned</h2>
              </div>
              <p>Dear <span class="highlight">{$name}</span>,</p>
              <p>Your ticket <span class="highlight">{$ticket}</span> for <span class="highlight">{$service}</span> has been banned and access has been revoked.</p>
              
              <div class="warning-box">
                <h3>Ban Details</h3>
                <p style="margin:8px 0;"><span class="highlight">Ticket Code:</span> {$ticket}</p>
                <p style="margin:8px 0;"><span class="highlight">Service:</span> {$service}</p>
                <p style="margin:8px 0;"><span class="highlight">Reason:</span> {$reason}</p>
                <p style="margin:8px 0;"><span class="highlight">Banned On:</span> {$currentDate}</p>
              </div>
              
              <p>This ticket is no longer valid and cannot be used to access the service.</p>
HTML;
        break;

    case 'login_detected':
        $html .= <<<HTML
              <div style="text-align:center; margin-bottom:25px;">
                <div class="icon" style="background: linear-gradient(135deg, #3b82f6, #1d4ed8);">
                  <svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M12 15v5m-4-6V7a4 4 0 1 1 8 0v7m4 6H4a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2Z"/></svg>
                </div>
                <h2>New Login Detected</h2>
              </div>
              <p>Dear <span class="highlight">{$name}</span>,</p>
              <p>We detected a new login to your RedeemSub account from a new device or location.</p>
              
              <div class="info-box">
                <h3>Login Details</h3>
                <p style="margin:8px 0;"><span class="highlight">Time:</span> {$currentDate}</p>
                <p style="margin:8px 0;"><span class="highlight">IP Address:</span> {$offense}</p>
                <p style="margin:8px 0;"><span class="highlight">Action:</span> {$action}</p>
              </div>
              
              <p>If this was you, you can safely ignore this message. If you don't recognize this activity, please secure your account immediately.</p>
              
              <div style="text-align:center; margin:30px 0;">
                <a href="{$securityUrl}" class="button">Secure Account</a>
              </div>
HTML;
        break;

    case 'recharge_complete':
        $html .= <<<HTML
              <div style="text-align:center; margin-bottom:25px;">
                <div class="icon" style="background: linear-gradient(135deg, #16a34a, #22c55e);">
                  <svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M21 12V7H5a2 2 0 0 1 0-4h14v4"/><path d="M3 5v14a2 2 0 0 0 2 2h16v-5"/><path d="M18 12a2 2 0 0 0 0 4h4v-4h-4Z"/></svg>
                </div>
                <h2>Recharge Successful</h2>
              </div>
              <p>Dear <span class="highlight">{$name}</span>,</p>
              <p>Your wallet has been successfully recharged. The amount has been credited to your account.</p>
              
              <div class="success-box">
                <h3>Transaction Details</h3>
                <p style="margin:8px 0;"><span class="highlight">Amount:</span> PKR {$amount}</p>
                <p style="margin:8px 0;"><span class="highlight">Transaction ID:</span> {$ticket}</p>
                <p style="margin:8px 0;"><span class="highlight">New Balance:</span> PKR {$balance}</p>
                <p style="margin:8px 0;"><span class="highlight">Processed On:</span> {$currentDate}</p>
              </div>
              
              <div style="text-align:center; margin:30px 0;">
                <a href="{$walletUrl}" class="button">View Wallet</a>
              </div>
HTML;
        break;

    case 'transfer_completed':
        $html .= <<<HTML
              <div style="text-align:center; margin-bottom:25px;">
                <div class="icon" style="background: linear-gradient(135deg, #8b5cf6, #7c3aed);">
                  <svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="m17 2 4 4-4 4"/><path d="M3 11v-1a4 4 0 0 1 4-4h14"/><path d="m7 22-4-4 4-4"/><path d="M21 13v1a4 4 0 0 1-4 4H3"/></svg>
                </div>
                <h2>Transfer Completed</h2>
              </div>
              <p>Dear <span class="highlight">{$name}</span>,</p>
              <p>Your wallet transfer has been completed successfully.</p>
              
              <div class="success-box">
                <h3>Transfer Details</h3>
                <p style="margin:8px 0;"><span class="highlight">Amount:</span> PKR {$amount}</p>
                <p style="margin:8px 0;"><span class="highlight">From:</span> {$username}</p>
                <p style="margin:8px 0;"><span class="highlight">To:</span> {$service}</p>
                <p style="margin:8px 0;"><span class="highlight">New Balance:</span> PKR {$balance}</p>
                <p style="margin:8px 0;"><span class="highlight">Completed On:</span> {$currentDate}</p>
              </div>
              
              <div style="text-align:center; margin:30px 0;">
                <a href="{$walletUrl}" class="button">View Wallet</a>
              </div>
HTML;
        break;

    case 'funds_held':
        $html .= <<<HTML
              <div style="text-align:center; margin-bottom:25px;">
                <div class="icon" style="background: linear-gradient(135deg, #f59e0b, #d97706);">
                  <svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M12 2v4M12 18v4M4.93 4.93l2.83 2.83M16.24 16.24l2.83 2.83M2 12h4M18 12h4M4.93 19.07l2.83-2.83M16.24 7.76l2.83-2.83"/></svg>
                </div>
                <h2>Funds Temporarily Held</h2>
              </div>
              <p>Dear <span class="highlight">{$name}</span>,</p>
              <p>Some funds in your wallet have been temporarily held pending review.</p>
              
              <div class="alert-box">
                <h3>Hold Details</h3>
                <p style="margin:8px 0;"><span class="highlight">Amount Held:</span> PKR {$amount}</p>
                <p style="margin:8px 0;"><span class="highlight">Reason:</span> {$reason}</p>
                <p style="margin:8px 0;"><span class="highlight">Available Balance:</span> PKR {$balance}</p>
                <p style="margin:8px 0;"><span class="highlight">Held Since:</span> {$currentDate}</p>
              </div>
              
              <p>This is usually due to security verification or unusual activity. The hold will be released after review.</p>
              
              <div style="text-align:center; margin:30px 0;">
                <a href="{$supportUrl}" class="button">Contact Support</a>
              </div>
HTML;
        break;

    case 'wallet_held':
        $html .= <<<HTML
              <div style="text-align:center; margin-bottom:25px;">
                <div class="icon" style="background: linear-gradient(135deg, #ef4444, #dc2626);">
                  <svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M21 12V7H5a2 2 0 0 1 0-4h14v4"/><path d="M3 5v14a2 2 0 0 0 2 2h16v-5"/><path d="M18 12a2 2 0 0 0 0 4h4v-4h-4Z"/></svg>
                </div>
                <h2>Wallet Access Restricted</h2>
              </div>
              <p>Dear <span class="highlight">{$name}</span>,</p>
              <p>Access to your wallet has been temporarily restricted due to security concerns.</p>
              
              <div class="warning-box">
                <h3>Restriction Details</h3>
                <p style="margin:8px 0;"><span class="highlight">Status:</span> Restricted</p>
                <p style="margin:8px 0;"><span class="highlight">Reason:</span> {$reason}</p>
                <p style="margin:8px 0;"><span class="highlight">Current Balance:</span> PKR {$balance}</p>
                <p style="margin:8px 0;"><span class="highlight">Restricted On:</span> {$currentDate}</p>
              </div>
              
              <p>You will not be able to make transfers or payments until this restriction is lifted.</p>
              
              <div style="text-align:center; margin:30px 0;">
                <a href="{$supportUrl}" class="button">Contact Support</a>
              </div>
HTML;
        break;

    case 'ticket_redeemed':
        $html .= <<<HTML
              <div style="text-align:center; margin-bottom:25px;">
                <div class="icon" style="background: linear-gradient(135deg, #16a34a, #22c55e);">
                  <svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0 1 12 2.944a11.955 11.955 0 0 1-8.618 3.04A12.02 12.02 0 0 0 3 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016Z"/></svg>
                </div>
                <h2>Ticket Successfully Redeemed</h2>
              </div>
              <p>Dear <span class="highlight">{$name}</span>,</p>
              <p>Your ticket <span class="highlight">{$ticket}</span> for <span class="highlight">{$service}</span> has been successfully redeemed.</p>
              
              <div class="success-box">
                <h3>Redemption Details</h3>
                <p style="margin:8px 0;"><span class="highlight">Ticket Code:</span> {$ticket}</p>
                <p style="margin:8px 0;"><span class="highlight">Service:</span> {$service}</p>
                <p style="margin:8px 0;"><span class="highlight">Redeemed On:</span> {$currentDate}</p>
                <p style="margin:8px 0;"><span class="highlight">Expires:</span> {$duration}</p>
              </div>
              
              <p>You can now access your subscription. Enjoy your service!</p>
HTML;
        break;

    case 'account_created':
        $html .= <<<HTML
              <div style="text-align:center; margin-bottom:25px;">
                <div class="icon" style="background: linear-gradient(135deg, #3b82f6, #1d4ed8);">
                  <svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                </div>
                <h2>Welcome to RedeemSub</h2>
              </div>
              <p>Dear <span class="highlight">{$name}</span>,</p>
              <p>Welcome to RedeemSub! Your account has been successfully created and is ready to use.</p>
              
              <div class="info-box">
                <h3>Account Details</h3>
                <p style="margin:8px 0;"><span class="highlight">Username:</span> {$username}</p>
                <p style="margin:8px 0;"><span class="highlight">Email:</span> {$email}</p>
                <p style="margin:8px 0;"><span class="highlight">Created On:</span> {$currentDate}</p>
              </div>
              
              <p>Get started by exploring our services or recharging your wallet.</p>
              
              <div style="text-align:center; margin:30px 0;">
                <a href="{$loginUrl}" class="button">Get Started</a>
              </div>
HTML;
        break;

    default:
        $html .= <<<HTML
              <div style="text-align:center; margin-bottom:25px;">
                <div class="icon" style="background: linear-gradient(135deg, #6b7280, #4b5563);">
                  <svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M16 13H8M16 17H8M10 9H8"/></svg>
                </div>
                <h2>Important Notification</h2>
              </div>
              <p>Dear <span class="highlight">{$name}</span>,</p>
              <p>{$message}</p>
              
              <div class="info-box">
                <p style="margin:5px 0; color:var(--ink);"><span class="highlight">Date:</span> {$currentDate}</p>
                <p style="margin:5px 0; color:var(--ink);"><span class="highlight">Account:</span> {$email}</p>
              </div>
HTML;
        break;
}

// Common footer for all templates
$html .= <<<HTML
            </td>
          </tr>

          <tr>
            <td class="footer">
              <p style="margin:0 0 10px;">© {$currentYear} RedeemSub • Premium Digital Solutions</p>
              <p style="margin:0 0 10px; font-size:12px; opacity:0.8;">This is an automated message, please do not reply directly to this email</p>
              <p style="margin:0;">
                <a href="{$scheme}{$host}/privacy" style="color:var(--muted); text-decoration:none; margin:0 10px;">Privacy Policy</a> • 
                <a href="{$scheme}{$host}/terms" style="color:var(--muted); text-decoration:none; margin:0 10px;">Terms of Service</a> • 
                <a href="{$scheme}{$host}/support" style="color:var(--muted); text-decoration:none; margin:0 10px;">Contact Support</a>
              </p>
            </td>
          </tr>

        </table>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;

// Plain-text fallback (NO EMOJIS)
$text = "RedeemSub Notification\n\n";

switch ($type) {
    case 'thankyou':
        $text .= "Your Order Is Confirmed\n\n"
             . "Dear $name,\n\n"
             . "Thank you for purchasing $service. Your order has been confirmed.\n\n"
             . "Ticket: $ticket\n"
             . "Service: $service\n"
             . "Amount: PKR $amount\n"
             . "Issued: $currentDate\n\n"
             . "Redeem your service: $redeemUrl\n\n";
        break;
    case 'ban':
        $text .= "Account Banned\n\n"
             . "Dear $name,\n\n"
             . "Your account has been permanently banned due to violations of our Terms of Service.\n\n"
             . "Reason: $reason\n"
             . "Effective Date: $currentDate\n\n"
             . "This decision is final and cannot be appealed.\n\n";
        break;
    case 'suspend':
        $text .= "Account Suspended\n\n"
             . "Dear $name,\n\n"
             . "Your account has been temporarily suspended pending review.\n\n"
             . "Reason: $reason\n"
             . "Duration: $duration\n"
             . "Effective Date: $currentDate\n\n"
             . "Appeal: $appealUrl\n\n";
        break;
    case 'ticket_banned':
        $text .= "Ticket Banned\n\n"
             . "Dear $name,\n\n"
             . "Your ticket $ticket for $service has been banned.\n\n"
             . "Reason: $reason\n"
             . "Banned On: $currentDate\n\n";
        break;
    case 'login_detected':
        $text .= "New Login Detected\n\n"
             . "Dear $name,\n\n"
             . "We detected a new login to your account.\n\n"
             . "Time: $currentDate\n"
             . "IP: $offense\n"
             . "Action: $action\n\n"
             . "Secure your account: $securityUrl\n\n";
        break;
    case 'recharge_complete':
        $text .= "Recharge Successful\n\n"
             . "Dear $name,\n\n"
             . "Your wallet has been recharged successfully.\n\n"
             . "Amount: PKR $amount\n"
             . "Transaction ID: $ticket\n"
             . "New Balance: PKR $balance\n"
             . "Processed: $currentDate\n\n"
             . "View wallet: $walletUrl\n\n";
        break;
    case 'transfer_completed':
        $text .= "Transfer Completed\n\n"
             . "Dear $name,\n\n"
             . "Your wallet transfer has been completed.\n\n"
             . "Amount: PKR $amount\n"
             . "From: $username\n"
             . "To: $service\n"
             . "New Balance: PKR $balance\n"
             . "Completed: $currentDate\n\n"
             . "View wallet: $walletUrl\n\n";
        break;
    case 'funds_held':
        $text .= "Funds Temporarily Held\n\n"
             . "Dear $name,\n\n"
             . "Some funds in your wallet have been temporarily held.\n\n"
             . "Amount Held: PKR $amount\n"
             . "Reason: $reason\n"
             . "Available Balance: PKR $balance\n"
             . "Held Since: $currentDate\n\n"
             . "Contact support: $supportUrl\n\n";
        break;
    case 'wallet_held':
        $text .= "Wallet Access Restricted\n\n"
             . "Dear $name,\n\n"
             . "Access to your wallet has been temporarily restricted.\n\n"
             . "Reason: $reason\n"
             . "Current Balance: PKR $balance\n"
             . "Restricted On: $currentDate\n\n"
             . "Contact support: $supportUrl\n\n";
        break;
    case 'ticket_redeemed':
        $text .= "Ticket Successfully Redeemed\n\n"
             . "Dear $name,\n\n"
             . "Your ticket has been successfully redeemed.\n\n"
             . "Ticket: $ticket\n"
             . "Service: $service\n"
             . "Redeemed On: $currentDate\n"
             . "Expires: $duration\n\n";
        break;
    case 'account_created':
        $text .= "Welcome to RedeemSub\n\n"
             . "Dear $name,\n\n"
             . "Your account has been successfully created.\n\n"
             . "Username: $username\n"
             . "Email: $email\n"
             . "Created On: $currentDate\n\n"
             . "Get started: $loginUrl\n\n";
        break;
    default:
        $text .= "Important Notice\n\n"
             . "Dear $name,\n\n"
             . "$message\n\n"
             . "Date: $currentDate\n"
             . "Account: $email\n\n";
        break;
}

$text .= "© $currentYear RedeemSub • Premium Digital Solutions\n"
     . "This is an automated message, please do not reply directly\n"
     . "Privacy Policy: {$scheme}{$host}/privacy\n"
     . "Terms of Service: {$scheme}{$host}/terms\n"
     . "Contact Support: {$scheme}{$host}/support";

// -------- SEND EMAIL --------
try {
    // Get server information for better headers
    $serverName = $_SERVER['SERVER_NAME'] ?? 'redeemsub.com';
    $domain = $serverName;
    
    // Use consistent email address (ANTI-SPAM FIX)
    $fromEmail = "notifications@{$domain}";
    
    // Comprehensive headers for better authentication
    $headers = "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
    $headers .= "From: RedeemSub <{$fromEmail}>\r\n";
    $headers .= "Reply-To: support@{$domain}\r\n";
    $headers .= "Return-Path: <{$fromEmail}>\r\n";
    $headers .= "Message-ID: <" . time() . ".mail@{$domain}>\r\n";
    $headers .= "X-Mailer: RedeemSub-Mailer/1.0\r\n";
    $headers .= "X-Priority: 3\r\n";
    $headers .= "X-MSMail-Priority: Normal\r\n";
    $headers .= "Importance: Normal\r\n";
    $headers .= "List-Unsubscribe: <{$scheme}{$host}/unsubscribe>\r\n";
    
    // Additional authentication headers
    $headers .= "X-Originating-IP: " . ($_SERVER['SERVER_ADDR'] ?? '') . "\r\n";
    $headers .= "X-Auth: RedeemSub-System\r\n";
    
    // Send with additional parameters for better deliverability
    $additional_parameters = "-f {$fromEmail} -r {$fromEmail}";
    
    // Send email
    $success = mail($email, $subject, $html, $headers, $additional_parameters);
    
    if ($success) {
        error_log("Email sent to: $email - Type: $type");
        
        // Mark sent for thankyou emails
        if ($type === 'thankyou') {
            $sent[$ticket] = time();
            @file_put_contents($sentFile, json_encode($sent, JSON_PRETTY_PRINT));
        }
        
        echo json_encode(['ok' => true, 'message' => 'Email sent successfully']);
    } else {
        throw new Exception('Email not accepted for delivery');
    }

} catch (Exception $e) {
    error_log("Email sending failed: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Unable to send email at this time']);
}
?>