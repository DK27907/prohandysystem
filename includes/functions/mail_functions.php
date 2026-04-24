<?php
// includes/functions/mail_functions.php

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../config/mail_config.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

/**
 * Send email using PHPMailer with Gmail SMTP
 */
function sendMailPHPMailer($to, $subject, $body, $attachments = []) {
    
    // Log email attempt
    error_log("Attempting to send email to: $to with subject: $subject");
    
    // Development mode - save to file
    if (MAIL_DEV_MODE) {
        error_log("MAIL_DEV_MODE is true - logging to file instead of sending");
        return logEmailToFile($to, $subject, $body, $attachments);
    }
    
    // Production mode - send actual email
    $mail = new PHPMailer(true);
    
    try {
        // Enable verbose debug output (set to SMTP::DEBUG_SERVER for debugging)
        // $mail->SMTPDebug = SMTP::DEBUG_SERVER;
        $mail->SMTPDebug = SMTP::DEBUG_OFF; // Turn off in production
        
        // Server settings
        $mail->isSMTP();
        $mail->Host       = MAIL_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = MAIL_USERNAME;
        $mail->Password   = MAIL_PASSWORD;
        $mail->SMTPSecure = MAIL_ENCRYPTION;
        $mail->Port       = MAIL_PORT;
        
        // Set timeout and keepalive
        $mail->Timeout = 30; // seconds
        $mail->SMTPKeepAlive = true;
        
        // Recipients
        $mail->setFrom(MAIL_FROM, MAIL_FROM_NAME);
        $mail->addAddress($to);
        
        // Add reply-to if set
        if (defined('MAIL_REPLY_TO') && !empty(MAIL_REPLY_TO)) {
            $mail->addReplyTo(MAIL_REPLY_TO, MAIL_REPLY_TO_NAME ?? MAIL_FROM_NAME);
        }
        
        // Attachments
        if (!empty($attachments)) {
            foreach ($attachments as $attachment) {
                if (file_exists($attachment)) {
                    $mail->addAttachment($attachment);
                    error_log("Attachment added: $attachment");
                } else {
                    error_log("Attachment not found: $attachment");
                }
            }
        }
        
        // Content
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $body;
        $mail->AltBody = strip_tags($body);
        
        // Send email
        $mail->send();
        
        // Log success
        error_log("Email sent successfully to: $to");
        
        return [
            'success' => true,
            'message' => 'Email sent successfully'
        ];
        
    } catch (Exception $e) {
        // Log detailed error
        $error_message = "PHPMailer Error: " . $mail->ErrorInfo;
        error_log($error_message);
        
        // Get more details about the error
        $exception_message = $e->getMessage();
        error_log("Exception message: " . $exception_message);
        
        // Check for specific Gmail errors
        if (strpos($error_message, 'SMTP ERROR: 535') !== false) {
            $user_message = "Gmail authentication failed. Please check your app password.";
        } elseif (strpos($error_message, 'SMTP ERROR: 530') !== false) {
            $user_message = "Gmail requires secure connection. Please enable 2-factor authentication and use app password.";
        } elseif (strpos($error_message, 'Connection refused') !== false) {
            $user_message = "Could not connect to Gmail SMTP server. Check your internet connection.";
        } else {
            $user_message = "Email could not be sent. Please try again later.";
        }
        
        // Fallback to file logging
        error_log("Falling back to file logging for email to: $to");
        $log_result = logEmailToFile($to, $subject, $body, $attachments);
        
        return [
            'success' => false,
            'message' => $user_message,
            'debug_message' => $error_message,
            'fallback' => $log_result
        ];
    }
}

/**
 * Log email to file for development
 */
function logEmailToFile($to, $subject, $body, $attachments = []) {
    $log_dir = __DIR__ . '/../../logs/emails/';
    
    // Create directory if it doesn't exist
    if (!file_exists($log_dir)) {
        if (!mkdir($log_dir, 0777, true)) {
            error_log("Failed to create log directory: $log_dir");
            return [
                'success' => false,
                'message' => 'Failed to create log directory'
            ];
        }
    }
    
    // Check if directory is writable
    if (!is_writable($log_dir)) {
        error_log("Log directory is not writable: $log_dir");
        return [
            'success' => false,
            'message' => 'Log directory is not writable'
        ];
    }
    
    // Create unique filename
    $timestamp = date('Y-m-d_H-i-s');
    $filename = $log_dir . 'email_' . $timestamp . '.html';
    
    // Prepare email content with better formatting
    $content = "<!DOCTYPE html>\n";
    $content .= "<html>\n<head>\n";
    $content .= "    <meta charset='UTF-8'>\n";
    $content .= "    <title>Email Log - $timestamp</title>\n";
    $content .= "    <style>\n";
    $content .= "        body { font-family: Arial, sans-serif; line-height: 1.6; padding: 20px; }\n";
    $content .= "        .header { background: #f3f4f6; padding: 15px; border-radius: 8px; margin-bottom: 20px; }\n";
    $content .= "        .label { font-weight: bold; color: #374151; }\n";
    $content .= "        .value { color: #1f2937; margin-bottom: 10px; }\n";
    $content .= "        hr { border: 1px solid #e5e7eb; margin: 20px 0; }\n";
    $content .= "    </style>\n";
    $content .= "</head>\n<body>\n";
    $content .= "    <div class='header'>\n";
    $content .= "        <h2>📧 Email Log</h2>\n";
    $content .= "        <p><span class='label'>Date:</span> <span class='value'>" . date('Y-m-d H:i:s') . "</span></p>\n";
    $content .= "        <p><span class='label'>To:</span> <span class='value'>" . htmlspecialchars($to) . "</span></p>\n";
    $content .= "        <p><span class='label'>Subject:</span> <span class='value'>" . htmlspecialchars($subject) . "</span></p>\n";
    
    if (!empty($attachments)) {
        $content .= "        <p><span class='label'>Attachments:</span> <span class='value'>" . implode(', ', $attachments) . "</span></p>\n";
    }
    
    $content .= "    </div>\n";
    $content .= "    <hr>\n";
    $content .= "    " . $body . "\n";
    $content .= "</body>\n</html>";
    
    // Save to file
    if (file_put_contents($filename, $content) === false) {
        error_log("Failed to write email to file: $filename");
        return [
            'success' => false,
            'message' => 'Failed to write email to file'
        ];
    }
    
    // Also append to main log
    $main_log = $log_dir . 'emails.log';
    $log_entry = date('Y-m-d H:i:s') . " | To: $to | Subject: $subject | File: " . basename($filename) . "\n";
    file_put_contents($main_log, $log_entry, FILE_APPEND);
    
    error_log("Email logged to file: $filename");
    
    return [
        'success' => true,
        'message' => 'Email logged to file (development mode)',
        'file' => $filename
    ];
}

/**
 * Send test email to verify configuration
 */
function sendTestEmail($test_email = null) {
    if (!$test_email) {
        $test_email = MAIL_USERNAME;
    }
    
    $subject = "Test Email from ProHandyman - " . date('Y-m-d H:i:s');
    
    $body = "
    <!DOCTYPE html>
    <html>
    <head>
        <style>
            body {
                font-family: Arial, sans-serif;
                line-height: 1.6;
                color: #333;
                max-width: 600px;
                margin: 0 auto;
                padding: 20px;
            }
            .header {
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                color: white;
                padding: 30px;
                text-align: center;
                border-radius: 10px 10px 0 0;
            }
            .content {
                background: #f9fafb;
                padding: 30px;
                border-radius: 0 0 10px 10px;
            }
            .success {
                color: #059669;
                font-weight: bold;
                font-size: 18px;
                margin: 20px 0;
                padding: 15px;
                background: #ecfdf5;
                border-left: 4px solid #059669;
                border-radius: 5px;
            }
            .footer {
                margin-top: 30px;
                padding-top: 20px;
                border-top: 1px solid #e5e7eb;
                text-align: center;
                color: #6b7280;
                font-size: 14px;
            }
        </style>
    </head>
    <body>
        <div class='header'>
            <h1>📧 ProHandyman</h1>
            <p>Email Configuration Test</p>
        </div>
        <div class='content'>
            <h2>Test Email</h2>
            <p>This is a test email to verify that your email configuration is working correctly.</p>
            
            <div class='success'>
                ✓ If you're reading this, your email configuration is working!
            </div>
            
            <h3>Configuration Details:</h3>
            <ul>
                <li><strong>Time Sent:</strong> " . date('Y-m-d H:i:s') . "</li>
                <li><strong>SMTP Host:</strong> " . MAIL_HOST . "</li>
                <li><strong>SMTP Port:</strong> " . MAIL_PORT . "</li>
                <li><strong>Encryption:</strong> " . MAIL_ENCRYPTION . "</li>
                <li><strong>From:</strong> " . MAIL_FROM_NAME . " &lt;" . MAIL_FROM . "&gt;</li>
            </ul>
            
            <p>Your email system is now ready to send:</p>
            <ul>
                <li>🔐 Verification codes</li>
                <li>🎉 Welcome emails</li>
                <li>📋 Notification emails</li>
                <li>📊 System alerts</li>
            </ul>
        </div>
        <div class='footer'>
            <p>This is an automated test email from ProHandyman.</p>
            <p>&copy; " . date('Y') . " ProHandyman. All rights reserved.</p>
        </div>
    </body>
    </html>
    ";
    
    return sendMailPHPMailer($test_email, $subject, $body);
}

/**
 * Check if email configuration is valid
 */
function checkEmailConfiguration() {
    $checks = [
        'mail_dev_mode' => MAIL_DEV_MODE ? 'Development Mode' : 'Production Mode',
        'smtp_host' => MAIL_HOST,
        'smtp_port' => MAIL_PORT,
        'encryption' => MAIL_ENCRYPTION,
        'username' => substr(MAIL_USERNAME, 0, 3) . '***' . substr(MAIL_USERNAME, -10),
        'from_email' => MAIL_FROM,
        'from_name' => MAIL_FROM_NAME,
        'log_dir_exists' => file_exists(__DIR__ . '/../../logs/emails/') ? 'Yes' : 'No',
        'log_dir_writable' => is_writable(__DIR__ . '/../../logs/emails/') ? 'Yes' : 'No',
        'vendor_loaded' => class_exists('PHPMailer\PHPMailer\PHPMailer') ? 'Yes' : 'No'
    ];
    
    // Test Gmail app password format (should be 16 characters)
    $checks['app_password_format'] = (strlen(MAIL_PASSWORD) === 16) ? 'Valid (16 chars)' : 'Warning: Should be 16 characters';
    
    return $checks;
}
?>