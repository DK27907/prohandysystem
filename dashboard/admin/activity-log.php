<?php
// dashboard/admin/activity-log.php
ob_start();
define('PAGE_TITLE', 'Activity Log');

require_once __DIR__ . '/../../includes/config/constants.php';
require_once __DIR__ . '/../../includes/config/database.php';
require_once __DIR__ . '/../../includes/config/session.php';
require_once __DIR__ . '/../../includes/functions/admin_functions.php';

requireLogin();
if (!isAdmin()) {
    header('Location: ' . SITE_URL . 'index.php');
    exit();
}

global $pdo;
$base_url = '/handyman_platform';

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

// FIXED: Improved getTimeAgo function with null handling
if (!function_exists('getTimeAgo')) {
    function getTimeAgo($timestamp) {
        if (empty($timestamp) || $timestamp == '0000-00-00 00:00:00') return 'Unknown';
        
        $time_ago = strtotime($timestamp);
        if ($time_ago === false || $time_ago <= 0) return 'Invalid date';
        
        $current_time = time();
        $diff = $current_time - $time_ago;
        
        if ($diff < 60) return 'Just now';
        if ($diff < 3600) return floor($diff / 60) . ' minutes ago';
        if ($diff < 86400) return floor($diff / 3600) . ' hours ago';
        if ($diff < 604800) return floor($diff / 86400) . ' days ago';
        return date('M d, Y', $time_ago);
    }
}

// Set login time if not set
if (!isset($_SESSION['login_time'])) {
    $_SESSION['login_time'] = time();
}
$greeting = getTimeBasedGreeting();
$time_logged_in = formatTimeLoggedIn($_SESSION['login_time']);

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$per_page = 50;
$offset = ($page - 1) * $per_page;

// Filters
$user_id = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
$action_filter = isset($_GET['action']) ? $_GET['action'] : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';

// Build parameters array for filters
$params = [];

// Get activities from multiple sources (same as dashboard)
$sql = "
    (SELECT 
        'user' as source,
        u.id as item_id,
        CONCAT(u.first_name, ' ', u.last_name) as title,
        CONCAT('New ', u.user_type, ' registered') as description,
        u.created_at as activity_date,
        u.user_type,
        NULL as document_type,
        NULL as status,
        u.first_name,
        u.last_name,
        u.email,
        u.avatar
    FROM users u
    WHERE 1=1
    " . ($user_id > 0 ? " AND u.id = :user_id" : "") . "
    " . (!empty($date_from) ? " AND DATE(u.created_at) >= :date_from" : "") . "
    " . (!empty($date_to) ? " AND DATE(u.created_at) <= :date_to" : "") . ")
    
    UNION ALL
    
    (SELECT 
        'document' as source,
        hd.id as item_id,
        CONCAT(u.first_name, ' ', u.last_name) as title,
        CONCAT('Uploaded ', REPLACE(hd.document_type, '_', ' ')) as description,
        hd.submitted_at as activity_date,
        u.user_type,
        hd.document_type,
        hd.status,
        u.first_name,
        u.last_name,
        u.email,
        u.avatar
    FROM handyman_documents hd
    JOIN users u ON hd.handyman_id = u.id
    WHERE 1=1
    " . ($user_id > 0 ? " AND u.id = :user_id" : "") . "
    " . (!empty($date_from) ? " AND DATE(hd.submitted_at) >= :date_from" : "") . "
    " . (!empty($date_to) ? " AND DATE(hd.submitted_at) <= :date_to" : "") . ")
    
    UNION ALL
    
    (SELECT 
        'job' as source,
        j.id as item_id,
        j.title as title,
        CONCAT('Job ', j.status, ': ', j.title) as description,
        j.updated_at as activity_date,
        'job' as user_type,
        NULL as document_type,
        j.status,
        NULL as first_name,
        NULL as last_name,
        NULL as email,
        NULL as avatar
    FROM jobs j
    WHERE 1=1
    " . ($user_id > 0 ? " AND j.homeowner_id = :user_id" : "") . "
    " . (!empty($date_from) ? " AND DATE(j.updated_at) >= :date_from" : "") . "
    " . (!empty($date_to) ? " AND DATE(j.updated_at) <= :date_to" : "") . ")
    
    ORDER BY activity_date DESC
";

// Add pagination
$sql .= " LIMIT " . $per_page . " OFFSET " . $offset;

// Prepare and execute the main query
$stmt = $pdo->prepare($sql);

// Bind parameters
if ($user_id > 0) {
    $stmt->bindValue(':user_id', $user_id, PDO::PARAM_INT);
}
if (!empty($date_from)) {
    $stmt->bindValue(':date_from', $date_from);
}
if (!empty($date_to)) {
    $stmt->bindValue(':date_to', $date_to);
}

$stmt->execute();
$activities_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Format activities for display
$activities = [];
foreach ($activities_data as $activity) {
    // Create a unique ID for each activity
    $activity_id = abs(crc32($activity['source'] . '_' . $activity['item_id'] . '_' . ($activity['activity_date'] ?? time())));
    
    $activities[] = [
        'id' => $activity_id,
        'source' => $activity['source'],
        'action' => $activity['source'] == 'user' ? 'user_registered' : 
                   ($activity['source'] == 'document' ? 'document_uploaded' : 'job_' . ($activity['status'] ?? 'unknown')),
        'description' => $activity['description'] ?? '',
        'details' => $activity['description'] ?? '',
        'created_at' => $activity['activity_date'] ?? null,
        'first_name' => $activity['first_name'] ?? 'System',
        'last_name' => $activity['last_name'] ?? '',
        'email' => $activity['email'] ?? '',
        'avatar' => $activity['avatar'] ?? null,
        'user_agent' => null,
        'ip_address' => null
    ];
}

// Get total count for pagination
$count_sql = "SELECT COUNT(*) as total FROM (
    SELECT id FROM users WHERE 1=1
    " . ($user_id > 0 ? " AND id = " . $user_id : "") . "
    " . (!empty($date_from) ? " AND DATE(created_at) >= '" . $date_from . "'" : "") . "
    " . (!empty($date_to) ? " AND DATE(created_at) <= '" . $date_to . "'" : "") . "
    UNION ALL
    SELECT id FROM handyman_documents WHERE 1=1
    " . ($user_id > 0 ? " AND handyman_id = " . $user_id : "") . "
    " . (!empty($date_from) ? " AND DATE(submitted_at) >= '" . $date_from . "'" : "") . "
    " . (!empty($date_to) ? " AND DATE(submitted_at) <= '" . $date_to . "'" : "") . "
    UNION ALL
    SELECT id FROM jobs WHERE 1=1
    " . ($user_id > 0 ? " AND homeowner_id = " . $user_id : "") . "
    " . (!empty($date_from) ? " AND DATE(updated_at) >= '" . $date_from . "'" : "") . "
    " . (!empty($date_to) ? " AND DATE(updated_at) <= '" . $date_to . "'" : "") . "
) as combined";

$stmt = $pdo->query($count_sql);
$total = $stmt->fetchColumn();
$total_pages = ceil($total / $per_page);

// Get unique actions for filter (from the combined sources)
$actions = [
    'user_registered' => 'User Registered',
    'document_uploaded' => 'Document Uploaded',
    'job_pending' => 'Job Pending',
    'job_in_progress' => 'Job In Progress',
    'job_completed' => 'Job Completed',
    'job_cancelled' => 'Job Cancelled'
];

// Get users for filter
$users = $pdo->query("SELECT id, first_name, last_name, email, avatar FROM users WHERE deleted_at IS NULL ORDER BY first_name")->fetchAll(PDO::FETCH_ASSOC);

// Get stats for the header
$total_users = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$total_docs = $pdo->query("SELECT COUNT(*) FROM handyman_documents")->fetchColumn();
$total_jobs = $pdo->query("SELECT COUNT(*) FROM jobs")->fetchColumn();
$total_activities = $total_users + $total_docs + $total_jobs;

$today_users = $pdo->query("SELECT COUNT(*) FROM users WHERE DATE(created_at) = CURDATE()")->fetchColumn();
$today_docs = $pdo->query("SELECT COUNT(*) FROM handyman_documents WHERE DATE(submitted_at) = CURDATE()")->fetchColumn();
$today_jobs = $pdo->query("SELECT COUNT(*) FROM jobs WHERE DATE(updated_at) = CURDATE()")->fetchColumn();
$today_activities = $today_users + $today_docs + $today_jobs;

// FIXED: Changed from 'user_id' to 'id' since that's the primary key column name
$unique_users_today = $pdo->query("SELECT COUNT(DISTINCT id) FROM users WHERE DATE(last_login) = CURDATE()")->fetchColumn();

// Get AJAX base URL for JavaScript
$ajax_base_url = $base_url . '/dashboard/admin/ajax/';

// Set last activity ID for real-time sync
$last_activity_id = !empty($activities) ? $activities[0]['id'] : 0;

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

.welcome-subtext {
    font-size: 1.1rem;
    opacity: 0.9;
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

/* Filter Section */
.filter-section {
    background: white;
    border-radius: 15px;
    padding: 20px;
    margin-bottom: 30px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.08);
}

.filter-section .form-control,
.filter-section .form-select {
    border-radius: var(--radius-lg);
    border: 2px solid #e2e8f0;
    padding: 12px 15px;
    transition: all 0.3s;
}

.filter-section .form-control:focus,
.filter-section .form-select:focus {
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

/* Activity Table - Enhanced for better visibility */
.activity-table {
    background: white;
    border-radius: 15px;
    overflow: hidden;
    box-shadow: 0 5px 15px rgba(0,0,0,0.08);
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
}

.activity-table th {
    background: var(--gradient);
    color: white;
    font-weight: 600;
    padding: 15px;
    font-size: 0.95rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    position: sticky;
    top: 0;
    z-index: 10;
}

.activity-table td {
    padding: 15px;
    vertical-align: middle;
    border-bottom: 1px solid #e2e8f0;
    word-break: break-word;
}

.activity-table tr {
    transition: all 0.3s ease;
}

.activity-table tr:hover {
    background: #f8f9fa;
    transform: scale(1.01);
    box-shadow: var(--shadow-md);
}

/* Column width adjustments */
.activity-table th:nth-child(1) { width: 15%; } /* Time */
.activity-table th:nth-child(2) { width: 25%; } /* User */
.activity-table th:nth-child(3) { width: 15%; } /* Action */
.activity-table th:nth-child(4) { width: 35%; } /* Details */
.activity-table th:nth-child(5) { width: 10%; } /* IP Address */

/* Time column styling */
.activity-time {
    display: flex;
    flex-direction: column;
}

.activity-date {
    font-weight: 700;
    color: var(--dark);
    font-size: 0.95rem;
}

.activity-time-ago {
    font-size: 0.8rem;
    color: #718096;
    margin-top: 4px;
}

/* User info styling */
.user-info {
    display: flex;
    align-items: center;
    gap: 12px;
}

.user-avatar {
    width: 45px;
    height: 45px;
    border-radius: 50%;
    background: var(--gradient);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-weight: 600;
    font-size: 16px;
    box-shadow: var(--shadow-sm);
    flex-shrink: 0;
}

.user-avatar img {
    width: 100%;
    height: 100%;
    border-radius: 50%;
    object-fit: cover;
}

.user-details {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.user-name {
    font-weight: 700;
    color: var(--dark);
    font-size: 0.95rem;
    margin-bottom: 2px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.user-email {
    font-size: 0.8rem;
    color: #718096;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

/* Action Badges */
.action-badge {
    padding: 6px 15px;
    border-radius: 20px;
    font-size: 0.8rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    display: inline-block;
    white-space: nowrap;
}

.badge-login { background: #28a745; color: white; }
.badge-logout { background: #6c757d; color: white; }
.badge-create { background: #17a2b8; color: white; }
.badge-update { background: #ffc107; color: #212529; }
.badge-delete { background: #dc3545; color: white; }
.badge-view { background: #6610f2; color: white; }
.badge-success { background: #28a745; color: white; }
.badge-warning { background: #ffc107; color: #212529; }
.badge-secondary { background: #6c757d; color: white; }

/* Details column */
.details-text {
    font-size: 0.9rem;
    color: var(--dark);
    line-height: 1.5;
    max-width: 100%;
    overflow-wrap: break-word;
}

/* IP Address */
.ip-address {
    font-family: 'Courier New', monospace;
    font-size: 0.85rem;
    background: #f8f9fa;
    padding: 6px 10px;
    border-radius: 6px;
    display: inline-block;
    color: var(--dark);
    border: 1px solid #e2e8f0;
}

/* New row animation */
@keyframes highlight {
    0% { background-color: rgba(102, 126, 234, 0.3); }
    100% { background-color: transparent; }
}

.new-activity {
    animation: highlight 2s ease-out;
}

/* Pagination */
.pagination {
    margin-top: 20px;
    justify-content: center;
}

.page-link {
    border: none;
    padding: 12px 18px;
    margin: 0 5px;
    border-radius: var(--radius-lg);
    color: var(--primary);
    font-weight: 500;
    transition: all 0.3s;
    box-shadow: var(--shadow-sm);
}

.page-link:hover {
    background: var(--gradient);
    color: white;
    transform: translateY(-2px);
    box-shadow: var(--shadow-lg);
}

.page-item.active .page-link {
    background: var(--gradient);
    color: white;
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

.stat-value-mini {
    font-size: 2rem;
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

/* Real-time indicator */
.realtime-indicator {
    display: inline-flex;
    align-items: center;
    background: rgba(255,255,255,0.2);
    padding: 8px 15px;
    border-radius: var(--radius-full);
    font-size: 0.9rem;
}

.realtime-pulse {
    width: 10px;
    height: 10px;
    background: #27ae60;
    border-radius: 50%;
    margin-right: 8px;
    animation: pulse-green 2s infinite;
}

@keyframes pulse-green {
    0% { box-shadow: 0 0 0 0 rgba(39, 174, 96, 0.7); }
    70% { box-shadow: 0 0 0 10px rgba(39, 174, 96, 0); }
    100% { box-shadow: 0 0 0 0 rgba(39, 174, 96, 0); }
}

/* Empty State */
.empty-state {
    text-align: center;
    padding: 60px 20px;
    background: #f8f9fa;
    border-radius: var(--radius-xl);
}

.empty-state i {
    font-size: 4rem;
    color: #cbd5e0;
    margin-bottom: 20px;
}

.empty-state h4 {
    color: var(--dark);
    margin-bottom: 10px;
    font-weight: 600;
}

.empty-state p {
    color: #718096;
    margin-bottom: 20px;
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

/* Sync Badge */
.sync-badge {
    display: inline-flex;
    align-items: center;
    background: rgba(255,255,255,0.2);
    padding: 5px 12px;
    border-radius: var(--radius-full);
    font-size: 0.8rem;
    margin-left: 10px;
}

.sync-badge i {
    margin-right: 5px;
    font-size: 0.8rem;
}

.sync-badge.active {
    background: rgba(72, 187, 120, 0.2);
    color: #48bb78;
}

.sync-badge.error {
    background: rgba(245, 101, 101, 0.2);
    color: #f56565;
}

.sync-badge.warning {
    background: rgba(246, 173, 85, 0.2);
    color: #f6ad55;
}

/* Responsive */
@media (max-width: 1200px) {
    .activity-table th:nth-child(1) { width: 12%; }
    .activity-table th:nth-child(2) { width: 22%; }
    .activity-table th:nth-child(3) { width: 13%; }
    .activity-table th:nth-child(4) { width: 38%; }
    .activity-table th:nth-child(5) { width: 15%; }
}

@media (max-width: 992px) {
    .activity-table {
        display: block;
        overflow-x: auto;
        white-space: nowrap;
    }
    
    .activity-table th,
    .activity-table td {
        white-space: nowrap;
    }
    
    .user-info {
        min-width: 200px;
    }
}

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
    
    .filter-section .row {
        flex-direction: column;
    }
    
    .stat-card-mini {
        margin-bottom: 15px;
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
        <a href="<?php echo $base_url; ?>/dashboard/admin/activity-log.php" class="nav-menu-item active">
            <i class="fas fa-history me-2"></i>Activity Log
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
                        <p class="welcome-subtext">
                            Monitoring system activity in real-time
                            <span class="sync-badge" id="syncBadge">
                                <i class="fas fa-sync-alt" id="syncIcon"></i>
                                <span id="syncStatus">Connected</span>
                            </span>
                        </p>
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

    <!-- Stats Row -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="stat-card-mini">
                <div class="stat-value-mini" id="totalActivities"><?php echo number_format($total_activities); ?></div>
                <div class="stat-label-mini">Total Activities</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card-mini">
                <div class="stat-value-mini" id="todayActivities"><?php echo number_format($today_activities); ?></div>
                <div class="stat-label-mini">Today</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card-mini">
                <div class="stat-value-mini" id="uniqueUsers"><?php echo number_format($unique_users_today); ?></div>
                <div class="stat-label-mini">Active Users</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card-mini">
                <div class="stat-value-mini">
                    <span class="realtime-indicator">
                        <span class="realtime-pulse"></span>
                        <span id="realtimeStatus">Live</span>
                    </span>
                </div>
                <div class="stat-label-mini">Real-time Updates</div>
            </div>
        </div>
    </div>

    <!-- Filter Section -->
    <div class="filter-section">
        <form method="GET" id="filterForm" class="row g-3">
            <div class="col-md-3">
                <select name="user_id" class="form-select" id="userFilter">
                    <option value="">All Users</option>
                    <?php foreach ($users as $user): ?>
                        <option value="<?php echo $user['id']; ?>" <?php echo $user_id == $user['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <select name="action" class="form-select" id="actionFilter">
                    <option value="">All Actions</option>
                    <?php foreach ($actions as $action_value => $action_label): ?>
                        <option value="<?php echo $action_value; ?>" <?php echo $action_filter == $action_value ? 'selected' : ''; ?>>
                            <?php echo $action_label; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <input type="date" name="date_from" class="form-control" value="<?php echo $date_from; ?>" placeholder="From" id="dateFrom">
            </div>
            <div class="col-md-2">
                <input type="date" name="date_to" class="form-control" value="<?php echo $date_to; ?>" placeholder="To" id="dateTo">
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary w-100" id="applyFilterBtn">
                    <i class="fas fa-filter me-2"></i>Apply Filters
                </button>
            </div>
        </form>
        <div class="row mt-3">
            <div class="col-12">
                <button class="btn btn-outline-primary me-2" onclick="clearFilters()">
                    <i class="fas fa-times me-2"></i>Clear Filters
                </button>
                <button class="btn btn-outline-primary" onclick="refreshData()">
                    <i class="fas fa-sync-alt me-2"></i>Refresh Now
                </button>
            </div>
        </div>
    </div>

    <!-- Activity Table -->
    <div class="activity-table">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Time</th>
                    <th>User</th>
                    <th>Action</th>
                    <th>Details</th>
                    <th>IP Address</th>
                </tr>
            </thead>
            <tbody id="activityTableBody">
                <?php if (empty($activities)): ?>
                    <tr>
                        <td colspan="5" class="text-center py-5">
                            <div class="empty-state">
                                <i class="fas fa-inbox"></i>
                                <h4>No Activity Found</h4>
                                <p>Try adjusting your filters or check back later</p>
                                <button class="btn btn-primary" onclick="clearFilters()">
                                    <i class="fas fa-times me-2"></i>Clear Filters
                                </button>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($activities as $activity): 
                        // Format date safely
                        $formatted_date = 'Unknown';
                        $time_attr = '';
                        if (!empty($activity['created_at']) && $activity['created_at'] != '0000-00-00 00:00:00') {
                            $timestamp = strtotime($activity['created_at']);
                            if ($timestamp !== false && $timestamp > 0) {
                                $formatted_date = date('M d, Y', $timestamp);
                                $time_attr = $activity['created_at'];
                            }
                        }
                        
                        // Get user info safely
                        $first_name = $activity['first_name'] ?? 'System';
                        $last_name = $activity['last_name'] ?? '';
                        $full_name = trim($first_name . ' ' . $last_name);
                        if (empty($full_name)) $full_name = 'System';
                        
                        $email = $activity['email'] ?? 'system@handyman.com';
                        $avatar = $activity['avatar'] ?? '';
                        $details = $activity['details'] ?? '-';
                        $action = $activity['action'] ?? 'unknown';
                        
                        // Determine action class
                        $action_class = 'badge-secondary';
                        if (strpos($action, 'user') !== false) $action_class = 'badge-create';
                        elseif (strpos($action, 'document') !== false) $action_class = 'badge-update';
                        elseif (strpos($action, 'job') !== false) {
                            if (strpos($action, 'completed') !== false) $action_class = 'badge-success';
                            elseif (strpos($action, 'cancelled') !== false) $action_class = 'badge-delete';
                            else $action_class = 'badge-warning';
                        }
                        
                        $action_display = ucfirst(str_replace('_', ' ', $action));
                    ?>
                        <tr class="activity-row" data-id="<?php echo $activity['id']; ?>">
                            <td>
                                <div class="activity-time">
                                    <span class="activity-date"><?php echo $formatted_date; ?></span>
                                    <span class="activity-time-ago time-ago" data-time="<?php echo $time_attr; ?>">
                                        <?php echo getTimeAgo($activity['created_at']); ?>
                                    </span>
                                </div>
                            </td>
                            <td>
                                <div class="user-info">
                                    <?php if (!empty($avatar)): ?>
                                        <img src="<?php echo $base_url; ?>/uploads/avatars/<?php echo htmlspecialchars($avatar); ?>" 
                                             alt="" class="user-avatar">
                                    <?php else: ?>
                                        <div class="user-avatar">
                                            <?php 
                                            $first_initial = !empty($first_name) ? strtoupper(substr($first_name, 0, 1)) : 'S';
                                            $last_initial = !empty($last_name) ? strtoupper(substr($last_name, 0, 1)) : 'Y';
                                            echo $first_initial . $last_initial; 
                                            ?>
                                        </div>
                                    <?php endif; ?>
                                    <div class="user-details">
                                        <span class="user-name"><?php echo htmlspecialchars($full_name); ?></span>
                                        <span class="user-email"><?php echo htmlspecialchars($email); ?></span>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="action-badge <?php echo $action_class; ?>">
                                    <?php echo $action_display; ?>
                                </span>
                            </td>
                            <td>
                                <div class="details-text"><?php echo htmlspecialchars($details); ?></div>
                            </td>
                            <td>
                                <code class="ip-address">-</code>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Pagination -->
    <?php if ($total_pages > 1): ?>
        <nav>
            <ul class="pagination" id="pagination">
                <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                    <a class="page-link" href="?page=<?php echo $page-1; ?>&user_id=<?php echo $user_id; ?>&action=<?php echo urlencode($action_filter); ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>">
                        <i class="fas fa-chevron-left"></i>
                    </a>
                </li>
                
                <?php 
                $start = max(1, $page-2);
                $end = min($total_pages, $page+2);
                for ($i = $start; $i <= $end; $i++): 
                ?>
                    <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                        <a class="page-link" href="?page=<?php echo $i; ?>&user_id=<?php echo $user_id; ?>&action=<?php echo urlencode($action_filter); ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>">
                            <?php echo $i; ?>
                        </a>
                    </li>
                <?php endfor; ?>
                
                <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                    <a class="page-link" href="?page=<?php echo $page+1; ?>&user_id=<?php echo $user_id; ?>&action=<?php echo urlencode($action_filter); ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>">
                        <i class="fas fa-chevron-right"></i>
                    </a>
                </li>
            </ul>
        </nav>
    <?php endif; ?>
</div>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
<!-- jQuery -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<!-- Moment.js -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/moment.js/2.29.4/moment.min.js"></script>

<script>
// Define AJAX base URL
var ajaxBaseUrl = '<?php echo $ajax_base_url; ?>';
var currentPage = <?php echo $page; ?>;
var lastActivityId = <?php echo $last_activity_id; ?>;
var syncInterval;
var retryCount = 0;
var maxRetries = 3;

$(document).ready(function() {
    console.log('AJAX Base URL:', ajaxBaseUrl);
    console.log('Last Activity ID:', lastActivityId);
    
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
    
    // ===== REAL-TIME ACTIVITY UPDATES =====
    // Start sync
    startSync();
    
    // Update "time ago" text every minute
    setInterval(function() {
        $('.time-ago').each(function() {
            var time = $(this).data('time');
            if (time) {
                $(this).text(moment(time).fromNow());
            }
        });
    }, 60000);
    
    function startSync() {
        // Clear any existing interval
        if (syncInterval) {
            clearInterval(syncInterval);
        }
        
        // Check for new activities every 5 seconds
        syncInterval = setInterval(function() {
            checkNewActivities();
        }, 5000);
        
        // Do an immediate check
        setTimeout(checkNewActivities, 1000);
    }
    
    function checkNewActivities() {
        var filters = {
            last_id: lastActivityId,
            user_id: $('#userFilter').val() || '',
            action: $('#actionFilter').val() || '',
            date_from: $('#dateFrom').val() || '',
            date_to: $('#dateTo').val() || ''
        };
        
        $.ajax({
            url: ajaxBaseUrl + 'get-activities.php',
            method: 'POST',
            data: filters,
            dataType: 'json',
            timeout: 10000,
            beforeSend: function() {
                $('#syncIcon').addClass('fa-spin');
            },
            success: function(response) {
                $('#syncIcon').removeClass('fa-spin');
                
                if (response.success) {
                    retryCount = 0;
                    updateSyncStatus('success');
                    
                    if (response.activities && response.activities.length > 0) {
                        // Update last activity ID
                        lastActivityId = response.activities[0].id;
                        
                        // Prepend new activities
                        prependActivities(response.activities);
                        
                        // Update stats
                        if (response.stats) {
                            updateStats(response.stats);
                        }
                        
                        // Show notification for new activities
                        if (response.activities.length === 1) {
                            showNotification('New activity: ' + (response.activities[0].action || 'unknown'));
                        } else if (response.activities.length > 1) {
                            showNotification(response.activities.length + ' new activities');
                        }
                    }
                } else {
                    console.error('Activity check failed:', response.error);
                    handleSyncError();
                }
            },
            error: function(xhr, status, error) {
                $('#syncIcon').removeClass('fa-spin');
                console.error('Sync error - Status:', status);
                console.error('Sync error - Error:', error);
                console.error('URL called:', ajaxBaseUrl + 'get-activities.php');
                handleSyncError();
            }
        });
    }
    
    function handleSyncError() {
        retryCount++;
        if (retryCount >= maxRetries) {
            updateSyncStatus('error');
        } else {
            updateSyncStatus('warning');
        }
    }
    
    function prependActivities(activities) {
        var tbody = $('#activityTableBody');
        var firstRow = tbody.find('tr:first');
        var emptyState = tbody.find('.empty-state').closest('tr');
        
        // Remove empty state if present
        if (emptyState.length) {
            emptyState.remove();
        }
        
        activities.forEach(function(activity) {
            // Check if activity already exists
            if ($(`.activity-row[data-id="${activity.id}"]`).length) {
                return;
            }
            
            var row = createActivityRow(activity);
            if (firstRow.length) {
                $(row).insertBefore(firstRow);
            } else {
                tbody.prepend(row);
            }
            
            // Highlight new row
            setTimeout(function() {
                $(row).addClass('new-activity');
                setTimeout(function() {
                    $(row).removeClass('new-activity');
                }, 2000);
            }, 100);
        });
    }
    
    function createActivityRow(activity) {
        var actionClass = 'badge-secondary';
        var action = activity.action || 'unknown';
        
        if (action.includes('user')) actionClass = 'badge-create';
        else if (action.includes('document')) actionClass = 'badge-update';
        else if (action.includes('job')) {
            if (action.includes('completed')) actionClass = 'badge-success';
            else if (action.includes('cancelled')) actionClass = 'badge-delete';
            else actionClass = 'badge-warning';
        }
        
        var firstName = activity.first_name || 'System';
        var lastName = activity.last_name || '';
        var fullName = (firstName + ' ' + lastName).trim() || 'System';
        var email = activity.email || 'system@handyman.com';
        var avatar = activity.avatar || '';
        var created_at = activity.created_at || null;
        var details = activity.details || '-';
        
        var avatarHtml = avatar ? 
            '<img src="<?php echo $base_url; ?>/uploads/avatars/' + escapeHtml(avatar) + '" alt="" class="user-avatar">' :
            '<div class="user-avatar">' + getInitials(firstName, lastName) + '</div>';
        
        var timeAgo = 'Unknown';
        var formattedDate = 'Unknown';
        var timeAttr = '';
        
        if (created_at && created_at !== '0000-00-00 00:00:00') {
            var momentDate = moment(created_at);
            if (momentDate.isValid()) {
                timeAgo = momentDate.fromNow();
                formattedDate = momentDate.format('MMM D, YYYY');
                timeAttr = created_at;
            }
        }
        
        var actionDisplay = ucfirst(action.replace(/_/g, ' '));
        
        return '<tr class="activity-row" data-id="' + activity.id + '">' +
               '<td><div class="activity-time"><span class="activity-date">' + formattedDate + '</span><span class="activity-time-ago time-ago" data-time="' + timeAttr + '">' + timeAgo + '</span></div></td>' +
               '<td><div class="user-info">' + avatarHtml + '<div class="user-details"><span class="user-name">' + escapeHtml(fullName) + '</span><span class="user-email">' + escapeHtml(email) + '</span></div></div></td>' +
               '<td><span class="action-badge ' + actionClass + '">' + actionDisplay + '</span></td>' +
               '<td><div class="details-text">' + escapeHtml(details) + '</div></td>' +
               '<td><code class="ip-address">-</code></td>' +
               '</tr>';
    }
    
    function updateStats(stats) {
        if (stats) {
            $('#totalActivities').text(Number(stats.total || 0).toLocaleString());
            $('#todayActivities').text(Number(stats.today || 0).toLocaleString());
            $('#uniqueUsers').text(Number(stats.unique_users || 0).toLocaleString());
        }
    }
    
    function updateSyncStatus(status) {
        var $badge = $('#syncBadge');
        var $icon = $('#syncIcon');
        var $status = $('#syncStatus');
        
        $badge.removeClass('active error warning');
        
        if (status === 'success') {
            $badge.addClass('active');
            $icon.removeClass('fa-exclamation-triangle fa-spin').addClass('fa-check-circle');
            $status.text('Synced');
        } else if (status === 'error') {
            $badge.addClass('error');
            $icon.removeClass('fa-check-circle fa-spin').addClass('fa-exclamation-triangle');
            $status.text('Sync Error');
        } else if (status === 'warning') {
            $badge.addClass('warning');
            $icon.removeClass('fa-check-circle').addClass('fa-exclamation-triangle fa-spin');
            $status.text('Reconnecting...');
        }
    }
    
    function showNotification(message) {
        // Check if notification container exists
        if (!$('#notificationToast').length) {
            $('body').append(`
                <div class="position-fixed top-0 end-0 p-3" style="z-index: 9999">
                    <div id="notificationToast" class="toast" role="alert">
                        <div class="toast-header bg-primary text-white">
                            <i class="fas fa-bell me-2"></i>
                            <strong class="me-auto">Activity Log</strong>
                            <small>just now</small>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast"></button>
                        </div>
                        <div class="toast-body">
                            <span id="notificationMessage"></span>
                        </div>
                    </div>
                </div>
            `);
        }
        
        $('#notificationMessage').text(message);
        var toast = new bootstrap.Toast(document.getElementById('notificationToast'));
        toast.show();
        
        setTimeout(function() {
            $('#notificationToast').remove();
        }, 5000);
    }
    
    // ===== HELPER FUNCTIONS =====
    function getInitials(first, last) {
        first = first || '';
        last = last || '';
        return (first.charAt(0).toUpperCase() || 'S') + (last.charAt(0).toUpperCase() || 'Y');
    }
    
    function ucfirst(str) {
        if (!str) return '';
        return str.charAt(0).toUpperCase() + str.slice(1);
    }
    
    function escapeHtml(text) {
        if (!text) return '';
        var div = document.createElement('div');
        div.appendChild(document.createTextNode(String(text)));
        return div.innerHTML;
    }
    
    // ===== FILTER FUNCTIONS =====
    window.clearFilters = function() {
        $('#userFilter').val('');
        $('#actionFilter').val('');
        $('#dateFrom').val('');
        $('#dateTo').val('');
        window.location.href = '<?php echo $base_url; ?>/dashboard/admin/activity-log.php';
    };
    
    window.refreshData = function() {
        $('#applyFilterBtn').html('<i class="fas fa-spinner fa-spin me-2"></i>Refreshing...');
        $('#filterForm').submit();
    };
    
    // ===== ANIMATE NUMBERS ON LOAD =====
    $('.stat-value-mini').each(function() {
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
});
</script>

<?php 
require_once __DIR__ . '/../../includes/components/footer.php'; 
ob_end_flush();
?>