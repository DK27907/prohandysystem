<?php
// dashboard/handyman/job-details.php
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
function getJobDetailsAvatarUrl($avatar, $first_name, $last_name, $size = 80) {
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

define('PAGE_TITLE', 'Job Details');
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
$job_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$view = $_GET['view'] ?? 'available'; // 'my' or 'available'

if (!$job_id) {
    header('Location: ' . url('dashboard/handyman/jobs.php?view=' . $view));
    exit();
}

try {
    global $pdo;
    
    // Get job details
    if ($view === 'my') {
        // Get job assigned to this handyman
        $query = "SELECT j.*, 
                         u.id as homeowner_id,
                         u.first_name,
                         u.last_name,
                         u.avatar as homeowner_avatar,
                         u.phone as homeowner_phone,
                         u.email as homeowner_email,
                         u.location as homeowner_location,
                         hp.business_name,
                         hp.rating_avg,
                         hp.verification_status,
                         (SELECT COUNT(*) FROM job_applications WHERE job_id = j.id AND handyman_id = ?) as has_applied,
                         (SELECT status FROM job_applications WHERE job_id = j.id AND handyman_id = ?) as application_status,
                         (SELECT COUNT(*) FROM job_applications WHERE job_id = j.id) as total_applications,
                         (SELECT GROUP_CONCAT(s.name SEPARATOR ', ') 
                          FROM job_skills js 
                          JOIN skills s ON js.skill_id = s.id 
                          WHERE js.job_id = j.id) as required_skills
                  FROM jobs j
                  JOIN users u ON j.homeowner_id = u.id
                  LEFT JOIN handyman_profiles hp ON j.handyman_id = hp.user_id
                  WHERE j.id = ? AND j.handyman_id = ?";
        
        $stmt = $pdo->prepare($query);
        $stmt->execute([$user_id, $user_id, $job_id, $user_id]);
    } else {
        // Get available job
        $query = "SELECT j.*, 
                         u.id as homeowner_id,
                         u.first_name,
                         u.last_name,
                         u.avatar as homeowner_avatar,
                         u.phone as homeowner_phone,
                         u.email as homeowner_email,
                         u.location as homeowner_location,
                         (SELECT COUNT(*) FROM job_applications WHERE job_id = j.id AND handyman_id = ?) as has_applied,
                         (SELECT status FROM job_applications WHERE job_id = j.id AND handyman_id = ?) as application_status,
                         (SELECT COUNT(*) FROM job_applications WHERE job_id = j.id) as total_applications,
                         (SELECT GROUP_CONCAT(s.name SEPARATOR ', ') 
                          FROM job_skills js 
                          JOIN skills s ON js.skill_id = s.id 
                          WHERE js.job_id = j.id) as required_skills
                  FROM jobs j
                  JOIN users u ON j.homeowner_id = u.id
                  WHERE j.id = ? AND j.status = 'open' AND (j.handyman_id IS NULL OR j.handyman_id != ?)";
        
        $stmt = $pdo->prepare($query);
        $stmt->execute([$user_id, $user_id, $job_id, $user_id]);
    }
    
    $job = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$job) {
        $_SESSION['error_message'] = 'Job not found or no longer available';
        header('Location: ' . url('dashboard/handyman/jobs.php?view=' . $view));
        exit();
    }
    
    // Get job photos
    $stmt = $pdo->prepare("SELECT * FROM job_photos WHERE job_id = ? ORDER BY created_at DESC");
    $stmt->execute([$job_id]);
    $photos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get other applicants (for my jobs view)
    $other_applicants = [];
    if ($view === 'my') {
        $stmt = $pdo->prepare("
            SELECT ja.*, 
                   u.first_name, u.last_name, u.avatar,
                   hp.hourly_rate, hp.rating_avg
            FROM job_applications ja
            JOIN users u ON ja.handyman_id = u.id
            LEFT JOIN handyman_profiles hp ON ja.handyman_id = hp.user_id
            WHERE ja.job_id = ? AND ja.handyman_id != ?
            ORDER BY ja.created_at DESC
        ");
        $stmt->execute([$job_id, $user_id]);
        $other_applicants = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // Get unread notifications count
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmt->execute([$user_id]);
    $unread_count = $stmt->fetchColumn();
    
    // Mark job-related notifications as read
    $stmt = $pdo->prepare("
        UPDATE notifications 
        SET is_read = 1, read_at = NOW() 
        WHERE user_id = ? AND reference_id = ? 
        AND type IN ('job_offer', 'job_updated', 'job_cancelled', 'job_assigned', 'job_application')
    ");
    $stmt->execute([$user_id, $job_id]);
    
} catch (PDOException $e) {
    error_log("Job details error: " . $e->getMessage());
    $_SESSION['error_message'] = 'Error loading job details';
    header('Location: ' . url('dashboard/handyman/jobs.php?view=' . $view));
    exit();
}

require_once '../../includes/components/header.php';
?>

<style>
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

.details-wrapper {
    background: rgba(255,255,255,0.95);
    backdrop-filter: blur(10px);
    min-height: 100vh;
    border-radius: 40px 40px 0 0;
    margin-top: 20px;
    padding: 30px;
    box-shadow: 0 -20px 40px rgba(0,0,0,0.1);
}

/* Page Header */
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
    font-size: 2rem;
    font-weight: 800;
    margin-bottom: 10px;
}

.page-header h1 i {
    background: rgba(255,255,255,0.2);
    padding: 10px;
    border-radius: 20px;
    margin-right: 15px;
}

/* Navigation */
.nav-links {
    display: flex;
    gap: 15px;
    margin-bottom: 30px;
    flex-wrap: wrap;
}

.nav-link {
    padding: 12px 25px;
    background: white;
    border-radius: var(--radius-full);
    color: var(--dark);
    text-decoration: none;
    font-weight: 600;
    box-shadow: var(--shadow-md);
    transition: all 0.3s;
    display: inline-flex;
    align-items: center;
    gap: 10px;
}

.nav-link:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-xl);
    color: var(--primary);
}

.nav-link i {
    color: var(--primary);
}

/* Content Grid */
.content-grid {
    display: grid;
    grid-template-columns: 2fr 1fr;
    gap: 30px;
}

/* Cards */
.card {
    background: white;
    border-radius: var(--radius-2xl);
    padding: 25px;
    margin-bottom: 25px;
    box-shadow: var(--shadow-lg);
    transition: all 0.3s;
    border: 1px solid transparent;
}

.card:hover {
    border-color: var(--primary);
    box-shadow: var(--shadow-2xl);
}

.card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    padding-bottom: 15px;
    border-bottom: 2px dashed var(--gray-light);
}

.card-title {
    font-size: 1.2rem;
    font-weight: 700;
    color: var(--dark);
    margin: 0;
    display: flex;
    align-items: center;
    gap: 10px;
}

.card-title i {
    color: var(--primary);
    background: rgba(102,126,234,0.1);
    padding: 10px;
    border-radius: 12px;
}

/* Job Info Grid */
.info-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
    margin-bottom: 25px;
}

.info-item {
    background: var(--light);
    padding: 15px;
    border-radius: var(--radius-lg);
    border-left: 4px solid var(--primary);
}

.info-label {
    font-size: 0.85rem;
    color: var(--gray);
    text-transform: uppercase;
    letter-spacing: 1px;
    margin-bottom: 5px;
}

.info-value {
    font-size: 1.1rem;
    font-weight: 700;
    color: var(--dark);
}

.info-value small {
    font-size: 0.85rem;
    font-weight: normal;
    color: var(--gray);
}

/* Homeowner Card */
.homeowner-card {
    background: linear-gradient(135deg, rgba(102,126,234,0.1) 0%, rgba(118,75,162,0.1) 100%);
    border-radius: var(--radius-xl);
    padding: 20px;
    display: flex;
    align-items: center;
    gap: 20px;
    margin-bottom: 20px;
}

.homeowner-avatar-large {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    object-fit: cover;
    border: 4px solid white;
    box-shadow: var(--shadow-lg);
    background: var(--primary);
}

/* Style for ui-avatars */
.homeowner-avatar-large[src*="ui-avatars.com"] {
    object-fit: contain;
}

.homeowner-info h3 {
    font-size: 1.2rem;
    font-weight: 700;
    margin-bottom: 5px;
    color: var(--dark);
}

.homeowner-info p {
    color: var(--gray);
    margin-bottom: 5px;
    font-size: 0.95rem;
}

/* Description */
.job-description {
    background: var(--light);
    padding: 25px;
    border-radius: var(--radius-lg);
    line-height: 1.8;
    color: #4b5563;
    white-space: pre-line;
}

/* Skills */
.skills-container {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 15px;
}

.skill-tag {
    padding: 8px 20px;
    background: linear-gradient(135deg, rgba(102,126,234,0.1) 0%, rgba(118,75,162,0.1) 100%);
    color: var(--primary);
    border-radius: var(--radius-full);
    font-weight: 600;
    font-size: 0.9rem;
    border: 1px solid rgba(102,126,234,0.2);
    transition: all 0.3s;
}

.skill-tag:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-md);
    background: var(--gradient);
    color: white;
}

/* Photos Grid */
.photos-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
    gap: 15px;
}

.photo-item {
    position: relative;
    border-radius: var(--radius-lg);
    overflow: hidden;
    cursor: pointer;
    box-shadow: var(--shadow-md);
    transition: all 0.3s;
    aspect-ratio: 1;
}

.photo-item:hover {
    transform: scale(1.05);
    box-shadow: var(--shadow-2xl);
    z-index: 10;
}

.photo-item img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.photo-overlay {
    position: absolute;
    bottom: 0;
    left: 0;
    right: 0;
    background: linear-gradient(to top, rgba(0,0,0,0.7), transparent);
    color: white;
    padding: 10px;
    transform: translateY(100%);
    transition: transform 0.3s;
}

.photo-item:hover .photo-overlay {
    transform: translateY(0);
}

/* Application Status */
.application-status-card {
    border-radius: var(--radius-xl);
    padding: 20px;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 15px;
}

.application-status-card.pending { background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%); }
.application-status-card.accepted { background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%); }
.application-status-card.rejected { background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%); }

.application-status-icon {
    width: 50px;
    height: 50px;
    border-radius: 50%;
    background: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
}

.application-status-content h4 {
    font-weight: 700;
    margin-bottom: 5px;
}

.application-status-content p {
    margin: 0;
    color: #4b5563;
}

/* Action Buttons */
.action-buttons {
    display: flex;
    gap: 15px;
    margin-top: 25px;
}

.btn {
    padding: 12px 30px;
    border-radius: var(--radius-full);
    font-weight: 600;
    transition: all 0.3s;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    border: none;
    cursor: pointer;
    font-size: 1rem;
}

.btn-primary {
    background: var(--gradient);
    color: white;
    box-shadow: var(--shadow-md);
    flex: 1;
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

/* Other Applicants */
.applicant-item {
    background: var(--light);
    border-radius: var(--radius-lg);
    padding: 15px;
    margin-bottom: 10px;
    display: flex;
    align-items: center;
    gap: 15px;
    transition: all 0.3s;
}

.applicant-item:hover {
    transform: translateX(5px);
    box-shadow: var(--shadow-lg);
}

.applicant-avatar {
    width: 50px;
    height: 50px;
    border-radius: 50%;
    object-fit: cover;
    background: var(--primary);
}

.applicant-avatar[src*="ui-avatars.com"] {
    object-fit: contain;
}

.applicant-info {
    flex: 1;
}

.applicant-name {
    font-weight: 700;
    color: var(--dark);
    margin-bottom: 3px;
}

.applicant-meta {
    display: flex;
    gap: 15px;
    font-size: 0.85rem;
    color: var(--gray);
}

.applicant-meta i {
    color: var(--primary);
    margin-right: 5px;
}

/* Real-time indicator */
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
    .details-wrapper { padding: 20px; }
    .content-grid { grid-template-columns: 1fr; }
    .page-header h1 { font-size: 1.5rem; }
    .homeowner-card { flex-direction: column; text-align: center; }
    .action-buttons { flex-direction: column; }
    .btn { width: 100%; }
}

/* Alert styles */
.alert {
    padding: 15px 20px;
    border-radius: var(--radius-lg);
    margin-bottom: 20px;
}

.alert-success {
    background: rgba(16,185,129,0.1);
    border-left: 4px solid var(--success);
    color: #0b8e5e;
}

.alert-danger {
    background: rgba(239,68,68,0.1);
    border-left: 4px solid var(--danger);
    color: #b91c1c;
}

.alert-info {
    background: rgba(59,130,246,0.1);
    border-left: 4px solid var(--info);
    color: #1d4ed8;
}
</style>

<!-- Real-time update indicator -->
<div class="real-time-indicator" id="realTimeIndicator">
    <i class="fas fa-sync-alt fa-spin"></i>
    <span>Job status updated</span>
</div>

<div class="details-wrapper">
    <!-- Page Header -->
    <div class="page-header">
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <h1>
                    <i class="fas fa-briefcase"></i>
                    <?php echo htmlspecialchars($job['title'] ?? ''); ?>
                </h1>
                <p>Posted <?php echo getTimeAgo($job['created_at'] ?? ''); ?> • <?php echo $job['total_applications'] ?? 0; ?> applicant(s)</p>
            </div>
            <a href="jobs.php?view=<?php echo $view; ?>" class="btn btn-light rounded-pill px-4 hover-lift">
                <i class="fas fa-arrow-left me-2"></i>Back to Jobs
            </a>
        </div>
    </div>

    <!-- Alert Messages -->
    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle me-2"></i>
            <?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="fas fa-exclamation-circle me-2"></i>
            <?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Application Status (if applied) -->
    <?php if (($job['has_applied'] ?? 0) > 0): ?>
        <div class="application-status-card <?php echo $job['application_status'] ?? 'pending'; ?>">
            <div class="application-status-icon">
                <?php if (($job['application_status'] ?? '') === 'pending'): ?>
                    <i class="fas fa-clock text-warning"></i>
                <?php elseif (($job['application_status'] ?? '') === 'accepted'): ?>
                    <i class="fas fa-check-circle text-success"></i>
                <?php elseif (($job['application_status'] ?? '') === 'rejected'): ?>
                    <i class="fas fa-times-circle text-danger"></i>
                <?php else: ?>
                    <i class="fas fa-clock text-warning"></i>
                <?php endif; ?>
            </div>
            <div class="application-status-content">
                <h4>Application <?php echo ucfirst($job['application_status'] ?? 'pending'); ?></h4>
                <p>
                    <?php if (($job['application_status'] ?? '') === 'pending'): ?>
                        Your application is pending review. The homeowner will respond soon.
                    <?php elseif (($job['application_status'] ?? '') === 'accepted'): ?>
                        Congratulations! Your application has been accepted. The job will start soon.
                    <?php elseif (($job['application_status'] ?? '') === 'rejected'): ?>
                        Your application was not selected. Keep looking for other opportunities!
                    <?php else: ?>
                        Your application is pending review. The homeowner will respond soon.
                    <?php endif; ?>
                </p>
            </div>
        </div>
    <?php endif; ?>

    <!-- Main Content Grid -->
    <div class="content-grid">
        <!-- Left Column - Job Details -->
        <div>
            <!-- Basic Info Card -->
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title">
                        <i class="fas fa-info-circle"></i>
                        Job Information
                    </h5>
                </div>

                <div class="info-grid">
                    <div class="info-item">
                        <div class="info-label">Category</div>
                        <div class="info-value"><?php echo ucfirst($job['category'] ?? 'General'); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Location</div>
                        <div class="info-value"><?php echo htmlspecialchars($job['location'] ?? ''); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Budget</div>
                        <div class="info-value">
                            <?php 
                            if (($job['budget_type'] ?? '') === 'fixed' && !empty($job['budget'])) {
                                echo '$' . number_format($job['budget'], 2);
                                echo '<small> Fixed</small>';
                            } elseif (($job['budget_type'] ?? '') === 'hourly' && !empty($job['budget'])) {
                                echo '$' . number_format($job['budget'], 2) . '/hr';
                            } else {
                                echo 'Negotiable';
                            }
                            ?>
                        </div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Duration</div>
                        <div class="info-value"><?php echo htmlspecialchars($job['duration'] ?? 'Not specified'); ?></div>
                    </div>
                </div>

                <h6 class="fw-bold mb-3">Description</h6>
                <div class="job-description">
                    <?php echo nl2br(htmlspecialchars($job['description'] ?? '')); ?>
                </div>
            </div>

            <!-- Skills Card -->
            <?php if (!empty($job['required_skills'])): ?>
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title">
                        <i class="fas fa-tools"></i>
                        Required Skills
                    </h5>
                </div>
                <div class="skills-container">
                    <?php 
                    $skills = explode(', ', $job['required_skills']);
                    foreach ($skills as $skill): 
                    ?>
                        <span class="skill-tag">
                            <i class="fas fa-check-circle me-1"></i>
                            <?php echo htmlspecialchars($skill); ?>
                        </span>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Photos Card -->
            <?php if (!empty($photos)): ?>
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title">
                        <i class="fas fa-images"></i>
                        Job Photos (<?php echo count($photos); ?>)
                    </h5>
                </div>
                <div class="photos-grid">
                    <?php foreach ($photos as $photo): ?>
                        <div class="photo-item" onclick="showPhoto('<?php echo url('uploads/jobs/' . ($photo['photo_path'] ?? '')); ?>')">
                            <img src="<?php echo url('uploads/jobs/' . ($photo['photo_path'] ?? '')); ?>" alt="Job photo">
                            <div class="photo-overlay">
                                <small>Click to enlarge</small>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Right Column - Homeowner & Actions -->
        <div>
            <!-- Homeowner Card -->
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title">
                        <i class="fas fa-user-tie"></i>
                        Homeowner
                    </h5>
                </div>
                <div class="homeowner-card">
                    <?php
                    $homeowner_avatar_url = getJobDetailsAvatarUrl(
                        $job['homeowner_avatar'] ?? null,
                        $job['first_name'] ?? '',
                        $job['last_name'] ?? '',
                        80
                    );
                    ?>
                    <img src="<?php echo $homeowner_avatar_url; ?>" 
                         alt="Homeowner" 
                         class="homeowner-avatar-large">
                    <div class="homeowner-info">
                        <h3><?php echo htmlspecialchars(($job['first_name'] ?? '') . ' ' . ($job['last_name'] ?? '')); ?></h3>
                        <p><i class="fas fa-map-marker-alt me-2 text-primary"></i><?php echo htmlspecialchars($job['location'] ?? ''); ?></p>
                        <p><i class="fas fa-phone me-2 text-primary"></i><?php echo htmlspecialchars($job['homeowner_phone'] ?? 'Not provided'); ?></p>
                        <p><i class="fas fa-envelope me-2 text-primary"></i><?php echo htmlspecialchars($job['homeowner_email'] ?? 'Not provided'); ?></p>
                    </div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title">
                        <i class="fas fa-tasks"></i>
                        Actions
                    </h5>
                </div>
                
                <?php if ($view === 'available' && ($job['has_applied'] ?? 0) == 0): ?>
                    <p class="text-muted mb-4">Ready to apply for this job? Submit your application now!</p>
                    <div class="action-buttons">
                        <a href="apply-job.php?id=<?php echo $job['id']; ?>" class="btn btn-primary">
                            <i class="fas fa-paper-plane"></i> Apply Now
                        </a>
                    </div>
                <?php elseif ($view === 'my'): ?>
                    <?php if (($job['status'] ?? '') === 'assigned'): ?>
                        <p class="text-muted mb-4">This job has been assigned to you. Ready to start?</p>
                        <div class="action-buttons">
                            <a href="start-job.php?id=<?php echo $job['id']; ?>" class="btn btn-success">
                                <i class="fas fa-play"></i> Start Job
                            </a>
                            <a href="messages.php?homeowner=<?php echo $job['homeowner_id'] ?? ''; ?>" class="btn btn-outline">
                                <i class="fas fa-comment"></i> Message
                            </a>
                        </div>
                    <?php elseif (($job['status'] ?? '') === 'in_progress'): ?>
                        <p class="text-muted mb-4">Job is in progress. Mark as complete when done.</p>
                        <div class="action-buttons">
                            <a href="complete-job.php?id=<?php echo $job['id']; ?>" class="btn btn-success">
                                <i class="fas fa-check-double"></i> Complete Job
                            </a>
                            <a href="messages.php?homeowner=<?php echo $job['homeowner_id'] ?? ''; ?>" class="btn btn-outline">
                                <i class="fas fa-comment"></i> Message
                            </a>
                        </div>
                    <?php elseif (($job['status'] ?? '') === 'completed'): ?>
                        <div class="alert alert-success">
                            <i class="fas fa-check-circle me-2"></i> This job has been completed!
                        </div>
                    <?php elseif (($job['status'] ?? '') === 'cancelled'): ?>
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-circle me-2"></i> This job has been cancelled.
                        </div>
                    <?php endif; ?>
                <?php elseif ($view === 'available' && ($job['has_applied'] ?? 0) > 0): ?>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i> You have already applied for this job.
                    </div>
                <?php endif; ?>
            </div>

            <!-- Other Applicants (for my jobs) -->
            <?php if ($view === 'my' && !empty($other_applicants)): ?>
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title">
                        <i class="fas fa-users"></i>
                        Other Applicants (<?php echo count($other_applicants); ?>)
                    </h5>
                </div>
                
                <?php foreach ($other_applicants as $applicant): ?>
                    <div class="applicant-item">
                        <?php
                        $applicant_avatar = getJobDetailsAvatarUrl(
                            $applicant['avatar'] ?? null,
                            $applicant['first_name'] ?? '',
                            $applicant['last_name'] ?? '',
                            50
                        );
                        ?>
                        <img src="<?php echo $applicant_avatar; ?>" alt="" class="applicant-avatar">
                        <div class="applicant-info">
                            <div class="applicant-name">
                                <?php echo htmlspecialchars(($applicant['first_name'] ?? '') . ' ' . ($applicant['last_name'] ?? '')); ?>
                            </div>
                            <div class="applicant-meta">
                                <span><i class="fas fa-dollar-sign"></i> $<?php echo number_format($applicant['proposed_rate'] ?? 0, 2); ?>/hr</span>
                                <span><i class="fas fa-star"></i> <?php echo number_format($applicant['rating_avg'] ?? 0, 1); ?></span>
                            </div>
                        </div>
                        <span class="badge bg-<?php 
                            echo ($applicant['status'] ?? '') === 'pending' ? 'warning' : 
                                (($applicant['status'] ?? '') === 'accepted' ? 'success' : 'danger'); 
                        ?>">
                            <?php echo ucfirst($applicant['status'] ?? 'pending'); ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Photo Modal -->
<div class="modal fade" id="photoModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Job Photo</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center">
                <img src="" id="modalPhoto" class="img-fluid rounded" style="max-height: 70vh;">
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
// Show photo modal
function showPhoto(src) {
    document.getElementById('modalPhoto').src = src;
    new bootstrap.Modal(document.getElementById('photoModal')).show();
}

// Real-time updates
let lastUpdate = new Date().toISOString();

function showRealTimeIndicator() {
    const indicator = document.getElementById('realTimeIndicator');
    indicator.classList.add('show');
    setTimeout(() => indicator.classList.remove('show'), 3000);
}

async function checkForUpdates() {
    try {
        const response = await fetch(`../../ajax/get-job-updates.php?last_update=${encodeURIComponent(lastUpdate)}&job_id=<?php echo $job_id; ?>`);
        const data = await response.json();
        
        if (data.success && data.updated) {
            showRealTimeIndicator();
            
            // Update application status if changed
            if (data.application_status) {
                updateApplicationStatus(data.application_status);
            }
            
            // Update job status if changed
            if (data.job_status) {
                updateJobStatus(data.job_status);
            }
            
            lastUpdate = data.current_time;
        }
    } catch (error) {
        console.error('Error checking for updates:', error);
    }
}

function updateApplicationStatus(status) {
    const statusCard = document.querySelector('.application-status-card');
    if (statusCard) {
        statusCard.className = `application-status-card ${status}`;
        const icon = statusCard.querySelector('.application-status-icon i');
        const title = statusCard.querySelector('h4');
        const message = statusCard.querySelector('p');
        
        if (status === 'accepted') {
            icon.className = 'fas fa-check-circle text-success';
            title.textContent = 'Application Accepted';
            message.textContent = 'Congratulations! Your application has been accepted. The job will start soon.';
        } else if (status === 'rejected') {
            icon.className = 'fas fa-times-circle text-danger';
            title.textContent = 'Application Rejected';
            message.textContent = 'Your application was not selected. Keep looking for other opportunities!';
        }
    }
}

function updateJobStatus(status) {
    // Reload page if job status changes significantly
    location.reload();
}

// Check for updates every 10 seconds
setInterval(checkForUpdates, 10000);

// Check immediately on page load
setTimeout(checkForUpdates, 2000);

// WebSocket for instant updates
if ('WebSocket' in window) {
    try {
        const ws = new WebSocket(`ws://${window.location.host}/handyman_platform/ws?user_id=<?php echo $user_id; ?>`);
        
        ws.onmessage = function(event) {
            const data = JSON.parse(event.data);
            if (data.type === 'application_update' || data.type === 'job_update') {
                if (data.job_id == <?php echo $job_id; ?>) {
                    checkForUpdates();
                }
            }
        };
    } catch (e) {
        console.log('WebSocket not available');
    }
}
</script>

<?php
require_once '../../includes/components/footer.php';
ob_end_flush();
?>