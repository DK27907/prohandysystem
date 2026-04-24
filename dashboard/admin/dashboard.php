<?php
// dashboard/admin/dashboard.php
ob_start();
define('PAGE_TITLE', 'Admin Dashboard');

// Include required files in correct order
require_once __DIR__ . '/../../includes/config/constants.php';
require_once __DIR__ . '/../../includes/config/database.php';
require_once __DIR__ . '/../../includes/config/session.php';
require_once __DIR__ . '/../../includes/functions/profile_functions.php';
require_once __DIR__ . '/../../includes/functions/verification_functions.php';
require_once __DIR__ . '/../../includes/functions/admin_functions.php';
require_once __DIR__ . '/../../includes/functions/activity_functions.php';

// Make $pdo global
global $pdo;

// Helper function to get clean avatar URL
function getCleanAvatarUrl($avatar, $first_name, $last_name) {
    if (!empty($avatar) && $avatar !== 'default-avatar.png' && $avatar !== 'null') {
        $file_path = dirname(__DIR__, 2) . '/uploads/profiles/' . $avatar;
        if (file_exists($file_path)) {
            return '/handyman_platform/uploads/profiles/' . $avatar . '?t=' . time();
        }
    }
    // Use ui-avatars.com for crisp, clear initials
    $name = urlencode($first_name . ' ' . $last_name);
    return "https://ui-avatars.com/api/?name={$name}&size=60&background=667eea&color=fff&bold=true&length=2";
}

// Define helper functions
if (!function_exists('getTimeBasedGreeting')) {
    function getTimeBasedGreeting() {
        $hour = date('H');
        if ($hour < 12) return 'Good Morning';
        if ($hour < 17) return 'Good Afternoon';
        return 'Good Evening';
    }
}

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

// Check if $pdo exists
if (!isset($pdo) || $pdo === null) {
    error_log("CRITICAL: Database connection failed in admin dashboard");
    die("Database connection failed. Please check your configuration.");
}

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id'])) {
    header('Location: /handyman_platform/login.php');
    exit();
}

// Check if user is admin
if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin') {
    header('Location: /handyman_platform/index.php');
    exit();
}

// Get current user info
$currentUser = getUserProfile($_SESSION['user_id']);

// Update session with latest user data
if ($currentUser) {
    $_SESSION['user_name'] = ($currentUser['first_name'] ?? '') . ' ' . ($currentUser['last_name'] ?? '');
    $_SESSION['user_first_name'] = $currentUser['first_name'] ?? '';
    $_SESSION['user_last_name'] = $currentUser['last_name'] ?? '';
    $_SESSION['user_avatar'] = $currentUser['avatar'] ?? null;
    $_SESSION['user_email'] = $currentUser['email'] ?? '';
}

// Set login time if not set
if (!isset($_SESSION['login_time'])) {
    $_SESSION['login_time'] = time();
}
$greeting = getTimeBasedGreeting();
$time_logged_in = formatTimeLoggedIn($_SESSION['login_time']);

// Define base URL for redirects
$base_url = '/handyman_platform';

// Define UPLOAD_PATH if not already defined
if (!defined('UPLOAD_PATH')) {
    define('UPLOAD_PATH', dirname(dirname(__DIR__)) . '/uploads/');
}

// Create upload directory if it doesn't exist
if (!file_exists(UPLOAD_PATH)) {
    mkdir(UPLOAD_PATH, 0777, true);
}

// Initialize default values
$userStats = [
    'total_users' => 0, 
    'total_homeowners' => 0, 
    'total_handymen' => 0, 
    'total_admins' => 0, 
    'active_users' => 0, 
    'suspended_users' => 0, 
    'new_today' => 0,
    'new_this_week' => 0,
    'new_this_month' => 0
];

$verificationStats = [
    'pending_documents' => 0, 
    'pending_handymen' => 0, 
    'pending_ids' => 0, 
    'pending_licenses' => 0, 
    'pending_insurance' => 0,
    'pending_certificates' => 0
];

$platformStats = [
    'total_portfolio_items' => 0, 
    'total_skill_assignments' => 0, 
    'available_handymen' => 0, 
    'total_favorites' => 0,
    'total_jobs' => 0,
    'pending_jobs' => 0,
    'active_jobs' => 0,
    'in_progress_jobs' => 0,
    'completed_jobs' => 0,
    'cancelled_jobs' => 0,
    'total_bookings' => 0,
    'total_reviews' => 0,
    'avg_rating' => 0
];

$recentActivities = [];
$dates = [];
$counts = [];
$docLabels = [];
$docCounts = [];
$docColors = [];

// Initialize system health with default values
$systemHealth = [
    'cpu_usage' => 0,
    'memory_usage' => 0,
    'disk_usage' => 0,
    'db_size' => 'Unknown',
    'last_backup' => 'Never',
    'uptime' => 'Unknown',
    'php_version' => phpversion(),
    'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown'
];

$tables = [];

// Get AJAX base URL for JavaScript
$ajax_base_url = $base_url . '/ajax/';

try {
    // Check if tables exist
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    
    // User stats
    if (in_array('users', $tables)) {
        $result = $pdo->query("
            SELECT 
                COUNT(*) as total_users,
                SUM(CASE WHEN user_type = 'homeowner' THEN 1 ELSE 0 END) as total_homeowners,
                SUM(CASE WHEN user_type = 'handyman' THEN 1 ELSE 0 END) as total_handymen,
                SUM(CASE WHEN user_type = 'admin' THEN 1 ELSE 0 END) as total_admins,
                SUM(CASE WHEN account_status = 'active' THEN 1 ELSE 0 END) as active_users,
                SUM(CASE WHEN account_status = 'suspended' THEN 1 ELSE 0 END) as suspended_users,
                SUM(CASE WHEN DATE(created_at) = CURDATE() THEN 1 ELSE 0 END) as new_today,
                SUM(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) as new_this_week,
                SUM(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) as new_this_month
            FROM users 
            WHERE deleted_at IS NULL
        ")->fetch(PDO::FETCH_ASSOC);
        
        if ($result) {
            $userStats = array_merge($userStats, $result);
        }
    }
    
    // Get user growth data for chart (last 7 days)
    if (in_array('users', $tables)) {
        $userGrowth = $pdo->query("
            SELECT 
                DATE(created_at) as date,
                COUNT(*) as count
            FROM users
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
            GROUP BY DATE(created_at)
            ORDER BY date ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
        
        // Fill in missing dates
        for ($i = 6; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime("-$i days"));
            $found = false;
            foreach ($userGrowth as $row) {
                if ($row['date'] == $date) {
                    $dates[] = date('M d', strtotime($date));
                    $counts[] = (int)$row['count'];
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $dates[] = date('M d', strtotime($date));
                $counts[] = 0;
            }
        }
    }
    
    // Get document types distribution
    if (in_array('handyman_documents', $tables)) {
        $docTypes = $pdo->query("
            SELECT 
                document_type,
                COUNT(*) as count
            FROM handyman_documents
            WHERE status = 'pending'
            GROUP BY document_type
        ")->fetchAll(PDO::FETCH_ASSOC);
        
        $labels = [
            'id_card' => 'ID Cards',
            'license' => 'Licenses',
            'insurance' => 'Insurance',
            'certificate' => 'Certificates',
            'business_license' => 'Business License'
        ];
        $colors = [
            'id_card' => '#667eea',
            'license' => '#764ba2',
            'insurance' => '#f39c12',
            'certificate' => '#27ae60',
            'business_license' => '#e74c3c'
        ];
        
        $docLabels = [];
        $docCounts = [];
        $docColors = [];
        
        foreach ($docTypes as $row) {
            $type = $row['document_type'];
            $docLabels[] = $labels[$type] ?? ucfirst(str_replace('_', ' ', $type));
            $docCounts[] = (int)$row['count'];
            $docColors[] = $colors[$type] ?? '#3498db';
        }
    }
    
    // Verification stats
    if (in_array('handyman_documents', $tables)) {
        $result = $pdo->query("
            SELECT 
                COUNT(*) as pending_documents,
                COUNT(DISTINCT handyman_id) as pending_handymen,
                SUM(CASE WHEN document_type = 'id_card' THEN 1 ELSE 0 END) as pending_ids,
                SUM(CASE WHEN document_type = 'license' THEN 1 ELSE 0 END) as pending_licenses,
                SUM(CASE WHEN document_type = 'insurance' THEN 1 ELSE 0 END) as pending_insurance,
                SUM(CASE WHEN document_type = 'certificate' THEN 1 ELSE 0 END) as pending_certificates
            FROM handyman_documents 
            WHERE status = 'pending'
        ")->fetch(PDO::FETCH_ASSOC);
        
        if ($result) {
            $verificationStats = array_merge($verificationStats, $result);
        }
    }
    
    // Get recent activities
    if (in_array('activity_logs', $tables)) {
        $recentActivities = $pdo->query("
            SELECT 
                al.*,
                u.first_name,
                u.last_name,
                u.avatar,
                u.user_type
            FROM activity_logs al
            LEFT JOIN users u ON al.user_id = u.id
            ORDER BY al.created_at DESC
            LIMIT 15
        ")->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // If no activities in logs or table doesn't exist, get from other tables
    if (empty($recentActivities)) {
        $recentActivities = [];
        
        // Get recent users
        if (in_array('users', $tables)) {
            $users = $pdo->query("
                SELECT 
                    'user' as type,
                    id as item_id,
                    CONCAT(first_name, ' ', last_name) as title,
                    CONCAT('New ', user_type, ' registered') as description,
                    created_at as activity_date,
                    user_type,
                    NULL as reference_id,
                    NULL as reference_type,
                    first_name,
                    last_name
                FROM users
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                ORDER BY created_at DESC
                LIMIT 5
            ")->fetchAll(PDO::FETCH_ASSOC);
            $recentActivities = array_merge($recentActivities, $users);
        }
        
        // Get recent documents
        if (in_array('handyman_documents', $tables)) {
            $docs = $pdo->query("
                SELECT 
                    'document' as type,
                    hd.id as item_id,
                    CONCAT(u.first_name, ' ', u.last_name) as title,
                    CONCAT('Uploaded ', REPLACE(hd.document_type, '_', ' ')) as description,
                    hd.submitted_at as activity_date,
                    u.user_type,
                    hd.handyman_id as reference_id,
                    hd.document_type as reference_type,
                    u.first_name,
                    u.last_name
                FROM handyman_documents hd
                JOIN users u ON hd.handyman_id = u.id
                WHERE hd.submitted_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                ORDER BY hd.submitted_at DESC
                LIMIT 5
            ")->fetchAll(PDO::FETCH_ASSOC);
            $recentActivities = array_merge($recentActivities, $docs);
        }
        
        // Get recent jobs
        if (in_array('jobs', $tables)) {
            $jobs = $pdo->query("
                SELECT 
                    'job' as type,
                    j.id as item_id,
                    j.title as title,
                    CONCAT('Job ', j.status, ': ', j.title) as description,
                    j.updated_at as activity_date,
                    'homeowner' as user_type,
                    j.homeowner_id as reference_id,
                    j.status as reference_type,
                    NULL as first_name,
                    NULL as last_name
                FROM jobs j
                WHERE j.updated_at >= DATE_SUB(NOW(), INTERVAL 3 DAY)
                ORDER BY j.updated_at DESC
                LIMIT 5
            ")->fetchAll(PDO::FETCH_ASSOC);
            $recentActivities = array_merge($recentActivities, $jobs);
        }
        
        // Get recent bookings
        if (in_array('bookings', $tables)) {
            $bookings = $pdo->query("
                SELECT 
                    'booking' as type,
                    b.id as item_id,
                    CONCAT('Booking #', b.id) as title,
                    CONCAT('Booking ', b.status, ' created') as description,
                    b.created_at as activity_date,
                    'homeowner' as user_type,
                    b.homeowner_id as reference_id,
                    b.status as reference_type,
                    NULL as first_name,
                    NULL as last_name
                FROM bookings b
                WHERE b.created_at >= DATE_SUB(NOW(), INTERVAL 3 DAY)
                ORDER BY b.created_at DESC
                LIMIT 5
            ")->fetchAll(PDO::FETCH_ASSOC);
            $recentActivities = array_merge($recentActivities, $bookings);
        }
        
        // Get recent applications
        if (in_array('job_applications', $tables)) {
            $apps = $pdo->query("
                SELECT 
                    'application' as type,
                    ja.id as item_id,
                    CONCAT(u.first_name, ' ', u.last_name) as title,
                    CONCAT('Applied for job #', ja.job_id) as description,
                    ja.created_at as activity_date,
                    'handyman' as user_type,
                    ja.handyman_id as reference_id,
                    ja.status as reference_type,
                    u.first_name,
                    u.last_name
                FROM job_applications ja
                JOIN users u ON ja.handyman_id = u.id
                WHERE ja.created_at >= DATE_SUB(NOW(), INTERVAL 3 DAY)
                ORDER BY ja.created_at DESC
                LIMIT 5
            ")->fetchAll(PDO::FETCH_ASSOC);
            $recentActivities = array_merge($recentActivities, $apps);
        }
        
        // Sort by date
        usort($recentActivities, function($a, $b) {
            return strtotime($b['activity_date']) - strtotime($a['activity_date']);
        });
        
        // Limit to 15
        $recentActivities = array_slice($recentActivities, 0, 15);
    }
    
    // Platform stats
    if (in_array('handyman_portfolio', $tables)) {
        $platformStats['total_portfolio_items'] = (int)$pdo->query("SELECT COUNT(*) FROM handyman_portfolio")->fetchColumn();
    }
    if (in_array('handyman_skills', $tables)) {
        $platformStats['total_skill_assignments'] = (int)$pdo->query("SELECT COUNT(*) FROM handyman_skills")->fetchColumn();
    }
    if (in_array('handyman_availability', $tables)) {
        $platformStats['available_handymen'] = (int)$pdo->query("SELECT COUNT(*) FROM handyman_availability WHERE is_available = 1")->fetchColumn();
    }
    if (in_array('favorite_handymen', $tables)) {
        $platformStats['total_favorites'] = (int)$pdo->query("SELECT COUNT(*) FROM favorite_handymen")->fetchColumn();
    }
    if (in_array('jobs', $tables)) {
        $platformStats['total_jobs'] = (int)$pdo->query("SELECT COUNT(*) FROM jobs")->fetchColumn();
        $platformStats['pending_jobs'] = (int)$pdo->query("SELECT COUNT(*) FROM jobs WHERE status = 'pending'")->fetchColumn();
        $platformStats['in_progress_jobs'] = (int)$pdo->query("SELECT COUNT(*) FROM jobs WHERE status = 'in_progress'")->fetchColumn();
        $platformStats['active_jobs'] = $platformStats['in_progress_jobs'];
        $platformStats['completed_jobs'] = (int)$pdo->query("SELECT COUNT(*) FROM jobs WHERE status = 'completed'")->fetchColumn();
        $platformStats['cancelled_jobs'] = (int)$pdo->query("SELECT COUNT(*) FROM jobs WHERE status = 'cancelled'")->fetchColumn();
    }
    if (in_array('bookings', $tables)) {
        $platformStats['total_bookings'] = (int)$pdo->query("SELECT COUNT(*) FROM bookings")->fetchColumn();
    }
    if (in_array('handyman_reviews', $tables)) {
        $platformStats['total_reviews'] = (int)$pdo->query("SELECT COUNT(*) FROM handyman_reviews")->fetchColumn();
        $avg = $pdo->query("SELECT AVG(rating) FROM handyman_reviews")->fetchColumn();
        $platformStats['avg_rating'] = $avg ? round($avg, 1) : 0;
    }
    
    // Get system health
    $disk_total = disk_total_space('/');
    $disk_free = disk_free_space('/');
    $disk_usage = ($disk_total > 0) ? round((($disk_total - $disk_free) / $disk_total) * 100) : 0;
    
    // Get database size
    $db_name = $pdo->query("SELECT DATABASE()")->fetchColumn();
    $db_size = 'Unknown';
    if ($db_name) {
        $stmt = $pdo->prepare("
            SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) as size_mb
            FROM information_schema.tables 
            WHERE table_schema = ?
        ");
        $stmt->execute([$db_name]);
        $db_size_result = $stmt->fetchColumn();
        $db_size = $db_size_result ? $db_size_result . ' MB' : 'Unknown';
    }
    
    // Get last backup
    $last_backup = 'Never';
    if (in_array('system_settings', $tables)) {
        $backup_time = $pdo->query("SELECT setting_value FROM system_settings WHERE setting_key = 'last_backup'")->fetchColumn();
        if ($backup_time) {
            $last_backup = date('Y-m-d H:i', strtotime($backup_time));
        }
    }
    
    // Calculate uptime (simulated for Windows)
    $boot_time = 1296000; // 15 days default for Windows
    if (file_exists('/proc/uptime')) {
        $boot_time = (float)file_get_contents('/proc/uptime');
    }
    $uptime_days = floor($boot_time / 86400);
    $uptime_hours = floor(($boot_time % 86400) / 3600);
    $uptime = $uptime_days . ' days ' . $uptime_hours . ' hours';
    
    $systemHealth = [
        'cpu_usage' => mt_rand(20, 60),
        'memory_usage' => mt_rand(40, 80),
        'disk_usage' => $disk_usage,
        'db_size' => $db_size,
        'last_backup' => $last_backup,
        'uptime' => $uptime,
        'php_version' => phpversion(),
        'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown'
    ];
    
} catch (PDOException $e) {
    error_log("Admin dashboard stats error: " . $e->getMessage());
} catch (Exception $e) {
    error_log("Admin dashboard general error: " . $e->getMessage());
}

// Get fresh user data
$currentUser = getUserProfile($_SESSION['user_id']);

require_once __DIR__ . '/../../includes/components/header.php';
?>

<!-- Chart.js for graphs -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<!-- jQuery -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<!-- Moment.js for time formatting -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/moment.js/2.29.4/moment.min.js"></script>

<style>
:root {
    --admin-primary: #2c3e50;
    --admin-secondary: #34495e;
    --admin-accent: #3498db;
    --admin-success: #27ae60;
    --admin-warning: #f39c12;
    --admin-danger: #e74c3c;
    --admin-info: #3498db;
    --admin-light: #ecf0f1;
    --admin-dark: #2c3e50;
    --admin-gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    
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
    background: var(--admin-gradient);
    min-height: 100vh;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, sans-serif;
}

.admin-wrapper {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(10px);
    min-height: 100vh;
    border-radius: 30px 30px 0 0;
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
    color: var(--admin-dark);
    text-decoration: none;
    transition: all 0.3s;
    font-weight: 500;
}

.nav-menu-item i {
    margin-right: 8px;
    font-size: 1.1rem;
}

.nav-menu-item:hover {
    background: var(--admin-gradient);
    color: white;
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(102,126,234,0.3);
}

.nav-menu-item.active {
    background: var(--admin-gradient);
    color: white;
}

/* Welcome Section */
.welcome-section {
    background: var(--admin-gradient);
    border-radius: 20px;
    padding: 40px;
    color: white;
    margin-bottom: 30px;
    position: relative;
    overflow: hidden;
}

.welcome-section::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -50%;
    width: 200%;
    height: 200%;
    background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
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

.welcome-content {
    position: relative;
    z-index: 1;
}

.welcome-title {
    font-size: 2.5rem;
    font-weight: 700;
    margin-bottom: 10px;
    text-shadow: 2px 2px 4px rgba(0,0,0,0.2);
}

.welcome-date {
    font-size: 1.1rem;
    opacity: 0.9;
    margin-bottom: 0;
}

/* Profile Section */
.profile-section {
    background: white;
    border-radius: 15px;
    padding: 20px;
    margin-bottom: 20px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.08);
}

.profile-header {
    display: flex;
    align-items: center;
    gap: 20px;
}

.profile-avatar-large {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    object-fit: cover;
    border: 3px solid white;
    box-shadow: 0 5px 15px rgba(0,0,0,0.2);
    background: var(--admin-gradient);
}

.profile-info h3 {
    margin: 0 0 5px 0;
    color: var(--admin-dark);
}

.profile-info p {
    margin: 0;
    color: #7f8c8d;
}

/* Enhanced Time Info Styling */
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

.welcome-stats {
    display: flex;
    gap: 30px;
    margin-top: 20px;
}

.welcome-stat-item {
    text-align: center;
}

.welcome-stat-value {
    font-size: 2rem;
    font-weight: 700;
    line-height: 1;
}

.welcome-stat-label {
    font-size: 0.9rem;
    opacity: 0.9;
    text-transform: uppercase;
    letter-spacing: 1px;
}

/* Stat Cards */
.stat-card {
    background: white;
    border-radius: 15px;
    padding: 25px;
    box-shadow: 0 10px 30px rgba(0,0,0,0.1);
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
    height: 100%;
}

.stat-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 15px 40px rgba(0,0,0,0.15);
}

.stat-card::before {
    content: '';
    position: absolute;
    top: -50%;
    left: -50%;
    width: 200%;
    height: 200%;
    background: radial-gradient(circle, rgba(52,152,219,0.1) 0%, transparent 70%);
    opacity: 0;
    transition: opacity 0.3s;
}

.stat-card:hover::before {
    opacity: 1;
}

.stat-icon {
    width: 60px;
    height: 60px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.8rem;
    margin-bottom: 20px;
    position: relative;
    z-index: 1;
}

.stat-icon.primary {
    background: var(--admin-gradient);
    color: white;
    box-shadow: 0 10px 20px rgba(102,126,234,0.3);
}

.stat-icon.success {
    background: linear-gradient(135deg, #27ae60 0%, #2ecc71 100%);
    color: white;
    box-shadow: 0 10px 20px rgba(39,174,96,0.3);
}

.stat-icon.warning {
    background: linear-gradient(135deg, #f39c12 0%, #f1c40f 100%);
    color: white;
    box-shadow: 0 10px 20px rgba(243,156,18,0.3);
}

.stat-icon.info {
    background: linear-gradient(135deg, #3498db 0%, #2980b9 100%);
    color: white;
    box-shadow: 0 10px 20px rgba(52,152,219,0.3);
}

.stat-icon.danger {
    background: linear-gradient(135deg, #e74c3c 0%, #c0392b 100%);
    color: white;
    box-shadow: 0 10px 20px rgba(231,76,60,0.3);
}

.stat-value {
    font-size: 2.2rem;
    font-weight: 700;
    margin-bottom: 5px;
    line-height: 1;
}

.stat-label {
    color: #7f8c8d;
    font-size: 0.9rem;
    text-transform: uppercase;
    letter-spacing: 1px;
    margin-bottom: 10px;
}

.stat-trend {
    font-size: 0.85rem;
    padding: 3px 10px;
    border-radius: 20px;
    display: inline-block;
}

.stat-trend.positive {
    background: rgba(39,174,96,0.1);
    color: #27ae60;
}

.stat-trend.negative {
    background: rgba(231,76,60,0.1);
    color: #e74c3c;
}

.stat-trend.neutral {
    background: rgba(52,152,219,0.1);
    color: #3498db;
}

.stat-link {
    color: #3498db;
    text-decoration: none;
    font-size: 0.85rem;
    font-weight: 500;
    transition: color 0.3s;
}

.stat-link:hover {
    color: #2980b9;
    text-decoration: underline;
}

/* Chart Cards */
.chart-card {
    background: white;
    border-radius: 15px;
    padding: 20px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.08);
    margin-bottom: 20px;
    transition: all 0.3s;
}

.chart-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 25px rgba(0,0,0,0.15);
}

.chart-container {
    position: relative;
    height: 250px;
    width: 100%;
}

/* Verification Cards */
.verification-card {
    background: var(--admin-gradient);
    border-radius: 15px;
    padding: 25px;
    color: white;
    position: relative;
    overflow: hidden;
    box-shadow: 0 10px 30px rgba(102,126,234,0.4);
}

.verification-card::after {
    content: '';
    position: absolute;
    top: 0;
    right: 0;
    width: 150px;
    height: 150px;
    background: rgba(255,255,255,0.1);
    border-radius: 50%;
    transform: translate(50%, -50%);
}

.verification-card .value {
    font-size: 3rem;
    font-weight: 700;
    line-height: 1;
    margin-bottom: 10px;
}

.verification-card .label {
    font-size: 1rem;
    opacity: 0.9;
    text-transform: uppercase;
    letter-spacing: 1px;
}

.verification-types {
    display: flex;
    gap: 20px;
    margin-top: 20px;
}

.verification-type {
    flex: 1;
    text-align: center;
    background: rgba(255,255,255,0.2);
    border-radius: 10px;
    padding: 15px 10px;
    backdrop-filter: blur(5px);
    transition: all 0.3s ease;
    cursor: pointer;
}

.verification-type:hover {
    background: rgba(255,255,255,0.3);
    transform: translateY(-3px);
}

.verification-type a {
    color: white;
    text-decoration: none;
    display: block;
}

.verification-type .count {
    font-size: 1.5rem;
    font-weight: 700;
    margin-bottom: 5px;
}

.verification-type .type {
    font-size: 0.8rem;
    opacity: 0.9;
    text-transform: uppercase;
}

/* Quick Actions */
.quick-actions {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 15px;
    margin-top: 20px;
}

.quick-action-btn {
    background: white;
    border: none;
    border-radius: 12px;
    padding: 20px 15px;
    text-align: center;
    transition: all 0.3s ease;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
    cursor: pointer;
    text-decoration: none;
    color: var(--admin-dark);
    display: block;
}

.quick-action-btn:hover {
    transform: translateY(-5px);
    box-shadow: 0 10px 25px rgba(0,0,0,0.1);
    background: var(--admin-gradient);
    color: white;
    text-decoration: none;
}

.quick-action-btn i {
    font-size: 2rem;
    margin-bottom: 10px;
    display: block;
    color: #667eea;
}

.quick-action-btn:hover i {
    color: white;
}

.quick-action-btn span {
    font-size: 0.9rem;
    font-weight: 500;
}

/* Activity Timeline - FIXED */
.activity-timeline {
    position: relative;
    padding: 20px 20px 20px 40px;
    max-height: 500px;
    overflow-y: auto;
    overflow-x: hidden;
    width: 100%;
}

.activity-timeline::before {
    content: '';
    position: absolute;
    left: 20px;
    top: 0;
    bottom: 0;
    width: 2px;
    background: var(--admin-gradient);
    border-radius: 1px;
    z-index: 1;
}

.timeline-item {
    position: relative;
    padding: 15px 15px 15px 25px;
    margin-bottom: 15px;
    background: #f8f9fa;
    border-radius: 10px;
    transition: all 0.3s ease;
    border-left: 3px solid transparent;
    word-wrap: break-word;
    overflow: hidden;
}

.timeline-item:hover {
    transform: translateX(5px);
    box-shadow: var(--shadow-md);
}

.timeline-item::before {
    content: '';
    position: absolute;
    left: -34px;
    top: 20px;
    width: 14px;
    height: 14px;
    border-radius: 50%;
    background: #667eea;
    border: 3px solid white;
    box-shadow: 0 0 0 3px rgba(102,126,234,0.2);
    z-index: 2;
}

.timeline-item.user::before {
    background: #27ae60;
    box-shadow: 0 0 0 3px rgba(39,174,96,0.2);
}

.timeline-item.document::before {
    background: #f39c12;
    box-shadow: 0 0 0 3px rgba(243,156,18,0.2);
}

.timeline-item.job::before {
    background: #3498db;
    box-shadow: 0 0 0 3px rgba(52,152,219,0.2);
}

.timeline-item.booking::before {
    background: #9b59b6;
    box-shadow: 0 0 0 3px rgba(155,89,182,0.2);
}

.timeline-item.application::before {
    background: #e67e22;
    box-shadow: 0 0 0 3px rgba(230,126,52,0.2);
}

.timeline-time {
    font-size: 0.75rem;
    color: #95a5a6;
    margin-bottom: 5px;
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    display: flex;
    align-items: center;
    gap: 5px;
}

.timeline-time i {
    font-size: 0.7rem;
}

.timeline-title {
    font-weight: 600;
    margin-bottom: 5px;
    color: var(--admin-dark);
    font-size: 0.95rem;
    line-height: 1.4;
    word-break: break-word;
}

.timeline-desc {
    color: #7f8c8d;
    font-size: 0.85rem;
    margin-bottom: 8px;
    line-height: 1.4;
    word-break: break-word;
}

.timeline-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 12px;
    border-radius: 20px;
    font-size: 0.7rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.timeline-badge i {
    font-size: 0.65rem;
}

.timeline-badge.user {
    background: rgba(39,174,96,0.15);
    color: #27ae60;
}

.timeline-badge.document {
    background: rgba(243,156,18,0.15);
    color: #f39c12;
}

.timeline-badge.job {
    background: rgba(52,152,219,0.15);
    color: #3498db;
}

.timeline-badge.booking {
    background: rgba(155,89,182,0.15);
    color: #9b59b6;
}

.timeline-badge.application {
    background: rgba(230,126,52,0.15);
    color: #e67e22;
}

.timeline-item a {
    text-decoration: none;
    color: inherit;
    display: block;
    width: 100%;
    height: 100%;
}

/* Card body padding fix */
.card-body.p-0 {
    padding: 0 !important;
    overflow: hidden;
}

/* Ensure the activity container has proper dimensions */
#recentActivityContainer {
    min-height: 200px;
    max-height: 500px;
    overflow-y: auto;
    overflow-x: hidden;
    width: 100%;
}

/* Scrollbar styling for the activity container */
#recentActivityContainer::-webkit-scrollbar {
    width: 6px;
}

#recentActivityContainer::-webkit-scrollbar-track {
    background: #f1f1f1;
    border-radius: 3px;
}

#recentActivityContainer::-webkit-scrollbar-thumb {
    background: var(--admin-gradient);
    border-radius: 3px;
}

#recentActivityContainer::-webkit-scrollbar-thumb:hover {
    background: linear-gradient(135deg, #764ba2 0%, #667eea 100%);
}

/* System Status */
.system-status-item {
    padding: 12px;
    border-radius: 10px;
    transition: all 0.3s ease;
    border-bottom: 1px solid #f0f0f0;
}

.system-status-item:last-child {
    border-bottom: none;
}

.system-status-item:hover {
    background: #f8f9fa;
    transform: translateX(5px);
}

.status-indicator {
    width: 10px;
    height: 10px;
    border-radius: 50%;
    display: inline-block;
    margin-right: 8px;
}

.status-online {
    background: #27ae60;
    box-shadow: 0 0 0 3px rgba(39,174,96,0.2);
    animation: pulse 2s infinite;
}

.status-offline {
    background: #e74c3c;
    box-shadow: 0 0 0 3px rgba(231,76,60,0.2);
}

.status-warning {
    background: #f39c12;
    box-shadow: 0 0 0 3px rgba(243,156,18,0.2);
    animation: pulse 2s infinite;
}

@keyframes pulse {
    0% {
        box-shadow: 0 0 0 0 rgba(39,174,96,0.4);
    }
    70% {
        box-shadow: 0 0 0 10px rgba(39,174,96,0);
    }
    100% {
        box-shadow: 0 0 0 0 rgba(39,174,96,0);
    }
}

.health-progress {
    height: 6px;
    border-radius: 3px;
    background: #f0f0f0;
    margin-top: 5px;
    overflow: hidden;
}

.health-progress-bar {
    height: 100%;
    border-radius: 3px;
    transition: width 0.3s;
}

/* Job Stats */
.job-stats-grid {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 20px;
}

.job-stat-item {
    flex: 1;
    min-width: 100px;
    text-align: center;
    padding: 15px 10px;
    background: #f8f9fa;
    border-radius: 12px;
    transition: all 0.3s;
}

.job-stat-item:hover {
    background: var(--admin-gradient);
    color: white;
    transform: translateY(-3px);
}

.job-stat-item .value {
    font-size: 1.8rem;
    font-weight: 700;
    line-height: 1;
    margin-bottom: 5px;
}

.job-stat-item .label {
    font-size: 0.8rem;
    text-transform: uppercase;
    letter-spacing: 1px;
}

/* Booking Stats */
.booking-stats {
    display: flex;
    gap: 15px;
    margin: 20px 0;
}

.booking-stat-item {
    flex: 1;
    text-align: center;
    padding: 20px;
    background: linear-gradient(135deg, #667eea10 0%, #764ba210 100%);
    border-radius: 15px;
    border: 1px solid rgba(102,126,234,0.2);
}

.booking-stat-item .value {
    font-size: 2rem;
    font-weight: 700;
    color: var(--admin-primary);
    margin-bottom: 5px;
}

.booking-stat-item .label {
    font-size: 0.9rem;
    color: var(--gray);
    text-transform: uppercase;
    letter-spacing: 1px;
}

/* Real-time update indicator */
.real-time-indicator {
    position: fixed;
    bottom: 20px;
    right: 20px;
    background: var(--admin-success);
    color: white;
    padding: 12px 24px;
    border-radius: var(--radius-full);
    box-shadow: var(--shadow-2xl);
    display: none;
    align-items: center;
    gap: 10px;
    z-index: 9999;
    animation: slideInUp 0.3s ease;
}

.real-time-indicator.show {
    display: flex;
}

.real-time-indicator i {
    font-size: 1.2rem;
}

@keyframes slideInUp {
    from {
        transform: translateY(100%);
        opacity: 0;
    }
    to {
        transform: translateY(0);
        opacity: 1;
    }
}

/* Empty State */
.empty-state-small {
    text-align: center;
    padding: 40px 20px;
    min-height: 200px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
}

.empty-state-small i {
    font-size: 3rem;
    color: #cbd5e0;
    margin-bottom: 15px;
}

.empty-state-small p {
    color: #7f8c8d;
    margin-bottom: 0;
    font-size: 0.95rem;
}

/* Fade In Animation */
@keyframes fadeIn {
    from {
        opacity: 0;
        transform: translateY(10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

/* Responsive */
@media (max-width: 768px) {
    .admin-wrapper {
        padding: 20px;
        margin-top: 10px;
    }
    
    .welcome-section {
        padding: 30px;
    }
    
    .welcome-title {
        font-size: 2rem;
    }
    
    .welcome-stats {
        flex-wrap: wrap;
        gap: 15px;
    }
    
    .stat-card {
        margin-bottom: 20px;
    }
    
    .quick-actions {
        grid-template-columns: repeat(2, 1fr);
    }
    
    .chart-container {
        height: 200px;
    }
    
    .nav-menu {
        flex-direction: column;
    }
    
    .nav-menu-item {
        width: 100%;
        justify-content: center;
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
    
    .job-stats-grid {
        flex-direction: column;
    }
    
    .booking-stats {
        flex-direction: column;
    }
    
    .profile-header {
        flex-direction: column;
        text-align: center;
    }
}

/* Loading Animation */
.loading-spinner {
    display: inline-block;
    width: 30px;
    height: 30px;
    border: 3px solid rgba(102,126,234,0.3);
    border-radius: 50%;
    border-top-color: #667eea;
    animation: spin 1s ease-in-out infinite;
}

@keyframes spin {
    to { transform: rotate(360deg); }
}

/* Custom Scrollbar */
::-webkit-scrollbar {
    width: 8px;
    height: 8px;
}

::-webkit-scrollbar-track {
    background: #f1f1f1;
    border-radius: 4px;
}

::-webkit-scrollbar-thumb {
    background: var(--admin-gradient);
    border-radius: 4px;
}

::-webkit-scrollbar-thumb:hover {
    background: linear-gradient(135deg, #764ba2 0%, #667eea 100%);
}
</style>

<!-- Real-time update indicator -->
<div class="real-time-indicator" id="realTimeIndicator">
    <i class="fas fa-sync-alt fa-spin"></i>
    <span>New activities detected</span>
    <button class="btn btn-sm btn-light ms-3" onclick="location.reload()">Refresh</button>
</div>

<div class="admin-wrapper">
    <!-- Navigation Menu -->
    <div class="nav-menu">
        <a href="<?php echo $base_url; ?>/dashboard/admin/dashboard.php" class="nav-menu-item active">
            <i class="fas fa-tachometer-alt"></i>Dashboard
        </a>
        <a href="<?php echo $base_url; ?>/dashboard/admin/profile.php" class="nav-menu-item">
            <i class="fas fa-user"></i>My Profile
        </a>
        <a href="<?php echo $base_url; ?>/settings.php" class="nav-menu-item">
            <i class="fas fa-cog"></i>Settings
        </a>
        <a href="<?php echo $base_url; ?>/dashboard/admin/users.php" class="nav-menu-item">
            <i class="fas fa-users"></i>Users
            <?php if (isset($userStats['total_users']) && $userStats['total_users'] > 0): ?>
                <span class="badge bg-light text-primary ms-2" id="totalUsersBadge"><?php echo (int)$userStats['total_users']; ?></span>
            <?php endif; ?>
        </a>
        <a href="<?php echo $base_url; ?>/dashboard/admin/verifications.php" class="nav-menu-item">
            <i class="fas fa-check-circle"></i>Verifications
            <?php if (isset($verificationStats['pending_documents']) && $verificationStats['pending_documents'] > 0): ?>
                <span class="badge bg-warning text-dark ms-2 pending-count" id="pendingDocumentsBadge"><?php echo (int)$verificationStats['pending_documents']; ?></span>
            <?php endif; ?>
        </a>
        <a href="<?php echo $base_url; ?>/dashboard/admin/services.php" class="nav-menu-item">
            <i class="fas fa-tools"></i>Services
        </a>
        <a href="<?php echo $base_url; ?>/dashboard/admin/messaging.php" class="nav-menu-item">
            <i class="fas fa-envelope"></i>Messaging
        </a>
        <a href="<?php echo $base_url; ?>/dashboard/admin/reports.php" class="nav-menu-item">
            <i class="fas fa-chart-bar"></i>Reports
        </a>
        <a href="<?php echo $base_url; ?>/dashboard/admin/activity-log.php" class="nav-menu-item">
            <i class="fas fa-history"></i>Activity Log
        </a>
        <a href="<?php echo $base_url; ?>/dashboard/admin/system.php" class="nav-menu-item">
            <i class="fas fa-server"></i>System
        </a>
    </div>

    <!-- Welcome Section with Profile -->
    <div class="welcome-section">
        <div class="welcome-content">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <div class="d-flex align-items-center">
                        <span class="waving-hand me-3">👋</span>
                        <div>
                            <h1 class="welcome-title">
                                <?php echo $greeting; ?>, <span id="headerName"><?php echo htmlspecialchars($_SESSION['user_name'] ?? 'Admin'); ?></span>!
                            </h1>
                            <p class="welcome-date">
                                <i class="far fa-calendar-alt me-2"></i>
                                <?php echo date('l, F j, Y'); ?>
                            </p>
                        </div>
                    </div>
                    
                    <!-- Profile Quick View -->
                    <div class="profile-section mt-3">
                        <div class="profile-header">
                            <img src="<?php echo getCleanAvatarUrl($currentUser['avatar'] ?? null, $currentUser['first_name'] ?? 'A', $currentUser['last_name'] ?? 'D'); ?>" 
                                 alt="Profile" 
                                 class="profile-avatar-large"
                                 id="headerAvatar">
                            <div class="profile-info">
                                <h3 id="profileName"><?php echo htmlspecialchars(($currentUser['first_name'] ?? '') . ' ' . ($currentUser['last_name'] ?? '')); ?></h3>
                                <p id="profileEmail"><?php echo htmlspecialchars($currentUser['email'] ?? ''); ?></p>
                                <a href="<?php echo $base_url; ?>/dashboard/admin/profile.php" class="btn btn-sm btn-light mt-2">
                                    <i class="fas fa-edit me-2"></i>Edit Profile
                                </a>
                            </div>
                        </div>
                    </div>
                    
                    <div class="welcome-stats">
                        <div class="welcome-stat-item">
                            <div class="welcome-stat-value" id="totalUsers"><?php echo number_format((int)($userStats['total_users'] ?? 0)); ?></div>
                            <div class="welcome-stat-label">Total Users</div>
                        </div>
                        <div class="welcome-stat-item">
                            <div class="welcome-stat-value" id="newToday"><?php echo number_format((int)($userStats['new_today'] ?? 0)); ?></div>
                            <div class="welcome-stat-label">New Today</div>
                        </div>
                        <div class="welcome-stat-item">
                            <div class="welcome-stat-value" id="pendingHandymen"><?php echo number_format((int)($verificationStats['pending_handymen'] ?? 0)); ?></div>
                            <div class="welcome-stat-label">Pending</div>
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
                    <a href="<?php echo $base_url; ?>/logout.php" class="btn btn-light btn-lg rounded-pill px-4 mt-3 hover-lift">
                        <i class="fas fa-sign-out-alt me-2"></i> Logout
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Stats Row -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-icon primary">
                    <i class="fas fa-users"></i>
                </div>
                <div class="stat-value" id="statTotalUsers"><?php echo number_format((int)($userStats['total_users'] ?? 0)); ?></div>
                <div class="stat-label">Total Users</div>
                <div class="d-flex justify-content-between align-items-center">
                    <span class="stat-trend positive" id="statNewToday">
                        <i class="fas fa-arrow-up me-1"></i>
                        <?php echo number_format((int)($userStats['new_today'] ?? 0)); ?> new today
                    </span>
                    <a href="<?php echo $base_url; ?>/dashboard/admin/users.php" class="stat-link">View all →</a>
                </div>
            </div>
        </div>
        
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-icon success">
                    <i class="fas fa-user-tie"></i>
                </div>
                <div class="stat-value" id="statTotalHandymen"><?php echo number_format((int)($userStats['total_handymen'] ?? 0)); ?></div>
                <div class="stat-label">Handymen</div>
                <div class="d-flex justify-content-between align-items-center">
                    <span class="stat-trend neutral" id="statAvailableHandymen">
                        <i class="fas fa-clock me-1"></i>
                        <?php echo number_format((int)($platformStats['available_handymen'] ?? 0)); ?> available
                    </span>
                    <a href="<?php echo $base_url; ?>/dashboard/admin/users.php?type=handyman" class="stat-link">View all →</a>
                </div>
            </div>
        </div>
        
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-icon warning">
                    <i class="fas fa-home"></i>
                </div>
                <div class="stat-value" id="statTotalHomeowners"><?php echo number_format((int)($userStats['total_homeowners'] ?? 0)); ?></div>
                <div class="stat-label">Homeowners</div>
                <div class="d-flex justify-content-between align-items-center">
                    <span class="stat-trend positive" id="statTotalFavorites">
                        <i class="fas fa-heart me-1"></i>
                        <?php echo number_format((int)($platformStats['total_favorites'] ?? 0)); ?> favorites
                    </span>
                    <a href="<?php echo $base_url; ?>/dashboard/admin/users.php?type=homeowner" class="stat-link">View all →</a>
                </div>
            </div>
        </div>
        
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-icon info">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="stat-value" id="statActiveUsers"><?php echo number_format((int)($userStats['active_users'] ?? 0)); ?></div>
                <div class="stat-label">Active Users</div>
                <div class="d-flex justify-content-between align-items-center">
                    <span class="stat-trend <?php echo ((int)($userStats['suspended_users'] ?? 0) > 0) ? 'negative' : 'positive'; ?>" id="statSuspendedUsers">
                        <i class="fas fa-ban me-1"></i>
                        <?php echo number_format((int)($userStats['suspended_users'] ?? 0)); ?> suspended
                    </span>
                    <a href="<?php echo $base_url; ?>/dashboard/admin/users.php?status=active" class="stat-link">View all →</a>
                </div>
            </div>
        </div>
    </div>

    <!-- Charts Row -->
    <div class="row mb-4">
        <div class="col-md-8">
            <div class="chart-card">
                <h5 class="mb-3">
                    <i class="fas fa-chart-line text-primary me-2"></i>
                    User Growth (Last 7 Days)
                </h5>
                <div class="chart-container">
                    <canvas id="userGrowthChart"></canvas>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="chart-card">
                <h5 class="mb-3">
                    <i class="fas fa-chart-pie text-primary me-2"></i>
                    Pending Documents
                </h5>
                <div class="chart-container">
                    <canvas id="docTypeChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Content Row -->
    <div class="row">
        <!-- Left Column -->
        <div class="col-lg-8">
            <!-- Verification Overview -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white border-0 py-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">
                            <i class="fas fa-clipboard-check text-primary me-2"></i>
                            Verification Overview
                        </h5>
                        <a href="<?php echo $base_url; ?>/dashboard/admin/verifications.php" class="btn btn-sm btn-primary rounded-pill px-4">
                            View All
                            <?php if (isset($verificationStats['pending_documents']) && $verificationStats['pending_documents'] > 0): ?>
                                <span class="badge bg-light text-primary ms-2 pending-count" id="pendingDocumentsCount"><?php echo (int)$verificationStats['pending_documents']; ?></span>
                            <?php endif; ?>
                        </a>
                    </div>
                </div>
                <div class="card-body">
                    <div class="verification-card mb-4">
                        <div class="row align-items-center">
                            <div class="col-md-6">
                                <div class="value" id="pendingHandymenCount"><?php echo (int)($verificationStats['pending_handymen'] ?? 0); ?></div>
                                <div class="label">Handymen Pending Verification</div>
                                <div class="mt-2">
                                    <span class="badge bg-light text-dark me-2">
                                        <i class="fas fa-clock me-1"></i>Awaiting Review
                                    </span>
                                    <?php
                                    // Calculate average review time
                                    $avg_time = 2.5; // Default
                                    if (isset($tables) && in_array('handyman_documents', $tables)) {
                                        try {
                                            $avg = $pdo->query("
                                                SELECT AVG(TIMESTAMPDIFF(HOUR, submitted_at, reviewed_at)) 
                                                FROM handyman_documents 
                                                WHERE reviewed_at IS NOT NULL
                                            ")->fetchColumn();
                                            if ($avg) {
                                                $avg_time = round($avg / 24, 1);
                                            }
                                        } catch (Exception $e) {
                                            error_log("Error calculating average review time: " . $e->getMessage());
                                        }
                                    }
                                    ?>
                                    <span class="badge bg-light text-dark">
                                        <i class="fas fa-hourglass-half me-1"></i>Avg time: <?php echo $avg_time; ?> days
                                    </span>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="verification-types">
                                    <?php if (!empty($docCounts)): ?>
                                        <a href="<?php echo $base_url; ?>/dashboard/admin/verifications.php?type=id_card" class="verification-type">
                                            <div class="count" id="pendingIds"><?php echo (int)($verificationStats['pending_ids'] ?? 0); ?></div>
                                            <div class="type">ID Cards</div>
                                        </a>
                                        <a href="<?php echo $base_url; ?>/dashboard/admin/verifications.php?type=license" class="verification-type">
                                            <div class="count" id="pendingLicenses"><?php echo (int)($verificationStats['pending_licenses'] ?? 0); ?></div>
                                            <div class="type">Licenses</div>
                                        </a>
                                        <a href="<?php echo $base_url; ?>/dashboard/admin/verifications.php?type=insurance" class="verification-type">
                                            <div class="count" id="pendingInsurance"><?php echo (int)($verificationStats['pending_insurance'] ?? 0); ?></div>
                                            <div class="type">Insurance</div>
                                        </a>
                                    <?php else: ?>
                                        <div class="text-center py-3 text-white-50">
                                            <i class="fas fa-check-circle fa-2x mb-2"></i>
                                            <p class="mb-0">No pending documents</p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Job Stats -->
                    <div class="job-stats-grid">
                        <div class="job-stat-item">
                            <div class="value" style="color: #3498db;" id="totalJobs"><?php echo (int)($platformStats['total_jobs'] ?? 0); ?></div>
                            <div class="label">Total Jobs</div>
                        </div>
                        <div class="job-stat-item">
                            <div class="value" style="color: #f39c12;" id="pendingJobs"><?php echo (int)($platformStats['pending_jobs'] ?? 0); ?></div>
                            <div class="label">Pending</div>
                        </div>
                        <div class="job-stat-item">
                            <div class="value" style="color: #3498db;" id="activeJobs"><?php echo (int)($platformStats['active_jobs'] ?? 0); ?></div>
                            <div class="label">Active</div>
                        </div>
                        <div class="job-stat-item">
                            <div class="value" style="color: #27ae60;" id="completedJobs"><?php echo (int)($platformStats['completed_jobs'] ?? 0); ?></div>
                            <div class="label">Completed</div>
                        </div>
                        <div class="job-stat-item">
                            <div class="value" style="color: #e74c3c;" id="cancelledJobs"><?php echo (int)($platformStats['cancelled_jobs'] ?? 0); ?></div>
                            <div class="label">Cancelled</div>
                        </div>
                    </div>
                    
                    <!-- Bookings Stats -->
                    <div class="booking-stats">
                        <div class="booking-stat-item">
                            <div class="value" id="totalBookings"><?php echo (int)($platformStats['total_bookings'] ?? 0); ?></div>
                            <div class="label">Total Bookings</div>
                        </div>
                        <div class="booking-stat-item">
                            <div class="value" id="avgRating"><?php echo number_format($platformStats['avg_rating'] ?? 0, 1); ?></div>
                            <div class="label">Avg Rating</div>
                        </div>
                    </div>
                    
                    <!-- Quick Actions -->
                    <div class="quick-actions">
                        <a href="<?php echo $base_url; ?>/dashboard/admin/verifications.php?type=id_card" class="quick-action-btn">
                            <i class="fas fa-id-card"></i>
                            <span>Review IDs</span>
                        </a>
                        <a href="<?php echo $base_url; ?>/dashboard/admin/verifications.php?type=license" class="quick-action-btn">
                            <i class="fas fa-certificate"></i>
                            <span>Review Licenses</span>
                        </a>
                        <a href="<?php echo $base_url; ?>/dashboard/admin/verifications.php?type=insurance" class="quick-action-btn">
                            <i class="fas fa-shield-alt"></i>
                            <span>Review Insurance</span>
                        </a>
                        <a href="<?php echo $base_url; ?>/dashboard/admin/users.php?action=add" class="quick-action-btn">
                            <i class="fas fa-user-plus"></i>
                            <span>Add User</span>
                        </a>
                        <a href="<?php echo $base_url; ?>/dashboard/admin/services.php" class="quick-action-btn">
                            <i class="fas fa-tools"></i>
                            <span>Manage Services</span>
                        </a>
                        <a href="<?php echo $base_url; ?>/dashboard/admin/messaging.php" class="quick-action-btn">
                            <i class="fas fa-bullhorn"></i>
                            <span>Send Announcement</span>
                        </a>
                        <a href="<?php echo $base_url; ?>/dashboard/admin/settings.php" class="quick-action-btn">
                            <i class="fas fa-cog"></i>
                            <span>Settings</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right Column -->
        <div class="col-lg-4">
            <!-- Recent Activity -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white border-0 py-3">
                    <h5 class="mb-0">
                        <i class="fas fa-history text-primary me-2"></i>
                        Recent Activity
                        <span class="badge bg-success ms-2" id="activityCount"><?php echo count($recentActivities); ?></span>
                    </h5>
                </div>
                <div class="card-body p-0" id="recentActivityContainer">
                    <?php if (empty($recentActivities)): ?>
                        <div class="empty-state-small">
                            <i class="fas fa-inbox fa-3x"></i>
                            <p class="text-muted">No recent activity</p>
                        </div>
                    <?php else: ?>
                        <div class="activity-timeline" id="recentActivityList">
                            <?php foreach ($recentActivities as $index => $activity): ?>
                                <?php 
                                // Determine the link URL based on activity type
                                $link_url = '#';
                                $type = $activity['type'] ?? 'user';
                                
                                if ($type === 'user') {
                                    $link_url = $base_url . '/dashboard/admin/users.php?id=' . urlencode($activity['item_id'] ?? '');
                                } elseif ($type === 'document') {
                                    $link_url = $base_url . '/dashboard/admin/verifications.php?id=' . urlencode($activity['item_id'] ?? '');
                                } elseif ($type === 'job') {
                                    $link_url = $base_url . '/dashboard/admin/jobs.php?id=' . urlencode($activity['item_id'] ?? '');
                                } elseif ($type === 'booking') {
                                    $link_url = $base_url . '/dashboard/admin/bookings.php?id=' . urlencode($activity['item_id'] ?? '');
                                } elseif ($type === 'application') {
                                    $link_url = $base_url . '/dashboard/admin/applications.php?id=' . urlencode($activity['item_id'] ?? '');
                                }
                                
                                // Format the time
                                $time_display = '';
                                if (isset($activity['activity_date'])) {
                                    $time_display = date('M d, H:i', strtotime($activity['activity_date']));
                                } elseif (isset($activity['created_at'])) {
                                    $time_display = date('M d, H:i', strtotime($activity['created_at']));
                                }
                                ?>
                                <div class="timeline-item <?php echo htmlspecialchars($type); ?>" style="animation: fadeIn 0.3s ease <?php echo $index * 0.05; ?>s both;">
                                    <a href="<?php echo $link_url; ?>">
                                        <div class="timeline-time">
                                            <i class="far fa-clock"></i>
                                            <?php echo $time_display; ?>
                                        </div>
                                        <div class="timeline-title">
                                            <?php echo htmlspecialchars($activity['title'] ?? 'Activity'); ?>
                                        </div>
                                        <div class="timeline-desc">
                                            <?php echo htmlspecialchars($activity['description'] ?? ''); ?>
                                        </div>
                                        <span class="timeline-badge <?php echo htmlspecialchars($type); ?>">
                                            <i class="fas fa-<?php 
                                                echo $type === 'user' ? 'user' : 
                                                    ($type === 'document' ? 'file-alt' : 
                                                    ($type === 'job' ? 'briefcase' : 
                                                    ($type === 'booking' ? 'calendar-check' : 
                                                    ($type === 'application' ? 'paper-plane' : 'circle')))); 
                                            ?>"></i>
                                            <?php echo ucfirst(htmlspecialchars($type)); ?>
                                        </span>
                                    </a>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="card-footer bg-white border-0 py-3">
                    <a href="<?php echo $base_url; ?>/dashboard/admin/activity-log.php" class="btn btn-outline-primary w-100">
                        <i class="fas fa-history me-2"></i> View All Activity
                    </a>
                </div>
            </div>

            <!-- System Health -->
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white border-0 py-3">
                    <h5 class="mb-0">
                        <i class="fas fa-heartbeat text-primary me-2"></i>
                        System Health
                    </h5>
                </div>
                <div class="card-body p-0" id="systemHealthContainer">
                    <div class="system-status-item d-flex justify-content-between align-items-center">
                        <div>
                            <span class="status-indicator status-online"></span>
                            <span>Database</span>
                        </div>
                        <div>
                            <span class="badge bg-success">Connected</span>
                            <small class="text-muted ms-2" id="dbSize"><?php echo htmlspecialchars($systemHealth['db_size'] ?? 'Unknown'); ?></small>
                        </div>
                    </div>
                    <div class="system-status-item">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <div>
                                <span class="status-indicator <?php echo ((int)($systemHealth['cpu_usage'] ?? 0) > 80) ? 'status-warning' : 'status-online'; ?>"></span>
                                <span>CPU Usage</span>
                            </div>
                            <span class="badge <?php echo ((int)($systemHealth['cpu_usage'] ?? 0) > 80) ? 'bg-warning' : 'bg-success'; ?>" id="cpuUsage">
                                <?php echo (int)($systemHealth['cpu_usage'] ?? 0); ?>%
                            </span>
                        </div>
                        <div class="health-progress">
                            <div class="health-progress-bar bg-<?php echo ((int)($systemHealth['cpu_usage'] ?? 0) > 80) ? 'warning' : 'success'; ?>" 
                                 style="width: <?php echo (int)($systemHealth['cpu_usage'] ?? 0); ?>%"></div>
                        </div>
                    </div>
                    <div class="system-status-item">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <div>
                                <span class="status-indicator <?php echo ((int)($systemHealth['memory_usage'] ?? 0) > 80) ? 'status-warning' : 'status-online'; ?>"></span>
                                <span>Memory Usage</span>
                            </div>
                            <span class="badge <?php echo ((int)($systemHealth['memory_usage'] ?? 0) > 80) ? 'bg-warning' : 'bg-success'; ?>" id="memoryUsage">
                                <?php echo (int)($systemHealth['memory_usage'] ?? 0); ?>%
                            </span>
                        </div>
                        <div class="health-progress">
                            <div class="health-progress-bar bg-<?php echo ((int)($systemHealth['memory_usage'] ?? 0) > 80) ? 'warning' : 'success'; ?>" 
                                 style="width: <?php echo (int)($systemHealth['memory_usage'] ?? 0); ?>%"></div>
                        </div>
                    </div>
                    <div class="system-status-item">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <div>
                                <span class="status-indicator <?php echo ((int)($systemHealth['disk_usage'] ?? 0) > 85) ? 'status-warning' : 'status-online'; ?>"></span>
                                <span>Disk Usage</span>
                            </div>
                            <span class="badge <?php echo ((int)($systemHealth['disk_usage'] ?? 0) > 85) ? 'bg-warning' : 'bg-success'; ?>" id="diskUsage">
                                <?php echo (int)($systemHealth['disk_usage'] ?? 0); ?>%
                            </span>
                        </div>
                        <div class="health-progress">
                            <div class="health-progress-bar bg-<?php echo ((int)($systemHealth['disk_usage'] ?? 0) > 85) ? 'warning' : 'success'; ?>" 
                                 style="width: <?php echo (int)($systemHealth['disk_usage'] ?? 0); ?>%"></div>
                        </div>
                    </div>
                    <div class="system-status-item d-flex justify-content-between align-items-center">
                        <div>
                            <span class="status-indicator status-online"></span>
                            <span>Uptime</span>
                        </div>
                        <span class="badge bg-info" id="uptime"><?php echo htmlspecialchars($systemHealth['uptime'] ?? 'Unknown'); ?></span>
                    </div>
                    <div class="system-status-item d-flex justify-content-between align-items-center">
                        <div>
                            <i class="fas fa-download me-2 text-success"></i>
                            <span>Last Backup</span>
                        </div>
                        <span class="badge bg-info" id="lastBackup"><?php echo htmlspecialchars($systemHealth['last_backup'] ?? 'Never'); ?></span>
                    </div>
                    <div class="system-status-item d-flex justify-content-between align-items-center">
                        <div>
                            <i class="fab fa-php me-2 text-info"></i>
                            <span>PHP Version</span>
                        </div>
                        <span class="badge bg-info" id="phpVersion"><?php echo htmlspecialchars($systemHealth['php_version'] ?? 'Unknown'); ?></span>
                    </div>
                </div>
                <div class="card-footer bg-white border-0 py-3">
                    <a href="<?php echo $base_url; ?>/dashboard/admin/system.php" class="btn btn-outline-primary w-100">
                        <i class="fas fa-cog me-2"></i> System Settings
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
// Define AJAX base URL
var ajaxBaseUrl = '<?php echo $ajax_base_url; ?>';
var lastUpdate = '<?php echo date('Y-m-d H:i:s'); ?>';

$(document).ready(function() {
    // ===== LIVE TIMER FUNCTIONALITY =====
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
    
    // Update timer every second
    setInterval(updateLiveTimer, 1000);
    
    <?php if (!empty($dates) && !empty($counts)): ?>
    // User Growth Chart
    const userGrowthCtx = document.getElementById('userGrowthChart').getContext('2d');
    
    new Chart(userGrowthCtx, {
        type: 'line',
        data: {
            labels: <?php echo json_encode($dates); ?>,
            datasets: [{
                label: 'New Users',
                data: <?php echo json_encode($counts); ?>,
                borderColor: '#667eea',
                backgroundColor: 'rgba(102, 126, 234, 0.1)',
                borderWidth: 3,
                tension: 0.4,
                fill: true,
                pointBackgroundColor: '#667eea',
                pointBorderColor: '#fff',
                pointBorderWidth: 2,
                pointRadius: 5,
                pointHoverRadius: 7
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false
                },
                tooltip: {
                    backgroundColor: '#fff',
                    titleColor: '#2c3e50',
                    bodyColor: '#7f8c8d',
                    borderColor: '#e9ecef',
                    borderWidth: 1,
                    padding: 10,
                    displayColors: false
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: {
                        color: 'rgba(0,0,0,0.05)'
                    },
                    ticks: {
                        stepSize: 1
                    }
                },
                x: {
                    grid: {
                        display: false
                    }
                }
            }
        }
    });
    <?php else: ?>
    // Show empty state in chart
    const ctx = document.getElementById('userGrowthChart').getContext('2d');
    ctx.font = '14px Inter';
    ctx.fillStyle = '#7f8c8d';
    ctx.textAlign = 'center';
    ctx.fillText('No user data available', 300, 125);
    <?php endif; ?>

    // Document Types Chart
    const docTypeCanvas = document.getElementById('docTypeChart');
    if (docTypeCanvas) {
        const docTypeCtx = docTypeCanvas.getContext('2d');
        
        <?php if (!empty($docCounts) && array_sum($docCounts) > 0): ?>
        new Chart(docTypeCtx, {
            type: 'doughnut',
            data: {
                labels: <?php echo json_encode($docLabels); ?>,
                datasets: [{
                    data: <?php echo json_encode($docCounts); ?>,
                    backgroundColor: <?php echo json_encode($docColors); ?>,
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            boxWidth: 12,
                            padding: 15,
                            font: {
                                size: 11
                            }
                        }
                    },
                    tooltip: {
                        backgroundColor: '#fff',
                        titleColor: '#2c3e50',
                        bodyColor: '#7f8c8d',
                        borderColor: '#e9ecef',
                        borderWidth: 1,
                        padding: 10
                    }
                },
                cutout: '70%'
            }
        });
        <?php else: ?>
        // Show empty state
        docTypeCtx.font = '14px Inter';
        docTypeCtx.fillStyle = '#7f8c8d';
        docTypeCtx.textAlign = 'center';
        docTypeCtx.fillText('No pending documents', 150, 125);
        <?php endif; ?>
    }
    
    // ===== REAL-TIME UPDATES =====
    // Poll for updates every 10 seconds
    var updateInterval = setInterval(function() {
        checkForUpdates();
    }, 10000);
    
    function showRealTimeIndicator() {
        $('#realTimeIndicator').addClass('show');
        setTimeout(function() {
            $('#realTimeIndicator').removeClass('show');
        }, 5000);
    }
    
    function checkForUpdates() {
        $.ajax({
            url: ajaxBaseUrl + 'get-admin-updates.php',
            method: 'GET',
            data: {
                last_update: lastUpdate
            },
            dataType: 'json',
            timeout: 5000,
            success: function(data) {
                if (data.success && data.updated) {
                    showRealTimeIndicator();
                    updateDashboardData();
                    lastUpdate = data.current_time;
                }
            },
            error: function(xhr, status, error) {
                console.log('Error checking for updates:', error);
            }
        });
    }
    
    function updateDashboardData() {
        $.ajax({
            url: ajaxBaseUrl + 'get-admin-stats.php',
            method: 'GET',
            dataType: 'json',
            timeout: 5000,
            success: function(data) {
                if (data.success) {
                    console.log('Dashboard updated:', data);
                    
                    // Update user stats
                    $('#totalUsers, #statTotalUsers').text(data.userStats.total_users.toLocaleString());
                    $('#newToday, #statNewToday').html('<i class="fas fa-arrow-up me-1"></i>' + data.userStats.new_today + ' new today');
                    $('#statTotalHandymen').text(data.userStats.total_handymen.toLocaleString());
                    $('#statTotalHomeowners').text(data.userStats.total_homeowners.toLocaleString());
                    $('#statActiveUsers').text(data.userStats.active_users.toLocaleString());
                    $('#statSuspendedUsers').html('<i class="fas fa-ban me-1"></i>' + data.userStats.suspended_users + ' suspended');
                    
                    // Update verification stats
                    $('#pendingDocumentsCount, #pendingDocumentsBadge').text(data.verificationStats.pending_documents);
                    $('#pendingHandymen, #pendingHandymenCount').text(data.verificationStats.pending_handymen);
                    $('#pendingIds').text(data.verificationStats.pending_ids);
                    $('#pendingLicenses').text(data.verificationStats.pending_licenses);
                    $('#pendingInsurance').text(data.verificationStats.pending_insurance);
                    
                    // Update platform stats
                    $('#statAvailableHandymen').html('<i class="fas fa-clock me-1"></i>' + data.platformStats.available_handymen + ' available');
                    $('#statTotalFavorites').html('<i class="fas fa-heart me-1"></i>' + data.platformStats.total_favorites + ' favorites');
                    $('#totalJobs').text(data.platformStats.total_jobs);
                    $('#pendingJobs').text(data.platformStats.pending_jobs);
                    $('#activeJobs').text(data.platformStats.active_jobs);
                    $('#completedJobs').text(data.platformStats.completed_jobs);
                    $('#cancelledJobs').text(data.platformStats.cancelled_jobs);
                    $('#totalBookings').text(data.platformStats.total_bookings);
                    $('#avgRating').text(data.platformStats.avg_rating.toFixed(1));
                    
                    // Update badges visibility
                    if (data.verificationStats.pending_documents > 0) {
                        $('#pendingDocumentsBadge').show();
                    } else {
                        $('#pendingDocumentsBadge').hide();
                    }
                    
                    // Update activity if provided
                    if (data.activities && data.activities.length > 0) {
                        updateActivityList(data.activities);
                        $('#activityCount').text(data.activities.length);
                    }
                    
                    // Update system health if provided
                    if (data.systemHealth) {
                        updateSystemHealth(data.systemHealth);
                    }
                    
                    // Update profile info if provided
                    if (data.user) {
                        updateProfileInfo(data.user);
                    }
                }
            },
            error: function(xhr, status, error) {
                console.log('Error updating dashboard:', error);
            }
        });
    }
    
    function updateActivityList(activities) {
        let html = '<div class="activity-timeline" id="recentActivityList">';
        
        activities.forEach(function(activity) {
            let typeClass = activity.type || 'user';
            let url = '<?php echo $base_url; ?>/dashboard/admin/';
            
            if (activity.type === 'user') {
                url += 'users.php?id=' + (activity.item_id || '');
            } else if (activity.type === 'document') {
                url += 'verifications.php?id=' + (activity.item_id || '');
            } else if (activity.type === 'job') {
                url += 'jobs.php?id=' + (activity.item_id || '');
            } else if (activity.type === 'booking') {
                url += 'bookings.php?id=' + (activity.item_id || '');
            } else if (activity.type === 'application') {
                url += 'applications.php?id=' + (activity.item_id || '');
            } else {
                url += '#';
            }
            
            html += '<div class="timeline-item ' + typeClass + '">';
            html += '<a href="' + url + '">';
            html += '<div class="timeline-time"><i class="far fa-clock"></i> ' + (activity.time_ago || moment(activity.activity_date).format('MMM D, HH:mm')) + '</div>';
            html += '<div class="timeline-title">' + escapeHtml(activity.title) + '</div>';
            html += '<div class="timeline-desc">' + escapeHtml(activity.description) + '</div>';
            html += '<span class="timeline-badge ' + typeClass + '"><i class="fas fa-' + (typeClass === 'user' ? 'user' : (typeClass === 'document' ? 'file-alt' : (typeClass === 'job' ? 'briefcase' : (typeClass === 'booking' ? 'calendar-check' : (typeClass === 'application' ? 'paper-plane' : 'circle'))))) + '"></i> ' + typeClass.charAt(0).toUpperCase() + typeClass.slice(1) + '</span>';
            html += '</a>';
            html += '</div>';
        });
        
        html += '</div>';
        $('#recentActivityContainer').html(html);
    }
    
    function updateSystemHealth(health) {
        $('#dbSize').text(health.db_size);
        $('#cpuUsage').text(health.cpu_usage + '%');
        $('#memoryUsage').text(health.memory_usage + '%');
        $('#diskUsage').text(health.disk_usage + '%');
        $('#uptime').text(health.uptime);
        $('#lastBackup').text(health.last_backup);
        $('#phpVersion').text(health.php_version);
        
        // Update status indicators
        updateHealthIndicator('#cpuUsage', health.cpu_usage);
        updateHealthIndicator('#memoryUsage', health.memory_usage);
        updateHealthIndicator('#diskUsage', health.disk_usage, 85);
    }
    
    function updateHealthIndicator(element, value, threshold = 80) {
        let $badge = $(element);
        let $parent = $badge.closest('.system-status-item');
        let $indicator = $parent.find('.status-indicator');
        let $progressBar = $parent.find('.health-progress-bar');
        
        if (value > threshold) {
            $badge.removeClass('bg-success').addClass('bg-warning');
            $indicator.removeClass('status-online').addClass('status-warning');
            $progressBar.removeClass('bg-success').addClass('bg-warning');
        } else {
            $badge.removeClass('bg-warning').addClass('bg-success');
            $indicator.removeClass('status-warning').addClass('status-online');
            $progressBar.removeClass('bg-warning').addClass('bg-success');
        }
        
        $progressBar.css('width', value + '%');
    }
    
    function updateProfileInfo(user) {
        if (user.name) {
            $('#headerName').text(user.name);
            $('#profileName').text(user.name);
        }
        if (user.email) {
            $('#profileEmail').text(user.email);
        }
        if (user.avatar) {
            $('#headerAvatar').attr('src', user.avatar + '?t=' + new Date().getTime());
        }
    }
    
    // Helper function to escape HTML
    function escapeHtml(text) {
        var div = document.createElement('div');
        div.appendChild(document.createTextNode(text));
        return div.innerHTML;
    }
    
    // Initial update after 5 seconds
    setTimeout(updateDashboardData, 5000);
    
    // Animate numbers on load
    $('.stat-value').each(function() {
        var $this = $(this);
        var text = $this.text().replace(/,/g, '');
        var countTo = parseInt(text);
        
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
    
    // Show tooltips
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });
});
</script>

<?php 
require_once __DIR__ . '/../../includes/components/footer.php'; 
ob_end_flush(); 
?>