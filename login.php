<?php
// test-email.php
require_once 'includes/functions/mail_functions.php';

$result = sendMailPHPMailer(
    'test@example.com',
    'Test Email from Handyman Platform',
    '<h1>Hello!</h1><p>This is a test email from your Handyman Platform.</p><p>If you see this, the email system is working!</p>'
);

echo "<h2>Email Test Result</h2>";
echo "<pre>";
print_r($result);
echo "</pre>";

if ($result['success']) {
    echo "<p style='color:green'>✓ Email system is working!</p>";
    if (MAIL_DEV_MODE) {
        echo "<p>Check the <strong>logs/emails/</strong> folder to see the saved email.</p>";
    }
} else {
    echo "<p style='color:red'>✗ Error: " . $result['message'] . "</p>";
}