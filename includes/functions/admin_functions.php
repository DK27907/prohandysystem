<?php
// includes/functions/admin_functions.php

if (!function_exists('getAdminStats')) {
    function getAdminStats() {
        global $pdo;
        
        $stats = [
            'users' => [],
            'verifications' => [],
            'system' => []
        ];
        
        try {
            // User statistics
            $stmt = $pdo->query("
                SELECT 
                    user_type,
                    COUNT(*) as count,
                    SUM(CASE WHEN account_status = 'active' THEN 1 ELSE 0 END) as active,
                    SUM(CASE WHEN account_status = 'suspended' THEN 1 ELSE 0 END) as suspended
                FROM users
                WHERE deleted_at IS NULL
                GROUP BY user_type
            ");
            $stats['users']['by_type'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Daily registrations (last 7 days)
            $stmt = $pdo->query("
                SELECT 
                    DATE(created_at) as date,
                    COUNT(*) as count
                FROM users
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                GROUP BY DATE(created_at)
                ORDER BY date DESC
            ");
            $stats['users']['daily'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Verification statistics
            $stmt = $pdo->query("
                SELECT 
                    status,
                    COUNT(*) as count
                FROM verification_documents
                GROUP BY status
            ");
            $stats['verifications']['by_status'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // System statistics
            $stats['system']['total_disk_space'] = disk_total_space(UPLOAD_PATH);
            $stats['system']['free_disk_space'] = disk_free_space(UPLOAD_PATH);
            $stats['system']['upload_dir_size'] = getDirectorySize(UPLOAD_PATH);
            
            return $stats;
            
        } catch (PDOException $e) {
            error_log("Error in getAdminStats: " . $e->getMessage());
            return $stats;
        }
    }
}

if (!function_exists('getDirectorySize')) {
    function getDirectorySize($path) {
        $size = 0;
        if (!file_exists($path)) return 0;
        
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path)) as $file) {
            $size += $file->getSize();
        }
        return $size;
    }
}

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

if (!function_exists('getUserById')) {
    function getUserById($user_id) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("
                SELECT u.*, 
                       hp.business_name, hp.is_verified, hp.verification_level,
                       hp.years_experience, hp.hourly_rate
                FROM users u
                LEFT JOIN handyman_profiles hp ON u.id = hp.user_id
                WHERE u.id = ? AND u.deleted_at IS NULL
            ");
            $stmt->execute([$user_id]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error in getUserById: " . $e->getMessage());
            return null;
        }
    }
}

if (!function_exists('updateUserStatus')) {
    function updateUserStatus($user_id, $status) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("
                UPDATE users 
                SET account_status = ?, 
                    updated_at = NOW() 
                WHERE id = ?
            ");
            return $stmt->execute([$status, $user_id]);
        } catch (PDOException $e) {
            error_log("Error in updateUserStatus: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('deleteUser')) {
    function deleteUser($user_id) {
        global $pdo;
        
        try {
            $pdo->beginTransaction();
            
            // Soft delete - just mark as deleted
            $stmt = $pdo->prepare("
                UPDATE users 
                SET deleted_at = NOW(), 
                    account_status = 'deleted' 
                WHERE id = ?
            ");
            $stmt->execute([$user_id]);
            
            // Log the action
            $log_stmt = $pdo->prepare("
                INSERT INTO admin_logs (admin_id, action, target_type, target_id, created_at)
                VALUES (?, 'delete', 'user', ?, NOW())
            ");
            $log_stmt->execute([$_SESSION['user_id'], $user_id]);
            
            $pdo->commit();
            return true;
            
        } catch (PDOException $e) {
            $pdo->rollBack();
            error_log("Error in deleteUser: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('getSystemLogs')) {
    function getSystemLogs($limit = 100) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("
                SELECT l.*, u.first_name, u.last_name, u.email
                FROM admin_logs l
                LEFT JOIN users u ON l.admin_id = u.id
                ORDER BY l.created_at DESC
                LIMIT ?
            ");
            $stmt->execute([$limit]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error in getSystemLogs: " . $e->getMessage());
            return [];
        }
    }
}

if (!function_exists('logAdminAction')) {
    function logAdminAction($action, $target_type, $target_id = null, $details = null) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("
                INSERT INTO admin_logs (admin_id, action, target_type, target_id, details, created_at)
                VALUES (?, ?, ?, ?, ?, NOW())
            ");
            return $stmt->execute([$_SESSION['user_id'], $action, $target_type, $target_id, $details]);
        } catch (PDOException $e) {
            error_log("Error in logAdminAction: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('getPlatformSettings')) {
    function getPlatformSettings() {
        global $pdo;
        
        try {
            $stmt = $pdo->query("SELECT * FROM settings");
            $settings = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $settings[$row['setting_key']] = $row['setting_value'];
            }
            return $settings;
        } catch (PDOException $e) {
            error_log("Error in getPlatformSettings: " . $e->getMessage());
            return [];
        }
    }
}

if (!function_exists('updatePlatformSetting')) {
    function updatePlatformSetting($key, $value) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("
                INSERT INTO settings (setting_key, setting_value, updated_at) 
                VALUES (?, ?, NOW())
                ON DUPLICATE KEY UPDATE 
                    setting_value = VALUES(setting_value),
                    updated_at = NOW()
            ");
            return $stmt->execute([$key, $value]);
        } catch (PDOException $e) {
            error_log("Error in updatePlatformSetting: " . $e->getMessage());
            return false;
        }
    }
}

// Create admin_logs table if it doesn't exist
function createAdminLogsTable() {
    global $pdo;
    
    $sql = "
        CREATE TABLE IF NOT EXISTS admin_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            admin_id INT NOT NULL,
            action VARCHAR(50) NOT NULL,
            target_type VARCHAR(50),
            target_id INT,
            details TEXT,
            created_at DATETIME NOT NULL,
            INDEX idx_admin_id (admin_id),
            INDEX idx_created_at (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ";
    
    try {
        $pdo->exec($sql);
    } catch (PDOException $e) {
        error_log("Error creating admin_logs table: " . $e->getMessage());
    }
}

// Create settings table if it doesn't exist
function createSettingsTable() {
    global $pdo;
    
    $sql = "
        CREATE TABLE IF NOT EXISTS settings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            setting_key VARCHAR(100) UNIQUE NOT NULL,
            setting_value TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_key (setting_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ";
    
    try {
        $pdo->exec($sql);
        
        // Insert default settings
        $default_settings = [
            ['site_name', 'Handyman Platform'],
            ['site_description', 'Professional Handyman Services'],
            ['admin_email', 'admin@handymanplatform.com'],
            ['max_file_size', '10485760'],
            ['allowed_file_types', 'jpg,jpeg,png,pdf,doc,docx'],
            ['verification_required', '1'],
            ['maintenance_mode', '0']
        ];
        
        $stmt = $pdo->prepare("
            INSERT IGNORE INTO settings (setting_key, setting_value) 
            VALUES (?, ?)
        ");
        
        foreach ($default_settings as $setting) {
            $stmt->execute($setting);
        }
        
    } catch (PDOException $e) {
        error_log("Error creating settings table: " . $e->getMessage());
    }
}

// Initialize tables
createAdminLogsTable();
createSettingsTable();
?>