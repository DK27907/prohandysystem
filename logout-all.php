<?php
// logout-all.php
ob_start();

require_once __DIR__ . '/includes/config/constants.php';
require_once __DIR__ . '/includes/config/database.php';
require_once __DIR__ . '/includes/config/session.php';

global $pdo;

requireLogin();

$user_id = $_SESSION['user_id'];
$base_url = '/handyman_platform';

try {
    // Update all active sessions for this user to inactive
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    
    if (in_array('user_sessions', $tables)) {
        $stmt = $pdo->prepare("
            UPDATE user_sessions 
            SET is_active = 0, logout_time = NOW() 
            WHERE user_id = ? AND is_active = 1
        ");
        $stmt->execute([$user_id]);
    }
    
    // Log the activity
    if (in_array('activity_logs', $tables)) {
        $log_stmt = $pdo->prepare("
            INSERT INTO activity_logs (user_id, action, details, ip_address, created_at) 
            VALUES (?, 'logout_all', 'Logged out from all devices', ?, NOW())
        ");
        $log_stmt->execute([$user_id, $_SERVER['REMOTE_ADDR'] ?? null]);
    }
    
    // Destroy current session
    session_destroy();
    
    // Redirect to login
    header('Location: ' . $base_url . '/login.php?message=sessions_terminated');
    exit();
    
} catch (PDOException $e) {
    error_log("Error in logout-all: " . $e->getMessage());
    header('Location: ' . $base_url . '/settings.php?error=logout_failed');
    exit();
}
?>