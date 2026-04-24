<?php
// includes/config/session.php

// FIRST: Check if session is already active
$session_active = (session_status() === PHP_SESSION_ACTIVE);

// If session is not active, we can set cookie parameters
if (!$session_active) {
    // Set session cookie parameters for security
    if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => true,
            'httponly' => true,
            'samesite' => 'Strict'
        ]);
    } else {
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => false,
            'httponly' => true,
            'samesite' => 'Strict'
        ]);
    }
    
    // Now start the session
    session_start();
} else {
    // Session is already active
    error_log("Session was already active when session.php loaded");
}

require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/database.php';

// Include maintenance functions
$maintenance_functions_path = __DIR__ . '/../functions/maintenance-functions.php';
if (file_exists($maintenance_functions_path)) {
    require_once $maintenance_functions_path;
} else {
    error_log("Maintenance functions file not found: " . $maintenance_functions_path);
}

// Session helper functions
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: ' . SITE_URL . 'login.php');
        exit();
    }
}

function requireGuest() {
    if (isLoggedIn()) {
        header('Location: ' . SITE_URL . 'index.php');
        exit();
    }
}

function getCurrentUser() {
    if (isLoggedIn()) {
        global $db;
        if ($db) {
            try {
                $stmt = $db->prepare("SELECT id, email, first_name, last_name, user_type, avatar FROM users WHERE id = ?");
                $stmt->execute([$_SESSION['user_id']]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
                // Add avatar URL helper
                if ($user) {
                    if (empty($user['avatar'])) {
                        if (function_exists('getAvatarUrl')) {
                            $user['avatar_url'] = getAvatarUrl(null, $user['first_name'] ?? '', $user['last_name'] ?? '');
                        } else {
                            $user['avatar_url'] = SITE_URL . 'assets/images/default-avatar.png';
                        }
                    } else {
                        $user['avatar_url'] = SITE_URL . 'uploads/avatars/' . $user['avatar'];
                    }
                }
                
                return $user;
            } catch(PDOException $e) {
                error_log("getCurrentUser error: " . $e->getMessage());
                return null;
            }
        }
    }
    return null;
}

function isAdmin() {
    return isset($_SESSION['user_type']) && $_SESSION['user_type'] === 'admin';
}

function isHomeowner() {
    return isset($_SESSION['user_type']) && $_SESSION['user_type'] === 'homeowner';
}

function isHandyman() {
    return isset($_SESSION['user_type']) && $_SESSION['user_type'] === 'handyman';
}

// Helper function to get user's IP address
function getUserIP() {
    $ipaddress = '';
    
    if (isset($_SERVER['HTTP_CLIENT_IP'])) {
        $ipaddress = $_SERVER['HTTP_CLIENT_IP'];
    } else if (isset($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ipaddress = $_SERVER['HTTP_X_FORWARDED_FOR'];
    } else if (isset($_SERVER['HTTP_X_FORWARDED'])) {
        $ipaddress = $_SERVER['HTTP_X_FORWARDED'];
    } else if (isset($_SERVER['HTTP_FORWARDED_FOR'])) {
        $ipaddress = $_SERVER['HTTP_FORWARDED_FOR'];
    } else if (isset($_SERVER['HTTP_FORWARDED'])) {
        $ipaddress = $_SERVER['HTTP_FORWARDED'];
    } else if (isset($_SERVER['REMOTE_ADDR'])) {
        $ipaddress = $_SERVER['REMOTE_ADDR'];
    } else {
        $ipaddress = 'UNKNOWN';
    }
    
    // Handle comma-separated list (first IP is client)
    if (strpos($ipaddress, ',') !== false) {
        $ips = explode(',', $ipaddress);
        $ipaddress = trim($ips[0]);
    }
    
    return $ipaddress;
}

// Check session timeout
if (isset($_SESSION['LAST_ACTIVITY']) && (time() - $_SESSION['LAST_ACTIVITY'] > SESSION_TIMEOUT)) {
    session_unset();
    session_destroy();
    header('Location: ' . SITE_URL . 'login.php?session=expired');
    exit();
}
$_SESSION['LAST_ACTIVITY'] = time();

// ===== MAINTENANCE MODE CHECK =====
// Get the current URI
$current_uri = $_SERVER['REQUEST_URI'] ?? '';
$current_page = basename($_SERVER['PHP_SELF'] ?? '');

// Check if we're on login or maintenance page
$is_login_page = (strpos($current_uri, 'login.php') !== false);
$is_maintenance_page = (strpos($current_uri, 'maintenance.php') !== false);
$is_ajax_request = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && 
                   strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';

// Debug logging
error_log("=== Maintenance Check Debug ===");
error_log("Current URI: " . $current_uri);
error_log("Current page: " . $current_page);
error_log("Is login page: " . ($is_login_page ? 'Yes' : 'No'));
error_log("Is maintenance page: " . ($is_maintenance_page ? 'Yes' : 'No'));
error_log("Is AJAX request: " . ($is_ajax_request ? 'Yes' : 'No'));

// Skip maintenance check for login, maintenance pages, and AJAX status checks
if (!$is_login_page && !$is_maintenance_page && !$is_ajax_request) {
    error_log("Proceeding with maintenance check...");
    
    try {
        global $db;
        
        // Check if maintenance mode is active
        if (function_exists('isMaintenanceModeActive')) {
            $maintenance_active = isMaintenanceModeActive($db);
            error_log("Maintenance mode active: " . ($maintenance_active ? 'Yes' : 'No'));
            
            if ($maintenance_active) {
                // Check if user is admin
                $is_admin = isAdmin();
                error_log("Is admin: " . ($is_admin ? 'Yes' : 'No'));
                
                // Admins can always access
                if ($is_admin) {
                    error_log("User is admin - allowing access");
                } else {
                    // Get user IP
                    $user_ip = getUserIP();
                    error_log("User IP: " . $user_ip);
                    
                    // Check if IP is allowed to bypass
                    $ip_allowed = false;
                    if (function_exists('getAllowedMaintenanceIPs')) {
                        $allowed_ips = getAllowedMaintenanceIPs($db);
                        if (in_array($user_ip, $allowed_ips)) {
                            $ip_allowed = true;
                            error_log("User IP is whitelisted - allowing access");
                        }
                    }
                    
                    if (!$ip_allowed) {
                        error_log("Maintenance mode active and user not authorized - redirecting to maintenance page");
                        
                        // Store the originally requested URL to redirect back after maintenance
                        $_SESSION['maintenance_redirect'] = $current_uri;
                        
                        // FIXED: Redirect to maintenance.php in the root directory (not in public)
                        header('Location: /handyman_platform/maintenance.php');
                        exit();
                    }
                }
            } else {
                error_log("Maintenance mode not active - allowing access");
            }
        } else {
            error_log("isMaintenanceModeActive function not found");
        }
        
    } catch (Exception $e) {
        error_log("Maintenance mode check error: " . $e->getMessage());
    }
} else {
    if ($is_login_page) {
        error_log("Skipping maintenance check - on login page");
    }
    if ($is_maintenance_page) {
        error_log("Skipping maintenance check - on maintenance page");
    }
    if ($is_ajax_request) {
        error_log("Skipping maintenance check - AJAX request");
    }
}

// For AJAX requests, we might need to check maintenance mode
// but allow certain endpoints
if ($is_ajax_request) {
    $ajax_file = basename($_SERVER['SCRIPT_NAME'] ?? '');
    error_log("AJAX request to: " . $ajax_file);
    
    // Allow maintenance status check AJAX calls
    if ($ajax_file == 'check-maintenance.php' || 
        strpos($ajax_file, 'get-system-info.php') !== false ||
        strpos($ajax_file, 'get-system-logs.php') !== false ||
        strpos($ajax_file, 'get-admin-stats.php') !== false ||
        strpos($ajax_file, 'get-homeowner-stats.php') !== false ||
        strpos($ajax_file, 'get-handyman-stats.php') !== false) {
        error_log("Allowing AJAX endpoint: " . $ajax_file);
        // These endpoints are allowed even in maintenance mode
    } else {
        error_log("Checking maintenance for AJAX: " . $ajax_file);
        // For other AJAX requests, check maintenance mode
        try {
            global $db;
            
            if (function_exists('isMaintenanceModeActive')) {
                $maintenance_active = isMaintenanceModeActive($db);
                
                if ($maintenance_active) {
                    $is_admin = isAdmin();
                    
                    if (!$is_admin) {
                        $user_ip = getUserIP();
                        
                        // Check if IP is allowed
                        $ip_allowed = false;
                        if (function_exists('getAllowedMaintenanceIPs')) {
                            $allowed_ips = getAllowedMaintenanceIPs($db);
                            if (in_array($user_ip, $allowed_ips)) {
                                $ip_allowed = true;
                            }
                        }
                        
                        if (!$ip_allowed) {
                            // Return maintenance mode JSON response
                            header('Content-Type: application/json');
                            echo json_encode([
                                'success' => false,
                                'maintenance_mode' => true,
                                'message' => 'Site is under maintenance',
                                // FIXED: Use correct path for maintenance.php
                                'redirect' => '/handyman_platform/maintenance.php'
                            ]);
                            exit();
                        }
                    }
                }
            }
        } catch (Exception $e) {
            error_log("AJAX maintenance check error: " . $e->getMessage());
        }
    }
}

// Regenerate session ID periodically for security
if (!isset($_SESSION['CREATED'])) {
    $_SESSION['CREATED'] = time();
} else if (time() - $_SESSION['CREATED'] > 1800) {
    session_regenerate_id(true);
    $_SESSION['CREATED'] = time();
}
?>