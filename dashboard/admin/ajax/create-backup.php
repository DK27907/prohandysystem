<?php
/**
 * AJAX: Create Database Backup
 * Creates a new database backup file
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

// Helper function to format bytes
if (!function_exists('formatBytes')) {
    function formatBytes($bytes, $precision = 2) {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= pow(1024, $pow);
        return round($bytes, $precision) . ' ' . $units[$pow];
    }
}

try {
    // Create backup directory if it doesn't exist
    $backup_dir = BASE_PATH . 'backups/';
    if (!is_dir($backup_dir)) {
        mkdir($backup_dir, 0777, true);
    }
    
    // Generate filename
    $filename = 'backup_' . date('Y-m-d_H-i-s') . '.sql';
    $filepath = $backup_dir . $filename;
    
    // Get database name
    $dbname = $pdo->query("SELECT DATABASE()")->fetchColumn();
    
    // Start backup file
    $content = "-- Database backup created on " . date('Y-m-d H:i:s') . "\n";
    $content .= "-- Database: " . $dbname . "\n\n";
    file_put_contents($filepath, $content);
    
    // Get all tables
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    
    foreach ($tables as $table) {
        // Get create table syntax
        $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetch();
        if ($create) {
            file_put_contents($filepath, "\n" . $create['Create Table'] . ";\n\n", FILE_APPEND);
        }
        
        // Get table data
        $rows = $pdo->query("SELECT * FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($rows)) {
            foreach ($rows as $row) {
                $cols = array_keys($row);
                $vals = array_values($row);
                
                // Escape values
                $escaped_vals = array_map(function($val) use ($pdo) {
                    return is_null($val) ? 'NULL' : $pdo->quote($val);
                }, $vals);
                
                $insert = "INSERT INTO `$table` (`" . implode('`, `', $cols) . "`) VALUES (" . implode(', ', $escaped_vals) . ");\n";
                file_put_contents($filepath, $insert, FILE_APPEND);
            }
            file_put_contents($filepath, "\n", FILE_APPEND);
        }
    }
    
    // Update last backup time in settings
    $stmt = $pdo->prepare("
        INSERT INTO system_settings (setting_key, setting_value, updated_at) 
        VALUES ('last_backup', NOW(), NOW())
        ON DUPLICATE KEY UPDATE setting_value = NOW(), updated_at = NOW()
    ");
    $stmt->execute();
    
    // Log activity
    if (function_exists('logAdminAction')) {
        logAdminAction('backup', 'system', 0, "Created database backup: {$filename}");
    }
    
    echo json_encode([
        'success' => true,
        'filename' => $filename,
        'size' => formatBytes(filesize($filepath)),
        'message' => 'Backup created successfully'
    ]);
    
} catch (Exception $e) {
    error_log("Backup creation error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Error creating backup: ' . $e->getMessage()
    ]);
}