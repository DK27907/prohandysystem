<?php
// ajax/resend-otp.php
require_once __DIR__ . '/../includes/config/constants.php';
require_once __DIR__ . '/../includes/config/database.php';
require_once __DIR__ . '/../includes/config/session.php';
require_once __DIR__ . '/../includes/functions/mail_functions.php';

header('Content-Type: application/json');

$data = json_decode(file_get_contents('php://input'), true);
$reset_id = $data['reset_id'] ?? 0;

if (!$reset_id) {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit();
}

try {
    global $pdo;
    
    // Get the reset record
    $stmt = $pdo->prepare("
        SELECT prt.*, u.first_name, u.email 
        FROM password_reset_tokens prt
        JOIN users u ON prt.user_id = u.id
        WHERE prt.id = ? AND prt.used_at IS NULL
    ");
    $stmt->execute([$reset_id]);
    $reset = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($reset) {
        // Generate new OTP
        $new_otp = sprintf("%06d", mt_rand(1, 999999));
        $expires = date('Y-m-d H:i:s', strtotime('+15 minutes'));
        
        // Update the record
        $stmt = $pdo->prepare("
            UPDATE password_reset_tokens 
            SET otp_code = ?, expires_at = ? 
            WHERE id = ?
        ");
        $stmt->execute([$new_otp, $expires, $reset_id]);
        
        // Send new OTP via email
        $subject = "New Password Reset OTP";
        $body = "
            <html>
            <head>
                <style>
                    body { font-family: Arial, sans-serif; line-height: 1.6; }
                    .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                    .header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 30px; text-align: center; border-radius: 10px 10px 0 0; }
                    .content { background: #f9f9f9; padding: 30px; border-radius: 0 0 10px 10px; }
                    .otp-code { font-size: 36px; font-weight: bold; letter-spacing: 5px; background: #f3f4f6; padding: 20px; border-radius: 10px; text-align: center; margin: 20px 0; }
                    .footer { text-align: center; margin-top: 30px; color: #666; font-size: 12px; }
                </style>
            </head>
            <body>
                <div class='container'>
                    <div class='header'>
                        <h2>Password Reset OTP</h2>
                    </div>
                    <div class='content'>
                        <p>Hello {$reset['first_name']},</p>
                        <p>You requested a new One-Time Password (OTP) for password reset:</p>
                        <div class='otp-code'>{$new_otp}</div>
                        <p>This code will expire in <strong>15 minutes</strong>.</p>
                        <p>If you didn't request this, please ignore this email or contact support.</p>
                    </div>
                    <div class='footer'>
                        <p>&copy; " . date('Y') . " Handyman Platform. All rights reserved.</p>
                    </div>
                </div>
            </body>
            </html>
        ";
        
        if (function_exists('sendMailPHPMailer') && sendMailPHPMailer($reset['email'], $subject, $body)) {
            echo json_encode(['success' => true]);
        } else {
            // Fallback to regular mail
            $headers = "MIME-Version: 1.0\r\n";
            $headers .= "Content-type:text/html;charset=UTF-8\r\n";
            $headers .= "From: Handyman Platform <noreply@handymanplatform.com>\r\n";
            
            if (mail($reset['email'], $subject, $body, $headers)) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to send email']);
            }
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid or expired reset request']);
    }
} catch (Exception $e) {
    error_log("Resend OTP Error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error occurred']);
}
?>