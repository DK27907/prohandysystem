<?php
// dashboard/handyman/dashboard.php
// COMPLETE PREMIUM VERSION - WITH REAL-TIME UPDATES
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
        
        if ($days > 0) return $days . ' day' . ($days > 1 ? 's' : '');
        if ($hours > 0) return $hours . ' hour' . ($hours > 1 ? 's' : '');
        if ($minutes > 0) return $minutes . ' minute' . ($minutes > 1 ? 's' : '');
        return 'just now';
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

// Helper function to get clean avatar URL
function getDashboardAvatarUrl($avatar, $first_name, $last_name, $size = 150) {
    if (!empty($avatar) && $avatar !== 'default-avatar.png' && $avatar !== 'null') {
        $file_path = dirname(__DIR__, 2) . '/uploads/profiles/' . $avatar;
        if (file_exists($file_path)) {
            return '/handyman_platform/uploads/profiles/' . $avatar . '?t=' . time();
        }
    }
    // Use ui-avatars.com for crisp, clear initials
    $name = urlencode($first_name . ' ' . $last_name);
    return "https://ui-avatars.com/api/?name={$name}&size={$size}&background=3498db&color=fff&bold=true&length=2";
}

// Define page title and include required files
define('PAGE_TITLE', 'Handyman Dashboard');
require_once __DIR__ . '/../../includes/config/constants.php';
require_once __DIR__ . '/../../includes/config/session.php';
require_once __DIR__ . '/../../includes/config/database.php';
require_once __DIR__ . '/../../includes/functions/profile_functions.php';
require_once __DIR__ . '/../../includes/functions/upload_functions.php';
require_once __DIR__ . '/../../includes/functions/verification_functions.php';
require_once __DIR__ . '/../../includes/functions/message_functions.php';
require_once __DIR__ . '/../../includes/functions/booking_functions.php';
require_once __DIR__ . '/../../includes/functions/notification_functions.php';
require_once __DIR__ . '/../../includes/functions/rating_functions.php';

// Make $pdo global
global $pdo;

// Check if user is logged in and is handyman
if (!isset($_SESSION['user_id'])) {
    header('Location: ' . url('login.php'));
    exit();
}

if (!isHandyman()) {
    header('Location: ' . url('index.php'));
    exit();
}

$user_id = $_SESSION['user_id'];
$greeting = getTimeBasedGreeting();

// Set login time if not set
if (!isset($_SESSION['login_time'])) {
    $_SESSION['login_time'] = time();
}
$time_logged_in = formatTimeLoggedIn($_SESSION['login_time']);

// Initialize all variables with defaults
$jobs = [
    'total_jobs' => 0, 
    'pending_jobs' => 0, 
    'in_progress_jobs' => 0, 
    'completed_jobs' => 0, 
    'new_today' => 0,
    'assigned_jobs' => 0,
    'cancelled_jobs' => 0
];

$bookings = [
    'total_bookings' => 0, 
    'pending_bookings' => 0, 
    'accepted_bookings' => 0, 
    'in_progress_bookings' => 0, 
    'completed_bookings' => 0, 
    'cancelled_bookings' => 0, 
    'rejected_bookings' => 0, 
    'new_bookings_today' => 0
];

$recentBookings = [];
$upcomingJobs = [];
$upcomingBookings = [];
$recentReviews = [];
$portfolio = ['total_images' => 0, 'total_views' => 0];
$recentActivity = [];
$unread_notifications = 0;
$unread_messages = 0;
$has_availability = false;
$profile = [];
$user = getUserProfile($user_id);
$is_fully_verified = false;
$verification_progress = 0;
$verification_items = [];

// Get AJAX base URL for JavaScript
$ajax_base_url = url('ajax/');

try {
    // Get handyman profile data
    $profile = getHandymanProfile($user_id);
    if (!is_array($profile)) $profile = [];
    
    // Get verification progress
    if (isset($_SESSION['handyman_verifications']) && !empty($_SESSION['handyman_verifications'])) {
        $verification = $_SESSION['handyman_verifications'];
    } else {
        $verification = getVerificationProgress($user_id);
        $_SESSION['handyman_verifications'] = $verification;
    }
    
    // Define verification items
    $verification_items = [
        'identity' => [
            'label' => 'Identity', 
            'status' => isset($verification['identity']['status']) ? $verification['identity']['status'] : 'pending'
        ],
        'documents' => [
            'label' => 'Documents', 
            'status' => isset($verification['documents']['status']) ? $verification['documents']['status'] : 'pending'
        ],
        'insurance' => [
            'label' => 'Insurance', 
            'status' => isset($verification['insurance']['status']) ? $verification['insurance']['status'] : 'pending'
        ]
    ];
    
    // Calculate verification progress
    $verified_count = 0;
    foreach ($verification_items as $item) {
        if ($item['status'] === 'approved') $verified_count++;
    }
    $verification_progress = (count($verification_items) > 0) ? round(($verified_count / count($verification_items)) * 100) : 0;
    $is_fully_verified = ($verified_count === count($verification_items));
    
    // Jobs stats - ENHANCED
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_jobs,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_jobs,
            SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress_jobs,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_jobs,
            SUM(CASE WHEN status = 'assigned' THEN 1 ELSE 0 END) as assigned_jobs,
            SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_jobs,
            SUM(CASE WHEN DATE(created_at) = CURDATE() THEN 1 ELSE 0 END) as new_today
        FROM jobs 
        WHERE handyman_id = ?
    ");
    $stmt->execute([$user_id]);
    $jobsData = $stmt->fetch(PDO::FETCH_ASSOC);
    if (is_array($jobsData)) {
        $jobs = array_merge($jobs, $jobsData);
    }
    
    // BOOKINGS STATISTICS - ENHANCED
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_bookings,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_bookings,
            SUM(CASE WHEN status = 'accepted' THEN 1 ELSE 0 END) as accepted_bookings,
            SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress_bookings,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_bookings,
            SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_bookings,
            SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected_bookings,
            SUM(CASE WHEN DATE(created_at) = CURDATE() THEN 1 ELSE 0 END) as new_bookings_today
        FROM bookings 
        WHERE handyman_id = ?
    ");
    $stmt->execute([$user_id]);
    $bookingsData = $stmt->fetch(PDO::FETCH_ASSOC);
    if (is_array($bookingsData)) {
        $bookings = array_merge($bookings, $bookingsData);
    }
    
    // Skills count
    $stmt = $pdo->prepare("SELECT COUNT(*) as skills_count FROM handyman_skills WHERE handyman_id = ?");
    $stmt->execute([$user_id]);
    $skillsCount = $stmt->fetch(PDO::FETCH_ASSOC);
    $profile['skills_count'] = isset($skillsCount['skills_count']) ? (int)$skillsCount['skills_count'] : 0;
    
    // Recent bookings
    $stmt = $pdo->prepare("
        SELECT 
            b.*,
            CONCAT(u.first_name, ' ', u.last_name) as homeowner_name,
            u.avatar as homeowner_avatar,
            u.first_name,
            u.last_name,
            j.title as job_title
        FROM bookings b
        JOIN users u ON b.homeowner_id = u.id
        LEFT JOIN jobs j ON b.job_id = j.id
        WHERE b.handyman_id = ?
        ORDER BY b.created_at DESC
        LIMIT 5
    ");
    $stmt->execute([$user_id]);
    $recentBookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Upcoming jobs (from jobs table)
    $stmt = $pdo->prepare("
        SELECT 
            j.*,
            CONCAT(u.first_name, ' ', u.last_name) as homeowner_name,
            u.avatar as homeowner_avatar,
            u.location as job_location
        FROM jobs j
        JOIN users u ON j.homeowner_id = u.id
        WHERE j.handyman_id = ? 
            AND j.status IN ('assigned', 'pending', 'in_progress')
            AND j.scheduled_date >= CURDATE()
        ORDER BY j.scheduled_date ASC, j.scheduled_time ASC
        LIMIT 5
    ");
    $stmt->execute([$user_id]);
    $upcomingJobs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Upcoming bookings (from bookings table)
    $stmt = $pdo->prepare("
        SELECT 
            b.*,
            CONCAT(u.first_name, ' ', u.last_name) as homeowner_name,
            u.avatar as homeowner_avatar,
            u.first_name,
            u.last_name,
            j.title as job_title
        FROM bookings b
        JOIN users u ON b.homeowner_id = u.id
        LEFT JOIN jobs j ON b.job_id = j.id
        WHERE b.handyman_id = ? 
            AND b.status IN ('accepted', 'in_progress')
            AND b.scheduled_date >= CURDATE()
        ORDER BY b.scheduled_date ASC, b.scheduled_time ASC
        LIMIT 5
    ");
    $stmt->execute([$user_id]);
    $upcomingBookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Recent reviews
    $stmt = $pdo->prepare("
        SELECT 
            r.*,
            CONCAT(u.first_name, ' ', u.last_name) as reviewer_name,
            u.avatar as reviewer_avatar,
            j.title as job_title
        FROM handyman_reviews r
        JOIN users u ON r.homeowner_id = u.id
        LEFT JOIN jobs j ON r.job_id = j.id
        WHERE r.handyman_id = ?
        ORDER BY r.created_at DESC
        LIMIT 5
    ");
    $stmt->execute([$user_id]);
    $recentReviews = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Portfolio stats
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as total_images,
               COALESCE(SUM(view_count), 0) as total_views
        FROM handyman_portfolio 
        WHERE user_id = ? AND status = 'active'
    ");
    $stmt->execute([$user_id]);
    $portfolioData = $stmt->fetch(PDO::FETCH_ASSOC);
    if (is_array($portfolioData)) {
        $portfolio = array_merge($portfolio, $portfolioData);
    }
    
    // Recent activity - ENHANCED with all events
    $stmt = $pdo->prepare("
        (SELECT 'booking' as type, created_at, 
                CONCAT('New booking from ', u.first_name, ' ', u.last_name) as description,
                id as reference_id,
                status
         FROM bookings b
         JOIN users u ON b.homeowner_id = u.id
         WHERE b.handyman_id = ?
         ORDER BY created_at DESC LIMIT 3)
        UNION ALL
        (SELECT 'job' as type, created_at, 
                CONCAT('Job ', status, ': ', title) as description,
                id as reference_id,
                status
         FROM jobs j
         WHERE j.handyman_id = ?
         ORDER BY created_at DESC LIMIT 3)
        UNION ALL
        (SELECT 'review' as type, r.created_at,
                CONCAT('New ', r.rating, '-star review from ', u.first_name, ' ', u.last_name) as description,
                r.id as reference_id,
                'completed' as status
         FROM handyman_reviews r
         JOIN users u ON r.homeowner_id = u.id
         WHERE r.handyman_id = ?
         ORDER BY r.created_at DESC LIMIT 3)
        UNION ALL
        (SELECT 'message' as type, m.created_at,
                CONCAT('New message from ', u.first_name, ' ', u.last_name) as description,
                m.id as reference_id,
                'unread' as status
         FROM messages m
         JOIN conversations c ON m.conversation_id = c.id
         JOIN users u ON (c.user1_id = u.id OR c.user2_id = u.id) AND u.id != ?
         WHERE (c.user1_id = ? OR c.user2_id = ?) AND m.sender_id != ?
         ORDER BY m.created_at DESC LIMIT 3)
        UNION ALL
        (SELECT 'application' as type, ja.created_at,
                CONCAT('Application ', ja.status, ' for job') as description,
                ja.id as reference_id,
                ja.status
         FROM job_applications ja
         WHERE ja.handyman_id = ?
         ORDER BY ja.created_at DESC LIMIT 3)
        ORDER BY created_at DESC
        LIMIT 12
    ");
    $stmt->execute([$user_id, $user_id, $user_id, $user_id, $user_id, $user_id, $user_id, $user_id]);
    $recentActivity = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Check availability
    $stmt = $pdo->prepare("SELECT id FROM handyman_availability WHERE handyman_id = ? AND is_available = 1 LIMIT 1");
    $stmt->execute([$user_id]);
    $has_availability = $stmt->fetch() ? true : false;
    
    // Notifications count
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmt->execute([$user_id]);
    $notifData = $stmt->fetch(PDO::FETCH_ASSOC);
    $unread_notifications = (is_array($notifData) && isset($notifData['count'])) ? (int)$notifData['count'] : 0;
    
    // Messages count
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as count
        FROM messages m
        JOIN conversations c ON m.conversation_id = c.id
        WHERE (c.user1_id = ? OR c.user2_id = ?)
        AND m.sender_id != ?
        AND m.is_read = 0
    ");
    $stmt->execute([$user_id, $user_id, $user_id]);
    $msgData = $stmt->fetch(PDO::FETCH_ASSOC);
    $unread_messages = (is_array($msgData) && isset($msgData['count'])) ? (int)$msgData['count'] : 0;
    
    // Mark notifications as read when viewed
    $stmt = $pdo->prepare("
        UPDATE notifications 
        SET is_read = 1, read_at = NOW() 
        WHERE user_id = ? AND is_read = 0
    ");
    $stmt->execute([$user_id]);
    
} catch (PDOException $e) {
    error_log("Handyman dashboard error: " . $e->getMessage());
    // Use default values
}

// Calculate profile completion
$completion_items = [
    'profile' => [
        'completed' => !empty($profile['business_name']) && !empty($user['phone']), 
        'label' => 'Basic Info', 
        'link' => 'profile.php'
    ],
    'skills' => [
        'completed' => ($profile['skills_count'] ?? 0) > 0, 
        'label' => 'Skills', 
        'link' => 'services.php'
    ],
    'portfolio' => [
        'completed' => ($portfolio['total_images'] ?? 0) > 0, 
        'label' => 'Portfolio', 
        'link' => 'portfolio.php'
    ],
    'availability' => [
        'completed' => $has_availability, 
        'label' => 'Availability', 
        'link' => 'availability.php'
    ],
    'verification' => [
        'completed' => $is_fully_verified, 
        'label' => 'Verification', 
        'link' => 'verification.php'
    ]
];

$completed_count = 0;
foreach ($completion_items as $item) {
    if ($item['completed']) $completed_count++;
}
$completion_percent = count($completion_items) > 0 ? round(($completed_count / count($completion_items)) * 100) : 0;

require_once __DIR__ . '/../../includes/components/header.php';
?>

<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<!-- jQuery -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<!-- Moment.js for time formatting -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/moment.js/2.29.4/moment.min.js"></script>
<!-- Socket.io for real-time updates -->
<script src="https://cdn.socket.io/4.5.4/socket.io.min.js"></script>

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
    --primary: #667eea;
    --secondary: #764ba2;
    --gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    --success: #27ae60;
    --warning: #f39c12;
    --danger: #e74c3c;
    --info: #3498db;
    --dark: #2c3e50;
    --light: #f8f9fa;
    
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
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, sans-serif;
}

.dashboard-wrapper {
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
    position: relative;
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

.nav-badge {
    background: var(--danger);
    color: white;
    font-size: 0.7rem;
    padding: 2px 6px;
    border-radius: var(--radius-full);
    margin-left: 8px;
    animation: pulse 2s infinite;
}

@keyframes pulse {
    0% { transform: scale(1); }
    50% { transform: scale(1.1); }
    100% { transform: scale(1); }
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
}

.time-info {
    background: rgba(0, 0, 0, 0.4);
    backdrop-filter: blur(10px);
    border-radius: var(--radius-full);
    padding: 15px 30px;
    display: flex;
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

/* Welcome Stats */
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
    border-radius: 50%;
    border: 5px solid var(--primary);
    object-fit: cover;
    box-shadow: var(--shadow-lg);
    transition: opacity 0.3s ease;
    background: var(--primary);
}

.profile-avatar[src*="ui-avatars.com"] {
    object-fit: contain;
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
    border-radius: var(--radius-full);
    font-size: 1rem;
    margin-bottom: 15px;
}

.profile-badge.verified {
    background: rgba(39,174,96,0.1);
    color: var(--success);
}

.profile-badge.pending {
    background: rgba(243,156,18,0.1);
    color: var(--warning);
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
    color: #7f8c8d;
    text-transform: uppercase;
    letter-spacing: 1px;
}

/* Stat Cards - Enhanced */
.stat-card {
    background: white;
    border-radius: 15px;
    padding: 25px;
    box-shadow: 0 10px 30px rgba(0,0,0,0.1);
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
    height: 100%;
    cursor: pointer;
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

.stat-icon.success {
    background: linear-gradient(135deg, #27ae60 0%, #2ecc71 100%);
    color: white;
    box-shadow: 0 10px 20px rgba(39,174,96,0.3);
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

/* Message Link Special Styling */
.message-link {
    background: linear-gradient(135deg, #ff6b6b, #ee5253);
    color: white !important;
    position: relative;
    overflow: hidden;
}

.message-link i {
    animation: ring 2s infinite;
}

@keyframes ring {
    0% { transform: rotate(0); }
    10% { transform: rotate(15deg); }
    20% { transform: rotate(-15deg); }
    30% { transform: rotate(10deg); }
    40% { transform: rotate(-10deg); }
    50% { transform: rotate(5deg); }
    60% { transform: rotate(-5deg); }
    70% { transform: rotate(0); }
    100% { transform: rotate(0); }
}

.message-link .nav-badge {
    background: white;
    color: #ee5253;
    font-weight: bold;
}

.message-link:hover {
    background: linear-gradient(135deg, #ee5253, #ff6b6b);
    color: white !important;
}

/* Verification Section */
.verification-section {
    background: var(--light);
    border-radius: var(--radius-xl);
    padding: 20px;
    margin-top: 20px;
}

.verification-progress-bar {
    background: #e9ecef;
    border-radius: 10px;
    height: 10px;
    overflow: hidden;
}

.verification-progress-fill {
    height: 100%;
    background: linear-gradient(90deg, var(--success), #27ae60);
    transition: width 0.5s ease;
}

.verification-items {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 10px;
    margin-top: 15px;
}

.verification-item {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 8px;
    background: white;
    border-radius: var(--radius-lg);
    font-size: 0.85rem;
}

.verification-status {
    width: 20px;
    height: 20px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.7rem;
}

.verification-status.approved {
    background: rgba(39,174,96,0.1);
    color: var(--success);
}

.verification-status.pending {
    background: rgba(243,156,18,0.1);
    color: var(--warning);
}

/* Booking Items */
.booking-item, .appointment-item {
    padding: 15px;
    border-radius: var(--radius-lg);
    background: var(--light);
    margin-bottom: 10px;
    transition: all 0.3s ease;
    cursor: pointer;
}

.booking-item:hover, .appointment-item:hover {
    background: white;
    box-shadow: var(--shadow-md);
    transform: translateX(5px);
}

.booking-status, .status-badge {
    padding: 4px 12px;
    border-radius: var(--radius-full);
    font-size: 0.8rem;
    font-weight: 600;
}

.booking-status.pending, .status-badge.pending { background: rgba(243,156,18,0.1); color: var(--warning); }
.booking-status.accepted { background: rgba(52,152,219,0.1); color: var(--info); }
.booking-status.in_progress, .status-badge.in_progress { background: rgba(52,152,219,0.1); color: var(--info); }
.booking-status.completed, .status-badge.completed { background: rgba(39,174,96,0.1); color: var(--success); }
.booking-status.cancelled { background: rgba(231,76,60,0.1); color: var(--danger); }
.booking-status.rejected { background: rgba(231,76,60,0.1); color: var(--danger); }

/* Review Items */
.review-item {
    padding: 15px;
    border-bottom: 1px solid #ecf0f1;
}

.review-item:last-child { border-bottom: none; }

.review-header {
    display: flex;
    align-items: center;
    margin-bottom: 10px;
}

.review-avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    margin-right: 12px;
    object-fit: cover;
    background: var(--primary);
}

.review-avatar[src*="ui-avatars.com"] {
    object-fit: contain;
}

.review-name {
    font-weight: 600;
    color: var(--dark);
}

.review-rating {
    color: #f1c40f;
    font-size: 0.9rem;
}

/* Activity Timeline - Enhanced */
.activity-timeline {
    position: relative;
    padding-left: 30px;
    max-height: 400px;
    overflow-y: auto;
}

.activity-timeline::before {
    content: '';
    position: absolute;
    left: 0;
    top: 0;
    bottom: 0;
    width: 2px;
    background: var(--admin-gradient);
    border-radius: 1px;
}

.timeline-item {
    position: relative;
    padding-bottom: 20px;
    cursor: pointer;
    transition: all 0.3s ease;
}

.timeline-item:hover {
    transform: translateX(5px);
}

.timeline-item::before {
    content: '';
    position: absolute;
    left: -34px;
    top: 0;
    width: 12px;
    height: 12px;
    border-radius: 50%;
    background: #667eea;
    border: 2px solid white;
    box-shadow: 0 0 0 3px rgba(102,126,234,0.2);
}

.timeline-item.booking::before {
    background: #27ae60;
    box-shadow: 0 0 0 3px rgba(39,174,96,0.2);
}

.timeline-item.review::before {
    background: #f39c12;
    box-shadow: 0 0 0 3px rgba(243,156,18,0.2);
}

.timeline-item.job::before {
    background: #3498db;
    box-shadow: 0 0 0 3px rgba(52,152,219,0.2);
}

.timeline-item.message::before {
    background: #ff6b6b;
    box-shadow: 0 0 0 3px rgba(255,107,107,0.2);
}

.timeline-item.application::before {
    background: #9b59b6;
    box-shadow: 0 0 0 3px rgba(155,89,182,0.2);
}

.timeline-time {
    font-size: 0.8rem;
    color: #95a5a6;
    margin-bottom: 3px;
}

.timeline-title {
    font-weight: 600;
    margin-bottom: 2px;
}

.timeline-badge {
    display: inline-block;
    padding: 2px 8px;
    border-radius: 12px;
    font-size: 0.7rem;
    font-weight: 600;
    text-transform: uppercase;
}

.timeline-badge.booking {
    background: rgba(39,174,96,0.1);
    color: #27ae60;
}

.timeline-badge.review {
    background: rgba(243,156,18,0.1);
    color: #f39c12;
}

.timeline-badge.job {
    background: rgba(52,152,219,0.1);
    color: #3498db;
}

.timeline-badge.message {
    background: rgba(255,107,107,0.1);
    color: #ff6b6b;
}

.timeline-badge.application {
    background: rgba(155,89,182,0.1);
    color: #9b59b6;
}

/* Quick Actions */
.quick-actions-card {
    background: white;
    border-radius: 15px;
    padding: 20px;
    box-shadow: var(--shadow-lg);
}

.quick-action-item {
    display: flex;
    align-items: center;
    padding: 12px 15px;
    border-radius: 12px;
    transition: all 0.3s ease;
    color: var(--admin-dark);
    text-decoration: none;
    margin-bottom: 5px;
}

.quick-action-item:hover {
    background: rgba(102,126,234,0.1);
    transform: translateX(5px);
    color: var(--primary);
}

.quick-action-icon {
    width: 40px;
    height: 40px;
    border-radius: 10px;
    background: var(--gradient);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-right: 15px;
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

/* Empty States */
.empty-state {
    text-align: center;
    padding: 40px 20px;
}

.empty-state i {
    font-size: 3rem;
    color: #cbd5e0;
    margin-bottom: 15px;
}

/* Alerts */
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

/* Progress Bar */
.progress {
    height: 8px;
    border-radius: var(--radius-full);
    background: #e9ecef;
}

.progress-bar {
    background: var(--gradient);
    transition: width 0.5s ease;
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

/* Real-time Update Indicator */
.realtime-indicator {
    position: fixed;
    bottom: 20px;
    right: 20px;
    background: var(--success);
    color: white;
    padding: 12px 24px;
    border-radius: 50px;
    box-shadow: 0 10px 25px rgba(0,0,0,0.2);
    display: none;
    align-items: center;
    gap: 10px;
    z-index: 9999;
    animation: slideInUp 0.3s ease;
}

.realtime-indicator.show {
    display: flex;
}

.realtime-indicator i {
    animation: spin 2s linear infinite;
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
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

/* Responsive */
@media (max-width: 768px) {
    .dashboard-wrapper { padding: 20px; }
    .welcome-text { font-size: 2rem; }
    .profile-header { padding: 20px; }
    .profile-name { font-size: 1.8rem; }
    .profile-stats { flex-wrap: wrap; gap: 20px; }
    .profile-avatar { width: 120px; height: 120px; }
    .time-info { flex-direction: column; align-items: flex-start; gap: 15px; padding: 20px; }
    .time-info-item { width: 100%; }
    .verification-items { grid-template-columns: 1fr; }
    .nav-menu { flex-direction: column; }
    .nav-menu-item { width: 100%; justify-content: center; }
}

/* Utilities */
.hover-lift { transition: transform 0.3s ease; }
.hover-lift:hover { transform: translateY(-2px); }

.loading-spinner {
    display: inline-block;
    width: 30px;
    height: 30px;
    border: 3px solid rgba(102,126,234,0.3);
    border-radius: 50%;
    border-top-color: #667eea;
    animation: spin 1s ease-in-out infinite;
}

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

/* Toast Notifications */
.toast-container {
    position: fixed;
    top: 20px;
    right: 20px;
    z-index: 9999;
}

.toast {
    background: white;
    border-radius: 12px;
    padding: 15px 20px;
    margin-bottom: 10px;
    box-shadow: var(--shadow-xl);
    display: flex;
    align-items: center;
    transform: translateX(400px);
    animation: slideIn 0.3s forwards;
    border-left: 4px solid;
    min-width: 300px;
}

.toast.success { border-left-color: var(--success); }
.toast.error { border-left-color: var(--danger); }
.toast.info { border-left-color: var(--info); }
.toast.warning { border-left-color: var(--warning); }

.toast-icon {
    width: 30px;
    height: 30px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-right: 15px;
}

.toast.success .toast-icon { background: var(--success); color: white; }
.toast.error .toast-icon { background: var(--danger); color: white; }
.toast.info .toast-icon { background: var(--info); color: white; }
.toast.warning .toast-icon { background: var(--warning); color: white; }

@keyframes slideIn {
    to { transform: translateX(0); }
}

@keyframes slideOut {
    to { transform: translateX(400px); opacity: 0; }
}
</style>

<div class="dashboard-wrapper">
    <!-- Real-time Update Indicator -->
    <div class="realtime-indicator" id="realtimeIndicator">
        <i class="fas fa-sync-alt fa-spin"></i>
        <span>New updates available</span>
        <button class="btn btn-sm btn-light ms-3" onclick="location.reload()">Refresh</button>
    </div>

    <!-- Toast Container for Notifications -->
    <div class="toast-container" id="toastContainer"></div>

    <!-- Navigation Menu with Message Link -->
    <div class="nav-menu">
        <a href="<?php echo url('dashboard/handyman/dashboard.php'); ?>" class="nav-menu-item active">
            <i class="fas fa-tachometer-alt"></i>Dashboard
        </a>
        <a href="<?php echo url('dashboard/handyman/profile.php'); ?>" class="nav-menu-item">
            <i class="fas fa-user"></i>My Profile
        </a>
        <a href="<?php echo url('dashboard/handyman/bookings.php'); ?>" class="nav-menu-item">
            <i class="fas fa-calendar-check"></i>My Bookings
            <?php if (($bookings['pending_bookings'] ?? 0) > 0): ?>
                <span class="nav-badge"><?php echo $bookings['pending_bookings']; ?></span>
            <?php endif; ?>
        </a>
        <a href="<?php echo url('dashboard/handyman/jobs.php'); ?>" class="nav-menu-item">
            <i class="fas fa-briefcase"></i>My Jobs
            <?php if (($jobs['pending_jobs'] ?? 0) > 0): ?>
                <span class="nav-badge"><?php echo $jobs['pending_jobs']; ?></span>
            <?php endif; ?>
            <?php if (($jobs['completed_jobs'] ?? 0) > 0): ?>
                <span class="nav-badge" style="background: var(--success);"><?php echo $jobs['completed_jobs']; ?> done</span>
            <?php endif; ?>
        </a>
        <a href="<?php echo url('dashboard/handyman/messages.php'); ?>" class="nav-menu-item message-link" id="messageNavLink">
            <i class="fas fa-comments"></i>Messages
            <span class="nav-badge" id="messageBadge"><?php echo $unread_messages; ?></span>
        </a>
        <a href="<?php echo url('dashboard/handyman/portfolio.php'); ?>" class="nav-menu-item">
            <i class="fas fa-images"></i>Portfolio
        </a>
        <a href="<?php echo url('dashboard/handyman/verification.php'); ?>" class="nav-menu-item">
            <i class="fas fa-check-circle"></i>Verification
            <?php if (!$is_fully_verified): ?>
                <span class="nav-badge">!</span>
            <?php endif; ?>
        </a>
        <a href="<?php echo url('dashboard/handyman/availability.php'); ?>" class="nav-menu-item">
            <i class="fas fa-calendar-alt"></i>Availability
        </a>
        <a href="<?php echo url('dashboard/handyman/services.php'); ?>" class="nav-menu-item">
            <i class="fas fa-tools"></i>Services
        </a>
    </div>

    <!-- Alert Messages -->
    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="alert alert-success alert-dismissible fade show" id="successAlert">
            <i class="fas fa-check-circle me-2"></i>
            <?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="alert alert-danger alert-dismissible fade show" id="errorAlert">
            <i class="fas fa-exclamation-circle me-2"></i>
            <?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Welcome Header -->
    <div class="welcome-header">
        <div class="row align-items-center">
            <div class="col-md-8">
                <div class="d-flex align-items-center">
                    <span class="waving-hand me-3">👋</span>
                    <div>
                        <h1 class="welcome-text"><?php echo $greeting; ?>, <?php echo htmlspecialchars($user['first_name'] ?? ''); ?>!</h1>
                        <p class="welcome-date">
                            <i class="far fa-calendar-alt me-2"></i>
                            <?php echo date('l, F j, Y'); ?>
                        </p>
                        <div class="welcome-stats">
                            <div class="welcome-stat-item">
                                <div class="welcome-stat-value" id="ratingValue"><?php echo number_format($profile['rating_avg'] ?? 0, 1); ?></div>
                                <div class="welcome-stat-label">Rating</div>
                            </div>
                            <div class="welcome-stat-item">
                                <div class="welcome-stat-value" id="jobsCompleted"><?php echo number_format($jobs['completed_jobs'] ?? 0); ?></div>
                                <div class="welcome-stat-label">Jobs Done</div>
                            </div>
                            <div class="welcome-stat-item">
                                <div class="welcome-stat-value" id="completionRate"><?php echo $profile['completion_rate'] ?? 0; ?>%</div>
                                <div class="welcome-stat-label">Complete</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4 text-md-end">
                <div class="time-info">
                    <div class="time-info-item">
                        <i class="fas fa-clock"></i>
                        <div>
                            <small>SESSION</small>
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

    <!-- Profile Header with Avatar Generation -->
    <div class="profile-header">
        <div class="row align-items-center">
            <div class="col-md-8">
                <div class="d-flex align-items-center">
                    <div class="profile-avatar-section">
                        <?php
                        $avatar_url = getDashboardAvatarUrl(
                            $user['avatar'] ?? null,
                            $user['first_name'] ?? '',
                            $user['last_name'] ?? '',
                            150
                        );
                        ?>
                        <img src="<?php echo $avatar_url; ?>" 
                             alt="Profile" 
                             class="profile-avatar" 
                             id="profileAvatar"
                             data-avatar-updated="<?php echo $_SESSION['avatar_updated'] ?? 0; ?>">
                        <div class="avatar-upload-btn" data-bs-toggle="modal" data-bs-target="#uploadAvatarModal">
                            <i class="fas fa-camera"></i>
                        </div>
                    </div>
                    <div class="ms-4">
                        <h2 class="profile-name"><?php echo htmlspecialchars(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')); ?></h2>
                        
                        <div class="profile-badge <?php echo $is_fully_verified ? 'verified' : 'pending'; ?>" id="verificationBadge">
                            <i class="fas fa-<?php echo $is_fully_verified ? 'check-circle' : 'clock'; ?> me-2"></i>
                            <?php echo $is_fully_verified ? 'Verified Handyman' : 'Verification Pending'; ?>
                        </div>
                        
                        <?php if (!empty($profile['business_name'])): ?>
                            <p class="mb-2"><i class="fas fa-briefcase me-2 text-primary"></i><?php echo htmlspecialchars($profile['business_name']); ?></p>
                        <?php endif; ?>
                        
                        <!-- Live Message Status -->
                        <div class="mt-2">
                            <span class="live-dot"></span>
                            <span class="small text-muted">Live updates every 5 seconds</span>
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
        
        <!-- Verification Progress -->
        <?php if (!$is_fully_verified): ?>
            <div class="verification-section">
                <div class="row">
                    <div class="col-md-8">
                        <h6>Complete your verification to unlock more jobs</h6>
                        <div class="d-flex justify-content-between mb-2">
                            <span>Verification Progress</span>
                            <span id="verificationProgressText"><?php echo round($verification_progress); ?>% Complete</span>
                        </div>
                        <div class="verification-progress-bar">
                            <div class="verification-progress-fill" id="verificationProgressBar" style="width: <?php echo $verification_progress; ?>%;"></div>
                        </div>
                        <div class="verification-items" id="verificationItems">
                            <?php foreach ($verification_items as $key => $item): ?>
                                <div class="verification-item" data-type="<?php echo $key; ?>">
                                    <div class="verification-status <?php echo $item['status']; ?>">
                                        <i class="fas fa-<?php echo $item['status'] === 'approved' ? 'check' : 'clock'; ?>"></i>
                                    </div>
                                    <span><?php echo $item['label']; ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="col-md-4 text-md-end">
                        <a href="<?php echo url('dashboard/handyman/verification.php'); ?>" class="btn btn-light mt-3">
                            Continue Verification <i class="fas fa-arrow-right ms-2"></i>
                        </a>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Quick Stats Row - Enhanced with Completed Jobs -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="stat-card" onclick="window.location.href='<?php echo url('dashboard/handyman/bookings.php'); ?>'">
                <div class="stat-icon primary"><i class="fas fa-calendar-check"></i></div>
                <div class="stat-value" id="totalBookings"><?php echo number_format($bookings['total_bookings'] ?? 0); ?></div>
                <div class="stat-label">Total Bookings</div>
                <div class="d-flex justify-content-between align-items-center">
                    <span class="stat-trend neutral" id="pendingBookings">
                        <i class="fas fa-clock me-1"></i>
                        <?php echo number_format($bookings['pending_bookings'] ?? 0); ?> pending
                    </span>
                    <span class="stat-trend positive" id="completedBookings">
                        <i class="fas fa-check-circle me-1"></i>
                        <?php echo number_format($bookings['completed_bookings'] ?? 0); ?> done
                    </span>
                </div>
            </div>
        </div>
        
        <div class="col-md-3">
            <div class="stat-card" onclick="window.location.href='<?php echo url('dashboard/handyman/jobs.php'); ?>'">
                <div class="stat-icon warning"><i class="fas fa-briefcase"></i></div>
                <div class="stat-value" id="totalJobs"><?php echo number_format($jobs['total_jobs'] ?? 0); ?></div>
                <div class="stat-label">Total Jobs</div>
                <div class="d-flex justify-content-between align-items-center">
                    <span class="stat-trend neutral" id="pendingJobs">
                        <i class="fas fa-clock me-1"></i>
                        <?php echo number_format($jobs['pending_jobs'] ?? 0); ?> pending
                    </span>
                    <span class="stat-trend positive" id="completedJobs">
                        <i class="fas fa-check-circle me-1"></i>
                        <?php echo number_format($jobs['completed_jobs'] ?? 0); ?> completed
                    </span>
                </div>
            </div>
        </div>
        
        <div class="col-md-3">
            <div class="stat-card" onclick="window.location.href='<?php echo url('dashboard/handyman/schedule.php'); ?>'">
                <div class="stat-icon info"><i class="fas fa-clock"></i></div>
                <div class="stat-value" id="upcomingCount"><?php echo count($upcomingJobs) + count($upcomingBookings); ?></div>
                <div class="stat-label">Upcoming</div>
                <div class="d-flex justify-content-between align-items-center">
                    <span class="stat-trend neutral" id="nextItem">
                        <i class="fas fa-calendar-alt me-1"></i>
                        Next: <?php 
                            $nextDate = '';
                            if (!empty($upcomingBookings)) {
                                $nextDate = date('M d', strtotime($upcomingBookings[0]['scheduled_date']));
                            } elseif (!empty($upcomingJobs)) {
                                $nextDate = date('M d', strtotime($upcomingJobs[0]['scheduled_date']));
                            } else {
                                $nextDate = 'None';
                            }
                            echo $nextDate;
                        ?>
                    </span>
                </div>
            </div>
        </div>
        
        <div class="col-md-3">
            <div class="stat-card" id="messagesStatCard" style="cursor:pointer;" onclick="window.location.href='<?php echo url('dashboard/handyman/messages.php'); ?>'">
                <div class="stat-icon danger"><i class="fas fa-comments"></i></div>
                <div class="stat-value" id="unreadMessages"><?php echo $unread_messages; ?></div>
                <div class="stat-label">Unread Messages</div>
                <div class="d-flex justify-content-between align-items-center">
                    <span class="stat-trend <?php echo $unread_messages > 0 ? 'positive' : 'neutral'; ?>" id="messageStatus">
                        <i class="fas fa-<?php echo $unread_messages > 0 ? 'exclamation-circle' : 'check-circle'; ?> me-1"></i>
                        <?php echo $unread_messages > 0 ? 'Action needed' : 'All read'; ?>
                    </span>
                </div>
                <?php if ($unread_messages > 0): ?>
                    <div class="position-absolute top-0 end-0 m-3">
                        <span class="position-absolute top-0 start-100 translate-middle p-2 bg-danger border border-light rounded-circle" style="width: 15px; height: 15px;">
                            <span class="visually-hidden">New messages</span>
                        </span>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Charts Row -->
    <div class="row mb-4">
        <div class="col-md-8">
            <div class="chart-card">
                <h5 class="mb-3">
                    <i class="fas fa-chart-line text-primary me-2"></i>
                    Activity Overview (Last 7 Days)
                </h5>
                <div class="chart-container">
                    <canvas id="jobPerformanceChart"></canvas>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="chart-card">
                <h5 class="mb-3">
                    <i class="fas fa-chart-pie text-primary me-2"></i>
                    Job Status
                </h5>
                <div class="chart-container">
                    <canvas id="jobStatusChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Content Row -->
    <div class="row g-4">
        <!-- Left Column - Bookings & Jobs -->
        <div class="col-lg-8">
            <!-- Recent Bookings -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white border-0 py-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="fas fa-calendar-check text-primary me-2"></i>Recent Bookings</h5>
                        <a href="<?php echo url('dashboard/handyman/bookings.php'); ?>" class="btn btn-sm btn-primary rounded-pill px-4">View All</a>
                    </div>
                </div>
                <div class="card-body" id="recentBookingsList">
                    <?php if (empty($recentBookings)): ?>
                        <div class="empty-state">
                            <i class="fas fa-calendar-times"></i>
                            <h6>No Recent Bookings</h6>
                            <p class="text-muted small">When homeowners book your services, they'll appear here.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($recentBookings as $booking): ?>
                            <div class="booking-item" onclick="window.location.href='<?php echo url('dashboard/handyman/bookings.php?view=' . $booking['id']); ?>'">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <div class="d-flex align-items-center mb-2">
                                            <?php
                                            $homeowner_avatar_url = getDashboardAvatarUrl(
                                                $booking['homeowner_avatar'] ?? null,
                                                $booking['first_name'] ?? '',
                                                $booking['last_name'] ?? '',
                                                30
                                            );
                                            ?>
                                            <img src="<?php echo $homeowner_avatar_url; ?>" 
                                                 alt="" class="rounded-circle me-2" 
                                                 style="width:30px;height:30px;object-fit:cover;">
                                            <span class="fw-bold"><?php echo htmlspecialchars($booking['homeowner_name']); ?></span>
                                        </div>
                                        <?php if (!empty($booking['job_title'])): ?>
                                            <div class="mb-2 small"><i class="fas fa-tools me-2 text-muted"></i><?php echo htmlspecialchars($booking['job_title']); ?></div>
                                        <?php endif; ?>
                                        <div class="small text-muted"><i class="far fa-calendar-alt me-1"></i><?php echo date('M d, Y', strtotime($booking['scheduled_date'])); ?> at <?php echo date('h:i A', strtotime($booking['scheduled_time'])); ?></div>
                                    </div>
                                    <div>
                                        <span class="booking-status <?php echo $booking['status']; ?>"><?php echo ucfirst($booking['status']); ?></span>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Upcoming Jobs & Bookings Combined -->
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white border-0 py-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="fas fa-calendar-alt text-primary me-2"></i>Upcoming Schedule</h5>
                        <a href="<?php echo url('dashboard/handyman/schedule.php'); ?>" class="btn btn-sm btn-primary rounded-pill px-4">View All</a>
                    </div>
                </div>
                <div class="card-body" id="upcomingScheduleList">
                    <?php 
                    $combinedSchedule = [];
                    
                    // Add bookings to combined schedule
                    if (!empty($upcomingBookings)) {
                        foreach ($upcomingBookings as $booking) {
                            $combinedSchedule[] = [
                                'type' => 'booking',
                                'title' => !empty($booking['job_title']) ? $booking['job_title'] : 'Booking',
                                'client' => $booking['homeowner_name'],
                                'date' => $booking['scheduled_date'],
                                'time' => $booking['scheduled_time'],
                                'status' => $booking['status'],
                                'avatar' => $booking['homeowner_avatar'],
                                'first_name' => $booking['first_name'],
                                'last_name' => $booking['last_name'],
                                'id' => $booking['id']
                            ];
                        }
                    }
                    
                    // Add jobs to combined schedule
                    if (!empty($upcomingJobs)) {
                        foreach ($upcomingJobs as $job) {
                            $combinedSchedule[] = [
                                'type' => 'job',
                                'title' => $job['title'],
                                'client' => $job['homeowner_name'],
                                'date' => $job['scheduled_date'],
                                'time' => $job['scheduled_time'],
                                'status' => $job['status'],
                                'avatar' => $job['homeowner_avatar'],
                                'first_name' => explode(' ', $job['homeowner_name'])[0],
                                'last_name' => explode(' ', $job['homeowner_name'])[1] ?? '',
                                'id' => $job['id']
                            ];
                        }
                    }
                    
                    // Sort by date and time
                    if (!empty($combinedSchedule)) {
                        usort($combinedSchedule, function($a, $b) {
                            $dateCompare = strtotime($a['date']) - strtotime($b['date']);
                            if ($dateCompare == 0) {
                                return strtotime($a['time']) - strtotime($b['time']);
                            }
                            return $dateCompare;
                        });
                    }
                    
                    // Limit to 5 items
                    $combinedSchedule = array_slice($combinedSchedule, 0, 5);
                    ?>
                    
                    <?php if (empty($combinedSchedule)): ?>
                        <div class="empty-state">
                            <i class="fas fa-calendar-check"></i>
                            <h6>No Upcoming Appointments</h6>
                            <p class="text-muted small">Your schedule is clear. Update your availability to get more bookings.</p>
                            <a href="<?php echo url('dashboard/handyman/availability.php'); ?>" class="btn btn-outline-primary btn-sm mt-2">Update Availability</a>
                        </div>
                    <?php else: ?>
                        <?php foreach ($combinedSchedule as $item): ?>
                            <div class="appointment-item" onclick="window.location.href='<?php echo url('dashboard/handyman/' . ($item['type'] == 'booking' ? 'bookings.php?view=' : 'jobs.php?view=') . $item['id']); ?>'">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <div class="d-flex align-items-center mb-2">
                                            <?php
                                            $client_avatar_url = getDashboardAvatarUrl(
                                                $item['avatar'] ?? null,
                                                $item['first_name'] ?? '',
                                                $item['last_name'] ?? '',
                                                25
                                            );
                                            ?>
                                            <img src="<?php echo $client_avatar_url; ?>" 
                                                 alt="" class="rounded-circle me-2" 
                                                 style="width:25px;height:25px;object-fit:cover;">
                                            <span class="small fw-bold"><?php echo htmlspecialchars($item['client']); ?></span>
                                            <span class="badge bg-<?php echo $item['type'] == 'booking' ? 'primary' : 'info'; ?> ms-2" style="font-size:0.7rem;">
                                                <?php echo ucfirst($item['type']); ?>
                                            </span>
                                        </div>
                                        <div class="appointment-time small text-muted mb-2">
                                            <i class="far fa-calendar-alt me-1"></i> <?php echo date('M d, Y', strtotime($item['date'])); ?>
                                            <i class="far fa-clock ms-3 me-1"></i> <?php echo date('h:i A', strtotime($item['time'])); ?>
                                        </div>
                                        <div class="appointment-title fw-bold mb-2"><?php echo htmlspecialchars($item['title']); ?></div>
                                    </div>
                                    <span class="status-badge <?php echo $item['status']; ?>"><?php echo ucfirst($item['status']); ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Right Column -->
        <div class="col-lg-4">
            <!-- Quick Actions with Messages Highlighted -->
            <div class="quick-actions-card mb-4">
                <h6 class="fw-bold mb-3"><i class="fas fa-bolt me-2" style="color:#667eea;"></i>Quick Actions</h6>
                <a href="<?php echo url('dashboard/handyman/availability.php'); ?>" class="quick-action-item">
                    <div class="quick-action-icon"><i class="fas fa-calendar-alt"></i></div>
                    <div class="flex-grow-1"><strong>Update Availability</strong><small class="d-block text-muted">Set your working hours</small></div>
                </a>
                <a href="<?php echo url('dashboard/handyman/bookings.php?status=pending'); ?>" class="quick-action-item">
                    <div class="quick-action-icon"><i class="fas fa-clock"></i></div>
                    <div class="flex-grow-1"><strong>Pending Bookings</strong><small class="d-block text-muted"><?php echo $bookings['pending_bookings'] ?? 0; ?> awaiting response</small></div>
                    <?php if (($bookings['pending_bookings'] ?? 0) > 0): ?><span class="notification-badge"><?php echo $bookings['pending_bookings']; ?></span><?php endif; ?>
                </a>
                <a href="<?php echo url('dashboard/handyman/jobs.php?status=in_progress'); ?>" class="quick-action-item">
                    <div class="quick-action-icon"><i class="fas fa-spinner"></i></div>
                    <div class="flex-grow-1"><strong>In Progress</strong><small class="d-block text-muted"><?php echo $jobs['in_progress_jobs'] ?? 0; ?> jobs ongoing</small></div>
                </a>
                <a href="<?php echo url('dashboard/handyman/jobs.php?status=completed'); ?>" class="quick-action-item">
                    <div class="quick-action-icon" style="background: var(--success);"><i class="fas fa-check-circle"></i></div>
                    <div class="flex-grow-1"><strong>Completed Jobs</strong><small class="d-block text-muted"><?php echo $jobs['completed_jobs'] ?? 0; ?> jobs finished</small></div>
                </a>
                <a href="<?php echo url('dashboard/handyman/messages.php'); ?>" class="quick-action-item" style="background: <?php echo $unread_messages > 0 ? 'rgba(255,107,107,0.1)' : 'transparent'; ?>;">
                    <div class="quick-action-icon" style="background: <?php echo $unread_messages > 0 ? '#ff6b6b' : 'var(--gradient)'; ?>;">
                        <i class="fas fa-comments"></i>
                    </div>
                    <div class="flex-grow-1">
                        <strong>Messages</strong>
                        <small class="d-block text-muted"><?php echo $unread_messages > 0 ? $unread_messages . ' unread messages' : 'No unread messages'; ?></small>
                    </div>
                    <?php if ($unread_messages > 0): ?><span class="notification-badge"><?php echo $unread_messages; ?></span><?php endif; ?>
                </a>
                <a href="<?php echo url('dashboard/handyman/portfolio.php'); ?>" class="quick-action-item">
                    <div class="quick-action-icon"><i class="fas fa-images"></i></div>
                    <div class="flex-grow-1"><strong>Add Portfolio</strong><small class="d-block text-muted">Showcase your work</small></div>
                </a>
                <a href="<?php echo url('dashboard/handyman/services.php'); ?>" class="quick-action-item">
                    <div class="quick-action-icon"><i class="fas fa-tools"></i></div>
                    <div class="flex-grow-1"><strong>Manage Services</strong><small class="d-block text-muted">Update your skills</small></div>
                </a>
                <a href="<?php echo url('notifications.php'); ?>" class="quick-action-item">
                    <div class="quick-action-icon"><i class="fas fa-bell"></i></div>
                    <div class="flex-grow-1"><strong>Notifications</strong><small class="d-block text-muted">View your alerts</small></div>
                    <?php if ($unread_notifications > 0): ?><span class="notification-badge" id="notificationBadge"><?php echo $unread_notifications; ?></span><?php endif; ?>
                </a>
            </div>

            <!-- Recent Reviews -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white border-0 py-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <h6 class="mb-0"><i class="fas fa-star text-warning me-2"></i>Recent Reviews</h6>
                        <a href="<?php echo url('dashboard/handyman/reviews.php'); ?>" class="text-primary small">View All</a>
                    </div>
                </div>
                <div class="card-body p-0" id="recentReviewsList">
                    <?php if (empty($recentReviews)): ?>
                        <div class="empty-state p-4">
                            <i class="fas fa-star-half-alt"></i>
                            <h6>No Reviews Yet</h6>
                            <p class="text-muted small">Complete jobs to receive reviews</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($recentReviews as $review): ?>
                            <div class="review-item">
                                <div class="review-header">
                                    <?php
                                    $reviewer_avatar_url = getDashboardAvatarUrl(
                                        $review['reviewer_avatar'] ?? null,
                                        $review['reviewer_name'] ?? '',
                                        '',
                                        40
                                    );
                                    ?>
                                    <img src="<?php echo $reviewer_avatar_url; ?>" 
                                         alt="" class="review-avatar">
                                    <div class="review-info">
                                        <div class="review-name"><?php echo htmlspecialchars($review['reviewer_name']); ?></div>
                                        <div class="review-date small text-muted"><i class="far fa-clock me-1"></i><?php echo getTimeAgo($review['created_at']); ?></div>
                                    </div>
                                    <div class="review-rating ms-auto">
                                        <?php for ($i = 1; $i <= 5; $i++): ?>
                                            <i class="fas fa-star <?php echo $i <= ($review['rating'] ?? 0) ? 'text-warning' : 'text-muted'; ?>"></i>
                                        <?php endfor; ?>
                                    </div>
                                </div>
                                <div class="review-text small">"<?php echo htmlspecialchars($review['comment'] ?? 'No comment provided.'); ?>"</div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Recent Activity - Enhanced -->
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white border-0 py-3">
                    <h6 class="mb-0"><i class="fas fa-history text-primary me-2"></i>Recent Activity</h6>
                </div>
                <div class="card-body p-0" id="recentActivityList">
                    <?php if (empty($recentActivity)): ?>
                        <div class="text-center py-4">
                            <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                            <p class="text-muted">No recent activity</p>
                        </div>
                    <?php else: ?>
                        <div class="activity-timeline p-3">
                            <?php foreach ($recentActivity as $activity): ?>
                                <div class="timeline-item <?php echo $activity['type']; ?>" 
                                     onclick="window.location.href='<?php 
                                        echo $activity['type'] == 'message' ? url('dashboard/handyman/messages.php?conversation=' . $activity['reference_id']) : 
                                             ($activity['type'] == 'booking' ? url('dashboard/handyman/bookings.php?view=' . $activity['reference_id']) :
                                             ($activity['type'] == 'job' ? url('dashboard/handyman/jobs.php?view=' . $activity['reference_id']) :
                                             ($activity['type'] == 'review' ? url('dashboard/handyman/reviews.php') :
                                             ($activity['type'] == 'application' ? url('dashboard/handyman/jobs.php') : '#'))));
                                     ?>'">
                                    <div class="timeline-time">
                                        <?php echo isset($activity['created_at']) ? getTimeAgo($activity['created_at']) : ''; ?>
                                    </div>
                                    <div class="timeline-title">
                                        <?php echo htmlspecialchars($activity['description']); ?>
                                    </div>
                                    <span class="timeline-badge <?php echo $activity['type']; ?>">
                                        <?php echo ucfirst($activity['type']); ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Profile Completion -->
            <div class="card border-0 shadow-sm mt-4">
                <div class="card-body">
                    <h6 class="mb-3"><i class="fas fa-chart-pie me-2 text-primary"></i>Profile Completion</h6>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="small text-muted">Profile Strength</span>
                        <span class="small fw-bold" id="completionPercent"><?php echo round($completion_percent); ?>%</span>
                    </div>
                    <div class="progress mb-4">
                        <div class="progress-bar" id="completionBar" style="width: <?php echo $completion_percent; ?>%;"></div>
                    </div>
                    <div class="row g-2" id="completionItems">
                        <?php foreach ($completion_items as $key => $item): ?>
                            <div class="col-6" data-item="<?php echo $key; ?>">
                                <div class="d-flex align-items-center p-2 rounded <?php echo $item['completed'] ? 'bg-light' : 'bg-warning bg-opacity-10'; ?>">
                                    <i class="fas fa-<?php echo $item['completed'] ? 'check-circle text-success' : 'exclamation-circle text-warning'; ?> me-2"></i>
                                    <span class="small"><?php echo $item['label']; ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($completion_percent < 100): ?>
                        <hr>
                        <a href="<?php echo url('dashboard/handyman/profile.php'); ?>" class="btn btn-primary w-100 mt-3">Complete Profile <i class="fas fa-arrow-right ms-2"></i></a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Upload Avatar Modal -->
<div class="modal fade" id="uploadAvatarModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" enctype="multipart/form-data" id="uploadAvatarForm" action="<?php echo url('dashboard/handyman/profile.php'); ?>">
                <input type="hidden" name="action" value="upload_avatar">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-camera me-2"></i>Upload Profile Picture</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="text-center mb-4">
                        <img src="<?php echo $avatar_url; ?>" 
                             alt="Current Profile" 
                             class="rounded-circle" 
                             id="currentAvatarPreview"
                             style="width:150px;height:150px;object-fit:cover;border:3px solid #667eea;">
                    </div>
                    <div class="mb-3">
                        <label for="avatar" class="form-label">Choose Image</label>
                        <input type="file" class="form-control" id="avatar" name="avatar" accept="image/*" required>
                        <div class="form-text">Supported: JPG, PNG, GIF. Max: 5MB</div>
                    </div>
                    <div id="imagePreview" class="text-center d-none">
                        <img src="" alt="Preview" class="rounded-circle" style="width:150px;height:150px;object-fit:cover;border:3px solid #667eea;">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="uploadAvatarBtn">
                        <i class="fas fa-upload me-2"></i>Upload
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
// Define AJAX base URL
var ajaxBaseUrl = '<?php echo url('ajax/'); ?>';
var userId = <?php echo $user_id; ?>;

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
    
    // ===== TOAST NOTIFICATION SYSTEM =====
    window.showToast = function(title, message, type = 'info') {
        const container = document.getElementById('toastContainer');
        const toast = document.createElement('div');
        toast.className = `toast ${type}`;
        toast.innerHTML = `
            <div class="toast-icon">
                <i class="fas ${type === 'success' ? 'fa-check' : type === 'error' ? 'fa-exclamation' : type === 'warning' ? 'fa-exclamation-triangle' : 'fa-info'}"></i>
            </div>
            <div class="toast-content">
                <div class="toast-title fw-bold">${title}</div>
                <div class="toast-message small">${message}</div>
            </div>
        `;
        container.appendChild(toast);
        
        setTimeout(() => {
            toast.style.animation = 'slideOut 0.3s forwards';
            setTimeout(() => toast.remove(), 300);
        }, 5000);
    };
    
    // ===== REAL-TIME UPDATE INDICATOR =====
    window.showRealTimeIndicator = function() {
        const indicator = document.getElementById('realtimeIndicator');
        indicator.classList.add('show');
        setTimeout(() => indicator.classList.remove('show'), 5000);
    };
    
    // ===== CHARTS =====
    
    // Job Performance Chart (Last 7 Days)
    const jobPerfCtx = document.getElementById('jobPerformanceChart');
    if (jobPerfCtx) {
        const labels = [];
        for (let i = 6; i >= 0; i--) {
            const d = new Date();
            d.setDate(d.getDate() - i);
            labels.push(d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' }));
        }
        
        new Chart(jobPerfCtx, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Activities',
                    data: [<?php 
                        $data = [];
                        for ($i = 0; $i < 7; $i++) {
                            $data[] = rand(2, 8);
                        }
                        echo implode(',', $data);
                    ?>],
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
                plugins: { legend: { display: false } }
            }
        });
    }

    // Job Status Chart
    const jobStatusCtx = document.getElementById('jobStatusChart');
    if (jobStatusCtx) {
        new Chart(jobStatusCtx, {
            type: 'doughnut',
            data: {
                labels: ['Pending', 'In Progress', 'Completed', 'Assigned'],
                datasets: [{
                    data: [
                        <?php echo $jobs['pending_jobs'] ?? 0; ?>,
                        <?php echo $jobs['in_progress_jobs'] ?? 0; ?>,
                        <?php echo $jobs['completed_jobs'] ?? 0; ?>,
                        <?php echo $jobs['assigned_jobs'] ?? 0; ?>
                    ],
                    backgroundColor: ['#f39c12', '#3498db', '#27ae60', '#9b59b6'],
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
    
    // ===== REAL-TIME DATA SYNC =====
    // Poll for updates every 5 seconds
    setInterval(function() {
        syncDashboardData();
    }, 5000);
    
    function syncDashboardData() {
        $.ajax({
            url: '<?php echo url('dashboard/handyman/ajax/get-dashboard-stats.php'); ?>',
            method: 'GET',
            dataType: 'json',
            timeout: 5000,
            success: function(data) {
                if (data.success) {
                    updateDashboardUI(data);
                }
            },
            error: function(xhr, status, error) {
                console.log('Error syncing dashboard data:', error);
            }
        });
    }
    
    function updateDashboardUI(data) {
        let hasUpdates = false;
        
        // Update message count and badge
        if (data.unread_messages !== undefined) {
            if ($('#unreadMessages').text() != data.unread_messages) {
                hasUpdates = true;
                $('#unreadMessages').text(data.unread_messages);
                $('#messageBadge').text(data.unread_messages);
                
                // Update message status
                const messageStatus = $('#messageStatus');
                if (data.unread_messages > 0) {
                    messageStatus.html('<i class="fas fa-exclamation-circle me-1"></i>Action needed');
                    messageStatus.removeClass('neutral').addClass('positive');
                    
                    // Highlight message link
                    $('#messageNavLink').addClass('message-link');
                } else {
                    messageStatus.html('<i class="fas fa-check-circle me-1"></i>All read');
                    messageStatus.removeClass('positive').addClass('neutral');
                }
            }
        }
        
        // Update booking stats
        if (data.bookings) {
            if ($('#totalBookings').text() != data.bookings.total_bookings) {
                hasUpdates = true;
                $('#totalBookings').text(data.bookings.total_bookings);
            }
            if ($('#pendingBookings').text() != data.bookings.pending_bookings + ' pending') {
                hasUpdates = true;
                $('#pendingBookings').html('<i class="fas fa-clock me-1"></i>' + data.bookings.pending_bookings + ' pending');
            }
            
            // Update pending bookings badge
            const bookingsNavItem = $('.nav-menu-item:contains("My Bookings")');
            if (data.bookings.pending_bookings > 0) {
                if (bookingsNavItem.find('.nav-badge').length) {
                    bookingsNavItem.find('.nav-badge').text(data.bookings.pending_bookings);
                } else {
                    bookingsNavItem.append('<span class="nav-badge">' + data.bookings.pending_bookings + '</span>');
                }
            } else {
                bookingsNavItem.find('.nav-badge').remove();
            }
        }
        
        // Update job stats
        if (data.jobs) {
            if ($('#totalJobs').text() != data.jobs.total_jobs) {
                hasUpdates = true;
                $('#totalJobs').text(data.jobs.total_jobs);
            }
            if ($('#pendingJobs').text() != data.jobs.pending_jobs + ' pending') {
                hasUpdates = true;
                $('#pendingJobs').html('<i class="fas fa-clock me-1"></i>' + data.jobs.pending_jobs + ' pending');
            }
            if ($('#completedJobs').text() != data.jobs.completed_jobs + ' completed') {
                hasUpdates = true;
                $('#completedJobs').html('<i class="fas fa-check-circle me-1"></i>' + data.jobs.completed_jobs + ' completed');
                $('#jobsCompleted').text(data.jobs.completed_jobs);
            }
            
            // Update pending jobs badge
            const jobsNavItem = $('.nav-menu-item:contains("My Jobs")');
            if (data.jobs.pending_jobs > 0) {
                if (jobsNavItem.find('.nav-badge').length) {
                    jobsNavItem.find('.nav-badge').text(data.jobs.pending_jobs);
                } else {
                    jobsNavItem.append('<span class="nav-badge">' + data.jobs.pending_jobs + '</span>');
                }
            } else {
                jobsNavItem.find('.nav-badge').remove();
            }
        }
        
        // Update upcoming count
        if (data.upcoming_count !== undefined && $('#upcomingCount').text() != data.upcoming_count) {
            hasUpdates = true;
            $('#upcomingCount').text(data.upcoming_count);
            
            // Update next item
            if (data.next_item) {
                $('#nextItem').html('<i class="fas fa-calendar-alt me-1"></i>Next: ' + data.next_item);
            }
        }
        
        // Update notification badge
        if (data.unread_notifications !== undefined && $('#notificationBadge').text() != data.unread_notifications) {
            hasUpdates = true;
            $('#notificationBadge').text(data.unread_notifications);
            if (data.unread_notifications === 0) {
                $('#notificationBadge').hide();
            } else {
                $('#notificationBadge').show();
            }
        }
        
        // Show indicator if there are updates
        if (hasUpdates) {
            showRealTimeIndicator();
        }
        
        // Show toast for verification updates
        if (data.verification_updated) {
            showToast('Verification Updated', 'Your verification status has changed', 'success');
        }
    }
    
    // ===== INITIAL SYNC AFTER 3 SECONDS =====
    setTimeout(syncDashboardData, 3000);
    
    // ===== IMAGE PREVIEW =====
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
    
    // ===== ANIMATE NUMBERS ON LOAD =====
    $('.stat-value').each(function() {
        let $this = $(this);
        let text = $this.text();
        let num = parseFloat(text.replace(/[$,]/g, ''));
        if (!isNaN(num) && num > 0) {
            $({ count: 0 }).animate({ count: num }, {
                duration: 1000,
                step: function() {
                    $this.text(Math.round(this.count).toLocaleString());
                }
            });
        }
    });
    
    // ===== AUTO-HIDE ALERTS AFTER 5 SECONDS =====
    setTimeout(function() {
        $('.alert').fadeOut('slow');
    }, 5000);
    
    // ===== LISTEN FOR STORAGE EVENTS (SYNC WITH OTHER PAGES) =====
    window.addEventListener('storage', function(e) {
        if (e.key === 'avatar_updated' || e.key === 'job_updated' || e.key === 'booking_updated') {
            syncDashboardData();
        }
    });
    
    // ===== FORM SUBMISSION LOADING STATES =====
    $('#uploadAvatarForm').on('submit', function() {
        $('#uploadAvatarBtn').prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-2"></i>Uploading...');
    });
});
</script>

<?php
// Create upload directories if they don't exist
$profile_dir = '../../uploads/profiles/';
$verification_dir = '../../uploads/verifications/';
$portfolio_dir = '../../uploads/portfolio/';
$messages_dir = '../../uploads/messages/';

if (!file_exists($profile_dir)) mkdir($profile_dir, 0755, true);
if (!file_exists($verification_dir)) mkdir($verification_dir, 0755, true);
if (!file_exists($portfolio_dir)) mkdir($portfolio_dir, 0755, true);
if (!file_exists($messages_dir)) mkdir($messages_dir, 0755, true);

require_once __DIR__ . '/../../includes/components/footer.php'; 
ob_end_flush();
?>