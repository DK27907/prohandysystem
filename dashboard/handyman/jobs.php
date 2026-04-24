<?php
// dashboard/handyman/jobs.php
ob_start();

// Define time ago function if not exists
if (!function_exists('getTimeAgo')) {
    function getTimeAgo($datetime) {
        if (empty($datetime)) return 'N/A';
        $time = strtotime($datetime);
        $now = time();
        $diff = $now - $time;
        
        if ($diff < 60) {
            return 'Just now';
        } elseif ($diff < 3600) {
            $mins = floor($diff / 60);
            return $mins . ' minute' . ($mins > 1 ? 's' : '') . ' ago';
        } elseif ($diff < 86400) {
            $hours = floor($diff / 3600);
            return $hours . ' hour' . ($hours > 1 ? 's' : '') . ' ago';
        } elseif ($diff < 604800) {
            $days = floor($diff / 86400);
            return $days . ' day' . ($days > 1 ? 's' : '') . ' ago';
        } else {
            return date('M d, Y', $time);
        }
    }
}

// Helper function to generate clean avatar URL
function getJobsAvatarUrl($avatar, $first_name, $last_name, $size = 40) {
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

define('PAGE_TITLE', 'My Jobs');
require_once '../../includes/config/constants.php';
require_once '../../includes/config/session.php';
require_once '../../includes/config/database.php';
require_once '../../includes/functions/profile_functions.php';
require_once '../../includes/functions/upload_functions.php';
require_once '../../includes/functions/avatar_functions.php';
require_once '../../includes/functions/job_functions.php';
require_once '../../includes/functions/notification_functions.php';

requireLogin();
if (!isHandyman()) {
    header('Location: ' . SITE_URL . 'index.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$status_filter = $_GET['status'] ?? 'all';
$view = $_GET['view'] ?? 'my'; // 'my' for jobs handyman has engaged with, 'available' for jobs to apply

try {
    global $pdo;
    
    if ($view === 'my') {
        // Get ALL jobs the handyman has engaged with:
        // 1. Jobs assigned to this handyman (handyman_id = user_id)
        // 2. Jobs where handyman has applied (applications exist)
        // This includes pending, accepted, rejected applications
        $query = "SELECT DISTINCT 
                         j.*, 
                         u.id as homeowner_id,
                         u.first_name,
                         u.last_name,
                         u.avatar as homeowner_avatar,
                         u.phone as homeowner_phone,
                         u.location as homeowner_location,
                         u.email as homeowner_email,
                         ja.id as application_id,
                         ja.status as application_status,
                         ja.proposed_rate as proposed_rate,
                         ja.created_at as applied_at,
                         (SELECT COUNT(*) FROM notifications WHERE reference_id = j.id AND user_id = ? AND is_read = 0) as unread_notifications,
                         (SELECT COUNT(*) FROM job_applications WHERE job_id = j.id) as total_applications,
                         CASE 
                            WHEN j.handyman_id = ? THEN 'assigned'
                            ELSE 'applied'
                         END as job_relation
                  FROM jobs j
                  JOIN users u ON j.homeowner_id = u.id
                  LEFT JOIN job_applications ja ON j.id = ja.job_id AND ja.handyman_id = ?
                  WHERE (j.handyman_id = ? OR ja.id IS NOT NULL)";
        
        $params = [$user_id, $user_id, $user_id, $user_id];
        
        // Apply status filter
        if ($status_filter !== 'all') {
            switch ($status_filter) {
                case 'applied':
                    // Jobs with pending applications
                    $query .= " AND ja.status = 'pending'";
                    break;
                case 'accepted':
                    // Jobs where application was accepted (but job not yet assigned/started)
                    $query .= " AND ja.status = 'accepted' AND j.handyman_id IS NULL";
                    break;
                case 'rejected':
                    // Jobs where application was rejected
                    $query .= " AND ja.status = 'rejected'";
                    break;
                case 'assigned':
                    // Jobs assigned to this handyman (pending start)
                    $query .= " AND j.handyman_id = ? AND j.status = 'assigned'";
                    $params[] = $user_id;
                    break;
                case 'in_progress':
                    $query .= " AND j.handyman_id = ? AND j.status = 'in_progress'";
                    $params[] = $user_id;
                    break;
                case 'completed':
                    $query .= " AND j.handyman_id = ? AND j.status = 'completed'";
                    $params[] = $user_id;
                    break;
                case 'cancelled':
                    $query .= " AND (j.handyman_id = ? AND j.status = 'cancelled') OR (ja.status = 'rejected')";
                    $params[] = $user_id;
                    break;
                default:
                    $query .= " AND j.status = ?";
                    $params[] = $status_filter;
            }
        }
        
    } else {
        // Get available jobs for application (unchanged)
        $query = "SELECT j.*, 
                         u.id as homeowner_id,
                         u.first_name,
                         u.last_name,
                         u.avatar as homeowner_avatar,
                         u.phone as homeowner_phone,
                         u.location as homeowner_location,
                         u.email as homeowner_email,
                         0 as unread_notifications,
                         (SELECT COUNT(*) FROM job_applications WHERE job_id = j.id) as total_applications,
                         (SELECT COUNT(*) FROM job_applications WHERE job_id = j.id AND handyman_id = ?) as has_applied,
                         (SELECT status FROM job_applications WHERE job_id = j.id AND handyman_id = ?) as application_status,
                         (SELECT GROUP_CONCAT(s.name SEPARATOR ', ') 
                          FROM job_skills js 
                          JOIN skills s ON js.skill_id = s.id 
                          WHERE js.job_id = j.id) as required_skills
                  FROM jobs j
                  JOIN users u ON j.homeowner_id = u.id
                  WHERE j.status = 'open' AND (j.handyman_id IS NULL OR j.handyman_id != ?)";
        
        $params = [$user_id, $user_id, $user_id];
        
        if ($status_filter !== 'all') {
            $query .= " AND j.category = ?";
            $params[] = $status_filter;
        }
    }
    
    $query .= " ORDER BY j.created_at DESC";
    
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get unread notifications count
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmt->execute([$user_id]);
    $unread_count = $stmt->fetchColumn();
    
    // Get job categories for filter (only when in available view)
    $categories = [];
    if ($view === 'available') {
        $stmt = $pdo->query("SELECT DISTINCT category FROM jobs WHERE status = 'open' ORDER BY category");
        $categories = $stmt->fetchAll(PDO::FETCH_COLUMN);
    }
    
    // Mark job-related notifications as read
    $stmt = $pdo->prepare("
        UPDATE notifications 
        SET is_read = 1, read_at = NOW() 
        WHERE user_id = ? AND type IN ('job_offer', 'job_updated', 'job_cancelled', 'job_assigned', 'job_application', 'application_accepted', 'application_rejected')
    ");
    $stmt->execute([$user_id]);
    
} catch (PDOException $e) {
    error_log("Jobs error: " . $e->getMessage());
    $jobs = [];
    $categories = [];
    $unread_count = 0;
}

require_once '../../includes/components/header.php';
?>

<style>
/* Your existing CSS remains exactly the same */
:root {
    --primary: #667eea;
    --secondary: #764ba2;
    --gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    --success: #10b981;
    --warning: #f59e0b;
    --danger: #ef4444;
    --info: #3b82f6;
    --dark: #1f2937;
    --light: #f9fafb;
    --gray: #6b7280;
    --gray-light: #e5e7eb;
    
    --shadow-sm: 0 1px 2px 0 rgba(0,0,0,0.05);
    --shadow-md: 0 4px 6px -1px rgba(0,0,0,0.1);
    --shadow-lg: 0 10px 15px -3px rgba(0,0,0,0.1);
    --shadow-xl: 0 20px 25px -5px rgba(0,0,0,0.1);
    --shadow-2xl: 0 25px 50px -12px rgba(102,126,234,0.25);
    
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

.jobs-wrapper {
    background: rgba(255,255,255,0.95);
    backdrop-filter: blur(10px);
    min-height: 100vh;
    border-radius: 40px 40px 0 0;
    margin-top: 20px;
    padding: 30px;
    box-shadow: 0 -20px 40px rgba(0,0,0,0.1);
}

.page-header {
    background: var(--gradient);
    border-radius: var(--radius-3xl);
    padding: 30px;
    color: white;
    margin-bottom: 30px;
    position: relative;
    overflow: hidden;
}

.page-header::before {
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

.page-header h1 {
    font-size: 2.2rem;
    font-weight: 800;
    margin-bottom: 10px;
}

.page-header h1 i {
    background: rgba(255,255,255,0.2);
    padding: 10px;
    border-radius: 20px;
    margin-right: 15px;
}

/* View Toggle */
.view-toggle {
    background: white;
    border-radius: var(--radius-full);
    padding: 5px;
    display: inline-flex;
    margin-bottom: 20px;
    box-shadow: var(--shadow-lg);
}

.view-toggle .btn {
    padding: 12px 30px;
    border-radius: var(--radius-full);
    font-weight: 600;
    transition: all 0.3s;
    text-decoration: none;
    color: var(--dark);
}

.view-toggle .btn.active {
    background: var(--gradient);
    color: white;
    box-shadow: var(--shadow-xl);
}

/* Filter Tabs - Updated for new statuses */
.filter-tabs {
    background: white;
    border-radius: var(--radius-xl);
    padding: 15px;
    margin-bottom: 25px;
    box-shadow: var(--shadow-lg);
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: center;
}

.filter-tabs .btn-filter {
    padding: 8px 20px;
    border-radius: var(--radius-full);
    font-weight: 600;
    transition: all 0.3s;
    background: var(--light);
    color: var(--dark);
    border: none;
    cursor: pointer;
    text-decoration: none;
    white-space: nowrap;
}

.filter-tabs .btn-filter:hover,
.filter-tabs .btn-filter.active {
    background: var(--gradient);
    color: white;
}

/* Application Status Badges - Expanded */
.application-badge {
    display: inline-block;
    padding: 4px 12px;
    border-radius: var(--radius-full);
    font-size: 0.75rem;
    font-weight: 600;
    margin-left: 8px;
}

.application-badge.pending { background: rgba(245,158,11,0.15); color: #b45309; }
.application-badge.accepted { background: rgba(16,185,129,0.15); color: #0b8e5e; }
.application-badge.rejected { background: rgba(239,68,68,0.15); color: #b91c1c; }

/* Job Relation Badge */
.relation-badge {
    display: inline-block;
    padding: 2px 8px;
    border-radius: var(--radius-full);
    font-size: 0.7rem;
    font-weight: 600;
    background: var(--info);
    color: white;
    margin-left: 8px;
}

.relation-badge.applied { background: var(--warning); }
.relation-badge.assigned { background: var(--success); }

/* Rest of your existing CSS remains exactly the same */
.job-card {
    background: white;
    border-radius: var(--radius-2xl);
    padding: 25px;
    margin-bottom: 20px;
    box-shadow: var(--shadow-lg);
    transition: all 0.3s;
    border: 2px solid transparent;
    position: relative;
    overflow: hidden;
}

.job-card:hover {
    transform: translateY(-3px);
    box-shadow: var(--shadow-2xl);
    border-color: var(--primary);
}

.job-card::after {
    content: '';
    position: absolute;
    top: 0;
    right: 0;
    width: 150px;
    height: 150px;
    background: linear-gradient(135deg, rgba(102,126,234,0.1) 0%, rgba(118,75,162,0.1) 100%);
    border-radius: 50%;
    transform: translate(50px, -50px);
}

.job-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 15px;
    position: relative;
    z-index: 1;
}

.job-title {
    font-size: 1.3rem;
    font-weight: 700;
    color: var(--dark);
    margin-bottom: 5px;
}

.job-title a {
    color: var(--dark);
    text-decoration: none;
}

.job-title a:hover {
    color: var(--primary);
}

.homeowner-info {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 10px;
}

.homeowner-avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    object-fit: cover;
    border: 2px solid var(--primary);
    background: var(--primary);
}

.homeowner-avatar[src*="ui-avatars.com"] {
    object-fit: contain;
}

.status-badge {
    padding: 5px 15px;
    border-radius: var(--radius-full);
    font-size: 0.85rem;
    font-weight: 600;
}

.status-badge.open { background: rgba(16,185,129,0.15); color: #0b8e5e; }
.status-badge.pending { background: rgba(245,158,11,0.15); color: #b45309; }
.status-badge.assigned { background: rgba(59,130,246,0.15); color: #1d4ed8; }
.status-badge.in_progress { background: rgba(102,126,234,0.15); color: var(--primary); }
.status-badge.completed { background: rgba(16,185,129,0.15); color: #0b8e5e; }
.status-badge.cancelled { background: rgba(239,68,68,0.15); color: #b91c1c; }

.job-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 15px;
    padding-bottom: 15px;
    border-bottom: 1px dashed var(--gray-light);
}

.meta-item {
    display: flex;
    align-items: center;
    gap: 8px;
    color: var(--gray);
    font-size: 0.9rem;
}

.meta-item i {
    color: var(--primary);
    width: 16px;
}

.job-description {
    color: #4b5563;
    margin-bottom: 15px;
    line-height: 1.6;
    font-size: 0.95rem;
}

.skills-list {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 15px;
}

.skill-tag {
    padding: 5px 12px;
    background: linear-gradient(135deg, rgba(102,126,234,0.1) 0%, rgba(118,75,162,0.1) 100%);
    color: var(--primary);
    border-radius: var(--radius-full);
    font-size: 0.8rem;
    font-weight: 600;
}

.job-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    margin-top: 15px;
    position: relative;
    z-index: 1;
}

.job-stats {
    display: flex;
    gap: 15px;
    flex-wrap: wrap;
}

.stat-badge {
    display: flex;
    align-items: center;
    gap: 5px;
    padding: 5px 12px;
    background: var(--light);
    border-radius: var(--radius-full);
    font-size: 0.85rem;
    color: var(--dark);
    cursor: pointer;
    transition: all 0.3s;
}

.stat-badge:hover {
    background: var(--gradient);
    color: white;
}

.stat-badge:hover i {
    color: white;
}

.stat-badge i {
    color: var(--primary);
    transition: color 0.3s;
}

.action-buttons {
    display: flex;
    gap: 10px;
}

.btn {
    padding: 10px 20px;
    border-radius: var(--radius-full);
    font-weight: 600;
    transition: all 0.3s;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    border: none;
    cursor: pointer;
    font-size: 0.9rem;
}

.btn-primary {
    background: var(--gradient);
    color: white;
    box-shadow: var(--shadow-md);
}

.btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-2xl);
}

.btn-outline {
    background: transparent;
    border: 2px solid var(--primary);
    color: var(--primary);
}

.btn-outline:hover {
    background: var(--gradient);
    color: white;
    border-color: transparent;
}

.btn-success {
    background: var(--success);
    color: white;
}

.btn-success:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 15px -3px rgba(16,185,129,0.3);
}

.btn-warning {
    background: var(--warning);
    color: white;
}

.btn-warning:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 15px -3px rgba(245,158,11,0.3);
}

.btn-danger {
    background: var(--danger);
    color: white;
}

.btn-danger:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 15px -3px rgba(239,68,68,0.3);
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    background: white;
    border-radius: var(--radius-2xl);
    box-shadow: var(--shadow-2xl);
}

.empty-state i {
    font-size: 4rem;
    color: var(--gray-light);
    margin-bottom: 20px;
}

.empty-state h3 {
    font-weight: 700;
    color: var(--dark);
    margin-bottom: 10px;
}

.empty-state p {
    color: var(--gray);
    margin-bottom: 30px;
    max-width: 400px;
    margin-left: auto;
    margin-right: auto;
}

.notification-badge {
    position: relative;
    display: inline-block;
}

.notification-badge .badge {
    position: absolute;
    top: -5px;
    right: -5px;
    padding: 3px 6px;
    border-radius: 50%;
    background: var(--danger);
    color: white;
    font-size: 0.7rem;
    min-width: 18px;
    text-align: center;
}

.applied-badge {
    background: rgba(16,185,129,0.15);
    color: var(--success);
    padding: 4px 12px;
    border-radius: var(--radius-full);
    font-size: 0.8rem;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 5px;
}

/* Pulse Animation */
@keyframes pulse {
    0% { transform: scale(1); }
    50% { transform: scale(1.1); }
    100% { transform: scale(1); }
}

.pulse {
    animation: pulse 1s ease-in-out;
}

/* Real-time update indicator */
.real-time-indicator {
    position: fixed;
    bottom: 20px;
    right: 20px;
    background: var(--success);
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

/* Responsive */
@media (max-width: 768px) {
    .jobs-wrapper { padding: 20px; }
    .page-header h1 { font-size: 1.8rem; }
    .view-toggle .btn { padding: 8px 20px; }
    .job-footer { flex-direction: column; align-items: flex-start; }
    .action-buttons { width: 100%; }
    .btn { flex: 1; justify-content: center; }
}

/* Animations */
@keyframes fadeIn {
    from { opacity: 0; transform: translateY(20px); }
    to { opacity: 1; transform: translateY(0); }
}

.fade-in {
    animation: fadeIn 0.5s ease forwards;
}
</style>

<!-- Real-time update indicator -->
<div class="real-time-indicator" id="realTimeIndicator">
    <i class="fas fa-sync-alt fa-spin"></i>
    <span>New updates available</span>
    <button class="btn btn-sm btn-light ms-3" onclick="location.reload()">Refresh</button>
</div>

<div class="jobs-wrapper">
    <!-- Page Header -->
    <div class="page-header">
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <h1>
                    <i class="fas fa-briefcase"></i>
                    Jobs
                </h1>
                <p>Find and manage your jobs</p>
            </div>
            <div class="d-flex gap-3">
                <div class="notification-badge">
                    <i class="fas fa-bell fa-2x"></i>
                    <?php if ($unread_count > 0): ?>
                        <span class="badge" id="globalNotificationBadge"><?php echo $unread_count; ?></span>
                    <?php endif; ?>
                </div>
                <a href="dashboard.php" class="btn btn-light rounded-pill px-4 hover-lift">
                    <i class="fas fa-arrow-left me-2"></i>Back to Dashboard
                </a>
            </div>
        </div>
    </div>

    <!-- View Toggle -->
    <div class="view-toggle">
        <a href="?view=my&status=all" class="btn <?php echo $view === 'my' ? 'active' : ''; ?>">
            <i class="fas fa-briefcase me-2"></i>My Jobs
        </a>
        <a href="?view=available&status=all" class="btn <?php echo $view === 'available' ? 'active' : ''; ?>">
            <i class="fas fa-search me-2"></i>Available Jobs
        </a>
    </div>

    <!-- Filter Tabs - Updated for My Jobs view -->
    <div class="filter-tabs">
        <?php if ($view === 'my'): ?>
            <a href="?view=my&status=all" class="btn-filter <?php echo $status_filter === 'all' ? 'active' : ''; ?>">All</a>
            <a href="?view=my&status=applied" class="btn-filter <?php echo $status_filter === 'applied' ? 'active' : ''; ?>">Applied (Pending)</a>
            <a href="?view=my&status=accepted" class="btn-filter <?php echo $status_filter === 'accepted' ? 'active' : ''; ?>">Application Accepted</a>
            <a href="?view=my&status=rejected" class="btn-filter <?php echo $status_filter === 'rejected' ? 'active' : ''; ?>">Rejected</a>
            <a href="?view=my&status=assigned" class="btn-filter <?php echo $status_filter === 'assigned' ? 'active' : ''; ?>">Assigned</a>
            <a href="?view=my&status=in_progress" class="btn-filter <?php echo $status_filter === 'in_progress' ? 'active' : ''; ?>">In Progress</a>
            <a href="?view=my&status=completed" class="btn-filter <?php echo $status_filter === 'completed' ? 'active' : ''; ?>">Completed</a>
            <a href="?view=my&status=cancelled" class="btn-filter <?php echo $status_filter === 'cancelled' ? 'active' : ''; ?>">Cancelled</a>
        <?php else: ?>
            <a href="?view=available&status=all" class="btn-filter <?php echo $status_filter === 'all' ? 'active' : ''; ?>">All</a>
            <?php if (!empty($categories)): ?>
                <?php foreach ($categories as $category): ?>
                    <a href="?view=available&status=<?php echo urlencode($category); ?>" class="btn-filter <?php echo $status_filter === $category ? 'active' : ''; ?>">
                        <?php echo ucfirst($category); ?>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <!-- Jobs List -->
    <div id="jobsList">
        <?php if (empty($jobs)): ?>
            <div class="empty-state">
                <i class="fas fa-briefcase"></i>
                <h3>No Jobs Found</h3>
                <p>
                    <?php if ($view === 'my'): ?>
                        You haven't applied to any jobs yet or no jobs match your filter.
                    <?php else: ?>
                        There are no available jobs matching your criteria.
                    <?php endif; ?>
                </p>
                <?php if ($view === 'available'): ?>
                    <a href="?view=available&status=all" class="btn btn-primary px-5 py-3 rounded-pill">
                        <i class="fas fa-sync-alt me-2"></i>View All Jobs
                    </a>
                <?php else: ?>
                    <a href="?view=available&status=all" class="btn btn-primary px-5 py-3 rounded-pill">
                        <i class="fas fa-search me-2"></i>Browse Available Jobs
                    </a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="row">
                <?php foreach ($jobs as $job): 
                    // Determine what to display based on job relation
                    $is_assigned = ($job['handyman_id'] ?? null) == $user_id;
                    $application_status = $job['application_status'] ?? null;
                    $job_status = $job['status'] ?? 'open';
                    
                    // Determine the primary status to display
                    if ($is_assigned) {
                        $display_status = $job_status;
                        $relation_type = 'assigned';
                    } elseif ($application_status) {
                        $display_status = $application_status;
                        $relation_type = 'applied';
                    } else {
                        $display_status = $job_status;
                        $relation_type = 'unknown';
                    }
                ?>
                    <div class="col-md-6">
                        <div class="job-card fade-in" id="job-<?php echo $job['id']; ?>" data-job-id="<?php echo $job['id']; ?>" data-job-status="<?php echo $job['status']; ?>">
                            <div class="job-header">
                                <div>
                                    <h3 class="job-title">
                                        <a href="job-details.php?id=<?php echo $job['id']; ?>&view=<?php echo $view; ?>">
                                            <?php echo htmlspecialchars($job['title'] ?? ''); ?>
                                        </a>
                                        <?php if ($relation_type === 'assigned'): ?>
                                            <span class="relation-badge assigned">Assigned to You</span>
                                        <?php elseif ($relation_type === 'applied'): ?>
                                            <span class="relation-badge applied">Applied</span>
                                        <?php endif; ?>
                                    </h3>
                                    <div class="homeowner-info">
                                        <?php
                                        $homeowner_avatar_url = getJobsAvatarUrl(
                                            $job['homeowner_avatar'] ?? null,
                                            $job['first_name'] ?? '',
                                            $job['last_name'] ?? '',
                                            40
                                        );
                                        ?>
                                        <img src="<?php echo $homeowner_avatar_url; ?>" 
                                             alt="Homeowner" 
                                             class="homeowner-avatar">
                                        <span><?php echo htmlspecialchars(($job['first_name'] ?? '') . ' ' . ($job['last_name'] ?? '')); ?></span>
                                    </div>
                                </div>
                                <div class="text-end">
                                    <?php if ($view === 'my'): ?>
                                        <?php if ($is_assigned): ?>
                                            <span class="status-badge <?php echo $job_status; ?>">
                                                <?php echo ucfirst(str_replace('_', ' ', $job_status)); ?>
                                            </span>
                                        <?php elseif ($application_status): ?>
                                            <span class="status-badge <?php echo $application_status === 'accepted' ? 'assigned' : $application_status; ?>">
                                                Application: <?php echo ucfirst($application_status); ?>
                                            </span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <?php if (($job['has_applied'] ?? 0) > 0): ?>
                                            <span class="applied-badge">
                                                <i class="fas fa-check-circle"></i> Applied
                                            </span>
                                            <?php if (!empty($job['application_status'])): ?>
                                                <span class="application-badge <?php echo $job['application_status']; ?> d-block mt-2">
                                                    <?php echo ucfirst($job['application_status']); ?>
                                                </span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <?php if (!empty($job['unread_notifications'])): ?>
                                        <span class="notification-badge ms-2">
                                            <span class="badge"><?php echo $job['unread_notifications']; ?></span>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="job-meta">
                                <span class="meta-item">
                                    <i class="fas fa-map-marker-alt"></i>
                                    <?php echo htmlspecialchars($job['location'] ?? ''); ?>
                                </span>
                                <span class="meta-item">
                                    <i class="fas fa-tag"></i>
                                    <?php echo ucfirst($job['category'] ?? 'General'); ?>
                                </span>
                                <span class="meta-item">
                                    <i class="fas fa-dollar-sign"></i>
                                    <?php 
                                    if (!empty($job['proposed_rate'])) {
                                        echo '$' . number_format($job['proposed_rate'], 0) . '/hr (Proposed)';
                                    } elseif ($job['budget_type'] === 'fixed' && !empty($job['budget'])) {
                                        echo '$' . number_format($job['budget'], 0) . ' (Fixed)';
                                    } elseif ($job['budget_type'] === 'hourly' && !empty($job['budget'])) {
                                        echo '$' . number_format($job['budget'], 0) . '/hr';
                                    } else {
                                        echo 'Negotiable';
                                    }
                                    ?>
                                </span>
                                <span class="meta-item">
                                    <i class="fas fa-calendar-alt"></i>
                                    <?php if (!empty($job['applied_at'])): ?>
                                        Applied <?php echo getTimeAgo($job['applied_at']); ?>
                                    <?php else: ?>
                                        Posted <?php echo getTimeAgo($job['created_at'] ?? ''); ?>
                                    <?php endif; ?>
                                </span>
                            </div>

                            <div class="job-description">
                                <?php echo htmlspecialchars(substr($job['description'] ?? '', 0, 150)) . '...'; ?>
                            </div>

                            <?php if (!empty($job['required_skills'])): ?>
                                <div class="skills-list">
                                    <?php 
                                    $skills = explode(', ', $job['required_skills']);
                                    foreach (array_slice($skills, 0, 3) as $skill): 
                                    ?>
                                        <span class="skill-tag"><?php echo htmlspecialchars($skill); ?></span>
                                    <?php endforeach; ?>
                                    <?php if (count($skills) > 3): ?>
                                        <span class="skill-tag">+<?php echo count($skills) - 3; ?> more</span>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <div class="job-footer">
                                <div class="job-stats">
                                    <span class="stat-badge">
                                        <i class="fas fa-users"></i>
                                        <?php echo $job['total_applications'] ?? 0; ?> applicant(s)
                                    </span>
                                </div>

                                <div class="action-buttons">
                                    <a href="job-details.php?id=<?php echo $job['id']; ?>&view=<?php echo $view; ?>" class="btn btn-outline">
                                        <i class="fas fa-eye"></i> View Details
                                    </a>
                                    
                                    <?php if ($view === 'available' && empty($job['has_applied'])): ?>
                                        <a href="apply-job.php?id=<?php echo $job['id']; ?>" class="btn btn-primary">
                                            <i class="fas fa-paper-plane"></i> Apply Now
                                        </a>
                                    <?php elseif ($view === 'my' && $is_assigned): ?>
                                        <?php if ($job_status === 'assigned'): ?>
                                            <a href="start-job.php?id=<?php echo $job['id']; ?>" class="btn btn-success">
                                                <i class="fas fa-play"></i> Start Job
                                            </a>
                                        <?php elseif ($job_status === 'in_progress'): ?>
                                            <a href="complete-job.php?id=<?php echo $job['id']; ?>" class="btn btn-success">
                                                <i class="fas fa-check-double"></i> Complete
                                            </a>
                                        <?php endif; ?>
                                    <?php elseif ($view === 'my' && $application_status === 'accepted'): ?>
                                        <span class="btn btn-warning disabled">
                                            <i class="fas fa-clock"></i> Awaiting Assignment
                                        </span>
                                    <?php elseif ($view === 'my' && $application_status === 'rejected'): ?>
                                        <span class="btn btn-danger disabled">
                                            <i class="fas fa-times-circle"></i> Not Selected
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
// Real-time updates configuration
let lastUpdate = new Date().toISOString();
let updateCount = 0;

// Show real-time indicator
function showRealTimeIndicator() {
    const indicator = document.getElementById('realTimeIndicator');
    indicator.classList.add('show');
    
    // Auto hide after 5 seconds
    setTimeout(() => {
        indicator.classList.remove('show');
    }, 5000);
}

// Check for updates
async function checkForUpdates() {
    try {
        const response = await fetch(`../../ajax/get-job-updates.php?last_update=${encodeURIComponent(lastUpdate)}&view=<?php echo $view; ?>&status=<?php echo $status_filter; ?>`);
        const data = await response.json();
        
        if (data.success) {
            if (data.updated) {
                updateCount++;
                showRealTimeIndicator();
                
                // Update notification badges
                if (data.notifications) {
                    updateNotificationBadges(data.notifications);
                }
                
                // Update global notification badge
                if (data.unread_count !== undefined) {
                    updateGlobalNotificationBadge(data.unread_count);
                }
                
                // Update specific job cards if needed
                if (data.job_updates) {
                    updateJobCards(data.job_updates);
                }
            }
            lastUpdate = data.current_time;
        }
    } catch (error) {
        console.error('Error checking for updates:', error);
    }
}

// Update notification badges
function updateNotificationBadges(notifications) {
    notifications.forEach(notification => {
        const jobCard = document.getElementById(`job-${notification.job_id}`);
        if (jobCard) {
            let badge = jobCard.querySelector('.notification-badge .badge');
            if (badge) {
                let count = parseInt(badge.textContent) + 1;
                badge.textContent = count;
            } else {
                const badgeContainer = jobCard.querySelector('.notification-badge');
                if (badgeContainer) {
                    badgeContainer.innerHTML = `<span class="badge">1</span>`;
                }
            }
        }
    });
}

// Update global notification badge
function updateGlobalNotificationBadge(count) {
    const badge = document.getElementById('globalNotificationBadge');
    if (badge) {
        if (count > 0) {
            badge.textContent = count;
            badge.style.display = 'inline';
        } else {
            badge.style.display = 'none';
        }
    }
}

// Update job cards with new data
function updateJobCards(updates) {
    updates.forEach(update => {
        const jobCard = document.getElementById(`job-${update.job_id}`);
        if (jobCard) {
            // Update status badge if changed
            const statusBadge = jobCard.querySelector('.status-badge');
            if (statusBadge && statusBadge.textContent.trim() !== update.status) {
                statusBadge.className = `status-badge ${update.status}`;
                statusBadge.textContent = update.status.replace('_', ' ');
                
                // Highlight the card
                jobCard.classList.add('pulse');
                setTimeout(() => jobCard.classList.remove('pulse'), 1000);
            }
            
            // Update application status if changed
            const appStatus = jobCard.querySelector('.application-badge');
            if (appStatus && update.application_status) {
                appStatus.className = `application-badge ${update.application_status}`;
                appStatus.textContent = update.application_status;
            }
            
            // Update applicant count
            const applicantBadge = jobCard.querySelector('.stat-badge i.fa-users + span');
            if (applicantBadge && update.total_applications !== undefined) {
                applicantBadge.textContent = update.total_applications + ' applicant(s)';
            }
        }
    });
}

// Initialize real-time updates
document.addEventListener('DOMContentLoaded', function() {
    // Check for updates every 10 seconds
    setInterval(checkForUpdates, 10000);
    
    // Check immediately on page load
    setTimeout(checkForUpdates, 2000);
    
    // Listen for visibility change to check immediately when tab becomes visible
    document.addEventListener('visibilitychange', function() {
        if (!document.hidden) {
            checkForUpdates();
        }
    });
});

// WebSocket connection for instant updates (if supported)
if ('WebSocket' in window) {
    try {
        const ws = new WebSocket(`ws://${window.location.host}/handyman_platform/ws?user_id=<?php echo $user_id; ?>`);
        
        ws.onopen = function() {
            console.log('WebSocket connected for real-time updates');
        };
        
        ws.onmessage = function(event) {
            const data = JSON.parse(event.data);
            if (data.type === 'job_update' || data.type === 'application_update') {
                // Check for updates immediately
                checkForUpdates();
                
                // Show toast notification
                showToast(data.title, data.message, 'info');
            }
        };
        
        ws.onerror = function(error) {
            console.log('WebSocket error (falling back to polling):', error);
        };
    } catch (e) {
        console.log('WebSocket not available, using polling only');
    }
}

// Toast notification function
function showToast(title, message, type = 'info') {
    const toast = document.createElement('div');
    toast.className = `toast-notification toast-${type}`;
    toast.innerHTML = `
        <div class="toast-icon">
            <i class="fas ${type === 'success' ? 'fa-check-circle' : type === 'error' ? 'fa-exclamation-circle' : 'fa-info-circle'}"></i>
        </div>
        <div class="toast-content">
            <div class="toast-title">${title}</div>
            <div class="toast-message">${message}</div>
        </div>
        <div class="toast-close" onclick="this.parentElement.remove()">
            <i class="fas fa-times"></i>
        </div>
    `;
    
    // Add toast styles if not already present
    if (!document.getElementById('toastStyles')) {
        const style = document.createElement('style');
        style.id = 'toastStyles';
        style.textContent = `
            .toast-notification {
                position: fixed;
                top: 20px;
                right: 20px;
                background: white;
                border-radius: 10px;
                padding: 15px 20px;
                box-shadow: 0 5px 20px rgba(0,0,0,0.2);
                display: flex;
                align-items: center;
                gap: 15px;
                z-index: 10000;
                animation: slideInRight 0.3s ease;
                border-left: 4px solid;
            }
            .toast-success { border-left-color: #10b981; }
            .toast-error { border-left-color: #ef4444; }
            .toast-info { border-left-color: #3b82f6; }
            .toast-icon {
                width: 30px;
                height: 30px;
                border-radius: 50%;
                display: flex;
                align-items: center;
                justify-content: center;
            }
            .toast-success .toast-icon { background: #10b981; color: white; }
            .toast-error .toast-icon { background: #ef4444; color: white; }
            .toast-info .toast-icon { background: #3b82f6; color: white; }
            .toast-content { flex: 1; }
            .toast-title { font-weight: 600; margin-bottom: 5px; }
            .toast-message { font-size: 0.9rem; color: #666; }
            .toast-close { cursor: pointer; padding: 5px; }
            @keyframes slideInRight {
                from { transform: translateX(100%); opacity: 0; }
                to { transform: translateX(0); opacity: 1; }
            }
        `;
        document.head.appendChild(style);
    }
    
    document.body.appendChild(toast);
    
    // Auto remove after 5 seconds
    setTimeout(() => {
        toast.style.animation = 'slideOutRight 0.3s ease';
        setTimeout(() => toast.remove(), 300);
    }, 5000);
}
</script>

<?php require_once '../../includes/components/footer.php'; ob_end_flush(); ?>