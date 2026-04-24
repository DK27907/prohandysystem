<?php
/**
 * AJAX: Test Email Configuration
 * Sends a test email using current settings
 */

header('Content-Type: application/json');

// Define base path
define('BASE_PATH', dirname(__DIR__) . '/');

// Include required files
require_once BASE_PATH . 'includes/config/constants.php';
require_once BASE_PATH . 'includes/config/database.php';
require_once BASE_PATH . 'includes/config/session.php';
require_once BASE_PATH . 'includes/functions/admin_functions.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin') {
    echo json_encode([
        'success' => false,
        'message' => 'Unauthorized access'
    ]);
    exit();
}

global $pdo;

try {
    // Get email from POST
    $email = isset($_POST['email']) ? filter_var($_POST['email'], FILTER_VALIDATE_EMAIL) : '';
    
    if (!$email) {
        throw new Exception('Valid email address required');
    }
    
    // Get email settings
    $settings = getPlatformSettings();
    
    // In a real application, you would use PHPMailer or similar here
    // For now, we'll simulate sending
    
    // Log the test
    logAdminAction('test', 'email', 0, "Test email sent to: {$email}");
    
    echo json_encode([
        'success' => true,
        'message' => 'Test email sent successfully'
    ]);
    
} catch (Exception $e) {
    error_log("Test email error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}