<?php
// includes/functions/maintenance-functions.php

if (!function_exists('isMaintenanceModeActive')) {
    /**
     * Check if maintenance mode is active
     * 
     * @param object $pdo Database connection
     * @return bool True if maintenance mode is active
     */
    function isMaintenanceModeActive($pdo = null) {
        static $maintenance_active = null;
        
        if ($maintenance_active !== null) {
            return $maintenance_active;
        }
        
        // If $pdo is null, try to get global $pdo
        if ($pdo === null) {
            global $pdo;
            if ($pdo === null) {
                error_log("maintenance-functions: PDO connection is null");
                $maintenance_active = false;
                return false;
            }
        }
        
        try {
            // Check if system_settings table exists
            $stmt = $pdo->query("SHOW TABLES LIKE 'system_settings'");
            if ($stmt->rowCount() == 0) {
                error_log("maintenance-functions: system_settings table does not exist");
                $maintenance_active = false;
                return false;
            }
            
            $stmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'maintenance_mode'");
            $stmt->execute();
            $value = $stmt->fetchColumn();
            $maintenance_active = ($value == '1');
            
            error_log("maintenance-functions: maintenance mode active = " . ($maintenance_active ? 'Yes' : 'No'));
            
            return $maintenance_active;
        } catch (PDOException $e) {
            error_log("Error checking maintenance mode: " . $e->getMessage());
            $maintenance_active = false;
            return false;
        }
    }
}

if (!function_exists('getMaintenanceMessage')) {
    /**
     * Get maintenance mode message
     * 
     * @param object $pdo Database connection
     * @return string Maintenance message
     */
    function getMaintenanceMessage($pdo = null) {
        // If $pdo is null, try to get global $pdo
        if ($pdo === null) {
            global $pdo;
            if ($pdo === null) {
                error_log("maintenance-functions: PDO connection is null in getMaintenanceMessage");
                return 'Site is under maintenance. Please check back later.';
            }
        }
        
        try {
            $stmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'maintenance_message'");
            $stmt->execute();
            $message = $stmt->fetchColumn();
            return $message ?: 'Site is under maintenance. Please check back later.';
        } catch (PDOException $e) {
            error_log("Error getting maintenance message: " . $e->getMessage());
            return 'Site is under maintenance. Please check back later.';
        }
    }
}

if (!function_exists('getMaintenanceEndTime')) {
    /**
     * Get maintenance end time
     * 
     * @param object $pdo Database connection
     * @return string|null Maintenance end time or null
     */
    function getMaintenanceEndTime($pdo = null) {
        // If $pdo is null, try to get global $pdo
        if ($pdo === null) {
            global $pdo;
            if ($pdo === null) {
                error_log("maintenance-functions: PDO connection is null in getMaintenanceEndTime");
                return null;
            }
        }
        
        try {
            $stmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'maintenance_end'");
            $stmt->execute();
            return $stmt->fetchColumn();
        } catch (PDOException $e) {
            error_log("Error getting maintenance end time: " . $e->getMessage());
            return null;
        }
    }
}

if (!function_exists('getAllowedMaintenanceIPs')) {
    /**
     * Get allowed IPs for maintenance bypass
     * 
     * @param object $pdo Database connection
     * @return array Array of allowed IPs
     */
    function getAllowedMaintenanceIPs($pdo = null) {
        // If $pdo is null, try to get global $pdo
        if ($pdo === null) {
            global $pdo;
            if ($pdo === null) {
                error_log("maintenance-functions: PDO connection is null in getAllowedMaintenanceIPs");
                return [];
            }
        }
        
        try {
            $stmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'maintenance_allowed_ips'");
            $stmt->execute();
            $ips = $stmt->fetchColumn();
            return $ips ? explode(',', $ips) : [];
        } catch (PDOException $e) {
            error_log("Error getting allowed maintenance IPs: " . $e->getMessage());
            return [];
        }
    }
}

if (!function_exists('shouldShowMaintenanceTimer')) {
    /**
     * Check if maintenance timer should be shown
     * 
     * @param object $pdo Database connection
     * @return bool True if timer should be shown
     */
    function shouldShowMaintenanceTimer($pdo = null) {
        // If $pdo is null, try to get global $pdo
        if ($pdo === null) {
            global $pdo;
            if ($pdo === null) {
                error_log("maintenance-functions: PDO connection is null in shouldShowMaintenanceTimer");
                return true;
            }
        }
        
        try {
            $stmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'show_maintenance_timer'");
            $stmt->execute();
            return ($stmt->fetchColumn() == '1');
        } catch (PDOException $e) {
            error_log("Error checking maintenance timer setting: " . $e->getMessage());
            return true;
        }
    }
}
?>