<?php
/**
 * AJAX: Check Maintenance Status
 * Returns current maintenance mode status
 */

header('Content-Type: application/json');

// Define base path
define('BASE_PATH', dirname(__DIR__) . '/');

// Include required files
require_once BASE_PATH . 'includes/config/constants.php';
require_once BASE_PATH . 'includes/config/database.php';
require_once BASE_PATH . 'includes/config/session.php';
require_once BASE_PATH . 'includes/functions/maintenance-functions.php';

global $pdo;

try {
    $response = [
        'success' => true,
        'maintenance_mode' => isMaintenanceModeActive($pdo),
        'message' => getMaintenanceMessage($pdo),
        'end_time' => getMaintenanceEndTime($pdo)
    ];
    
    echo json_encode($response);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}