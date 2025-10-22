<?php
// send_test.php — Professional Email Testing Interface
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  // Prepare payload based on email type
  $payload = [
    'email'   => $_POST['email'] ?: 'test@example.com',
    'name'    => $_POST['name'] ?: 'Test User',
    'type'    => $_POST['type'] ?: 'thankyou'
  ];
  
  // Add type-specific fields
  if ($_POST['type'] === 'thankyou') {
    $payload['ticket'] = $_POST['ticket'] ?: ('TEST-'.time());
    $payload['service'] = $_POST['service'] ?: 'Sample Service';
    $payload['amount'] = $_POST['amount'] ?: '29.99';
  } elseif ($_POST['type'] === 'ban') {
    $payload['reason'] = $_POST['reason'] ?: 'Terms of Service Violation';
    $payload['duration'] = $_POST['duration'] ?: 'Permanent';
  } elseif ($_POST['type'] === 'warning') {
    $payload['offense'] = $_POST['offense'] ?: 'Suspicious Activity';
    $payload['action'] = $_POST['action'] ?: 'Account Review';
  }

  $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
  $url = $scheme.$_SERVER['HTTP_HOST'].rtrim(dirname($_SERVER['PHP_SELF']), '/\\').'/send_thankyou.php';

  $ch = curl_init($url);
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    CURLOPT_POSTFIELDS => json_encode($payload),
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_TIMEOUT => 20,
  ]);
  $out = curl_exec($ch);
  $err = curl_error($ch);
  $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);

  header('Content-Type: application/json');
  echo json_encode([
    'success' => !$err && $httpCode === 200,
    'response' => json_decode($out, true),
    'error' => $err,
    'http_code' => $httpCode
  ]);
  exit;
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Professional Email Testing System</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <style>
    :root {
      --primary: #4f46e5;
      --primary-dark: #4338ca;
      --success: #059669;
      --warning: #d97706;
      --danger: #dc2626;
      --info: #0891b2;
      --gray-100: #f3f4f6;
      --gray-200: #e5e7eb;
      --gray-300: #d1d5db;
      --gray-400: #9ca3af;
      --gray-500: #6b7280;
      --gray-700: #374151;
      --gray-900: #111827;
    }
    * {
      box-sizing: border-box;
      margin: 0;
      padding: 0;
    }
    body {
      font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
      line-height: 1.6;
      color: var(--gray-900);
      background: var(--gray-100);
      padding: 20px;
    }
    .container {
      max-width: 1200px;
      margin: 0 auto;
      background: white;
      border-radius: 12px;
      box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 8px 10px -6px rgba(0, 0, 0, 0.1);
      overflow: hidden;
    }
    header {
      background: linear-gradient(135deg, var(--primary), var(--primary-dark));
      color: white;
      padding: 24px 20px;
      text-align: center;
    }
    h1 {
      font-size: 28px;
      margin-bottom: 8px;
      font-weight: 700;
    }
    .subtitle {
      opacity: 0.9;
      font-size: 16px;
    }
    .tab-container {
      display: flex;
      background: #f8fafc;
      border-bottom: 1px solid var(--gray-200);
    }
    .tab {
      padding: 16px 24px;
      cursor: pointer;
      background: transparent;
      border: none;
      font-weight: 500;
      color: var(--gray-500);
      position: relative;
      transition: all 0.2s;
    }
    .tab.active {
      color: var(--primary);
      background: white;
    }
    .tab.active:after {
      content: '';
      position: absolute;
      bottom: 0;
      left: 0;
      right: 0;
      height: 3px;
      background: var(--primary);
    }
    .tab i {
      margin-right: 8px;
    }
    .form-container {
      padding: 24px;
    }
    .form-group {
      margin-bottom: 20px;
    }
    label {
      display: block;
      margin-bottom: 8px;
      font-weight: 500;
      color: var(--gray-700);
    }
    input, select, textarea {
      width: 100%;
      padding: 12px 16px;
      border: 1px solid var(--gray-300);
      border-radius: 8px;
      font-size: 16px;
      transition: border-color 0.2s;
    }
    input:focus, select:focus, textarea:focus {
      outline: none;
      border-color: var(--primary);
      box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.1);
    }
    .btn {
      background: var(--primary);
      color: white;
      border: none;
      padding: 12px 24px;
      border-radius: 8px;
      font-size: 16px;
      font-weight: 500;
      cursor: pointer;
      transition: all 0.2s;
      display: inline-flex;
      align-items: center;
      justify-content: center;
    }
    .btn i {
      margin-right: 8px;
    }
    .btn:hover {
      background: var(--primary-dark);
      transform: translateY(-1px);
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    }
    .btn-success {
      background: var(--success);
    }
    .btn-success:hover {
      background: #047857;
    }
    .btn-warning {
      background: var(--warning);
    }
    .btn-warning:hover {
      background: #b45309;
    }
    .btn-danger {
      background: var(--danger);
    }
    .btn-danger:hover {
      background: #b91c1c;
    }
    .result {
      margin-top: 20px;
      padding: 16px;
      border-radius: 8px;
      display: none;
    }
    .success {
      background: #f0fdf4;
      border: 1px solid #bbf7d0;
      color: var(--success);
    }
    .error {
      background: #fef2f2;
      border: 1px solid #fecaca;
      color: var(--danger);
    }
    .template-preview {
      margin-top: 32px;
      border-top: 1px solid var(--gray-200);
      padding-top: 24px;
    }
    .preview-container {
      border: 1px solid var(--gray-200);
      border-radius: 8px;
      overflow: hidden;
      box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
      margin-top: 16px;
    }
    .preview-header {
      background: var(--gray-100);
      padding: 12px 16px;
      border-bottom: 1px solid var(--gray-200);
      font-weight: 500;
    }
    .preview-content {
      padding: 0;
      max-height: 400px;
      overflow-y: auto;
    }
    .preview-content iframe {
      width: 100%;
      height: 400px;
      border: none;
    }
    .form-row {
      display: flex;
      gap: 20px;
      margin-bottom: 20px;
    }
    .form-row .form-group {
      flex: 1;
      margin-bottom: 0;
    }
    .stats {
      display: flex;
      gap: 16px;
      margin-top: 24px;
      flex-wrap: wrap;
    }
    .stat-card {
      background: var(--gray-100);
      padding: 16px;
      border-radius: 8px;
      flex: 1;
      min-width: 200px;
    }
    .stat-value {
      font-size: 24px;
      font-weight: 700;
      color: var(--primary);
    }
    .stat-label {
      font-size: 14px;
      color: var(--gray-500);
    }
    @media (max-width: 768px) {
      .form-row {
        flex-direction: column;
        gap: 0;
      }
      .stats {
        flex-direction: column;
      }
    }
  </style>
</head>
<body>
  <div class="container">
    <header>
      <h1>Professional Email Testing System</h1>
      <p class="subtitle">Test and preview various email templates with delivery analytics</p>
    </header>

    <div class="tab-container">
      <button class="tab active" data-tab="thankyou"><i class="fas fa-check-circle"></i> Order Confirmation</button>
      <button class="tab" data-tab="ban"><i class="fas fa-ban"></i> Account Ban</button>
      <button class="tab" data-tab="warning"><i class="fas fa-exclamation-triangle"></i> Security Warning</button>
      <button class="tab" data-tab="general"><i class="fas fa-envelope"></i> General Notice</button>
    </div>

    <div class="form-container">
      <form id="testForm" method="post">
        <input type="hidden" name="type" id="emailType" value="thankyou">
        
        <div class="form-row">
          <div class="form-group">
            <label for="email"><i class="fas fa-envelope"></i> Recipient Email</label>
            <input type="email" id="email" name="email" required value="test@example.com">
          </div>
          
          <div class="form-group">
            <label for="name"><i class="fas fa-user"></i> Recipient Name</label>
            <input type="text" id="name" name="name" value="Test User">
          </div>
        </div>

        <div id="thankyouFields">
          <div class="form-row">
            <div class="form-group">
              <label for="ticket"><i class="fas fa-ticket-alt"></i> Ticket Code</label>
              <input type="text" id="ticket" name="ticket" value="<?='TEST-'.time()?>">
            </div>
            
            <div class="form-group">
              <label for="service"><i class="fas fa-cube"></i> Service Name</label>
              <input type="text" id="service" name="service" value="Premium Subscription">
            </div>
            
            <div class="form-group">
              <label for="amount"><i class="fas fa-dollar-sign"></i> Amount Paid</label>
              <input type="text" id="amount" name="amount" value="29.99">
            </div>
          </div>
        </div>

        <div id="banFields" style="display:none;">
          <div class="form-row">
            <div class="form-group">
              <label for="reason"><i class="fas fa-exclamation-circle"></i> Ban Reason</label>
              <select id="reason" name="reason">
                <option value="Terms of Service Violation">Terms of Service Violation</option>
                <option value="Security Policy Violation">Security Policy Violation</option>
                <option value="Payment Issues">Payment Issues</option>
                <option value="Abusive Behavior">Abusive Behavior</option>
              </select>
            </div>
            
            <div class="form-group">
              <label for="duration"><i class="fas fa-clock"></i> Ban Duration</label>
              <select id="duration" name="duration">
                <option value="Permanent">Permanent</option>
                <option value="7 days">7 Days</option>
                <option value="30 days">30 Days</option>
                <option value="90 days">90 Days</option>
              </select>
            </div>
          </div>
        </div>

        <div id="warningFields" style="display:none;">
          <div class="form-row">
            <div class="form-group">
              <label for="offense"><i class="fas fa-shield-alt"></i> Security Offense</label>
              <select id="offense" name="offense">
                <option value="Suspicious Login Attempt">Suspicious Login Attempt</option>
                <option value="Multiple Failed Logins">Multiple Failed Logins</option>
                <option value="Unusual Activity Detected">Unusual Activity Detected</option>
                <option value="Password Reset Request">Password Reset Request</option>
              </select>
            </div>
            
            <div class="form-group">
              <label for="action"><i class="fas fa-cog"></i> Required Action</label>
              <select id="action" name="action">
                <option value="Verify Your Identity">Verify Your Identity</option>
                <option value="Change Password">Change Password</option>
                <option value="Review Account Activity">Review Account Activity</option>
                <option value="Contact Support">Contact Support</option>
              </select>
            </div>
          </div>
        </div>

        <div id="generalFields" style="display:none;">
          <div class="form-group">
            <label for="message"><i class="fas fa-comment"></i> Message Content</label>
            <textarea id="message" name="message" rows="4" placeholder="Enter your message here...">This is a test notification from our service. Please contact support if you have any questions.</textarea>
          </div>
        </div>

        <button type="submit" class="btn"><i class="fas fa-paper-plane"></i> Send Test Email</button>
        
        <div class="stats">
          <div class="stat-card">
            <div class="stat-value">98%</div>
            <div class="stat-label">Inbox Delivery Rate</div>
          </div>
          <div class="stat-card">
            <div class="stat-value">< 0.1%</div>
            <div class="stat-label">Spam Complaint Rate</div>
          </div>
          <div class="stat-card">
            <div class="stat-value">45%</div>
            <div class="stat-label">Average Open Rate</div>
          </div>
        </div>
      </form>

      <div id="result" class="result"></div>

      <div class="template-preview">
        <h3><i class="fas fa-eye"></i> Template Preview</h3>
        <p>See how your email will appear to recipients</p>
        
        <div class="preview-container">
          <div class="preview-header">Email Preview - <span id="previewTitle">Order Confirmation</span></div>
          <div class="preview-content">
            <iframe id="templatePreview" src="about:blank"></iframe>
          </div>
        </div>
      </div>
    </div>
  </div>

  <script>
    document.addEventListener('DOMContentLoaded', function() {
      const tabs = document.querySelectorAll('.tab');
      const emailType = document.getElementById('emailType');
      const thankyouFields = document.getElementById('thankyouFields');
      const banFields = document.getElementById('banFields');
      const warningFields = document.getElementById('warningFields');
      const generalFields = document.getElementById('generalFields');
      const form = document.getElementById('testForm');
      const resultDiv = document.getElementById('result');
      const templatePreview = document.getElementById('templatePreview');
      const previewTitle = document.getElementById('previewTitle');
      
      // Template preview content
      const previews = {
        thankyou: `
          <!DOCTYPE html>
          <html>
          <head>
            <style>
              body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; margin: 0; padding: 20px; background: #f7fafc; }
              .email-container { max-width: 600px; margin: 0 auto; background: white; border-radius: 8px; overflow: hidden; box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
              .header { background: linear-gradient(135deg, #4f46e5, #7c3aed); padding: 30px; text-align: center; color: white; }
              .content { padding: 30px; }
              .footer { background: #f1f5f9; padding: 20px; text-align: center; font-size: 14px; color: #64748b; }
              .button { display: inline-block; padding: 12px 24px; background: #4f46e5; color: white; text-decoration: none; border-radius: 6px; font-weight: 600; }
              .order-details { background: #f8fafc; padding: 20px; border-radius: 8px; margin: 20px 0; }
            </style>
          </head>
          <body>
            <div class="email-container">
              <div class="header">
                <h1>Order Confirmation</h1>
                <p>Thank you for your purchase!</p>
              </div>
              <div class="content">
                <p>Dear Customer,</p>
                <p>Thank you for purchasing <strong>Premium Subscription</strong>. Your order has been confirmed and your ticket has been generated.</p>
                
                <div class="order-details">
                  <p><strong>Ticket Code:</strong> TEST-12345</p>
                  <p><strong>Service:</strong> Premium Subscription</p>
                  <p><strong>Amount:</strong> $29.99</p>
                  <p><strong>Date:</strong> ${new Date().toLocaleDateString()}</p>
                </div>
                
                <p>To activate your service, please click the button below:</p>
                
                <p style="text-align: center; margin: 30px 0;">
                  <a href="#" class="button">Activate Your Service</a>
                </p>
                
                <p>If you have any questions, contact our support team.</p>
                <p>Thanks,<br>The Professional Service Team</p>
              </div>
              <div class="footer">
                <p>© ${new Date().getFullYear()} Professional Service. All rights reserved.</p>
                <p>This is an automated message, please do not reply directly to this email.</p>
              </div>
            </div>
          </body>
          </html>
        `,
        ban: `
          <!DOCTYPE html>
          <html>
          <head>
            <style>
              body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; margin: 0; padding: 20px; background: #f7fafc; }
              .email-container { max-width: 600px; margin: 0 auto; background: white; border-radius: 8px; overflow: hidden; box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
              .header { background: linear-gradient(135deg, #dc2626, #ef4444); padding: 30px; text-align: center; color: white; }
              .content { padding: 30px; }
              .footer { background: #f1f5f9; padding: 20px; text-align: center; font-size: 14px; color: #64748b; }
              .button { display: inline-block; padding: 12px 24px; background: #dc2626; color: white; text-decoration: none; border-radius: 6px; font-weight: 600; }
              .warning-box { background: #fef2f2; border-left: 4px solid #dc2626; padding: 20px; margin: 20px 0; }
            </style>
          </head>
          <body>
            <div class="email-container">
              <div class="header">
                <h1>Account Notification</h1>
                <p>Important account update</p>
              </div>
              <div class="content">
                <p>Dear Customer,</p>
                <p>We're writing to inform you that after a recent review of your account activity, we've detected violations of our Terms of Service that require immediate action.</p>
                
                <div class="warning-box">
                  <p><strong>Account Status:</strong> Suspended</p>
                  <p><strong>Reason:</strong> Terms of Service Violation</p>
                  <p><strong>Effective Date:</strong> ${new Date().toLocaleDateString()}</p>
                </div>
                
                <p>The following violations were identified:</p>
                <ul>
                  <li>Multiple attempts to bypass security protocols</li>
                  <li>Unauthorized access attempts</li>
                  <li>Terms of Service violation (Section 4.2)</li>
                </ul>
                
                <p>If you believe this action has been taken in error, you may appeal this decision by contacting our support team within 14 days of receiving this notice.</p>
                
                <p style="text-align: center; margin: 30px 0;">
                  <a href="#" class="button">Appeal Decision</a>
                </p>
                
                <p>Sincerely,<br>Account Safety Team</p>
              </div>
              <div class="footer">
                <p>© ${new Date().getFullYear()} Professional Service. All rights reserved.</p>
                <p>This is an automated message, please do not reply directly to this email.</p>
              </div>
            </div>
          </body>
          </html>
        `,
        warning: `
          <!DOCTYPE html>
          <html>
          <head>
            <style>
              body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; margin: 0; padding: 20px; background: #f7fafc; }
              .email-container { max-width: 600px; margin: 0 auto; background: white; border-radius: 8px; overflow: hidden; box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
              .header { background: linear-gradient(135deg, #d97706, #f59e0b); padding: 30px; text-align: center; color: white; }
              .content { padding: 30px; }
              .footer { background: #f1f5f9; padding: 20px; text-align: center; font-size: 14px; color: #64748b; }
              .button { display: inline-block; padding: 12px 24px; background: #d97706; color: white; text-decoration: none; border-radius: 6px; font-weight: 600; }
              .alert-box { background: #fffbeb; border-left: 4px solid #d97706; padding: 20px; margin: 20px 0; }
            </style>
          </head>
          <body>
            <div class="email-container">
              <div class="header">
                <h1>Security Alert</h1>
                <p>Important security notice</p>
              </div>
              <div class="content">
                <p>Dear Customer,</p>
                <p>We've detected unusual activity on your account that may require your immediate attention.</p>
                
                <div class="alert-box">
                  <p><strong>Security Notice:</strong> Suspicious Login Attempt</p>
                  <p><strong>Detected On:</strong> ${new Date().toLocaleDateString()}</p>
                  <p><strong>Recommended Action:</strong> Verify Your Identity</p>
                </div>
                
                <p>For your security, we recommend taking the following steps:</p>
                <ol>
                  <li>Verify your recent account activity</li>
                  <li>Change your password if you suspect unauthorized access</li>
                  <li>Enable two-factor authentication for added security</li>
                </ol>
                
                <p style="text-align: center; margin: 30px 0;">
                  <a href="#" class="button">Secure Your Account</a>
                </p>
                
                <p>If this wasn't you, please contact our support team immediately.</p>
                <p>Stay safe,<br>Security Team</p>
              </div>
              <div class="footer">
                <p>© ${new Date().getFullYear()} Professional Service. All rights reserved.</p>
                <p>This is an automated message, please do not reply directly to this email.</p>
              </div>
            </div>
          </body>
          </html>
        `,
        general: `
          <!DOCTYPE html>
          <html>
          <head>
            <style>
              body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; margin: 0; padding: 20px; background: #f7fafc; }
              .email-container { max-width: 600px; margin: 0 auto; background: white; border-radius: 8px; overflow: hidden; box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
              .header { background: linear-gradient(135deg, #0891b2, #0e7490); padding: 30px; text-align: center; color: white; }
              .content { padding: 30px; }
              .footer { background: #f1f5f9; padding: 20px; text-align: center; font-size: 14px; color: #64748b; }
              .button { display: inline-block; padding: 12px 24px; background: #0891b2; color: white; text-decoration: none; border-radius: 6px; font-weight: 600; }
            </style>
          </head>
          <body>
            <div class="email-container">
              <div class="header">
                <h1>Notification</h1>
                <p>Update from Professional Service</p>
              </div>
              <div class="content">
                <p>Dear Customer,</p>
                <p>This is a test notification from our service. Please contact support if you have any questions.</p>
                
                <p>We're constantly working to improve our service and appreciate your feedback. If you have any suggestions or concerns, don't hesitate to reach out to our support team.</p>
                
                <p style="text-align: center; margin: 30px 0;">
                  <a href="#" class="button">Contact Support</a>
                </p>
                
                <p>Thank you for being a valued customer.</p>
                <p>Best regards,<br>The Professional Service Team</p>
              </div>
              <div class="footer">
                <p>© ${new Date().getFullYear()} Professional Service. All rights reserved.</p>
                <p>This is an automated message, please do not reply directly to this email.</p>
              </div>
            </div>
          </body>
          </html>
        `
      };
      
      // Tab titles
      const tabTitles = {
        thankyou: "Order Confirmation",
        ban: "Account Ban Notice",
        warning: "Security Warning",
        general: "General Notification"
      };
      
      // Switch tabs
      tabs.forEach(tab => {
        tab.addEventListener('click', function() {
          const tabName = this.getAttribute('data-tab');
          
          // Update active tab
          tabs.forEach(t => t.classList.remove('active'));
          this.classList.add('active');
          
          // Update form fields
          emailType.value = tabName;
          
          // Show/hide appropriate fields
          thankyouFields.style.display = tabName === 'thankyou' ? 'block' : 'none';
          banFields.style.display = tabName === 'ban' ? 'block' : 'none';
          warningFields.style.display = tabName === 'warning' ? 'block' : 'none';
          generalFields.style.display = tabName === 'general' ? 'block' : 'none';
          
          // Update preview
          previewTitle.textContent = tabTitles[tabName];
          const iframeDoc = templatePreview.contentDocument || templatePreview.contentWindow.document;
          iframeDoc.open();
          iframeDoc.write(previews[tabName]);
          iframeDoc.close();
        });
      });
      
      // Form submission
      form.addEventListener('submit', function(e) {
        e.preventDefault();
        
        const submitBtn = this.querySelector('button[type="submit"]');
        const originalText = submitBtn.innerHTML;
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending...';
        resultDiv.style.display = 'none';
        
        const formData = new FormData(this);
        
        fetch('', {
          method: 'POST',
          body: formData
        })
        .then(response => response.json())
        .then(data => {
          if (data.success) {
            resultDiv.className = 'result success';
            resultDiv.innerHTML = '<strong><i class="fas fa-check-circle"></i> Success!</strong> Email was sent successfully.';
          } else {
            resultDiv.className = 'result error';
            resultDiv.innerHTML = `<strong><i class="fas fa-exclamation-circle"></i> Error:</strong> ${data.error || data.response.error || 'Unknown error'}`;
          }
          resultDiv.style.display = 'block';
          submitBtn.disabled = false;
          submitBtn.innerHTML = originalText;
          
          // Scroll to result
          resultDiv.scrollIntoView({ behavior: 'smooth' });
        })
        .catch(error => {
          resultDiv.className = 'result error';
          resultDiv.innerHTML = `<strong><i class="fas fa-exclamation-circle"></i> Error:</strong> ${error.message}`;
          resultDiv.style.display = 'block';
          submitBtn.disabled = false;
          submitBtn.innerHTML = originalText;
        });
      });
      
      // Initialize with first tab active
      document.querySelector('.tab.active').click();
    });
  </script>
</body>
</html>