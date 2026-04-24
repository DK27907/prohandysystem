<?php
/**
 * AJAX: Get System Logs
 * Returns recent system activity logs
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
    // Get limit from GET parameter, default 50
    $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 50;
    $limit = min($limit, 100); // Max 100 logs
    
    // Check if activity_logs table exists
    $tables = $pdo->query("SHOW TABLES LIKE 'activity_logs'")->rowCount();
    if ($tables == 0) {
        echo json_encode([
            'success' => true,
            'logs' => []
        ]);
        exit();
    }
    
    // Get logs
    $stmt = $pdo->prepare("
        SELECT al.*, u.first_name, u.last_name, u.email 
        FROM activity_logs al
        LEFT JOIN users u ON al.user_id = u.id
        ORDER BY al.created_at DESC
        LIMIT ?
    ");
    $stmt->execute([$limit]);
    $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Format logs for display
    foreach ($logs as &$log) {
        if (!isset($log['first_name'])) {
            $log['first_name'] = 'System';
            $log['last_name'] = '';
        }
    }
    
    echo json_encode([
        'success' => true,
        'logs' => $logs
    ]);
    
} catch (Exception $e) {
    error_log("Error getting system logs: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Error retrieving logs'
    ]);
}