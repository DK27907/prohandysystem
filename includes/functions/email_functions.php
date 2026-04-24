<?php
// includes/functions/email_functions.php

require_once dirname(__DIR__) . '/config/constants.php';

// Include PHPMailer
if (file_exists(dirname(dirname(__DIR__)) . '/vendor/autoload.php')) {
    require_once dirname(dirname(__DIR__)) . '/vendor/autoload.php';
}

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

/**
 * MAIN FUNCTION - This is what your messaging.php calls
 * Alias for sendEmailWithPHPMailer for backward compatibility
 */
if (!function_exists('sendEmail')) {
    function sendEmail($to, $subject, $body, $recipientName = '') {
        return sendEmailWithPHPMailer($to, $subject, $body, $recipientName);
    }
}

/**
 * Send email using PHPMailer
 */
function sendEmailWithPHPMailer($to, $subject, $body, $recipientName = '') {
    // For development, log the email
    if (ENVIRONMENT === 'development') {
        error_log("==========================================");
        error_log("📧 DEVELOPMENT MODE - Email would be sent to: $to");
        error_log("📧 SUBJECT: $subject");
        error_log("==========================================");
        
        if (defined('SAVE_EMAILS_TO_FILE') && SAVE_EMAILS_TO_FILE) {
            if (!file_exists(EMAIL_LOG_PATH)) {
                mkdir(EMAIL_LOG_PATH, 0777, true);
            }
            $filename = EMAIL_LOG_PATH . '/' . date('Y-m-d_H-i-s') . '_' . preg_replace('/[^a-z0-9]/i', '_', $to) . '.html';
            file_put_contents($filename, $body);
            error_log("📧 Email saved to file: $filename");
        }
        
        // In development, return true for testing
        // Change this to false if you want to test the actual sending in development
        return true;
    }
    
    // PRODUCTION MODE - Actually send the email
    error_log("📧 PRODUCTION MODE - Attempting to send email to: $to");
    
    // Check if PHPMailer class exists
    if (!class_exists('PHPMailer\PHPMailer\PHPMailer')) {
        error_log("❌ PHPMailer class not found - falling back to mail()");
        return sendEmailWithMail($to, $subject, $body);
    }
    
    try {
        // Create a new PHPMailer instance
        $mail = new PHPMailer(true);
        
        // Enable verbose debug output (comment out in production)
        // $mail->SMTPDebug = SMTP::DEBUG_SERVER;
        
        // Server settings
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USER;
        $mail->Password   = SMTP_PASS;
        $mail->SMTPSecure = defined('SMTP_ENCRYPTION') ? SMTP_ENCRYPTION : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = SMTP_PORT;
        
        // Set timeout
        $mail->Timeout = 30; // seconds
        
        // Recipients
        $mail->setFrom(FROM_EMAIL, FROM_NAME);
        $mail->addAddress($to, $recipientName);
        $mail->addReplyTo(defined('REPLY_TO_EMAIL') ? REPLY_TO_EMAIL : FROM_EMAIL, FROM_NAME);
        
        // Content
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $body;
        $mail->AltBody = strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $body));
        
        $mail->send();
        error_log("✅ Email sent successfully to: $to");
        return true;
        
    } catch (PHPMailerException $e) {
        error_log("❌ PHPMailer Error to $to: " . $mail->ErrorInfo);
        // Try fallback
        return sendEmailWithMail($to, $subject, $body);
    } catch (Exception $e) {
        error_log("❌ General Error to $to: " . $e->getMessage());
        // Try fallback
        return sendEmailWithMail($to, $subject, $body);
    }
}

/**
 * Fallback to mail() function
 */
function sendEmailWithMail($to, $subject, $body) {
    error_log("📧 Attempting fallback mail() to: $to");
    
    $headers = "MIME-Version: 1.0\r\n";
    $headers .= "Content-type:text/html;charset=UTF-8\r\n";
    $headers .= "From: " . FROM_NAME . " <" . FROM_EMAIL . ">\r\n";
    $headers .= "Reply-To: " . (defined('REPLY_TO_EMAIL') ? REPLY_TO_EMAIL : FROM_EMAIL) . "\r\n";
    $headers .= "X-Mailer: PHP/" . phpversion() . "\r\n";
    
    $result = mail($to, $subject, $body, $headers);
    
    if ($result) {
        error_log("✅ Fallback mail() successful to: $to");
    } else {
        error_log("❌ Fallback mail() failed to: $to");
    }
    
    return $result;
}

/**
 * Send verification email
 */
function sendVerificationEmail($email, $firstName, $token) {
    $verificationLink = SITE_URL . 'verify.php?token=' . $token;
    
    // Load template
    $templatePath = EMAIL_TEMPLATES_PATH . 'verification.html';
    if (file_exists($templatePath)) {
        $template = file_get_contents($templatePath);
    } else {
        $template = getDefaultEmailTemplate();
    }
    
    // Replace placeholders
    $template = str_replace('{first_name}', $firstName, $template);
    $template = str_replace('{verification_link}', $verificationLink, $template);
    
    $subject = 'Verify Your Email - ' . SITE_NAME;
    
    return sendEmailWithPHPMailer($email, $subject, $template, $firstName);
}

/**
 * Send password reset email
 */
function sendPasswordResetEmail($email, $firstName, $token) {
    $resetLink = SITE_URL . 'reset-password.php?token=' . $token;
    
    // Load template
    $templatePath = EMAIL_TEMPLATES_PATH . 'password-reset.html';
    if (file_exists($templatePath)) {
        $template = file_get_contents($templatePath);
    } else {
        $template = getDefaultEmailTemplate();
    }
    
    // Replace placeholders
    $template = str_replace('{first_name}', $firstName, $template);
    $template = str_replace('{reset_link}', $resetLink, $template);
    
    $subject = 'Reset Your Password - ' . SITE_NAME;
    
    return sendEmailWithPHPMailer($email, $subject, $template, $firstName);
}

/**
 * Get default email template
 */
function getDefaultEmailTemplate() {
    return '<!DOCTYPE html>
<html>
<head>
    <title>{subject}</title>
</head>
<body>
    <h1>' . SITE_NAME . '</h1>
    <p>Hello {first_name},</p>
    <div>{content}</div>
</body>
</html>';
}

/**
 * Get base email template for announcements
 */
function getBaseEmailTemplate() {
    return '<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{subject} - ' . SITE_NAME . '</title>
    <style>
        body { 
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; 
            line-height: 1.6; 
            color: #333; 
            margin: 0;
            padding: 0;
            background-color: #f4f4f7;
        }
        .container { 
            max-width: 600px; 
            margin: 20px auto; 
            background: #fff; 
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        .header { 
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); 
            color: white; 
            padding: 30px; 
            text-align: center; 
        }
        .header h1 {
            margin: 0;
            font-size: 28px;
            font-weight: 600;
        }
        .content { 
            padding: 40px; 
            background: white; 
        }
        .content h2 {
            color: #2d3748;
            margin-top: 0;
        }
        .greeting {
            font-size: 18px;
            font-weight: 600;
            color: #2d3748;
            margin-bottom: 20px;
        }
        .message-box {
            background: #f8fafc;
            padding: 25px;
            border-radius: 8px;
            margin: 20px 0;
            border-left: 4px solid #667eea;
        }
        .button { 
            display: inline-block; 
            padding: 12px 30px; 
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); 
            color: white; 
            text-decoration: none; 
            border-radius: 50px; 
            font-weight: 600; 
            margin: 20px 0;
            transition: transform 0.3s ease;
        }
        .button:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(102,126,234,0.3);
        }
        .footer { 
            background: #f8fafc; 
            padding: 30px; 
            text-align: center; 
            font-size: 14px; 
            color: #718096;
            border-top: 1px solid #e2e8f0;
        }
        .footer a {
            color: #667eea;
            text-decoration: none;
        }
        .footer a:hover {
            text-decoration: underline;
        }
        @media only screen and (max-width: 600px) {
            .container { margin: 10px; }
            .header, .content, .footer { padding: 20px; }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>' . SITE_NAME . '</h1>
        </div>
        <div class="content">
            <div class="greeting">Hello {first_name},</div>
            <div class="message-box">
                {content}
            </div>
            <p style="text-align: center;">
                <a href="{site_url}" class="button">Visit Our Platform</a>
            </p>
        </div>
        <div class="footer">
            <p>&copy; ' . date('Y') . ' ' . SITE_NAME . '. All rights reserved.</p>
            <p>
                <a href="{site_url}">Home</a> |
                <a href="{site_url}/contact.php">Contact</a> |
                <a href="{site_url}/privacy.php">Privacy</a>
            </p>
        </div>
    </div>
</body>
</html>';
}

/**
 * Track announcement recipient
 */
function trackAnnouncementRecipient($pdo, $announcement_id, $recipient, $success) {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO announcement_recipients 
            (announcement_id, user_id, email, status, sent_at) 
            VALUES (?, ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $announcement_id,
            $recipient['id'] ?? null,
            $recipient['email'],
            $success ? 'sent' : 'failed'
        ]);
    } catch (PDOException $e) {
        error_log("Error tracking announcement recipient: " . $e->getMessage());
    }
}

/**
 * Update announcement progress
 */
function updateAnnouncementProgress($pdo, $announcement_id, $progress, $sent, $failed) {
    try {
        $stmt = $pdo->prepare("
            UPDATE announcements 
            SET progress = ?, sent_count = ?, failed_count = ?, updated_at = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$progress, $sent, $failed, $announcement_id]);
    } catch (PDOException $e) {
        error_log("Error updating announcement progress: " . $e->getMessage());
    }
}

/**
 * Complete announcement
 */
function completeAnnouncement($pdo, $announcement_id, $results) {
    try {
        $status = $results['failed'] == 0 ? 'completed' : ($results['success'] > 0 ? 'partial' : 'failed');
        $stmt = $pdo->prepare("
            UPDATE announcements 
            SET status = ?, progress = 100, sent_count = ?, failed_count = ?, completed_at = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$status, $results['success'], $results['failed'], $announcement_id]);
    } catch (PDOException $e) {
        error_log("Error completing announcement: " . $e->getMessage());
    }
}

/**
 * Send announcement to multiple recipients
 */
function sendAnnouncement($recipients, $subject, $message, $announcement_id = null, $pdo = null) {
    $results = [
        'success' => 0,
        'failed' => 0,
        'total' => count($recipients),
        'failed_recipients' => []
    ];
    
    // Load base template
    $baseTemplate = getBaseEmailTemplate();
    
    foreach ($recipients as $recipient) {
        try {
            // Personalize the message
            $fullName = trim(($recipient['first_name'] ?? '') . ' ' . ($recipient['last_name'] ?? ''));
            $personalizedMessage = str_replace(
                ['{first_name}', '{last_name}', '{full_name}'],
                [
                    $recipient['first_name'] ?? 'User',
                    $recipient['last_name'] ?? '',
                    $fullName ?: 'User'
                ],
                $message
            );
            
            // Create HTML email with template
            $emailBody = str_replace(
                ['{content}', '{first_name}', '{site_url}'],
                [
                    nl2br($personalizedMessage),
                    $recipient['first_name'] ?? 'User',
                    SITE_URL
                ],
                $baseTemplate
            );
            
            // Send email
            $sent = sendEmailWithPHPMailer(
                $recipient['email'], 
                $subject, 
                $emailBody, 
                $recipient['first_name'] ?? 'User'
            );
            
            if ($sent) {
                $results['success']++;
                
                if ($announcement_id && $pdo) {
                    trackAnnouncementRecipient($pdo, $announcement_id, $recipient, true);
                }
            } else {
                $results['failed']++;
                $results['failed_recipients'][] = $recipient['email'];
                
                if ($announcement_id && $pdo) {
                    trackAnnouncementRecipient($pdo, $announcement_id, $recipient, false);
                }
            }
            
        } catch (Exception $e) {
            $results['failed']++;
            $results['failed_recipients'][] = $recipient['email'] . ' (' . $e->getMessage() . ')';
            error_log("Announcement email error for {$recipient['email']}: " . $e->getMessage());
        }
        
        usleep(100000); // 0.1 seconds delay
    }
    
    return $results;
}

/**
 * Send bulk announcement in batches
 */
function sendBulkAnnouncement($recipients, $subject, $message, $announcement_id, $pdo, $batch_size = 50) {
    $allResults = [
        'success' => 0,
        'failed' => 0,
        'total' => count($recipients),
        'batches' => []
    ];
    
    $batches = array_chunk($recipients, $batch_size);
    $batch_count = count($batches);
    
    foreach ($batches as $index => $batch) {
        $batchResults = sendAnnouncement($batch, $subject, $message, $announcement_id, $pdo);
        
        $allResults['success'] += $batchResults['success'];
        $allResults['failed'] += $batchResults['failed'];
        $allResults['batches'][] = [
            'batch' => $index + 1,
            'total' => $batchResults['total'],
            'success' => $batchResults['success'],
            'failed' => $batchResults['failed']
        ];
        
        if ($pdo) {
            $progress = round(($index + 1) / $batch_count * 100);
            updateAnnouncementProgress($pdo, $announcement_id, $progress, $allResults['success'], $allResults['failed']);
        }
        
        if ($index < $batch_count - 1) {
            sleep(1);
        }
    }
    
    if ($pdo) {
        completeAnnouncement($pdo, $announcement_id, $allResults);
    }
    
    return $allResults;
}

/**
 * Get recipient count by type
 */
function getRecipientCount($pdo, $type = 'all') {
    try {
        switch ($type) {
            case 'all':
                return (int)$pdo->query("SELECT COUNT(*) FROM users WHERE deleted_at IS NULL")->fetchColumn();
            case 'homeowners':
                return (int)$pdo->query("SELECT COUNT(*) FROM users WHERE user_type = 'homeowner' AND deleted_at IS NULL")->fetchColumn();
            case 'handymen':
                return (int)$pdo->query("SELECT COUNT(*) FROM users WHERE user_type = 'handyman' AND deleted_at IS NULL")->fetchColumn();
            case 'admins':
                return (int)$pdo->query("SELECT COUNT(*) FROM users WHERE user_type = 'admin' AND deleted_at IS NULL")->fetchColumn();
            case 'active':
                return (int)$pdo->query("SELECT COUNT(*) FROM users WHERE account_status = 'active' AND deleted_at IS NULL")->fetchColumn();
            case 'pending':
                return (int)$pdo->query("SELECT COUNT(*) FROM users WHERE account_status = 'pending' AND deleted_at IS NULL")->fetchColumn();
            default:
                return 0;
        }
    } catch (PDOException $e) {
        error_log("Error getting recipient count: " . $e->getMessage());
        return 0;
    }
}

/**
 * Get recipients by type
 */
function getRecipients($pdo, $type = 'all') {
    try {
        $sql = "SELECT id, email, first_name, last_name FROM users WHERE deleted_at IS NULL";
        
        switch ($type) {
            case 'homeowners':
                $sql .= " AND user_type = 'homeowner'";
                break;
            case 'handymen':
                $sql .= " AND user_type = 'handyman'";
                break;
            case 'admins':
                $sql .= " AND user_type = 'admin'";
                break;
            case 'active':
                $sql .= " AND account_status = 'active'";
                break;
            case 'pending':
                $sql .= " AND account_status = 'pending'";
                break;
        }
        
        $sql .= " ORDER BY first_name, last_name";
        
        return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        
    } catch (PDOException $e) {
        error_log("Error getting recipients: " . $e->getMessage());
        return [];
    }
}
?>