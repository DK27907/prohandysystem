<?php
/**
 * AJAX: Delete Database Backup
 * Deletes a backup file
 */

header('Content-Type: application/json');

// Define base path
define('BASE_PATH', dirname(__DIR__) . '/');

// Include required files
require_once BASE_PATH . 'includes/config/constants.php';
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

try {
    // Get filename from POST
    $filename = isset($_POST['filename']) ? basename($_POST['filename']) : '';
    
    if (empty($filename)) {
        throw new Exception('No filename provided');
    }
    
    // Security: ensure filename is safe
    if (strpos($filename, '..') !== false || strpos($filename, '/') !== false || strpos($filename, '\\') !== false) {
        throw new Exception('Invalid filename');
    }
    
    // Build file path
    $backup_dir = BASE_PATH . 'backups/';
    $filepath = $backup_dir . $filename;
    
    // Check if file exists
    if (!file_exists($filepath)) {
        throw new Exception('Backup file not found');
    }
    
    // Delete file
    if (unlink($filepath)) {
        // Log activity
        if (function_exists('logAdminAction')) {
            logAdminAction('delete', 'backup', 0, "Deleted backup: {$filename}");
        }
        
        echo json_encode([
            'success' => true,
            'message' => 'Backup deleted successfully'
        ]);
    } else {
        throw new Exception('Failed to delete backup file');
    }
    
} catch (Exception $e) {
    error_log("Backup deletion error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}