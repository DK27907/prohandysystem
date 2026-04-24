<?php
/**
 * HOMEOWNER DASHBOARD - PREMIUM VERSION WITH ENHANCED STYLING
 * Main dashboard for homeowner users - Payment features removed
 */

// Start output buffering
ob_start();

// Define URL helper function
function url($path = '') {
    $base_url = '/handyman_platform';
    $path = ltrim($path, '/');
    return $base_url . '/' . $path;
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
        
        if ($days > 0) {
            return $days . ' day' . ($days > 1 ? 's' : '');
        } elseif ($hours > 0) {
            return $hours . ' hour' . ($hours > 1 ? 's' : '');
        } elseif ($minutes > 0) {
            return $minutes . ' minute' . ($minutes > 1 ? 's' : '');
        } else {
            return 'just now';
        }
    }
}

if (!function_exists('getTimeAgo')) {
    function getTimeAgo($timestamp) {
        if (!$timestamp) return 'Unknown';
        $time_ago = strtotime($timestamp);
        $current_time = time();
        $diff = $current_time - $time_ago;
        
        if ($diff < 60) return 'Just now';
        if ($diff < 3600) return floor($diff / 60) . ' minutes ago';
        if ($diff < 86400) return floor($diff / 3600) . ' hours ago';
        if ($diff < 604800) return floor($diff / 86400) . ' days ago';
        return date('M d, Y', $time_ago);
    }
}

// Define page title
define('PAGE_TITLE', 'Homeowner Dashboard');

// Required includes
require_once __DIR__ . '/../../includes/config/constants.php';
require_once __DIR__ . '/../../includes/config/database.php';
require_once __DIR__ . '/../../includes/config/session.php';
require_once __DIR__ . '/../../includes/functions/profile_functions.php';
require_once __DIR__ . '/../../includes/functions/homeowner_functions.php';
require_once __DIR__ . '/../../includes/functions/upload_functions.php';

// Require login and homeowner role
requireLogin();
if (!isHomeowner()) {
    header('Location: ' . url('index.php'));
    exit();
}

// Get user data
$user_id = $_SESSION['user_id'];
$user = getUserProfile($user_id);
$greeting = getTimeBasedGreeting();

// Initialize variables with defaults
$favorite_handymen = [];
$recent_bookings = [];
$active_jobs = 0;
$completed_jobs = 0;
$unread_notifications = 0;
$unread_messages = [];
$total_unread_messages = 0;
$recent_activity = [];
$posted_jobs = [];
$preferences = [];
$time_logged_in = 'just now';

// Set login time if not set
if (!isset($_SESSION['login_time'])) {
    $_SESSION['login_time'] = time();
}
$time_logged_in = formatTimeLoggedIn($_SESSION['login_time']);

// Get AJAX base URL for JavaScript
$ajax_base_url = url('ajax/');

try {
    global $pdo;
    
    // Get homeowner preferences
    $stmt = $pdo->prepare("SELECT * FROM homeowner_preferences WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $preferences = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Get favorite handymen
    $stmt = $pdo->prepare("
        SELECT f.*, u.first_name, u.last_name, u.avatar, u.location,
               hp.business_name, hp.hourly_rate,
               (SELECT AVG(rating) FROM handyman_reviews WHERE handyman_id = f.handyman_id) as avg_rating,
               (SELECT COUNT(*) FROM handyman_reviews WHERE handyman_id = f.handyman_id) as review_count,
               (SELECT COUNT(*) FROM handyman_skills WHERE handyman_id = f.handyman_id) as skills_count,
               (SELECT GROUP_CONCAT(s.name SEPARATOR ', ') 
                FROM handyman_skills hs 
                JOIN skills s ON hs.skill_id = s.id 
                WHERE hs.handyman_id = f.handyman_id) as skills_list
        FROM favorite_handymen f
        JOIN users u ON f.handyman_id = u.id
        LEFT JOIN handyman_profiles hp ON f.handyman_id = hp.user_id
        WHERE f.homeowner_id = ?
        ORDER BY f.created_at DESC
    ");
    $stmt->execute([$user_id]);
    $favorite_handymen = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $favorites_count = count($favorite_handymen);
    
    // Get recent bookings
    $stmt = $pdo->prepare("
        SELECT 
            b.*, 
            u.first_name as handyman_first_name, 
            u.last_name as handyman_last_name,
            u.avatar as handyman_avatar, 
            u.location as handyman_location,
            j.title as job_title,
            j.scheduled_date,
            j.scheduled_time,
            hp.business_name
        FROM bookings b
        JOIN users u ON b.handyman_id = u.id
        LEFT JOIN jobs j ON b.job_id = j.id
        LEFT JOIN handyman_profiles hp ON b.handyman_id = hp.user_id
        WHERE b.homeowner_id = ?
        ORDER BY b.created_at DESC
        LIMIT 5
    ");
    $stmt->execute([$user_id]);
    $recent_bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get posted jobs
    $stmt = $pdo->prepare("
        SELECT 
            j.*,
            COUNT(b.id) as booking_count,
            (SELECT COUNT(*) FROM job_views WHERE job_id = j.id) as view_count
        FROM jobs j
        LEFT JOIN bookings b ON j.id = b.job_id
        WHERE j.homeowner_id = ?
        GROUP BY j.id
        ORDER BY j.created_at DESC
        LIMIT 5
    ");
    $stmt->execute([$user_id]);
    $posted_jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get job counts
    $stmt = $pdo->prepare("
        SELECT 
            SUM(CASE WHEN status IN ('pending', 'open', 'assigned') THEN 1 ELSE 0 END) as active_jobs,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_jobs
        FROM jobs 
        WHERE homeowner_id = ?
    ");
    $stmt->execute([$user_id]);
    $job_stats = $stmt->fetch(PDO::FETCH_ASSOC);
    $active_jobs = (int)($job_stats['active_jobs'] ?? 0);
    $completed_jobs = (int)($job_stats['completed_jobs'] ?? 0);
    
    // Get notifications
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmt->execute([$user_id]);
    $unread_notifications = (int)$stmt->fetchColumn();
    
    // Get unread messages
    $stmt = $pdo->prepare("
        SELECT 
            m.*, 
            CONCAT(u.first_name, ' ', u.last_name) as sender_name, 
            u.avatar as sender_avatar
        FROM messages m
        JOIN users u ON m.sender_id = u.id
        WHERE m.receiver_id = ? AND m.is_read = 0
        ORDER BY m.created_at DESC
        LIMIT 3
    ");
    $stmt->execute([$user_id]);
    $unread_messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM messages WHERE receiver_id = ? AND is_read = 0");
    $stmt->execute([$user_id]);
    $total_unread_messages = (int)$stmt->fetchColumn();
    
    // Get recent activity
    $stmt = $pdo->prepare("
        (SELECT 
            'booking' as type, 
            b.created_at, 
            CONCAT('Booked ', u.first_name, ' ', u.last_name) as description,
            b.status
         FROM bookings b 
         JOIN users u ON b.handyman_id = u.id 
         WHERE b.homeowner_id = ? 
         LIMIT 3)
        UNION
        (SELECT 
            'favorite' as type, 
            f.created_at, 
            CONCAT('Added ', u.first_name, ' ', u.last_name, ' to favorites') as description,
            NULL as status
         FROM favorite_handymen f 
         JOIN users u ON f.handyman_id = u.id 
         WHERE f.homeowner_id = ? 
         LIMIT 3)
        UNION
        (SELECT 
            'job' as type, 
            j.created_at, 
            CONCAT('Posted job: ', j.title) as description,
            j.status
         FROM jobs j 
         WHERE j.homeowner_id = ? 
         LIMIT 3)
        ORDER BY created_at DESC 
        LIMIT 8
    ");
    $stmt->execute([$user_id, $user_id, $user_id]);
    $recent_activity = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    error_log("Homeowner dashboard error: " . $e->getMessage());
    // Use default values already initialized
}

// Handle POST actions
$success_message = '';
$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    switch ($_POST['action']) {
        case 'update_preferences':
            $pref_data = [
                'property_type' => $_POST['property_type'] ?? 'house',
                'preferred_contact' => $_POST['preferred_contact'] ?? 'email',
                'pet_owned' => isset($_POST['pet_owned']) ? 1 : 0,
                'service_radius' => (int)($_POST['service_radius'] ?? 25),
                'notify_email' => isset($_POST['notify_email']) ? 1 : 0,
                'notify_sms' => isset($_POST['notify_sms']) ? 1 : 0,
                'notify_push' => isset($_POST['notify_push']) ? 1 : 0,
                'emergency_contact' => $_POST['emergency_contact'] ?? '',
                'preferred_time' => $_POST['preferred_time'] ?? 'anytime'
            ];
            
            if (updateHomeownerPreferences($user_id, $pref_data)) {
                $success_message = 'Preferences updated successfully';
                // Refresh preferences
                $stmt = $pdo->prepare("SELECT * FROM homeowner_preferences WHERE user_id = ?");
                $stmt->execute([$user_id]);
                $preferences = $stmt->fetch(PDO::FETCH_ASSOC);
            } else {
                $error_message = 'Failed to update preferences';
            }
            break;
            
        case 'remove_favorite':
            if (isset($_POST['handyman_id'])) {
                try {
                    $stmt = $pdo->prepare("DELETE FROM favorite_handymen WHERE homeowner_id = ? AND handyman_id = ?");
                    $stmt->execute([$user_id, $_POST['handyman_id']]);
                    $success_message = 'Handyman removed from favorites';
                    
                    // Refresh favorites
                    $stmt = $pdo->prepare("
                        SELECT f.*, u.first_name, u.last_name, u.avatar, u.location
                        FROM favorite_handymen f
                        JOIN users u ON f.handyman_id = u.id
                        WHERE f.homeowner_id = ?
                        ORDER BY f.created_at DESC
                    ");
                    $stmt->execute([$user_id]);
                    $favorite_handymen = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    $favorites_count = count($favorite_handymen);
                } catch (PDOException $e) {
                    $error_message = 'Failed to remove favorite';
                }
            }
            break;
    }
}

// Include header
require_once __DIR__ . '/../../includes/components/header.php';
?>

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
    --gray: #a0aec0;
    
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
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
}

.dashboard-wrapper {
    background: rgba(255,255,255,0.95);
    backdrop-filter: blur(10px);
    min-height: 100vh;
    border-radius: 40px 40px 0 0;
    margin-top: 20px;
    padding: 30px;
    box-shadow: 0 -20px 40px rgba(0,0,0,0.1);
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

.welcome-subtext {
    font-size: 1.1rem;
    opacity: 0.9;
}

/* Enhanced Time Info Styling */
.time-info {
    background: rgba(0, 0, 0, 0.4);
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

/* Profile Header */
.profile-header {
    background: white;
    border-radius: var(--radius-3xl);
    padding: 40px;
    margin-bottom: 40px;
    box-shadow: var(--shadow-lg);
    position: relative;
}

.profile-header::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: var(--gradient);
}

.profile-avatar-section {
    position: relative;
    display: inline-block;
}

.profile-avatar {
    width: 150px;
    height: 150px;
    border-radius: var(--radius-2xl);
    border: 5px solid white;
    object-fit: cover;
    box-shadow: var(--shadow-lg);
    transition: opacity 0.3s ease;
}

.profile-avatar.loading {
    opacity: 0.5;
}

.avatar-upload-btn {
    position: absolute;
    bottom: 10px;
    right: 10px;
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: var(--primary);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    border: 3px solid white;
    transition: all 0.3s ease;
}

.avatar-upload-btn:hover {
    transform: scale(1.1);
}

.profile-name {
    font-size: 2.2rem;
    font-weight: 800;
    color: var(--dark);
}

.profile-badge {
    display: inline-flex;
    align-items: center;
    padding: 8px 20px;
    background: rgba(72,187,120,0.1);
    color: var(--success);
    border-radius: var(--radius-full);
}

.profile-stats {
    display: flex;
    gap: 40px;
    margin-top: 20px;
}

.profile-stat-value {
    font-size: 2rem;
    font-weight: 700;
    color: var(--dark);
}

.profile-stat-label {
    font-size: 0.85rem;
    color: #718096;
    text-transform: uppercase;
    letter-spacing: 1px;
}

/* Navigation Cards */
.nav-cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
    gap: 15px;
    margin-bottom: 30px;
}

.nav-card {
    background: white;
    border-radius: var(--radius-xl);
    padding: 20px;
    text-align: center;
    text-decoration: none;
    color: var(--dark);
    transition: all 0.3s ease;
    box-shadow: var(--shadow-sm);
    position: relative;
    border: 1px solid transparent;
}

.nav-card:hover, .nav-card.active {
    background: var(--gradient);
    color: white;
    transform: translateY(-5px);
    box-shadow: var(--shadow-xl);
    border-color: transparent;
}

.nav-card i {
    font-size: 2rem;
    margin-bottom: 10px;
    color: var(--primary);
    transition: all 0.3s ease;
}

.nav-card:hover i, .nav-card.active i {
    color: white;
}

.nav-card .badge {
    position: absolute;
    top: 5px;
    right: 5px;
    background: var(--danger);
    color: white;
    font-size: 0.7rem;
    padding: 2px 6px;
    border-radius: var(--radius-full);
    animation: pulse 2s infinite;
}

@keyframes pulse {
    0% { transform: scale(1); }
    50% { transform: scale(1.1); }
    100% { transform: scale(1); }
}

/* Stat Cards */
.stat-card {
    background: white;
    border-radius: var(--radius-2xl);
    padding: 25px;
    box-shadow: var(--shadow-lg);
    transition: all 0.3s ease;
    height: 100%;
    position: relative;
    overflow: hidden;
}

.stat-card:hover {
    transform: translateY(-5px);
    box-shadow: var(--shadow-xl);
}

.stat-card::after {
    content: '';
    position: absolute;
    top: -50%;
    right: -50%;
    width: 200%;
    height: 200%;
    background: radial-gradient(circle, rgba(102,126,234,0.05) 0%, transparent 70%);
    opacity: 0;
    transition: opacity 0.3s;
}

.stat-card:hover::after {
    opacity: 1;
}

.stat-icon {
    width: 70px;
    height: 70px;
    border-radius: var(--radius-xl);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 2rem;
    margin-bottom: 20px;
    color: white;
    position: relative;
    z-index: 1;
}

.stat-icon.primary { background: var(--gradient); }
.stat-icon.success { background: linear-gradient(135deg, #48bb78, #38a169); }
.stat-icon.warning { background: linear-gradient(135deg, #f6ad55, #ed8936); }
.stat-icon.info { background: linear-gradient(135deg, #4299e1, #3182ce); }

.stat-value {
    font-size: 2.2rem;
    font-weight: 800;
    color: var(--dark);
    position: relative;
    z-index: 1;
}

.stat-label {
    color: #718096;
    font-size: 0.9rem;
    text-transform: uppercase;
    letter-spacing: 1px;
    margin-bottom: 10px;
    position: relative;
    z-index: 1;
}

.stat-trend {
    font-size: 0.85rem;
    padding: 3px 10px;
    border-radius: 20px;
    display: inline-block;
}

.stat-trend.positive {
    background: rgba(72,187,120,0.1);
    color: #48bb78;
}

.stat-trend.neutral {
    background: rgba(102,126,234,0.1);
    color: var(--primary);
}

.stat-link {
    color: var(--primary);
    text-decoration: none;
    font-size: 0.9rem;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    position: relative;
    z-index: 1;
    transition: all 0.3s ease;
}

.stat-link:hover {
    color: var(--secondary);
    transform: translateX(5px);
}

/* Handyman Cards */
.handyman-card {
    background: white;
    border-radius: var(--radius-xl);
    padding: 15px;
    margin-bottom: 15px;
    border: 1px solid #e2e8f0;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
    cursor: pointer;
}

.handyman-card:hover {
    transform: translateX(5px) translateY(-2px);
    box-shadow: var(--shadow-lg);
    border-color: var(--primary);
}

.handyman-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 4px;
    height: 100%;
    background: var(--gradient);
    opacity: 0;
    transition: opacity 0.3s;
}

.handyman-card:hover::before {
    opacity: 1;
}

.handyman-avatar {
    width: 70px;
    height: 70px;
    border-radius: var(--radius-lg);
    object-fit: cover;
    border: 2px solid white;
    box-shadow: var(--shadow-sm);
}

.rating-stars {
    color: #f6ad55;
    font-size: 0.85rem;
}

.rating-stars i {
    margin: 0 1px;
}

.handyman-skill-tag {
    display: inline-block;
    padding: 2px 8px;
    background: rgba(102,126,234,0.1);
    color: var(--primary);
    border-radius: var(--radius-full);
    font-size: 0.7rem;
    margin-right: 5px;
    margin-bottom: 5px;
}

/* Booking Items */
.booking-item {
    padding: 15px;
    border-radius: var(--radius-lg);
    background: #f7fafc;
    margin-bottom: 10px;
    transition: all 0.3s ease;
    border-left: 3px solid transparent;
    cursor: pointer;
}

.booking-item:hover {
    background: white;
    box-shadow: var(--shadow-md);
    transform: translateX(5px);
    border-left-color: var(--primary);
}

.booking-status {
    padding: 4px 12px;
    border-radius: var(--radius-full);
    font-size: 0.8rem;
    font-weight: 600;
    display: inline-block;
}

.booking-status.pending { background: rgba(246,173,85,0.1); color: #ed8936; }
.booking-status.confirmed,
.booking-status.accepted { background: rgba(66,153,225,0.1); color: #4299e1; }
.booking-status.in_progress { background: rgba(102,126,234,0.1); color: var(--primary); }
.booking-status.completed { background: rgba(72,187,120,0.1); color: #48bb78; }
.booking-status.cancelled { background: rgba(245,101,101,0.1); color: #f56565; }

/* Job Cards */
.job-card {
    background: white;
    border-radius: var(--radius-xl);
    padding: 20px;
    margin-bottom: 15px;
    border: 1px solid #e2e8f0;
    transition: all 0.3s ease;
    cursor: pointer;
}

.job-card:hover {
    transform: translateY(-3px);
    box-shadow: var(--shadow-lg);
    border-color: var(--primary);
}

.job-status {
    padding: 4px 12px;
    border-radius: var(--radius-full);
    font-size: 0.8rem;
    font-weight: 600;
}

.job-status.open { background: rgba(72,187,120,0.1); color: #48bb78; }
.job-status.pending { background: rgba(246,173,85,0.1); color: #ed8936; }
.job-status.assigned { background: rgba(66,153,225,0.1); color: #4299e1; }
.job-status.in_progress { background: rgba(102,126,234,0.1); color: var(--primary); }
.job-status.completed { background: rgba(72,187,120,0.1); color: #48bb78; }
.job-status.cancelled { background: rgba(245,101,101,0.1); color: #f56565; }

/* Quick Actions */
.quick-actions-card {
    background: white;
    border-radius: var(--radius-2xl);
    padding: 20px;
    box-shadow: var(--shadow-lg);
}

.quick-action-item {
    display: flex;
    align-items: center;
    padding: 12px 15px;
    border-radius: var(--radius-lg);
    transition: all 0.3s ease;
    color: var(--dark);
    text-decoration: none;
    margin-bottom: 5px;
    border: 1px solid transparent;
    position: relative;
    overflow: hidden;
}

.quick-action-item:hover {
    background: rgba(102,126,234,0.1);
    transform: translateX(5px);
    color: var(--primary);
    border-color: rgba(102,126,234,0.2);
}

.quick-action-item::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 3px;
    height: 100%;
    background: var(--gradient);
    opacity: 0;
    transition: opacity 0.3s;
}

.quick-action-item:hover::before {
    opacity: 1;
}

.quick-action-icon {
    width: 40px;
    height: 40px;
    border-radius: var(--radius-md);
    background: var(--gradient);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-right: 15px;
    transition: all 0.3s ease;
}

.quick-action-item:hover .quick-action-icon {
    transform: scale(1.1);
}

.notification-badge {
    background: var(--danger);
    color: white;
    font-size: 0.7rem;
    padding: 2px 6px;
    border-radius: var(--radius-full);
    margin-left: 8px;
    animation: pulse 2s infinite;
}

/* Preferences Card */
.preferences-card {
    background: white;
    border-radius: var(--radius-2xl);
    padding: 20px;
    box-shadow: var(--shadow-lg);
}

/* Activity Items */
.activity-item {
    padding: 12px;
    border-radius: var(--radius-lg);
    background: #f7fafc;
    margin-bottom: 10px;
    display: flex;
    align-items: center;
    gap: 12px;
    transition: all 0.3s ease;
    border-left: 3px solid transparent;
    cursor: pointer;
}

.activity-item:hover {
    background: white;
    box-shadow: var(--shadow-md);
    transform: translateX(5px);
    border-left-color: var(--primary);
}

.activity-icon {
    width: 36px;
    height: 36px;
    border-radius: var(--radius-md);
    background: var(--gradient);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.3s ease;
}

.activity-item:hover .activity-icon {
    transform: scale(1.1);
}

.activity-time {
    font-size: 0.75rem;
    color: #a0aec0;
}

/* Message Items */
.message-item {
    padding: 12px;
    border-radius: var(--radius-lg);
    background: #f7fafc;
    margin-bottom: 10px;
    transition: all 0.3s ease;
    border-left: 3px solid transparent;
    cursor: pointer;
}

.message-item:hover {
    background: white;
    box-shadow: var(--shadow-md);
    transform: translateX(5px);
    border-left-color: var(--primary);
}

.message-avatar {
    width: 40px;
    height: 40px;
    border-radius: var(--radius-md);
    object-fit: cover;
}

.message-sender {
    font-weight: 700;
    color: var(--dark);
}

.message-preview {
    font-size: 0.85rem;
    color: #718096;
}

/* Tips Card */
.tips-card {
    background: white;
    border-radius: var(--radius-2xl);
    padding: 20px;
    box-shadow: var(--shadow-lg);
}

.tip-item {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    margin-bottom: 15px;
    padding: 10px;
    border-radius: var(--radius-lg);
    background: #f7fafc;
}

.tip-icon {
    width: 24px;
    height: 24px;
    border-radius: 50%;
    background: rgba(72,187,120,0.1);
    color: var(--success);
    display: flex;
    align-items: center;
    justify-content: center;
}

/* Empty States */
.empty-state {
    text-align: center;
    padding: 40px 20px;
    background: #f7fafc;
    border-radius: var(--radius-xl);
}

.empty-state i {
    font-size: 3rem;
    color: #cbd5e0;
    margin-bottom: 15px;
}

.empty-state h6 {
    font-weight: 700;
    color: var(--dark);
    margin-bottom: 10px;
}

.empty-state p {
    color: #718096;
    margin-bottom: 20px;
}

/* Alerts */
.custom-alert {
    background: white;
    border-radius: var(--radius-xl);
    padding: 1rem 1.5rem;
    margin-bottom: 2rem;
    box-shadow: var(--shadow-lg);
    border-left: 4px solid transparent;
    display: flex;
    align-items: center;
    gap: 1rem;
}

.custom-alert.alert-success { border-left-color: var(--success); }
.custom-alert.alert-danger { border-left-color: var(--danger); }
.custom-alert.alert-warning { border-left-color: var(--warning); }
.custom-alert.alert-info { border-left-color: var(--info); }

/* Section Headers */
.section-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
}

.section-title {
    font-size: 1.25rem;
    font-weight: 700;
    color: var(--dark);
    margin: 0;
}

.section-title i {
    margin-right: 10px;
    color: var(--primary);
}

.view-all-link {
    color: var(--primary);
    text-decoration: none;
    font-weight: 600;
    font-size: 0.9rem;
    transition: all 0.3s;
}

.view-all-link:hover {
    color: var(--secondary);
    transform: translateX(3px);
}

.view-all-link i {
    font-size: 0.8rem;
    margin-left: 5px;
}

/* Responsive */
@media (max-width: 768px) {
    .dashboard-wrapper { padding: 20px; }
    .welcome-text { font-size: 2rem; }
    .profile-header { padding: 20px; }
    .profile-name { font-size: 1.8rem; }
    .profile-stats { flex-wrap: wrap; gap: 20px; }
    .profile-avatar { width: 120px; height: 120px; }
    .nav-cards { grid-template-columns: repeat(2, 1fr); }
    .time-info { flex-direction: column; align-items: flex-start; gap: 15px; padding: 20px; }
    .time-info-item { width: 100%; }
}

/* Utilities */
.hover-lift { transition: transform 0.3s ease; }
.hover-lift:hover { transform: translateY(-2px); }

.cursor-pointer { cursor: pointer; }

.text-gradient {
    background: var(--gradient);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
}

.bg-gradient {
    background: var(--gradient);
}

/* Progress Bar */
.progress {
    height: 8px;
    border-radius: var(--radius-full);
    background: #e2e8f0;
}

.progress-bar {
    background: var(--gradient);
    border-radius: var(--radius-full);
}

/* Modal Styling */
.modal-content {
    border-radius: var(--radius-2xl);
    border: none;
    box-shadow: var(--shadow-xl);
}

.modal-header {
    border-bottom: 1px solid #e2e8f0;
    padding: 20px 30px;
}

.modal-body {
    padding: 30px;
}

.modal-footer {
    border-top: 1px solid #e2e8f0;
    padding: 20px 30px;
}

/* Form Controls */
.form-control, .form-select {
    border-radius: var(--radius-lg);
    border: 1px solid #e2e8f0;
    padding: 10px 15px;
    transition: all 0.3s;
}

.form-control:focus, .form-select:focus {
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
}

.form-range {
    height: 6px;
}

.form-range::-webkit-slider-thumb {
    background: var(--primary);
}

/* Buttons */
.btn-primary {
    background: var(--gradient);
    border: none;
    border-radius: var(--radius-full);
    padding: 10px 25px;
    font-weight: 600;
    transition: all 0.3s;
}

.btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-lg);
}

.btn-outline-primary {
    border: 2px solid var(--primary);
    color: var(--primary);
    border-radius: var(--radius-full);
    padding: 8px 20px;
    font-weight: 600;
    transition: all 0.3s;
}

.btn-outline-primary:hover {
    background: var(--gradient);
    border-color: transparent;
    color: white;
    transform: translateY(-2px);
    box-shadow: var(--shadow-lg);
}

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

/* Scrollbar Styling */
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

<div class="dashboard-wrapper">
    <!-- Alert Messages -->
    <?php if ($success_message): ?>
        <div class="custom-alert alert-success" id="successAlert">
            <i class="fas fa-check-circle text-success" style="font-size: 1.5rem;"></i>
            <div class="flex-grow-1"><strong>Success!</strong> <?php echo htmlspecialchars($success_message); ?></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>
    
    <?php if ($error_message): ?>
        <div class="custom-alert alert-danger" id="errorAlert">
            <i class="fas fa-exclamation-circle text-danger" style="font-size: 1.5rem;"></i>
            <div class="flex-grow-1"><strong>Error!</strong> <?php echo htmlspecialchars($error_message); ?></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Welcome Header with Enhanced Time Display -->
    <div class="welcome-header">
        <div class="row align-items-center">
            <div class="col-md-8">
                <div class="d-flex align-items-center">
                    <span class="waving-hand me-3">👋</span>
                    <div>
                        <h1 class="welcome-text"><?php echo $greeting; ?>, <?php echo htmlspecialchars(explode(' ', $user['first_name'] . ' ' . $user['last_name'])[0]); ?>!</h1>
                        <p class="welcome-subtext">Ready to find the perfect handyman for your projects?</p>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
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

    <!-- Profile Header with Fixed Avatar Generation -->
    <div class="profile-header">
        <div class="row align-items-center">
            <div class="col-md-8">
                <div class="d-flex align-items-center">
                    <div class="profile-avatar-section">
                        <?php
                        // FIXED: Generate avatar URL using the same pattern that works in profile.php
                        $avatar_filename = $user['avatar'] ?? null;
                        
                        if (!empty($avatar_filename) && $avatar_filename !== 'default-avatar.png' && $avatar_filename !== 'null') {
                            // Check if file exists
                            $file_path = dirname(dirname(__DIR__)) . '/uploads/profiles/' . $avatar_filename;
                            if (file_exists($file_path)) {
                                // Use absolute URL that works
                                $avatar_url = 'http://localhost/handyman_platform/uploads/profiles/' . $avatar_filename . '?t=' . time();
                            } else {
                                // Fallback to initials
                                $avatar_url = getInitialsAvatar($user['first_name'] ?? '', $user['last_name'] ?? '', 150);
                            }
                        } else {
                            // No avatar, use initials
                            $avatar_url = getInitialsAvatar($user['first_name'] ?? '', $user['last_name'] ?? '', 150);
                        }
                        ?>
                        <img src="<?php echo $avatar_url; ?>" 
                             alt="Profile" 
                             class="profile-avatar" 
                             id="profileAvatar"
                             onerror="this.onerror=null; this.src='<?php echo getInitialsAvatar($user['first_name'] ?? '', $user['last_name'] ?? '', 150); ?>'"
                             data-avatar-updated="<?php echo $_SESSION['avatar_updated'] ?? 0; ?>">
                        <div class="avatar-upload-btn" data-bs-toggle="modal" data-bs-target="#uploadAvatarModal">
                            <i class="fas fa-camera"></i>
                        </div>
                    </div>
                    <div class="ms-4">
                        <h2 class="profile-name"><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></h2>
                        <div class="profile-badge mb-3">
                            <i class="fas fa-home me-2"></i>Homeowner
                        </div>
                        <div class="profile-stats">
                            <div class="profile-stat-item">
                                <div class="profile-stat-value" id="favoritesCount"><?php echo $favorites_count; ?></div>
                                <div class="profile-stat-label">Favorites</div>
                            </div>
                            <div class="profile-stat-item">
                                <div class="profile-stat-value" id="completedJobs"><?php echo $completed_jobs; ?></div>
                                <div class="profile-stat-label">Jobs Done</div>
                            </div>
                            <div class="profile-stat-item">
                                <div class="profile-stat-value" id="activeJobsCount"><?php echo $active_jobs; ?></div>
                                <div class="profile-stat-label">Active Jobs</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4 text-md-end">
                <a href="<?php echo url('logout.php'); ?>" class="btn btn-outline-danger btn-lg rounded-pill px-4 hover-lift">
                    <i class="fas fa-sign-out-alt me-2"></i>Logout
                </a>
            </div>
        </div>
        <div class="row mt-4">
            <div class="col-md-6">
                <div class="d-flex align-items-center text-muted">
                    <i class="fas fa-envelope me-2 text-primary"></i>
                    <?php echo htmlspecialchars($user['email']); ?>
                </div>
            </div>
            <div class="col-md-6">
                <div class="d-flex align-items-center text-muted">
                    <i class="fas fa-phone me-2 text-primary"></i>
                    <?php echo htmlspecialchars($user['phone'] ?? 'Phone not set'); ?>
                </div>
            </div>
        </div>
        <div class="mt-3">
            <span class="live-dot"></span>
            <span class="small text-muted">Live updates every 15 seconds</span>
        </div>
    </div>

    <!-- Navigation Cards - Payment link removed -->
    <div class="nav-cards">
        <a href="<?php echo url('dashboard/homeowner/dashboard.php'); ?>" class="nav-card active">
            <i class="fas fa-tachometer-alt"></i>
            <div>Dashboard</div>
        </a>
        <a href="<?php echo url('dashboard/homeowner/profile.php'); ?>" class="nav-card">
            <i class="fas fa-user"></i>
            <div>My Profile</div>
        </a>
        <a href="<?php echo url('dashboard/homeowner/jobs.php'); ?>" class="nav-card">
            <i class="fas fa-briefcase"></i>
            <div>My Jobs</div>
            <?php if ($active_jobs > 0): ?>
                <span class="badge" id="activeJobsBadge"><?php echo $active_jobs; ?></span>
            <?php endif; ?>
        </a>
        <a href="<?php echo url('dashboard/homeowner/saved-handymen.php'); ?>" class="nav-card">
            <i class="fas fa-heart"></i>
            <div>Favorites</div>
            <?php if ($favorites_count > 0): ?>
                <span class="badge" id="favoritesBadge"><?php echo $favorites_count; ?></span>
            <?php endif; ?>
        </a>
        <a href="<?php echo url('dashboard/homeowner/bookings.php'); ?>" class="nav-card">
            <i class="fas fa-calendar-check"></i>
            <div>Bookings</div>
        </a>
        <a href="<?php echo url('dashboard/homeowner/messages.php'); ?>" class="nav-card" id="messageNavLink">
            <i class="fas fa-envelope"></i>
            <div>Messages</div>
            <?php if ($total_unread_messages > 0): ?>
                <span class="badge" id="messagesBadge"><?php echo $total_unread_messages; ?></span>
            <?php endif; ?>
        </a>
        <a href="<?php echo url('dashboard/homeowner/settings.php'); ?>" class="nav-card">
            <i class="fas fa-cog"></i>
            <div>Settings</div>
        </a>
    </div>

    <!-- Stats Row - Enhanced with trend indicators -->
    <div class="row g-4 mb-4">
        <div class="col-md-4">
            <div class="stat-card">
                <div class="stat-icon primary">
                    <i class="fas fa-heart"></i>
                </div>
                <div class="stat-value" id="statFavorites"><?php echo $favorites_count; ?></div>
                <div class="stat-label">Saved Handymen</div>
                <div class="d-flex justify-content-between align-items-center">
                    <span class="stat-trend <?php echo $favorites_count > 0 ? 'positive' : 'neutral'; ?>">
                        <i class="fas fa-<?php echo $favorites_count > 0 ? 'arrow-up' : 'minus'; ?> me-1"></i>
                        <?php echo $favorites_count > 0 ? 'Active' : 'No favorites'; ?>
                    </span>
                    <a href="<?php echo url('dashboard/homeowner/saved-handymen.php'); ?>" class="stat-link">
                        View All <i class="fas fa-arrow-right ms-1"></i>
                    </a>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat-card">
                <div class="stat-icon success">
                    <i class="fas fa-briefcase"></i>
                </div>
                <div class="stat-value" id="statActiveJobs"><?php echo $active_jobs; ?></div>
                <div class="stat-label">Active Jobs</div>
                <div class="d-flex justify-content-between align-items-center">
                    <span class="stat-trend <?php echo $active_jobs > 0 ? 'positive' : 'neutral'; ?>">
                        <i class="fas fa-<?php echo $active_jobs > 0 ? 'play' : 'pause'; ?> me-1"></i>
                        <?php echo $active_jobs > 0 ? 'In progress' : 'No active jobs'; ?>
                    </span>
                    <a href="<?php echo url('dashboard/homeowner/jobs.php?status=active'); ?>" class="stat-link">
                        View <i class="fas fa-arrow-right ms-1"></i>
                    </a>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat-card">
                <div class="stat-icon warning">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="stat-value" id="statCompletedJobs"><?php echo $completed_jobs; ?></div>
                <div class="stat-label">Completed Jobs</div>
                <div class="d-flex justify-content-between align-items-center">
                    <span class="stat-trend <?php echo $completed_jobs > 0 ? 'positive' : 'neutral'; ?>">
                        <i class="fas fa-<?php echo $completed_jobs > 0 ? 'check' : 'clock'; ?> me-1"></i>
                        <?php echo $completed_jobs > 0 ? 'Done' : 'Not started'; ?>
                    </span>
                    <a href="<?php echo url('dashboard/homeowner/jobs.php?status=completed'); ?>" class="stat-link">
                        History <i class="fas fa-arrow-right ms-1"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <div class="row g-4">
        <!-- Left Column -->
        <div class="col-lg-8">
            <!-- Favorite Handymen Section -->
            <div class="card border-0 shadow-lg mb-4">
                <div class="card-header bg-white border-0 py-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">
                            <i class="fas fa-heart text-danger me-2"></i>
                            Your Favorite Handymen
                        </h5>
                        <a href="<?php echo url('dashboard/homeowner/saved-handymen.php'); ?>" class="btn btn-primary rounded-pill px-4 hover-lift">
                            View All <i class="fas fa-arrow-right ms-2"></i>
                        </a>
                    </div>
                </div>
                <div class="card-body" id="favoritesList">
                    <?php if (empty($favorite_handymen)): ?>
                        <div class="empty-state">
                            <i class="fas fa-heart-broken"></i>
                            <h6>No Favorites Yet</h6>
                            <p>Start saving handymen you like for quick access</p>
                            <a href="<?php echo url('public/search.php'); ?>" class="btn btn-primary rounded-pill px-4">
                                Find Handymen
                            </a>
                        </div>
                    <?php else: ?>
                        <?php foreach (array_slice($favorite_handymen, 0, 3) as $handyman): ?>
                            <div class="handyman-card" onclick="window.location.href='<?php echo url('public/handyman-profile.php?id=' . $handyman['handyman_id']); ?>'">
                                <div class="d-flex">
                                    <?php
                                    $handyman_avatar_url = getAvatarUrl($handyman['avatar'] ?? null, $handyman['first_name'] ?? '', $handyman['last_name'] ?? '', 70);
                                    if (strpos($handyman_avatar_url, 'data:image') === false && strpos($handyman_avatar_url, 'http') !== 0) {
                                        $handyman_avatar_url = 'http://localhost/handyman_platform' . $handyman_avatar_url;
                                    }
                                    ?>
                                    <img src="<?php echo $handyman_avatar_url; ?>" 
                                         alt="" 
                                         class="handyman-avatar me-3"
                                         onerror="this.onerror=null; this.src='<?php echo getInitialsAvatar($handyman['first_name'] ?? '', $handyman['last_name'] ?? '', 70); ?>'">
                                    <div class="flex-grow-1">
                                        <div class="d-flex justify-content-between align-items-start">
                                            <div>
                                                <h6 class="mb-1 fw-bold">
                                                    <?php echo htmlspecialchars($handyman['first_name'] . ' ' . $handyman['last_name']); ?>
                                                </h6>
                                                <?php if (!empty($handyman['business_name'])): ?>
                                                    <div class="small text-muted mb-2">
                                                        <i class="fas fa-store me-1"></i>
                                                        <?php echo htmlspecialchars($handyman['business_name']); ?>
                                                    </div>
                                                <?php endif; ?>
                                                <div class="rating-stars">
                                                    <?php 
                                                    $avg_rating = $handyman['avg_rating'] ?? 0;
                                                    for ($i = 1; $i <= 5; $i++): ?>
                                                        <i class="<?php echo $i <= round($avg_rating) ? 'fas' : 'far'; ?> fa-star"></i>
                                                    <?php endfor; ?>
                                                    <span class="ms-2 text-muted small">
                                                        (<?php echo $handyman['review_count'] ?? 0; ?> reviews)
                                                    </span>
                                                </div>
                                                <?php if (!empty($handyman['skills_list'])): ?>
                                                    <div class="mt-2">
                                                        <?php 
                                                        $skills = explode(', ', $handyman['skills_list']);
                                                        $skills = array_slice($skills, 0, 3);
                                                        foreach ($skills as $skill): ?>
                                                            <span class="handyman-skill-tag"><?php echo htmlspecialchars($skill); ?></span>
                                                        <?php endforeach; ?>
                                                        <?php if ($handyman['skills_count'] > 3): ?>
                                                            <span class="handyman-skill-tag">+<?php echo $handyman['skills_count'] - 3; ?></span>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                            <div class="d-flex gap-2">
                                                <a href="<?php echo url('dashboard/homeowner/messages.php?new=' . $handyman['handyman_id']); ?>" 
                                                   class="btn btn-sm btn-outline-primary rounded-pill"
                                                   onclick="event.stopPropagation();">
                                                    <i class="fas fa-comment"></i>
                                                </a>
                                                <form method="POST" class="d-inline" onclick="event.stopPropagation();">
                                                    <input type="hidden" name="action" value="remove_favorite">
                                                    <input type="hidden" name="handyman_id" value="<?php echo $handyman['handyman_id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill" 
                                                            onclick="return confirm('Remove from favorites?')">
                                                        <i class="fas fa-times"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        
                        <?php if (count($favorite_handymen) > 3): ?>
                            <div class="text-center mt-3">
                                <a href="<?php echo url('dashboard/homeowner/saved-handymen.php'); ?>" class="text-primary">
                                    View <?php echo count($favorite_handymen) - 3; ?> more favorites...
                                </a>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Recent Bookings & Jobs -->
            <div class="row g-4">
                <div class="col-md-6">
                    <div class="card border-0 shadow-lg">
                        <div class="card-header bg-white border-0 py-3">
                            <div class="d-flex justify-content-between">
                                <h5 class="mb-0">
                                    <i class="fas fa-calendar-check text-primary me-2"></i>
                                    Recent Bookings
                                </h5>
                                <a href="<?php echo url('dashboard/homeowner/bookings.php'); ?>" class="btn btn-sm btn-primary rounded-pill">
                                    View All
                                </a>
                            </div>
                        </div>
                        <div class="card-body" id="recentBookingsList">
                            <?php if (empty($recent_bookings)): ?>
                                <div class="empty-state">
                                    <i class="fas fa-calendar-times"></i>
                                    <h6>No Bookings Yet</h6>
                                    <a href="<?php echo url('public/search.php'); ?>" class="btn btn-primary rounded-pill">
                                        Find Handymen
                                    </a>
                                </div>
                            <?php else: ?>
                                <?php foreach (array_slice($recent_bookings, 0, 3) as $booking): ?>
                                    <div class="booking-item" onclick="window.location.href='<?php echo url('dashboard/homeowner/bookings.php?view=' . $booking['id']); ?>'">
                                        <div class="d-flex justify-content-between">
                                            <div>
                                                <div class="d-flex align-items-center mb-2">
                                                    <?php
                                                    $handyman_avatar_url = getAvatarUrl($booking['handyman_avatar'] ?? null, $booking['handyman_first_name'] ?? '', $booking['handyman_last_name'] ?? '', 30);
                                                    if (strpos($handyman_avatar_url, 'data:image') === false && strpos($handyman_avatar_url, 'http') !== 0) {
                                                        $handyman_avatar_url = 'http://localhost/handyman_platform' . $handyman_avatar_url;
                                                    }
                                                    ?>
                                                    <img src="<?php echo $handyman_avatar_url; ?>" 
                                                         alt="" class="rounded-circle me-2" 
                                                         style="width:30px;height:30px;object-fit:cover;"
                                                         onerror="this.onerror=null; this.src='<?php echo getInitialsAvatar($booking['handyman_first_name'] ?? '', $booking['handyman_last_name'] ?? '', 30); ?>'">
                                                    <span class="fw-bold">
                                                        <?php echo htmlspecialchars($booking['handyman_first_name'] . ' ' . $booking['handyman_last_name']); ?>
                                                    </span>
                                                </div>
                                                <?php if (!empty($booking['job_title'])): ?>
                                                    <div class="mb-2 small">
                                                        <i class="fas fa-tools me-2 text-muted"></i>
                                                        <?php echo htmlspecialchars($booking['job_title']); ?>
                                                    </div>
                                                <?php endif; ?>
                                                <div class="small text-muted">
                                                    <i class="far fa-calendar-alt me-1"></i>
                                                    <?php echo date('M d, Y', strtotime($booking['created_at'])); ?>
                                                </div>
                                            </div>
                                            <div>
                                                <span class="booking-status <?php echo $booking['status']; ?>">
                                                    <?php echo ucfirst(str_replace('_', ' ', $booking['status'])); ?>
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-6">
                    <div class="card border-0 shadow-lg">
                        <div class="card-header bg-white border-0 py-3">
                            <div class="d-flex justify-content-between">
                                <h5 class="mb-0">
                                    <i class="fas fa-briefcase text-success me-2"></i>
                                    Your Recent Jobs
                                </h5>
                                <a href="<?php echo url('dashboard/homeowner/jobs.php'); ?>" class="btn btn-sm btn-primary rounded-pill">
                                    View All
                                </a>
                            </div>
                        </div>
                        <div class="card-body" id="recentJobsList">
                            <?php if (empty($posted_jobs)): ?>
                                <div class="empty-state">
                                    <i class="fas fa-briefcase"></i>
                                    <h6>No Jobs Posted Yet</h6>
                                    <a href="<?php echo url('public/post-job.php'); ?>" class="btn btn-primary rounded-pill">
                                        Post a Job
                                    </a>
                                </div>
                            <?php else: ?>
                                <?php foreach (array_slice($posted_jobs, 0, 3) as $job): ?>
                                    <div class="job-card" onclick="window.location.href='<?php echo url('dashboard/homeowner/jobs.php?view=' . $job['id']); ?>'">
                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                            <h6 class="fw-bold mb-0"><?php echo htmlspecialchars($job['title']); ?></h6>
                                            <span class="job-status <?php echo $job['status']; ?>">
                                                <?php echo ucfirst($job['status']); ?>
                                            </span>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center">
                                            <div class="small text-muted">
                                                <i class="far fa-clock me-1"></i>
                                                <?php echo getTimeAgo($job['created_at']); ?>
                                            </div>
                                            <div class="small">
                                                <span class="text-primary">
                                                    <i class="fas fa-eye me-1"></i>
                                                    <?php echo $job['view_count'] ?? 0; ?> views
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Recent Activity -->
            <?php if (!empty($recent_activity)): ?>
                <div class="card border-0 shadow-lg mt-4">
                    <div class="card-header bg-white border-0 py-3">
                        <h5 class="mb-0">
                            <i class="fas fa-history text-info me-2"></i>
                            Recent Activity
                        </h5>
                    </div>
                    <div class="card-body" id="recentActivityList">
                        <?php foreach ($recent_activity as $activity): ?>
                            <div class="activity-item">
                                <div class="activity-icon">
                                    <i class="fas fa-<?php 
                                        echo $activity['type'] == 'booking' ? 'calendar-check' : 
                                             ($activity['type'] == 'favorite' ? 'heart' : 'briefcase'); 
                                    ?>"></i>
                                </div>
                                <div class="flex-grow-1">
                                    <div class="fw-bold"><?php echo htmlspecialchars($activity['description']); ?></div>
                                    <div class="activity-time">
                                        <i class="far fa-clock me-1"></i>
                                        <?php echo getTimeAgo($activity['created_at']); ?>
                                    </div>
                                </div>
                                <?php if (!empty($activity['status'])): ?>
                                    <span class="booking-status <?php echo $activity['status']; ?>">
                                        <?php echo ucfirst($activity['status']); ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- Right Column -->
        <div class="col-lg-4">
            <!-- Quick Actions -->
            <div class="quick-actions-card mb-4">
                <h6 class="fw-bold mb-3">
                    <i class="fas fa-bolt me-2" style="color:#667eea;"></i>
                    Quick Actions
                </h6>
                <a href="<?php echo url('public/search.php'); ?>" class="quick-action-item">
                    <div class="quick-action-icon"><i class="fas fa-search"></i></div>
                    <div class="flex-grow-1">
                        <strong>Find Handymen</strong>
                        <small class="d-block text-muted">Search professionals near you</small>
                    </div>
                    <i class="fas fa-chevron-right text-muted"></i>
                </a>
                <a href="<?php echo url('public/post-job.php'); ?>" class="quick-action-item">
                    <div class="quick-action-icon"><i class="fas fa-plus-circle"></i></div>
                    <div class="flex-grow-1">
                        <strong>Post a Job</strong>
                        <small class="d-block text-muted">Get quotes from handymen</small>
                    </div>
                    <i class="fas fa-chevron-right text-muted"></i>
                </a>
                <a href="<?php echo url('dashboard/homeowner/saved-handymen.php'); ?>" class="quick-action-item">
                    <div class="quick-action-icon"><i class="fas fa-heart"></i></div>
                    <div class="flex-grow-1">
                        <strong>Saved Handymen</strong>
                        <small class="d-block text-muted"><?php echo $favorites_count; ?> saved</small>
                    </div>
                    <?php if ($favorites_count > 0): ?>
                        <span class="badge bg-danger rounded-pill" id="quickFavoritesBadge"><?php echo $favorites_count; ?></span>
                    <?php endif; ?>
                </a>
                <a href="<?php echo url('dashboard/homeowner/messages.php'); ?>" class="quick-action-item" id="quickMessageLink">
                    <div class="quick-action-icon"><i class="fas fa-envelope"></i></div>
                    <div class="flex-grow-1">
                        <strong>Messages</strong>
                        <small class="d-block text-muted">Chat with handymen</small>
                    </div>
                    <?php if ($total_unread_messages > 0): ?>
                        <span class="notification-badge" id="quickMessagesBadge"><?php echo $total_unread_messages; ?></span>
                    <?php endif; ?>
                </a>
            </div>

            <!-- Quick Preferences -->
            <div class="preferences-card mb-4">
                <h6 class="fw-bold mb-3">
                    <i class="fas fa-sliders-h me-2" style="color:#667eea;"></i>
                    Quick Preferences
                </h6>
                <form method="POST" id="preferencesForm">
                    <input type="hidden" name="action" value="update_preferences">
                    
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Property Type</label>
                        <select class="form-select form-select-sm rounded-pill" name="property_type">
                            <option value="house" <?php echo ($preferences['property_type'] ?? 'house') == 'house' ? 'selected' : ''; ?>>House</option>
                            <option value="apartment" <?php echo ($preferences['property_type'] ?? '') == 'apartment' ? 'selected' : ''; ?>>Apartment</option>
                            <option value="condo" <?php echo ($preferences['property_type'] ?? '') == 'condo' ? 'selected' : ''; ?>>Condo</option>
                            <option value="townhouse" <?php echo ($preferences['property_type'] ?? '') == 'townhouse' ? 'selected' : ''; ?>>Townhouse</option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Service Radius (miles)</label>
                        <input type="range" class="form-range" min="5" max="100" step="5" 
                               name="service_radius" value="<?php echo $preferences['service_radius'] ?? 25; ?>" 
                               oninput="this.nextElementSibling.value = this.value + ' miles'">
                        <output class="d-block text-center fw-bold mt-2">
                            <?php echo $preferences['service_radius'] ?? 25; ?> miles
                        </output>
                    </div>
                    
                    <div class="mb-3">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="pet_owned" name="pet_owned" 
                                   <?php echo ($preferences['pet_owned'] ?? 0) ? 'checked' : ''; ?>>
                            <label class="form-check-label small fw-bold" for="pet_owned">
                                I have pets
                            </label>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn btn-primary w-100 rounded-pill py-2 hover-lift">
                        <i class="fas fa-save me-2"></i>Save Preferences
                    </button>
                </form>
            </div>

            <!-- Unread Messages -->
            <?php if (!empty($unread_messages)): ?>
                <div class="card border-0 shadow-lg mb-4">
                    <div class="card-header bg-white border-0 py-3">
                        <h6 class="mb-0">
                            <i class="fas fa-envelope text-primary me-2"></i>
                            Unread Messages
                            <span class="badge bg-primary ms-2 rounded-pill" id="unreadMessagesBadge"><?php echo count($unread_messages); ?></span>
                        </h6>
                    </div>
                    <div class="card-body" id="unreadMessagesList">
                        <?php foreach (array_slice($unread_messages, 0, 3) as $message): ?>
                            <div class="message-item" onclick="window.location.href='<?php echo url('dashboard/homeowner/messages.php?conversation=' . $message['sender_id']); ?>'">
                                <div class="d-flex align-items-center">
                                    <?php
                                    $sender_avatar_url = getAvatarUrl($message['sender_avatar'] ?? null, $message['sender_name'] ?? '', '', 40);
                                    if (strpos($sender_avatar_url, 'data:image') === false && strpos($sender_avatar_url, 'http') !== 0) {
                                        $sender_avatar_url = 'http://localhost/handyman_platform' . $sender_avatar_url;
                                    }
                                    ?>
                                    <img src="<?php echo $sender_avatar_url; ?>" 
                                         alt="" class="message-avatar me-3"
                                         onerror="this.onerror=null; this.src='<?php echo getInitialsAvatar($message['sender_name'] ?? '', '', 40); ?>'">
                                    <div class="flex-grow-1">
                                        <div class="message-sender"><?php echo htmlspecialchars($message['sender_name']); ?></div>
                                        <div class="message-preview">
                                            <?php echo htmlspecialchars(substr($message['content'], 0, 50)) . '...'; ?>
                                        </div>
                                    </div>
                                    <small class="text-muted"><?php echo getTimeAgo($message['created_at']); ?></small>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        <a href="<?php echo url('dashboard/homeowner/messages.php'); ?>" 
                           class="btn btn-outline-primary w-100 mt-2 rounded-pill">
                            View All Messages
                        </a>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Pro Tips -->
            <div class="tips-card">
                <h6 class="fw-bold mb-3">
                    <i class="fas fa-lightbulb me-2" style="color:#f6ad55;"></i>
                    Pro Tips
                </h6>
                <div class="tip-item">
                    <div class="tip-icon"><i class="fas fa-check"></i></div>
                    <div class="tip-text">
                        <strong>Save handymen</strong> you like for quick access
                    </div>
                </div>
                <div class="tip-item">
                    <div class="tip-icon"><i class="fas fa-check"></i></div>
                    <div class="tip-text">
                        <strong>Post detailed jobs</strong> with photos to get accurate quotes
                    </div>
                </div>
                <div class="tip-item">
                    <div class="tip-icon"><i class="fas fa-check"></i></div>
                    <div class="tip-text">
                        <strong>Check reviews</strong> before hiring
                    </div>
                </div>
                <hr>
                <div class="d-flex align-items-center gap-3 p-3 bg-light rounded-3">
                    <i class="fas fa-headset fa-2x" style="color:#667eea;"></i>
                    <div>
                        <strong>Need help?</strong>
                        <small class="d-block text-muted">support@handyman.com</small>
                        <small class="text-muted">24/7 support</small>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Upload Avatar Modal -->
<div class="modal fade" id="uploadAvatarModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" enctype="multipart/form-data" action="<?php echo url('dashboard/homeowner/profile.php'); ?>" id="avatarUploadForm">
                <input type="hidden" name="action" value="upload_avatar">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-camera me-2 text-primary"></i>
                        Upload Profile Picture
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="text-center mb-4">
                        <img src="<?php echo $avatar_url; ?>" 
                             alt="Current Profile" class="rounded-circle" id="currentAvatarPreview"
                             style="width:150px;height:150px;object-fit:cover;border:3px solid #667eea;">
                    </div>
                    <div class="mb-3">
                        <label for="avatar" class="form-label fw-bold">Choose Image</label>
                        <input type="file" class="form-control" id="avatar" name="avatar" accept="image/*" required>
                        <div class="form-text">Supported: JPG, PNG, GIF. Max: 5MB</div>
                    </div>
                    <div id="imagePreview" class="text-center d-none">
                        <img src="" alt="Preview" class="rounded-circle" 
                             style="width:150px;height:150px;object-fit:cover;border:3px solid #667eea;">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary rounded-pill" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary rounded-pill" id="uploadAvatarBtn">
                        <i class="fas fa-upload me-2"></i>Upload
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

<script>
// Define AJAX base URL
var ajaxBaseUrl = '<?php echo url('ajax/'); ?>';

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
    
    setInterval(updateLiveTimer, 1000);
    
    // Auto-hide alerts after 5 seconds
    setTimeout(function() {
        $('.custom-alert').fadeOut('slow');
    }, 5000);
    
    // Animate numbers on load
    $('.stat-value').each(function() {
        var $this = $(this);
        var text = $this.text();
        var num = parseFloat(text.replace(/[$,]/g, ''));
        
        if (!isNaN(num) && num > 0) {
            $({ count: 0 }).animate({ count: num }, {
                duration: 1000,
                step: function() {
                    $this.text(Math.round(this.count).toLocaleString());
                }
            });
        }
    });
    
    // Range input display
    $('input[type="range"]').on('input', function() {
        $(this).next('output').text($(this).val() + ' miles');
    });
    
    // Form submission loading state
    $('#preferencesForm').submit(function() {
        var $btn = $(this).find('button[type="submit"]');
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-2"></i>Saving...');
        return true;
    });
    
    // Image preview
    $('#avatar').change(function() {
        const file = this.files[0];
        if (file) {
            const reader = new FileReader();
            reader.onload = function(e) {
                $('#imagePreview img').attr('src', e.target.result);
                $('#imagePreview').removeClass('d-none');
                $('#currentAvatarPreview').attr('src', e.target.result);
            }
            reader.readAsDataURL(file);
        }
    });
    
    // ===== REAL-TIME UPDATES =====
    // Poll for updates every 15 seconds
    setInterval(function() {
        updateDashboardData();
    }, 15000);
    
    function updateDashboardData() {
        $.ajax({
            url: ajaxBaseUrl + 'get-homeowner-stats.php',
            method: 'GET',
            dataType: 'json',
            timeout: 5000,
            success: function(data) {
                if (data.success) {
                    // Update stat values
                    $('#favoritesCount, #statFavorites, #quickFavoritesBadge').text(data.favorites_count);
                    $('#statActiveJobs, #activeJobsCount').text(data.active_jobs);
                    $('#completedJobs, #statCompletedJobs').text(data.completed_jobs);
                    
                    // Update badges
                    if (data.active_jobs > 0) {
                        $('#activeJobsBadge').text(data.active_jobs).show();
                    } else {
                        $('#activeJobsBadge').hide();
                    }
                    
                    if (data.favorites_count > 0) {
                        $('#favoritesBadge').text(data.favorites_count).show();
                    } else {
                        $('#favoritesBadge').hide();
                    }
                    
                    if (data.unread_messages > 0) {
                        $('#messagesBadge, #quickMessagesBadge, #unreadMessagesBadge').text(data.unread_messages).show();
                    } else {
                        $('#messagesBadge, #quickMessagesBadge, #unreadMessagesBadge').hide();
                    }
                }
            },
            error: function(xhr, status, error) {
                console.log('Error updating stats:', error);
            }
        });
    }
    
    // Listen for storage events (sync with profile page)
    window.addEventListener('storage', function(e) {
        if (e.key === 'avatar_updated') {
            // Refresh avatar
            const avatarImg = $('#profileAvatar');
            const currentSrc = avatarImg.attr('src').split('?')[0];
            avatarImg.attr('src', currentSrc + '?t=' + new Date().getTime());
        }
    });
    
    // Form submission loading states for avatar upload
    $('#uploadAvatarBtn').on('click', function() {
        $(this).prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-2"></i>Uploading...');
        $('#avatarUploadForm').submit();
    });
});
</script>

<?php
// Create upload directory if it doesn't exist
$upload_dir = __DIR__ . '/../../uploads/profiles/';
if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0755, true);
}

// Include footer
require_once __DIR__ . '/../../includes/components/footer.php';
ob_end_flush();
?>