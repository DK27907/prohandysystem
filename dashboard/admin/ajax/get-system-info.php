<?php
/**
 * AJAX: Get System Information
 * Returns real-time system metrics for the admin dashboard
 */

// Start output buffering
ob_start();

// Define base path
define('BASE_PATH', dirname(__DIR__) . '/');

// Include required files
require_once BASE_PATH . 'includes/config/constants.php';
require_once BASE_PATH . 'includes/config/database.php';
require_once BASE_PATH . 'includes/config/session.php';
require_once BASE_PATH . 'includes/functions/admin_functions.php';

// Set JSON header
header('Content-Type: application/json');

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin') {
    echo json_encode([
        'success' => false,
        'error' => 'Unauthorized access'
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
    // Initialize response data
    $response = [
        'success' => true,
        'performance' => [
            'active_sessions' => 0,
            'db_connections' => 0,
            'slow_queries' => 0,
            'cache_hit_rate' => 85, // Simulated, could be stored in system settings
            'memory_usage' => 0
        ],
        'system_info' => [
            'disk_usage_percent' => 0,
            'disk_total' => '0 B',
            'disk_free' => '0 B',
            'disk_used' => '0 B',
            'load_average' => [0, 0, 0],
            'server_time' => date('Y-m-d H:i:s'),
            'memory_limit' => ini_get('memory_limit'),
            'php_version' => phpversion()
        ],
        'maintenance' => [
            'mode' => false,
            'message' => '',
            'end_time' => null
        ]
    ];

    // Check if tables exist
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

    // Get active sessions (users who logged in within last 15 minutes)
    if (in_array('users', $tables)) {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as count 
            FROM users 
            WHERE last_login > DATE_SUB(NOW(), INTERVAL 15 MINUTE)
        ");
        $stmt->execute();
        $response['performance']['active_sessions'] = (int)$stmt->fetchColumn();
    }

    // Get database connections (MySQL specific)
    try {
        $stmt = $pdo->query("SHOW STATUS LIKE 'Threads_connected'");
        $response['performance']['db_connections'] = (int)$stmt->fetchColumn(1);
    } catch (PDOException $e) {
        // Fallback for non-MySQL databases
        $response['performance']['db_connections'] = 1;
    }

    // Get slow queries
    try {
        $stmt = $pdo->query("SHOW STATUS LIKE 'Slow_queries'");
        $response['performance']['slow_queries'] = (int)$stmt->fetchColumn(1);
    } catch (PDOException $e) {
        $response['performance']['slow_queries'] = 0;
    }

    // Get cache hit rate from system settings if available
    if (in_array('system_settings', $tables)) {
        $stmt = $pdo->prepare("
            SELECT setting_value 
            FROM system_settings 
            WHERE setting_key = 'cache_hit_rate'
        ");
        $stmt->execute();
        $cache_rate = $stmt->fetchColumn();
        if ($cache_rate) {
            $response['performance']['cache_hit_rate'] = (int)$cache_rate;
        }
    }

    // Calculate disk usage
    $disk_total = disk_total_space('/');
    $disk_free = disk_free_space('/');
    $disk_used = $disk_total - $disk_free;
    
    $response['system_info']['disk_usage_percent'] = round(($disk_used / $disk_total) * 100, 1);
    $response['system_info']['disk_total'] = formatBytes($disk_total);
    $response['system_info']['disk_free'] = formatBytes($disk_free);
    $response['system_info']['disk_used'] = formatBytes($disk_used);

    // Get load average (works on Linux/Unix, may not work on Windows)
    if (function_exists('sys_getloadavg')) {
        $load = sys_getloadavg();
        $response['system_info']['load_average'] = [
            round($load[0], 2),
            round($load[1], 2),
            round($load[2], 2)
        ];
    }

    // Get memory usage
    $memory_usage = memory_get_usage(true);
    $response['performance']['memory_usage'] = formatBytes($memory_usage);

    // Get MySQL server version
    try {
        $response['system_info']['mysql_version'] = $pdo->query("SELECT VERSION()")->fetchColumn();
    } catch (PDOException $e) {
        $response['system_info']['mysql_version'] = 'Unknown';
    }

    // Get database size
    try {
        $db_name = $pdo->query("SELECT DATABASE()")->fetchColumn();
        if ($db_name) {
            $stmt = $pdo->prepare("
                SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) as size_mb
                FROM information_schema.tables 
                WHERE table_schema = ?
            ");
            $stmt->execute([$db_name]);
            $db_size = $stmt->fetchColumn();
            $response['system_info']['database_size'] = $db_size ? $db_size . ' MB' : 'Unknown';
        }
    } catch (PDOException $e) {
        $response['system_info']['database_size'] = 'Unknown';
    }

    // Get maintenance mode status
    if (in_array('system_settings', $tables)) {
        $stmt = $pdo->prepare("
            SELECT setting_key, setting_value 
            FROM system_settings 
            WHERE setting_key IN ('maintenance_mode', 'maintenance_message', 'maintenance_end')
        ");
        $stmt->execute();
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            switch ($row['setting_key']) {
                case 'maintenance_mode':
                    $response['maintenance']['mode'] = ($row['setting_value'] == '1');
                    break;
                case 'maintenance_message':
                    $response['maintenance']['message'] = $row['setting_value'];
                    break;
                case 'maintenance_end':
                    $response['maintenance']['end_time'] = $row['setting_value'];
                    break;
            }
        }
    }

    // Get recent backups info
    $backup_dir = BASE_PATH . 'backups/';
    $backups = [];
    $total_backup_size = 0;
    
    if (is_dir($backup_dir)) {
        $files = glob($backup_dir . '*.sql');
        foreach ($files as $file) {
            $size = filesize($file);
            $total_backup_size += $size;
            $backups[] = [
                'filename' => basename($file),
                'size' => formatBytes($size),
                'date' => date('Y-m-d H:i:s', filemtime($file))
            ];
        }
        // Sort by date descending
        usort($backups, function($a, $b) {
            return strtotime($b['date']) - strtotime($a['date']);
        });
    }
    
    $response['backups'] = [
        'total_size' => formatBytes($total_backup_size),
        'count' => count($backups),
        'recent' => array_slice($backups, 0, 5)
    ];

    // Get PHP error log size and last errors
    $error_log = ini_get('error_log');
    $response['error_log'] = [];
    if ($error_log && file_exists($error_log)) {
        $response['error_log'] = [
            'size' => formatBytes(filesize($error_log)),
            'last_modified' => date('Y-m-d H:i:s', filemtime($error_log))
        ];
    }

    // Get system uptime (Linux/Unix only)
    if (file_exists('/proc/uptime')) {
        $uptime = (float)file_get_contents('/proc/uptime');
        $days = floor($uptime / 86400);
        $hours = floor(($uptime % 86400) / 3600);
        $minutes = floor(($uptime % 3600) / 60);
        
        $uptime_str = '';
        if ($days > 0) $uptime_str .= $days . 'd ';
        if ($hours > 0) $uptime_str .= $hours . 'h ';
        $uptime_str .= $minutes . 'm';
        
        $response['system_info']['uptime'] = $uptime_str;
    } else {
        $response['system_info']['uptime'] = 'Unknown';
    }

    // Get number of online users (active in last 5 minutes)
    if (in_array('users', $tables)) {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as count 
            FROM users 
            WHERE last_activity > DATE_SUB(NOW(), INTERVAL 5 MINUTE)
        ");
        $stmt->execute();
        $response['performance']['online_users'] = (int)$stmt->fetchColumn();
    }

    // Get queue size (if using queues)
    if (in_array('job_queue', $tables)) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM job_queue WHERE status = 'pending'");
        $stmt->execute();
        $response['performance']['queue_size'] = (int)$stmt->fetchColumn();
    }

    // Get failed jobs count
    if (in_array('job_queue', $tables)) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM job_queue WHERE status = 'failed'");
        $stmt->execute();
        $response['performance']['failed_jobs'] = (int)$stmt->fetchColumn();
    }

    // Log this request for debugging (optional)
    if (isset($_GET['debug']) && $_GET['debug'] == '1') {
        error_log("System info requested by admin ID: " . $_SESSION['user_id']);
    }

    // Output the response
    echo json_encode($response, JSON_PRETTY_PRINT);

} catch (PDOException $e) {
    error_log("System info AJAX error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'error' => 'Database error: ' . $e->getMessage()
    ]);
} catch (Exception $e) {
    error_log("System info AJAX general error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'error' => 'Server error: ' . $e->getMessage()
    ]);
}

// End output buffering
ob_end_flush();
?>