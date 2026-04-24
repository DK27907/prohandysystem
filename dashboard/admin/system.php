<?php
// dashboard/admin/system.php
ob_start();
define('PAGE_TITLE', 'System Settings');

require_once __DIR__ . '/../../includes/config/constants.php';
require_once __DIR__ . '/../../includes/config/database.php';
require_once __DIR__ . '/../../includes/config/session.php';
require_once __DIR__ . '/../../includes/functions/admin_functions.php';

// Add the updateSystemSetting function if it doesn't exist
if (!function_exists('updateSystemSetting')) {
    function updateSystemSetting($key, $value) {
        global $pdo;
        try {
            $stmt = $pdo->prepare("
                INSERT INTO system_settings (setting_key, setting_value, updated_at) 
                VALUES (?, ?, NOW())
                ON DUPLICATE KEY UPDATE setting_value = ?, updated_at = NOW()
            ");
            return $stmt->execute([$key, $value, $value]);
        } catch (PDOException $e) {
            error_log("Error updating system setting: " . $e->getMessage());
            return false;
        }
    }
}

// Add logActivity function if it doesn't exist
if (!function_exists('logActivity')) {
    function logActivity($user_id, $action, $description) {
        global $pdo;
        try {
            $stmt = $pdo->prepare("
                INSERT INTO activity_logs (user_id, action, description, ip_address, created_at) 
                VALUES (?, ?, ?, ?, NOW())
            ");
            $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
            return $stmt->execute([$user_id, $action, $description, $ip]);
        } catch (PDOException $e) {
            error_log("Failed to log activity: " . $e->getMessage());
            return false;
        }
    }
}

// Add formatBytes function if it doesn't exist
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

// Add getTimeBasedGreeting function
if (!function_exists('getTimeBasedGreeting')) {
    function getTimeBasedGreeting() {
        $hour = date('H');
        if ($hour < 12) return 'Good Morning';
        if ($hour < 17) return 'Good Afternoon';
        return 'Good Evening';
    }
}

// Add formatTimeLoggedIn function
if (!function_exists('formatTimeLoggedIn')) {
    function formatTimeLoggedIn($login_time) {
        $diff = time() - $login_time;
        $minutes = floor($diff / 60);
        $hours = floor($minutes / 60);
        $days = floor($hours / 24);
        
        if ($days > 0) return $days . ' day' . ($days > 1 ? 's' : '');
        if ($hours > 0) return $hours . ' hour' . ($hours > 1 ? 's' : '');
        if ($minutes > 0) return $minutes . ' minute' . ($minutes > 1 ? 's' : '');
        return 'just now';
    }
}

requireLogin();
if (!isAdmin()) {
    header('Location: ' . SITE_URL . 'index.php');
    exit();
}

global $pdo;
$base_url = '/handyman_platform';
$greeting = getTimeBasedGreeting();

// Set login time if not set
if (!isset($_SESSION['login_time'])) {
    $_SESSION['login_time'] = time();
}
$time_logged_in = formatTimeLoggedIn($_SESSION['login_time']);

$success_message = '';
$error_message = '';

// Check maintenance mode status
$maintenance_mode = false;
$maintenance_message = '';
try {
    $stmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'maintenance_mode'");
    $stmt->execute();
    $maintenance_mode = ($stmt->fetchColumn() == '1');
    
    $stmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'maintenance_message'");
    $stmt->execute();
    $maintenance_message = $stmt->fetchColumn() ?: 'Site is under maintenance. Please check back later.';
} catch (PDOException $e) {
    error_log("Error checking maintenance mode: " . $e->getMessage());
}

// Handle settings update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'update_settings':
                $settings = $_POST['settings'] ?? [];
                
                try {
                    $stmt = $pdo->prepare("
                        INSERT INTO system_settings (setting_key, setting_value, updated_at) 
                        VALUES (?, ?, NOW())
                        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()
                    ");
                    
                    foreach ($settings as $key => $value) {
                        // Handle checkboxes (they don't send value when unchecked)
                        if ($value === 'on') {
                            $value = '1';
                        } elseif ($value === '') {
                            $value = '0';
                        }
                        $stmt->execute([$key, $value]);
                    }
                    
                    if (function_exists('logActivity')) {
                        logActivity($_SESSION['user_id'], 'update_settings', 'Updated system settings');
                    }
                    $success_message = 'System settings updated successfully';
                } catch (PDOException $e) {
                    $error_message = 'Failed to update settings: ' . $e->getMessage();
                    error_log("Settings update error: " . $e->getMessage());
                }
                break;
                
            case 'clear_cache':
                // Clear cache logic here
                $cache_dirs = [
                    __DIR__ . '/../../cache/',
                    __DIR__ . '/../../tmp/'
                ];
                
                $cleared = 0;
                $freed_space = 0;
                foreach ($cache_dirs as $dir) {
                    if (is_dir($dir)) {
                        $files = glob($dir . '*');
                        foreach ($files as $file) {
                            if (is_file($file)) {
                                $freed_space += filesize($file);
                                if (unlink($file)) {
                                    $cleared++;
                                }
                            }
                        }
                    }
                }
                
                if (function_exists('logActivity')) {
                    logActivity($_SESSION['user_id'], 'clear_cache', 'Cleared system cache');
                }
                $freed_formatted = formatBytes($freed_space);
                $success_message = "Cache cleared successfully. Removed {$cleared} files, freed {$freed_formatted}.";
                break;
                
            case 'run_backup':
                // Backup logic here
                $backup_dir = __DIR__ . '/../../backups/';
                if (!is_dir($backup_dir)) {
                    mkdir($backup_dir, 0777, true);
                }
                
                $filename = 'backup_' . date('Y-m-d_H-i-s') . '.sql';
                $filepath = $backup_dir . $filename;
                
                // Get database credentials from config
                $dbname = $pdo->query("SELECT DATABASE()")->fetchColumn();
                
                // Simple backup - create a file with current timestamp
                file_put_contents($filepath, "-- Database backup created on " . date('Y-m-d H:i:s') . "\n");
                file_put_contents($filepath, "-- Database: " . $dbname . "\n\n", FILE_APPEND);
                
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
                
                // Update last backup time
                updateSystemSetting('last_backup', date('Y-m-d H:i:s'));
                updateSystemSetting('last_backup_file', $filename);
                updateSystemSetting('last_backup_size', formatBytes(filesize($filepath)));
                
                if (function_exists('logActivity')) {
                    logActivity($_SESSION['user_id'], 'run_backup', "Created database backup: {$filename}");
                }
                $success_message = 'Backup created successfully: ' . $filename;
                break;
                
            case 'maintenance_mode':
                $mode = $_POST['mode'] ?? 'off';
                $enabled = ($mode == 'on') ? '1' : '0';
                updateSystemSetting('maintenance_mode', $enabled);
                
                // Also update the maintenance message if provided
                if (isset($_POST['settings']['maintenance_message'])) {
                    updateSystemSetting('maintenance_message', $_POST['settings']['maintenance_message']);
                    $maintenance_message = $_POST['settings']['maintenance_message'];
                }
                
                // Update maintenance end time if provided
                if (isset($_POST['maintenance_end']) && !empty($_POST['maintenance_end'])) {
                    updateSystemSetting('maintenance_end', $_POST['maintenance_end']);
                }
                
                // Update allowed IPs for bypass
                if (isset($_POST['allowed_ips'])) {
                    $ips = array_filter(array_map('trim', explode("\n", $_POST['allowed_ips'])));
                    updateSystemSetting('maintenance_allowed_ips', implode(',', $ips));
                }
                
                if (function_exists('logActivity')) {
                    logActivity($_SESSION['user_id'], 'maintenance_mode', 'Maintenance mode ' . ($mode == 'on' ? 'enabled' : 'disabled'));
                }
                
                $maintenance_mode = ($enabled == '1');
                $success_message = 'Maintenance mode ' . ($mode == 'on' ? 'enabled' : 'disabled');
                
                // If enabling maintenance mode, log all users out except admins
                if ($mode == 'on') {
                    // This would be handled by the maintenance check in other files
                }
                break;
                
            case 'delete_backup':
                if (isset($_POST['backup_file'])) {
                    $backup_file = basename($_POST['backup_file']); // Security: prevent directory traversal
                    $filepath = __DIR__ . '/../../backups/' . $backup_file;
                    if (file_exists($filepath) && is_file($filepath)) {
                        unlink($filepath);
                        $success_message = 'Backup deleted successfully';
                        logActivity($_SESSION['user_id'], 'delete_backup', "Deleted backup: {$backup_file}");
                    }
                }
                break;
        }
    }
}

// Get current settings
$settings = [];
try {
    // Check if system_settings table exists
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    
    if (in_array('system_settings', $tables)) {
        $stmt = $pdo->query("SELECT setting_key, setting_value, setting_type, description FROM system_settings ORDER BY setting_key");
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $settings[$row['setting_key']] = $row;
        }
    }
} catch (PDOException $e) {
    error_log("Error fetching settings: " . $e->getMessage());
}

// Get system info with real-time updates
$system_info = [
    'php_version' => phpversion(),
    'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown',
    'database_version' => $pdo->query("SELECT VERSION()")->fetchColumn(),
    'max_upload_size' => ini_get('upload_max_filesize'),
    'post_max_size' => ini_get('post_max_size'),
    'memory_limit' => ini_get('memory_limit'),
    'max_execution_time' => ini_get('max_execution_time') . ' seconds',
    'disk_total' => formatBytes(disk_total_space('/')),
    'disk_free' => formatBytes(disk_free_space('/')),
    'disk_used' => formatBytes(disk_total_space('/') - disk_free_space('/')),
    'disk_usage_percent' => round(((disk_total_space('/') - disk_free_space('/')) / disk_total_space('/')) * 100, 1),
    'server_time' => date('Y-m-d H:i:s'),
    'timezone' => date_default_timezone_get(),
    'load_average' => function_exists('sys_getloadavg') ? sys_getloadavg() : [0, 0, 0],
];

// Get system performance metrics
$performance = [
    'active_sessions' => 0,
    'db_connections' => 0,
    'slow_queries' => 0,
    'cache_hit_rate' => 85, // Simulated
];

try {
    // Count active sessions (simplified)
    $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE last_login > DATE_SUB(NOW(), INTERVAL 15 MINUTE)");
    $performance['active_sessions'] = (int)$stmt->fetchColumn();
    
    // Count DB connections (MySQL specific)
    $stmt = $pdo->query("SHOW STATUS LIKE 'Threads_connected'");
    $performance['db_connections'] = (int)$stmt->fetchColumn(1);
    
    // Count slow queries
    $stmt = $pdo->query("SHOW STATUS LIKE 'Slow_queries'");
    $performance['slow_queries'] = (int)$stmt->fetchColumn(1);
    
} catch (PDOException $e) {
    error_log("Error getting performance metrics: " . $e->getMessage());
}

// Get recent backups
$backup_dir = __DIR__ . '/../../backups/';
if (!file_exists($backup_dir)) {
    mkdir($backup_dir, 0777, true);
}
$backups = glob($backup_dir . '*.sql');
$backup_info = [];
$total_backup_size = 0;
foreach ($backups as $backup) {
    $size = filesize($backup);
    $total_backup_size += $size;
    $backup_info[] = [
        'filename' => basename($backup),
        'size' => formatBytes($size),
        'size_bytes' => $size,
        'date' => date('Y-m-d H:i:s', filemtime($backup))
    ];
}
// Sort by date descending
usort($backup_info, function($a, $b) {
    return strtotime($b['date']) - strtotime($a['date']);
});

// Get allowed IPs for maintenance bypass
$allowed_ips = [];
if (isset($settings['maintenance_allowed_ips'])) {
    $allowed_ips = explode(',', $settings['maintenance_allowed_ips']['setting_value'] ?? '');
}

// Get AJAX base URL
$ajax_base_url = $base_url . '/ajax/';

require_once __DIR__ . '/../../includes/components/header.php';
?>

<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<!-- jQuery -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<!-- Moment.js -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/moment.js/2.29.4/moment.min.js"></script>

<style>
:root {
    --primary: #667eea;
    --secondary: #764ba2;
    --gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    --success: #48bb78;
    --warning: #f6ad55;
    --danger: #f56565;
    --info: #4299e1;
    --dark: #2d3748;
    --light: #f7fafc;
    
    --shadow-sm: 0 4px 6px -1px rgba(0,0,0,0.1);
    --shadow-md: 0 10px 15px -3px rgba(0,0,0,0.1);
    --shadow-lg: 0 20px 25px -5px rgba(0,0,0,0.1);
    --shadow-xl: 0 25px 50px -12px rgba(102,126,234,0.25);
    
    --radius-sm: 0.375rem;
    --radius-md: 0.5rem;
    --radius-lg: 0.75rem;
    --radius-xl: 1rem;
    --radius-2xl: 1.5rem;
    --radius-3xl: 2rem;
    --radius-full: 9999px;
}

body {
    background: var(--gradient);
    min-height: 100vh;
    font-family: 'Inter', sans-serif;
}

.admin-wrapper {
    background: rgba(255,255,255,0.95);
    backdrop-filter: blur(10px);
    min-height: 100vh;
    border-radius: 40px 40px 0 0;
    margin-top: 20px;
    padding: 30px;
    box-shadow: 0 -20px 40px rgba(0,0,0,0.1);
}

/* Navigation Menu */
.nav-menu {
    background: white;
    border-radius: 15px;
    padding: 15px;
    margin-bottom: 30px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.08);
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
}

.nav-menu-item {
    display: inline-flex;
    align-items: center;
    padding: 12px 24px;
    margin: 0 2px;
    border-radius: 12px;
    color: var(--dark);
    text-decoration: none;
    transition: all 0.3s;
    font-weight: 500;
}

.nav-menu-item i {
    margin-right: 8px;
    font-size: 1.1rem;
}

.nav-menu-item:hover {
    background: var(--gradient);
    color: white;
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(102,126,234,0.3);
}

.nav-menu-item.active {
    background: var(--gradient);
    color: white;
}

/* Welcome Header */
.welcome-header {
    background: var(--gradient);
    border-radius: var(--radius-3xl);
    padding: 30px;
    color: white;
    margin-bottom: 30px;
    position: relative;
    overflow: hidden;
    box-shadow: var(--shadow-xl);
}

.welcome-header::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -50%;
    width: 200%;
    height: 200%;
    background: radial-gradient(circle, rgba(255,255,255,0.2) 0%, transparent 70%);
    animation: rotate 20s linear infinite;
}

@keyframes rotate {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}

@keyframes wave {
    0%,100%{transform:rotate(0deg)}10%{transform:rotate(14deg)}20%{transform:rotate(-8deg)}30%{transform:rotate(14deg)}40%{transform:rotate(-4deg)}50%{transform:rotate(10deg)}60%{transform:rotate(0deg)}
}

.waving-hand {
    display: inline-block;
    animation: wave 2.5s infinite;
    transform-origin: 70% 70%;
    font-size: 2.5rem;
}

.welcome-text {
    font-size: 2.5rem;
    font-weight: 700;
    margin-bottom: 10px;
}

/* Enhanced Time Info */
.time-info {
    background: rgba(0, 0, 0, 0.3);
    backdrop-filter: blur(10px);
    border-radius: var(--radius-full);
    padding: 15px 30px;
    display: inline-flex;
    align-items: center;
    gap: 30px;
    border: 2px solid rgba(255,215,0,0.3);
    box-shadow: 0 10px 30px rgba(0,0,0,0.3), 0 0 20px rgba(255,215,0,0.2);
    animation: glow 2s ease-in-out infinite;
}

@keyframes glow {
    0% { border-color: rgba(255,215,0,0.3); box-shadow: 0 10px 30px rgba(0,0,0,0.3), 0 0 20px rgba(255,215,0,0.2); }
    50% { border-color: rgba(255,215,0,0.8); box-shadow: 0 10px 30px rgba(0,0,0,0.3), 0 0 30px rgba(255,215,0,0.4); }
    100% { border-color: rgba(255,215,0,0.3); box-shadow: 0 10px 30px rgba(0,0,0,0.3), 0 0 20px rgba(255,215,0,0.2); }
}

.time-info-item {
    display: flex;
    align-items: center;
    gap: 15px;
}

.time-info-item i {
    font-size: 2rem;
    opacity: 0.9;
    filter: drop-shadow(0 0 5px rgba(255,215,0,0.5));
}

.time-info-item div {
    display: flex;
    flex-direction: column;
}

.time-info-item small {
    font-size: 0.8rem;
    opacity: 0.8;
    text-transform: uppercase;
    letter-spacing: 1px;
}

.time-info-item strong {
    font-size: 1.6rem;
    font-weight: 700;
    line-height: 1.2;
    color: #fff;
    text-shadow: 0 0 10px rgba(255,215,0,0.5);
}

#liveTimer {
    font-family: 'Courier New', monospace;
    letter-spacing: 2px;
}

/* Live dot indicator */
.live-dot {
    display: inline-block;
    width: 12px;
    height: 12px;
    background-color: #ff4444;
    border-radius: 50%;
    margin-right: 8px;
    animation: pulse-red 1.5s infinite;
    box-shadow: 0 0 10px rgba(255,68,68,0.5);
}

@keyframes pulse-red {
    0% { transform: scale(1); opacity: 1; }
    50% { transform: scale(1.2); opacity: 0.8; }
    100% { transform: scale(1); opacity: 1; }
}

/* Maintenance Banner */
.maintenance-banner {
    background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
    border-radius: var(--radius-xl);
    padding: 20px;
    color: white;
    margin-bottom: 30px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    box-shadow: var(--shadow-lg);
    animation: pulse-maintenance 2s infinite;
}

@keyframes pulse-maintenance {
    0% { box-shadow: 0 0 0 0 rgba(245, 87, 108, 0.7); }
    70% { box-shadow: 0 0 0 15px rgba(245, 87, 108, 0); }
    100% { box-shadow: 0 0 0 0 rgba(245, 87, 108, 0); }
}

.maintenance-banner i {
    font-size: 2rem;
    margin-right: 15px;
}

.maintenance-banner .maintenance-content {
    flex: 1;
}

.maintenance-banner h4 {
    margin-bottom: 5px;
    font-weight: 700;
}

.maintenance-banner p {
    margin-bottom: 0;
    opacity: 0.9;
}

.maintenance-banner .maintenance-status {
    background: rgba(255,255,255,0.2);
    padding: 8px 20px;
    border-radius: var(--radius-full);
    font-weight: 600;
}

/* Settings Cards */
.settings-card {
    background: white;
    border-radius: 15px;
    padding: 25px;
    margin-bottom: 20px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.08);
    transition: all 0.3s;
}

.settings-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 25px rgba(0,0,0,0.15);
}

.settings-card h5 {
    margin-bottom: 20px;
    padding-bottom: 10px;
    border-bottom: 2px solid #f0f0f0;
    display: flex;
    align-items: center;
}

.settings-card h5 i {
    margin-right: 10px;
    color: var(--primary);
}

/* Info Rows */
.info-row {
    display: flex;
    padding: 12px;
    background: #f8f9fa;
    border-radius: 10px;
    margin-bottom: 10px;
    transition: all 0.3s;
}

.info-row:hover {
    background: var(--gradient);
    color: white;
    transform: translateX(5px);
}

.info-row:hover .info-label,
.info-row:hover .info-value {
    color: white;
}

.info-label {
    width: 200px;
    font-weight: 600;
    color: #495057;
}

.info-value {
    flex: 1;
    color: #2c3e50;
}

/* Progress Bar */
.progress {
    height: 8px;
    border-radius: var(--radius-full);
    background: #e2e8f0;
    overflow: hidden;
    margin: 5px 0;
}

.progress-bar {
    background: var(--gradient);
    border-radius: var(--radius-full);
    transition: width 0.3s ease;
}

/* Stats Cards */
.stat-card-mini {
    background: white;
    border-radius: 12px;
    padding: 20px;
    text-align: center;
    transition: all 0.3s ease;
    box-shadow: var(--shadow-sm);
    height: 100%;
}

.stat-card-mini:hover {
    transform: translateY(-3px);
    box-shadow: var(--shadow-lg);
}

.stat-icon-mini {
    width: 50px;
    height: 50px;
    border-radius: 12px;
    background: var(--gradient);
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 15px;
    color: white;
    font-size: 1.5rem;
}

.stat-value-mini {
    font-size: 1.8rem;
    font-weight: 700;
    color: var(--primary);
    line-height: 1.2;
}

.stat-label-mini {
    font-size: 0.9rem;
    color: #718096;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.stat-trend {
    font-size: 0.85rem;
    padding: 3px 10px;
    border-radius: 20px;
    display: inline-block;
    margin-top: 10px;
}

.stat-trend.positive {
    background: rgba(72,187,120,0.1);
    color: var(--success);
}

.stat-trend.warning {
    background: rgba(246,173,85,0.1);
    color: var(--warning);
}

/* Tabs */
.nav-tabs {
    border: none;
    margin-bottom: 20px;
}

.nav-tabs .nav-link {
    border: none;
    padding: 12px 25px;
    border-radius: var(--radius-lg);
    color: var(--dark);
    font-weight: 500;
    margin-right: 10px;
    transition: all 0.3s;
}

.nav-tabs .nav-link:hover {
    background: #f8f9fa;
    transform: translateY(-2px);
}

.nav-tabs .nav-link.active {
    background: var(--gradient);
    color: white;
    box-shadow: var(--shadow-md);
}

/* Form Controls */
.form-control, .form-select {
    border-radius: var(--radius-lg);
    border: 2px solid #e2e8f0;
    padding: 12px 15px;
    transition: all 0.3s;
}

.form-control:focus, .form-select:focus {
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
}

.btn-primary {
    background: var(--gradient);
    border: none;
    border-radius: var(--radius-full);
    padding: 12px 25px;
    font-weight: 600;
    transition: all 0.3s;
}

.btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-lg);
}

.btn-warning {
    background: linear-gradient(135deg, #f6ad55, #ed8936);
    border: none;
    color: white;
    border-radius: var(--radius-full);
    padding: 12px 25px;
    font-weight: 600;
    transition: all 0.3s;
}

.btn-warning:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-lg);
    color: white;
}

.btn-danger {
    background: linear-gradient(135deg, #f56565, #e53e3e);
    border: none;
    color: white;
    border-radius: var(--radius-full);
    padding: 12px 25px;
    font-weight: 600;
    transition: all 0.3s;
}

.btn-danger:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-lg);
    color: white;
}

.btn-success {
    background: linear-gradient(135deg, #48bb78, #38a169);
    border: none;
    color: white;
    border-radius: var(--radius-full);
    padding: 12px 25px;
    font-weight: 600;
    transition: all 0.3s;
}

.btn-success:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-lg);
    color: white;
}

/* Backup Items */
.backup-item {
    display: flex;
    align-items: center;
    padding: 15px;
    border: 1px solid #e9ecef;
    border-radius: 10px;
    margin-bottom: 10px;
    transition: all 0.3s;
}

.backup-item:hover {
    background: #f8f9fa;
    transform: translateX(5px);
    box-shadow: var(--shadow-md);
}

.backup-icon {
    width: 40px;
    height: 40px;
    border-radius: 8px;
    background: var(--success);
    display: flex;
    align-items: center;
    justify-content: center;
    margin-right: 15px;
    color: white;
}

/* Chart Container */
.chart-container {
    position: relative;
    height: 200px;
    width: 100%;
    margin: 20px 0;
}

/* Performance Card */
.performance-card {
    background: white;
    border-radius: 15px;
    padding: 20px;
    margin-bottom: 20px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.08);
}

.performance-metric {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 10px;
    border-bottom: 1px solid #e9ecef;
}

.performance-metric:last-child {
    border-bottom: none;
}

.metric-label {
    font-weight: 600;
    color: var(--dark);
}

.metric-value {
    background: #f8f9fa;
    padding: 4px 12px;
    border-radius: var(--radius-full);
    font-size: 0.9rem;
}

/* Alert Messages */
.alert {
    border-radius: var(--radius-xl);
    padding: 1rem 1.5rem;
    margin-bottom: 2rem;
    box-shadow: var(--shadow-lg);
    border-left: 4px solid transparent;
}

.alert-success { border-left-color: var(--success); }
.alert-danger { border-left-color: var(--danger); }
.alert-warning { border-left-color: var(--warning); }
.alert-info { border-left-color: var(--info); }

/* Loading Spinner */
.loading-spinner {
    display: inline-block;
    width: 20px;
    height: 20px;
    border: 2px solid rgba(102,126,234,0.3);
    border-radius: 50%;
    border-top-color: var(--primary);
    animation: spin 1s ease-in-out infinite;
}

@keyframes spin {
    to { transform: rotate(360deg); }
}

/* Responsive */
@media (max-width: 768px) {
    .admin-wrapper {
        padding: 20px;
    }
    
    .welcome-text {
        font-size: 2rem;
    }
    
    .time-info {
        flex-direction: column;
        align-items: flex-start;
        gap: 15px;
        padding: 20px;
    }
    
    .time-info-item {
        width: 100%;
    }
    
    .nav-menu {
        flex-direction: column;
    }
    
    .nav-menu-item {
        width: 100%;
        justify-content: center;
    }
    
    .info-row {
        flex-direction: column;
    }
    
    .info-label {
        width: 100%;
        margin-bottom: 5px;
    }
}

/* Scrollbar */
::-webkit-scrollbar {
    width: 8px;
    height: 8px;
}

::-webkit-scrollbar-track {
    background: #f1f1f1;
    border-radius: 4px;
}

::-webkit-scrollbar-thumb {
    background: var(--gradient);
    border-radius: 4px;
}

::-webkit-scrollbar-thumb:hover {
    background: linear-gradient(135deg, #764ba2 0%, #667eea 100%);
}
</style>

<div class="admin-wrapper">
    <!-- Navigation Menu -->
    <div class="nav-menu">
        <a href="<?php echo $base_url; ?>/dashboard/admin/dashboard.php" class="nav-menu-item">
            <i class="fas fa-tachometer-alt me-2"></i>Dashboard
        </a>
        <a href="<?php echo $base_url; ?>/profile.php" class="nav-menu-item">
            <i class="fas fa-user me-2"></i>My Profile
        </a>
        <a href="<?php echo $base_url; ?>/settings.php" class="nav-menu-item">
            <i class="fas fa-cog me-2"></i>Settings
        </a>
        <a href="<?php echo $base_url; ?>/dashboard/admin/users.php" class="nav-menu-item">
            <i class="fas fa-users me-2"></i>Users
        </a>
        <a href="<?php echo $base_url; ?>/dashboard/admin/system.php" class="nav-menu-item active">
            <i class="fas fa-server me-2"></i>System
        </a>
    </div>

    <!-- Welcome Header -->
    <div class="welcome-header">
        <div class="row align-items-center">
            <div class="col-md-8">
                <div class="d-flex align-items-center">
                    <span class="waving-hand me-3">👋</span>
                    <div>
                        <h1 class="welcome-text"><?php echo $greeting; ?>, <?php echo htmlspecialchars($_SESSION['user_name'] ?? 'Admin'); ?>!</h1>
                        <p class="welcome-subtext">Manage system settings and monitor performance</p>
                    </div>
                </div>
            </div>
            <div class="col-md-4 text-md-end">
                <div class="time-info">
                    <div class="time-info-item">
                        <i class="fas fa-clock"></i>
                        <div>
                            <small>
                                <span class="live-dot"></span>
                                SESSION
                            </small>
                            <strong><span id="liveTimer"><?php echo $time_logged_in; ?></span></strong>
                        </div>
                    </div>
                    <div class="time-info-item">
                        <i class="fas fa-calendar-alt"></i>
                        <div>
                            <small><?php echo date('l'); ?></small>
                            <strong><?php echo date('M d, Y'); ?></strong>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Maintenance Banner (shown when maintenance mode is ON) -->
    <?php if ($maintenance_mode): ?>
        <div class="maintenance-banner">
            <i class="fas fa-exclamation-triangle"></i>
            <div class="maintenance-content">
                <h4><i class="fas fa-shield-alt me-2"></i>Maintenance Mode is ACTIVE</h4>
                <p><?php echo htmlspecialchars($maintenance_message); ?></p>
                <small>Only administrators can access the site. All other users will see the maintenance page.</small>
            </div>
            <div class="maintenance-status">
                <i class="fas fa-circle text-danger me-2"></i>Live
            </div>
        </div>
    <?php endif; ?>

    <!-- Quick Stats Row -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="stat-card-mini">
                <div class="stat-icon-mini">
                    <i class="fas fa-users"></i>
                </div>
                <div class="stat-value-mini" id="activeSessions"><?php echo $performance['active_sessions']; ?></div>
                <div class="stat-label-mini">Active Sessions</div>
                <span class="stat-trend positive">
                    <i class="fas fa-arrow-up me-1"></i>Live
                </span>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card-mini">
                <div class="stat-icon-mini">
                    <i class="fas fa-database"></i>
                </div>
                <div class="stat-value-mini" id="dbConnections"><?php echo $performance['db_connections']; ?></div>
                <div class="stat-label-mini">DB Connections</div>
                <span class="stat-trend neutral">
                    <i class="fas fa-circle me-1"></i>Active
                </span>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card-mini">
                <div class="stat-icon-mini">
                    <i class="fas fa-hdd"></i>
                </div>
                <div class="stat-value-mini" id="diskUsage"><?php echo $system_info['disk_usage_percent']; ?>%</div>
                <div class="stat-label-mini">Disk Usage</div>
                <div class="progress mt-2">
                    <div class="progress-bar" id="diskProgress" style="width: <?php echo $system_info['disk_usage_percent']; ?>%"></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card-mini">
                <div class="stat-icon-mini">
                    <i class="fas fa-chart-line"></i>
                </div>
                <div class="stat-value-mini" id="loadAvg"><?php echo number_format($system_info['load_average'][0], 2); ?></div>
                <div class="stat-label-mini">Load Average</div>
                <span class="stat-trend <?php echo $system_info['load_average'][0] > 1 ? 'warning' : 'positive'; ?>">
                    <?php echo $system_info['load_average'][0] > 1 ? 'High' : 'Normal'; ?>
                </span>
            </div>
        </div>
    </div>

    <!-- Alert Messages -->
    <?php if ($success_message): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle me-2"></i><?php echo htmlspecialchars($success_message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($error_message): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="fas fa-exclamation-circle me-2"></i><?php echo htmlspecialchars($error_message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Tabs -->
    <ul class="nav nav-tabs" id="systemTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="general-tab" data-bs-toggle="tab" data-bs-target="#general" type="button">
                <i class="fas fa-cog me-2"></i>General
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="security-tab" data-bs-toggle="tab" data-bs-target="#security" type="button">
                <i class="fas fa-shield-alt me-2"></i>Security
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="backup-tab" data-bs-toggle="tab" data-bs-target="#backup" type="button">
                <i class="fas fa-database me-2"></i>Backup
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="info-tab" data-bs-toggle="tab" data-bs-target="#info" type="button">
                <i class="fas fa-info-circle me-2"></i>System Info
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="maintenance-tab" data-bs-toggle="tab" data-bs-target="#maintenance" type="button">
                <i class="fas fa-tools me-2"></i>Maintenance
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="performance-tab" data-bs-toggle="tab" data-bs-target="#performance" type="button">
                <i class="fas fa-chart-line me-2"></i>Performance
            </button>
        </li>
    </ul>

    <div class="tab-content" id="systemTabsContent">
        <!-- General Settings -->
        <div class="tab-pane fade show active" id="general" role="tabpanel">
            <div class="settings-card">
                <h5><i class="fas fa-cog text-primary"></i>General Settings</h5>
                <form method="POST" id="generalForm">
                    <input type="hidden" name="action" value="update_settings">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Site Name</label>
                            <input type="text" name="settings[site_name]" class="form-control" 
                                   value="<?php echo htmlspecialchars($settings['site_name']['setting_value'] ?? 'Handyman Platform'); ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Admin Email</label>
                            <input type="email" name="settings[admin_email]" class="form-control" 
                                   value="<?php echo htmlspecialchars($settings['admin_email']['setting_value'] ?? ''); ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Contact Email</label>
                            <input type="email" name="settings[contact_email]" class="form-control" 
                                   value="<?php echo htmlspecialchars($settings['contact_email']['setting_value'] ?? ''); ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Contact Phone</label>
                            <input type="text" name="settings[contact_phone]" class="form-control" 
                                   value="<?php echo htmlspecialchars($settings['contact_phone']['setting_value'] ?? ''); ?>">
                        </div>
                        <div class="col-12 mb-3">
                            <label class="form-label">Address</label>
                            <textarea name="settings[address]" class="form-control" rows="2"><?php echo htmlspecialchars($settings['address']['setting_value'] ?? ''); ?></textarea>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Time Zone</label>
                            <select name="settings[timezone]" class="form-select">
                                <?php
                                $timezones = DateTimeZone::listIdentifiers();
                                $current = $settings['timezone']['setting_value'] ?? 'America/New_York';
                                foreach ($timezones as $tz):
                                ?>
                                    <option value="<?php echo $tz; ?>" <?php echo $tz == $current ? 'selected' : ''; ?>>
                                        <?php echo str_replace('_', ' ', $tz); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Date Format</label>
                            <input type="text" name="settings[date_format]" class="form-control" 
                                   value="<?php echo htmlspecialchars($settings['date_format']['setting_value'] ?? 'M d, Y'); ?>">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Time Format</label>
                            <input type="text" name="settings[time_format]" class="form-control" 
                                   value="<?php echo htmlspecialchars($settings['time_format']['setting_value'] ?? 'H:i'); ?>">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary mt-3">
                        <i class="fas fa-save me-2"></i>Save Settings
                    </button>
                </form>
            </div>
        </div>

        <!-- Security Settings -->
        <div class="tab-pane fade" id="security" role="tabpanel">
            <div class="settings-card">
                <h5><i class="fas fa-shield-alt text-primary"></i>Security Settings</h5>
                <form method="POST" id="securityForm">
                    <input type="hidden" name="action" value="update_settings">
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Session Timeout (minutes)</label>
                            <input type="number" name="settings[session_timeout]" class="form-control" 
                                   value="<?php echo htmlspecialchars($settings['session_timeout']['setting_value'] ?? '30'); ?>">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Max Login Attempts</label>
                            <input type="number" name="settings[max_login_attempts]" class="form-control" 
                                   value="<?php echo htmlspecialchars($settings['max_login_attempts']['setting_value'] ?? '5'); ?>">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Lockout Duration (minutes)</label>
                            <input type="number" name="settings[lockout_duration]" class="form-control" 
                                   value="<?php echo htmlspecialchars($settings['lockout_duration']['setting_value'] ?? '15'); ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <div class="form-check form-switch">
                                <input type="checkbox" name="settings[require_email_verification]" class="form-check-input" 
                                       id="email_verification" value="1" <?php echo ($settings['require_email_verification']['setting_value'] ?? '1') == '1' ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="email_verification">Require Email Verification</label>
                            </div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <div class="form-check form-switch">
                                <input type="checkbox" name="settings[allow_registrations]" class="form-check-input" 
                                       id="allow_registrations" value="1" <?php echo ($settings['allow_registrations']['setting_value'] ?? '1') == '1' ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="allow_registrations">Allow New Registrations</label>
                            </div>
                        </div>
                        <div class="col-12 mb-3">
                            <label class="form-label">IP Blacklist (one per line)</label>
                            <textarea name="settings[ip_blacklist]" class="form-control" rows="3"><?php echo htmlspecialchars($settings['ip_blacklist']['setting_value'] ?? ''); ?></textarea>
                        </div>
                        <div class="col-12 mb-3">
                            <label class="form-label">IP Whitelist (one per line)</label>
                            <textarea name="settings[ip_whitelist]" class="form-control" rows="3"><?php echo htmlspecialchars($settings['ip_whitelist']['setting_value'] ?? ''); ?></textarea>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary mt-3">
                        <i class="fas fa-save me-2"></i>Save Settings
                    </button>
                </form>
            </div>
        </div>

        <!-- Backup Settings -->
        <div class="tab-pane fade" id="backup" role="tabpanel">
            <div class="settings-card">
                <h5><i class="fas fa-database text-primary"></i>Backup Settings</h5>
                <form method="POST" class="mb-4" id="backupSettingsForm">
                    <input type="hidden" name="action" value="update_settings">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Backup Frequency</label>
                            <select name="settings[backup_frequency]" class="form-select">
                                <option value="daily" <?php echo ($settings['backup_frequency']['setting_value'] ?? 'daily') == 'daily' ? 'selected' : ''; ?>>Daily</option>
                                <option value="weekly" <?php echo ($settings['backup_frequency']['setting_value'] ?? '') == 'weekly' ? 'selected' : ''; ?>>Weekly</option>
                                <option value="monthly" <?php echo ($settings['backup_frequency']['setting_value'] ?? '') == 'monthly' ? 'selected' : ''; ?>>Monthly</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Backup Retention (days)</label>
                            <input type="number" name="settings[backup_retention]" class="form-control" 
                                   value="<?php echo htmlspecialchars($settings['backup_retention']['setting_value'] ?? '30'); ?>">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save me-2"></i>Save Settings
                    </button>
                </form>

                <h5 class="mt-4 mb-3">Manual Backup</h5>
                <form method="POST" class="mb-4" id="backupForm">
                    <input type="hidden" name="action" value="run_backup">
                    <button type="submit" class="btn btn-success" id="createBackupBtn">
                        <i class="fas fa-download me-2"></i>Create Backup Now
                    </button>
                </form>

                <?php if (!empty($backup_info)): ?>
                    <h5 class="mt-4 mb-3">Recent Backups (Total: <?php echo formatBytes($total_backup_size); ?>)</h5>
                    <div id="backupList">
                        <?php foreach ($backup_info as $backup): ?>
                            <div class="backup-item" data-filename="<?php echo htmlspecialchars($backup['filename']); ?>">
                                <div class="backup-icon">
                                    <i class="fas fa-database"></i>
                                </div>
                                <div class="flex-grow-1">
                                    <div class="d-flex justify-content-between">
                                        <strong><?php echo htmlspecialchars($backup['filename']); ?></strong>
                                        <span class="badge bg-info"><?php echo htmlspecialchars($backup['size']); ?></span>
                                    </div>
                                    <small class="text-muted">Created: <?php echo htmlspecialchars($backup['date']); ?></small>
                                </div>
                                <a href="/handyman_platform/backups/<?php echo urlencode($backup['filename']); ?>" class="btn btn-sm btn-outline-primary ms-2" download>
                                    <i class="fas fa-download"></i>
                                </a>
                                <form method="POST" class="d-inline ms-1" onsubmit="return confirm('Delete this backup?');">
                                    <input type="hidden" name="action" value="delete_backup">
                                    <input type="hidden" name="backup_file" value="<?php echo htmlspecialchars($backup['filename']); ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- System Info -->
        <div class="tab-pane fade" id="info" role="tabpanel">
            <div class="settings-card">
                <h5><i class="fas fa-info-circle text-primary"></i>System Information</h5>
                <div class="info-row">
                    <span class="info-label">PHP Version:</span>
                    <span class="info-value" id="phpVersion"><?php echo htmlspecialchars($system_info['php_version']); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Server Software:</span>
                    <span class="info-value" id="serverSoftware"><?php echo htmlspecialchars($system_info['server_software']); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Database Version:</span>
                    <span class="info-value" id="dbVersion"><?php echo htmlspecialchars($system_info['database_version']); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Max Upload Size:</span>
                    <span class="info-value" id="maxUpload"><?php echo htmlspecialchars($system_info['max_upload_size']); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Post Max Size:</span>
                    <span class="info-value" id="postMax"><?php echo htmlspecialchars($system_info['post_max_size']); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Memory Limit:</span>
                    <span class="info-value" id="memoryLimit"><?php echo htmlspecialchars($system_info['memory_limit']); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Max Execution Time:</span>
                    <span class="info-value" id="maxExecTime"><?php echo htmlspecialchars($system_info['max_execution_time']); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Disk Total:</span>
                    <span class="info-value" id="diskTotal"><?php echo htmlspecialchars($system_info['disk_total']); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Disk Free:</span>
                    <span class="info-value" id="diskFree"><?php echo htmlspecialchars($system_info['disk_free']); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Disk Used:</span>
                    <span class="info-value" id="diskUsed"><?php echo htmlspecialchars($system_info['disk_used']); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Server Time:</span>
                    <span class="info-value" id="serverTime"><?php echo htmlspecialchars($system_info['server_time']); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Timezone:</span>
                    <span class="info-value" id="timezone"><?php echo htmlspecialchars($system_info['timezone']); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Load Average:</span>
                    <span class="info-value" id="loadAvg"><?php echo implode(', ', array_map(function($val) { return number_format($val, 2); }, $system_info['load_average'])); ?></span>
                </div>
            </div>
        </div>

        <!-- Maintenance -->
        <div class="tab-pane fade" id="maintenance" role="tabpanel">
            <div class="settings-card">
                <h5><i class="fas fa-tools text-primary"></i>Maintenance Mode</h5>
                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <strong>Warning:</strong> Enabling maintenance mode will make the site inaccessible to regular users. 
                    Only administrators will be able to access the site. Users will see a styled maintenance page.
                </div>
                
                <form method="POST" id="maintenanceForm">
                    <input type="hidden" name="action" value="maintenance_mode">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">Maintenance Mode Status</label>
                            <select name="mode" class="form-select form-select-lg" id="maintenanceMode">
                                <option value="off" <?php echo !$maintenance_mode ? 'selected' : ''; ?>>🔴 Off</option>
                                <option value="on" <?php echo $maintenance_mode ? 'selected' : ''; ?>>🟢 On</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">Estimated End Time</label>
                            <input type="datetime-local" name="maintenance_end" class="form-control" 
                                   value="<?php echo htmlspecialchars($settings['maintenance_end']['setting_value'] ?? ''); ?>">
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-12 mb-3">
                            <label class="form-label fw-bold">Maintenance Message</label>
                            <textarea name="settings[maintenance_message]" class="form-control" rows="3"><?php echo htmlspecialchars($maintenance_message); ?></textarea>
                            <small class="text-muted">This message will be displayed to users when maintenance mode is active.</small>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-12 mb-3">
                            <label class="form-label fw-bold">Allowed IP Addresses (one per line)</label>
                            <textarea name="allowed_ips" class="form-control" rows="3"><?php echo implode("\n", $allowed_ips); ?></textarea>
                            <small class="text-muted">These IPs can bypass maintenance mode (useful for testing).</small>
                        </div>
                    </div>
                    
                    <div class="mt-3">
                        <div class="form-check mb-2">
                            <input type="checkbox" name="settings[show_maintenance_timer]" class="form-check-input" 
                                   id="showTimer" value="1" <?php echo ($settings['show_maintenance_timer']['setting_value'] ?? '1') == '1' ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="showTimer">Show countdown timer on maintenance page</label>
                        </div>
                        <div class="form-check mb-2">
                            <input type="checkbox" name="settings[notify_users_maintenance]" class="form-check-input" 
                                   id="notifyUsers" value="1" <?php echo ($settings['notify_users_maintenance']['setting_value'] ?? '0') == '1' ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="notifyUsers">Notify users before maintenance</label>
                        </div>
                    </div>
                    
                    <div class="mt-4">
                        <button type="submit" class="btn btn-warning btn-lg px-5" id="maintenanceBtn">
                            <i class="fas fa-save me-2"></i>Update Maintenance Mode
                        </button>
                        
                        <?php if ($maintenance_mode): ?>
                            <button type="button" class="btn btn-outline-secondary btn-lg ms-2" onclick="testMaintenancePage()">
                                <i class="fas fa-eye me-2"></i>Preview Maintenance Page
                            </button>
                        <?php endif; ?>
                    </div>
                </form>

                <hr class="my-4">

                <h5 class="mt-4"><i class="fas fa-trash text-danger me-2"></i>Clear Cache</h5>
                <form method="POST" id="cacheForm">
                    <input type="hidden" name="action" value="clear_cache">
                    <p class="text-muted mb-3">Clearing cache will remove temporary files and may improve performance.</p>
                    <button type="submit" class="btn btn-danger" id="clearCacheBtn">
                        <i class="fas fa-trash me-2"></i>Clear All Cache
                    </button>
                </form>
            </div>
        </div>

        <!-- Performance -->
        <div class="tab-pane fade" id="performance" role="tabpanel">
            <div class="settings-card">
                <h5><i class="fas fa-chart-line text-primary"></i>Performance Metrics</h5>
                
                <div class="row mb-4">
                    <div class="col-md-6">
                        <div class="performance-card">
                            <h6 class="mb-3">System Load</h6>
                            <canvas id="loadChart" class="chart-container"></canvas>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="performance-card">
                            <h6 class="mb-3">Disk Usage</h6>
                            <canvas id="diskChart" class="chart-container"></canvas>
                        </div>
                    </div>
                </div>
                
                <div class="performance-card">
                    <h6 class="mb-3">Performance Details</h6>
                    <div class="performance-metric">
                        <span class="metric-label">Active Sessions</span>
                        <span class="metric-value" id="perfActiveSessions"><?php echo $performance['active_sessions']; ?></span>
                    </div>
                    <div class="performance-metric">
                        <span class="metric-label">Database Connections</span>
                        <span class="metric-value" id="perfDbConnections"><?php echo $performance['db_connections']; ?></span>
                    </div>
                    <div class="performance-metric">
                        <span class="metric-label">Slow Queries</span>
                        <span class="metric-value" id="perfSlowQueries"><?php echo $performance['slow_queries']; ?></span>
                    </div>
                    <div class="performance-metric">
                        <span class="metric-label">Cache Hit Rate</span>
                        <span class="metric-value" id="perfCacheRate"><?php echo $performance['cache_hit_rate']; ?>%</span>
                    </div>
                    <div class="performance-metric">
                        <span class="metric-label">Memory Usage</span>
                        <span class="metric-value" id="perfMemoryUsage"><?php echo $system_info['memory_limit']; ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Define AJAX base URL
var ajaxBaseUrl = '<?php echo $ajax_base_url; ?>';

$(document).ready(function() {
    // ===== LIVE TIMER =====
    function updateLiveTimer() {
        var loginTime = <?php echo $_SESSION['login_time'] ?? time(); ?>;
        var now = Math.floor(Date.now() / 1000);
        var diff = now - loginTime;
        
        var minutes = Math.floor(diff / 60);
        var hours = Math.floor(minutes / 60);
        var days = Math.floor(hours / 24);
        
        var timeString;
        if (days > 0) {
            timeString = days + ' day' + (days > 1 ? 's' : '');
        } else if (hours > 0) {
            timeString = hours + ' hour' + (hours > 1 ? 's' : '');
        } else if (minutes > 0) {
            timeString = minutes + ' minute' + (minutes > 1 ? 's' : '');
        } else {
            timeString = 'just now';
        }
        
        $('#liveTimer').text(timeString);
    }
    
    setInterval(updateLiveTimer, 1000);
    
    // ===== CHARTS =====
    
    // Load Average Chart
    const loadCtx = document.getElementById('loadChart');
    if (loadCtx) {
        new Chart(loadCtx, {
            type: 'line',
            data: {
                labels: ['1 min', '5 min', '15 min'],
                datasets: [{
                    label: 'Load Average',
                    data: [<?php echo $system_info['load_average'][0]; ?>, <?php echo $system_info['load_average'][1]; ?>, <?php echo $system_info['load_average'][2]; ?>],
                    borderColor: '#667eea',
                    backgroundColor: 'rgba(102, 126, 234, 0.1)',
                    borderWidth: 3,
                    tension: 0.4,
                    fill: true,
                    pointBackgroundColor: '#667eea',
                    pointBorderColor: '#fff',
                    pointBorderWidth: 2,
                    pointRadius: 5
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true } }
            }
        });
    }
    
    // Disk Usage Chart
    const diskCtx = document.getElementById('diskChart');
    if (diskCtx) {
        new Chart(diskCtx, {
            type: 'doughnut',
            data: {
                labels: ['Used', 'Free'],
                datasets: [{
                    data: [<?php echo $system_info['disk_usage_percent']; ?>, <?php echo 100 - $system_info['disk_usage_percent']; ?>],
                    backgroundColor: ['#f56565', '#48bb78'],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { boxWidth: 12, padding: 15, font: { size: 11 } }
                    }
                },
                cutout: '70%'
            }
        });
    }
    
    // ===== REAL-TIME UPDATES =====
    // Poll for updates every 10 seconds
    setInterval(function() {
        updateSystemInfo();
    }, 10000);
    
    function updateSystemInfo() {
        $.ajax({
            url: ajaxBaseUrl + 'get-system-info.php',
            method: 'GET',
            dataType: 'json',
            timeout: 5000,
            success: function(data) {
                if (data.success) {
                    // Update active sessions
                    $('#activeSessions, #perfActiveSessions').text(data.performance.active_sessions);
                    $('#dbConnections, #perfDbConnections').text(data.performance.db_connections);
                    $('#perfSlowQueries').text(data.performance.slow_queries);
                    
                    // Update disk info
                    $('#diskUsage').text(data.system_info.disk_usage_percent + '%');
                    $('#diskProgress').css('width', data.system_info.disk_usage_percent + '%');
                    $('#diskTotal').text(data.system_info.disk_total);
                    $('#diskFree').text(data.system_info.disk_free);
                    $('#diskUsed').text(data.system_info.disk_used);
                    
                    // Update load average
                    $('#loadAvg').text(data.system_info.load_average[0].toFixed(2));
                    
                    // Update server time
                    $('#serverTime').text(data.system_info.server_time);
                }
            },
            error: function(xhr, status, error) {
                console.log('Error updating system info:', error);
            }
        });
    }
    
    // ===== MAINTENANCE MODE FUNCTIONS =====
    window.testMaintenancePage = function() {
        window.open('<?php echo $base_url; ?>/maintenance.php', '_blank');
    };
    
    // Confirm maintenance mode changes
    $('#maintenanceForm').on('submit', function(e) {
        var mode = $('#maintenanceMode').val();
        if (mode === 'on') {
            if (!confirm('WARNING: Enabling maintenance mode will block all non-admin users from accessing the site. Are you sure?')) {
                e.preventDefault();
                return false;
            }
        }
        
        // Show loading state
        var $btn = $('#maintenanceBtn');
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-2"></i>Updating...');
        return true;
    });
    
    // Confirm cache clear
    $('#clearCacheBtn').on('click', function(e) {
        if (!confirm('Are you sure you want to clear all system cache? This may temporarily affect performance.')) {
            e.preventDefault();
            return false;
        }
        
        // Show loading state
        var $btn = $(this);
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-2"></i>Clearing...');
        return true;
    });
    
    // Confirm backup creation
    $('#createBackupBtn').on('click', function(e) {
        var $btn = $(this);
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-2"></i>Creating backup...');
        return true;
    });
    
    // Form submission loading states
    $('#generalForm, #securityForm, #backupSettingsForm').on('submit', function() {
        var $btn = $(this).find('button[type="submit"]');
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-2"></i>Saving...');
        return true;
    });
    
    // Animate numbers on load
    $('.stat-value-mini').each(function() {
        var $this = $(this);
        var text = $this.text().replace(/,/g, '');
        var countTo = parseFloat(text);
        
        if (!isNaN(countTo) && countTo > 0) {
            $({ countNum: 0 }).animate({
                countNum: countTo
            }, {
                duration: 1000,
                easing: 'swing',
                step: function() {
                    $this.text(Math.floor(this.countNum).toLocaleString());
                },
                complete: function() {
                    $this.text(countTo.toLocaleString());
                }
            });
        }
    });
});
</script>

<?php 
require_once __DIR__ . '/../../includes/components/footer.php'; 
ob_end_flush(); 
?>