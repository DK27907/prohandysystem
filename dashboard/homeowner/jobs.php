<?php
// Start output buffering
ob_start();

// Define URL helper function
function url($path = '') {
    $base_url = '/handyman_platform';
    $path = ltrim($path, '/');
    return $base_url . '/' . $path;
}

// Define time ago function
function getTimeAgo($datetime) {
    if (empty($datetime)) return 'N/A';
    $time = strtotime($datetime);
    $now = time();
    $diff = $now - $time;
    
    if ($diff < 60) return 'Just now';
    if ($diff < 3600) return floor($diff / 60) . ' minute' . (floor($diff / 60) > 1 ? 's' : '') . ' ago';
    if ($diff < 86400) return floor($diff / 3600) . ' hour' . (floor($diff / 3600) > 1 ? 's' : '') . ' ago';
    if ($diff < 604800) return floor($diff / 86400) . ' day' . (floor($diff / 86400) > 1 ? 's' : '') . ' ago';
    return date('M d, Y', $time);
}

// Helper function to generate clean avatar URL
function getJobAvatarUrl($avatar, $first_name, $last_name, $size = 40) {
    if (!empty($avatar) && $avatar !== 'default-avatar.png' && $avatar !== 'null') {
        $file_path = dirname(__DIR__, 2) . '/uploads/profiles/' . $avatar;
        if (file_exists($file_path)) {
            return '/handyman_platform/uploads/profiles/' . $avatar . '?t=' . time();
        }
    }
    // Use ui-avatars.com for crisp, clear initials
    $name = urlencode($first_name . ' ' . $last_name);
    return "https://ui-avatars.com/api/?name={$name}&size={$size}&background=667eea&color=fff&bold=true&length=2";
}

define('PAGE_TITLE', 'My Jobs');

// Required includes
require_once __DIR__ . '/../../includes/config/constants.php';
require_once __DIR__ . '/../../includes/config/database.php';
require_once __DIR__ . '/../../includes/config/session.php';
require_once __DIR__ . '/../../includes/functions/profile_functions.php';
require_once __DIR__ . '/../../includes/functions/notification_functions.php';
require_once __DIR__ . '/../../includes/functions/rating_functions.php';

// Require login and homeowner role
requireLogin();
if (!isHomeowner()) {
    header('Location: ' . url('index.php'));
    exit();
}

$user_id = $_SESSION['user_id'];
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';

// Handle AJAX requests for real-time updates
if (isset($_GET['ajax']) && $_GET['ajax'] == 'get_stats') {
    header('Content-Type: application/json');
    
    try {
        global $pdo;
        
        // Get updated stats
        $stmt = $pdo->prepare("
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) as open,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = 'assigned' THEN 1 ELSE 0 END) as assigned,
                SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
                SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled
            FROM jobs 
            WHERE homeowner_id = ?
        ");
        $stmt->execute([$user_id]);
        $stats = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Get unread notifications count
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
        $stmt->execute([$user_id]);
        $notifications = $stmt->fetchColumn();
        
        // Get recent applications count
        $stmt = $pdo->prepare("
            SELECT COUNT(*) 
            FROM job_applications ja
            JOIN jobs j ON ja.job_id = j.id
            WHERE j.homeowner_id = ? AND ja.status = 'pending'
        ");
        $stmt->execute([$user_id]);
        $new_applications = $stmt->fetchColumn();
        
        echo json_encode([
            'success' => true,
            'stats' => $stats,
            'notifications' => $notifications,
            'new_applications' => $new_applications,
            'timestamp' => time()
        ]);
        exit();
        
    } catch (Exception $e) {
        echo json_encode(['success' => false]);
        exit();
    }
}

// Handle job application actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $response = ['success' => false, 'message' => ''];
    
    switch ($_POST['action']) {
        case 'accept_application':
            if (isset($_POST['application_id'])) {
                $application_id = intval($_POST['application_id']);
                
                try {
                    global $pdo;
                    $pdo->beginTransaction();
                    
                    // Get application details
                    $stmt = $pdo->prepare("
                        SELECT ja.*, j.id as job_id, j.title, ja.handyman_id
                        FROM job_applications ja
                        JOIN jobs j ON ja.job_id = j.id
                        WHERE ja.id = ? AND j.homeowner_id = ?
                    ");
                    $stmt->execute([$application_id, $user_id]);
                    $application = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if (!$application) {
                        throw new Exception('Application not found');
                    }
                    
                    // Update application status
                    $stmt = $pdo->prepare("UPDATE job_applications SET status = 'accepted' WHERE id = ?");
                    $stmt->execute([$application_id]);
                    
                    // Reject other applications
                    $stmt = $pdo->prepare("
                        UPDATE job_applications 
                        SET status = 'rejected' 
                        WHERE job_id = ? AND id != ?
                    ");
                    $stmt->execute([$application['job_id'], $application_id]);
                    
                    // Update job status and assign handyman
                    $stmt = $pdo->prepare("
                        UPDATE jobs 
                        SET status = 'assigned', handyman_id = ? 
                        WHERE id = ?
                    ");
                    $stmt->execute([$application['handyman_id'], $application['job_id']]);
                    
                    // Create notification for handyman
                    $stmt = $pdo->prepare("
                        INSERT INTO notifications (user_id, type, message, reference_id, created_at)
                        VALUES (?, 'application_accepted', ?, ?, NOW())
                    ");
                    $message = "Your application for job '{$application['title']}' has been accepted!";
                    $stmt->execute([$application['handyman_id'], $message, $application['job_id']]);
                    
                    $pdo->commit();
                    
                    $response['success'] = true;
                    $response['message'] = 'Application accepted successfully';
                    
                } catch (Exception $e) {
                    $pdo->rollBack();
                    $response['message'] = 'Failed to accept application: ' . $e->getMessage();
                }
            }
            break;
            
        case 'reject_application':
            if (isset($_POST['application_id'])) {
                $application_id = intval($_POST['application_id']);
                
                try {
                    global $pdo;
                    
                    $stmt = $pdo->prepare("
                        UPDATE job_applications 
                        SET status = 'rejected' 
                        WHERE id = ? AND job_id IN (SELECT id FROM jobs WHERE homeowner_id = ?)
                    ");
                    $stmt->execute([$application_id, $user_id]);
                    
                    $response['success'] = true;
                    $response['message'] = 'Application rejected';
                    
                } catch (Exception $e) {
                    $response['message'] = 'Failed to reject application';
                }
            }
            break;
            
        case 'mark_completed':
            if (isset($_POST['job_id'])) {
                $job_id = intval($_POST['job_id']);
                
                try {
                    global $pdo;
                    
                    $stmt = $pdo->prepare("
                        UPDATE jobs 
                        SET status = 'completed', completed_at = NOW() 
                        WHERE id = ? AND homeowner_id = ?
                    ");
                    $stmt->execute([$job_id, $user_id]);
                    
                    // Get handyman_id for notification
                    $stmt = $pdo->prepare("SELECT handyman_id, title FROM jobs WHERE id = ?");
                    $stmt->execute([$job_id]);
                    $job = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($job && $job['handyman_id']) {
                        // Create notification for handyman
                        $stmt = $pdo->prepare("
                            INSERT INTO notifications (user_id, type, message, reference_id, created_at)
                            VALUES (?, 'job_completed', ?, ?, NOW())
                        ");
                        $message = "Job '{$job['title']}' has been marked as completed. Please wait for your review.";
                        $stmt->execute([$job['handyman_id'], $message, $job_id]);
                    }
                    
                    $response['success'] = true;
                    $response['message'] = 'Job marked as completed';
                    
                } catch (Exception $e) {
                    $response['message'] = 'Failed to mark job as completed';
                }
            }
            break;
            
        case 'submit_review':
            if (isset($_POST['job_id']) && isset($_POST['handyman_id']) && isset($_POST['rating']) && isset($_POST['review'])) {
                $job_id = intval($_POST['job_id']);
                $handyman_id = intval($_POST['handyman_id']);
                $rating = intval($_POST['rating']);
                $review = trim($_POST['review']);
                
                if ($rating < 1 || $rating > 5) {
                    $response['message'] = 'Please select a valid rating (1-5 stars)';
                } elseif (empty($review)) {
                    $response['message'] = 'Please provide a review comment';
                } else {
                    try {
                        global $pdo;
                        
                        // Check if already reviewed
                        $stmt = $pdo->prepare("
                            SELECT id FROM handyman_reviews 
                            WHERE job_id = ? AND homeowner_id = ?
                        ");
                        $stmt->execute([$job_id, $user_id]);
                        
                        if ($stmt->fetch()) {
                            $response['message'] = 'You have already reviewed this job';
                        } else {
                            // Insert review
                            $stmt = $pdo->prepare("
                                INSERT INTO handyman_reviews 
                                (job_id, handyman_id, homeowner_id, rating, comment, created_at)
                                VALUES (?, ?, ?, ?, ?, NOW())
                            ");
                            $stmt->execute([$job_id, $handyman_id, $user_id, $rating, $review]);
                            
                            // Update handyman average rating
                            $stmt = $pdo->prepare("
                                UPDATE handyman_profiles 
                                SET rating_avg = (
                                    SELECT AVG(rating) 
                                    FROM handyman_reviews 
                                    WHERE handyman_id = ?
                                ),
                                jobs_completed = jobs_completed + 1
                                WHERE user_id = ?
                            ");
                            $stmt->execute([$handyman_id, $handyman_id]);
                            
                            // Create notification for handyman
                            $stmt = $pdo->prepare("
                                INSERT INTO notifications (user_id, type, message, reference_id, created_at)
                                VALUES (?, 'new_review', ?, ?, NOW())
                            ");
                            $message = "You received a {$rating}-star review!";
                            $stmt->execute([$handyman_id, $message, $job_id]);
                            
                            // Update review status in jobs table
                            $stmt = $pdo->prepare("
                                UPDATE jobs SET review_submitted = 1 WHERE id = ?
                            ");
                            $stmt->execute([$job_id]);
                            
                            $response['success'] = true;
                            $response['message'] = 'Review submitted successfully';
                        }
                    } catch (Exception $e) {
                        $response['message'] = 'Failed to submit review: ' . $e->getMessage();
                    }
                }
            }
            break;
    }
    
    // If AJAX request
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        header('Content-Type: application/json');
        echo json_encode($response);
        exit();
    } else {
        $_SESSION[$response['success'] ? 'success_message' : 'error_message'] = $response['message'];
        header('Location: ' . url('dashboard/homeowner/jobs.php?status=' . $status_filter));
        exit();
    }
}

// Get jobs with applications and handyman details
try {
    global $pdo;
    
    // First, add review_submitted column if it doesn't exist
    $stmt = $pdo->query("SHOW COLUMNS FROM jobs LIKE 'review_submitted'");
    if ($stmt->rowCount() == 0) {
        $pdo->exec("ALTER TABLE jobs ADD COLUMN review_submitted TINYINT(1) DEFAULT 0 AFTER completed_at");
    }
    
    $query = "
        SELECT 
            j.*,
            COALESCE(
                (SELECT COUNT(*) FROM job_views WHERE job_id = j.id), 0
            ) as view_count,
            COALESCE(
                (SELECT COUNT(*) FROM job_applications WHERE job_id = j.id), 0
            ) as application_count,
            COALESCE(
                (SELECT COUNT(*) FROM job_applications WHERE job_id = j.id AND status = 'pending'), 0
            ) as pending_applications,
            u.id as handyman_user_id,
            u.first_name as handyman_first_name,
            u.last_name as handyman_last_name,
            u.avatar as handyman_avatar,
            u.phone as handyman_phone,
            u.email as handyman_email,
            hp.rating_avg as handyman_rating,
            hp.jobs_completed as handyman_jobs,
            hp.verification_status as handyman_verification,
            (
                SELECT COUNT(*) FROM handyman_reviews 
                WHERE job_id = j.id AND homeowner_id = ?
            ) as has_reviewed
        FROM jobs j
        LEFT JOIN users u ON j.handyman_id = u.id
        LEFT JOIN handyman_profiles hp ON j.handyman_id = hp.user_id
        WHERE j.homeowner_id = ?
    ";
    
    $params = [$user_id, $user_id];
    
    if ($status_filter !== 'all') {
        $query .= " AND j.status = ?";
        $params[] = $status_filter;
    }
    
    $query .= " ORDER BY 
        CASE 
            WHEN j.status = 'pending' THEN 1
            WHEN j.status = 'assigned' THEN 2
            WHEN j.status = 'in_progress' THEN 3
            WHEN j.status = 'open' THEN 4
            WHEN j.status = 'completed' THEN 5
            WHEN j.status = 'cancelled' THEN 6
            ELSE 7
        END, j.created_at DESC";
    
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get applications for each job
    foreach ($jobs as &$job) {
        if ($job['status'] === 'open') {
            $stmt = $pdo->prepare("
                SELECT 
                    ja.*,
                    u.id as handyman_id,
                    u.first_name,
                    u.last_name,
                    u.avatar,
                    u.phone,
                    u.email,
                    hp.hourly_rate,
                    hp.years_experience,
                    hp.rating_avg,
                    hp.verification_status,
                    (SELECT GROUP_CONCAT(s.name SEPARATOR ', ') 
                     FROM handyman_skills hs 
                     JOIN skills s ON hs.skill_id = s.id 
                     WHERE hs.handyman_id = u.id) as skills
                FROM job_applications ja
                JOIN users u ON ja.handyman_id = u.id
                LEFT JOIN handyman_profiles hp ON ja.handyman_id = hp.user_id
                WHERE ja.job_id = ?
                ORDER BY ja.created_at DESC
            ");
            $stmt->execute([$job['id']]);
            $job['applications'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        
        // Get review for completed jobs
        if ($job['status'] === 'completed' && $job['handyman_user_id']) {
            $stmt = $pdo->prepare("
                SELECT * FROM handyman_reviews 
                WHERE job_id = ? AND homeowner_id = ?
            ");
            $stmt->execute([$job['id'], $user_id]);
            $job['my_review'] = $stmt->fetch(PDO::FETCH_ASSOC);
        }
    }
    
    // Get statistics
    $stats = [
        'total' => 0,
        'open' => 0,
        'pending' => 0,
        'assigned' => 0,
        'in_progress' => 0,
        'completed' => 0,
        'cancelled' => 0
    ];
    
    foreach ($jobs as $job) {
        $stats['total']++;
        if (isset($job['status'])) {
            $stats[$job['status']]++;
        }
    }
    
    // Get counts for badges
    $stmt = $pdo->prepare("
        SELECT 
            (SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0) as notifications,
            (SELECT COUNT(*) FROM job_applications ja 
             JOIN jobs j ON ja.job_id = j.id 
             WHERE j.homeowner_id = ? AND ja.status = 'pending') as applications
    ");
    $stmt->execute([$user_id, $user_id]);
    $counts = $stmt->fetch(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    error_log("Error: " . $e->getMessage());
    $jobs = [];
    $stats = [];
    $counts = ['notifications' => 0, 'applications' => 0];
}

// Store stats in session for dashboard
$_SESSION['homeowner_job_stats'] = $stats;

// Include header
require_once __DIR__ . '/../../includes/components/header.php';
?>

<style>
/* Premium Modern Design */
:root {
    --primary: #6366f1;
    --primary-dark: #4f46e5;
    --primary-light: #818cf8;
    --secondary: #8b5cf6;
    --success: #10b981;
    --warning: #f59e0b;
    --danger: #ef4444;
    --info: #3b82f6;
    --dark: #1e293b;
    --darker: #0f172a;
    --light: #f8fafc;
    --gray: #64748b;
    --gray-light: #cbd5e1;
    --gray-lighter: #e2e8f0;
    
    --gradient-primary: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
    --gradient-success: linear-gradient(135deg, #10b981 0%, #059669 100%);
    --gradient-warning: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
    --gradient-danger: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
    
    --shadow-sm: 0 1px 2px 0 rgb(0 0 0 / 0.05);
    --shadow-md: 0 4px 6px -1px rgb(0 0 0 / 0.1);
    --shadow-lg: 0 10px 15px -3px rgb(0 0 0 / 0.1);
    --shadow-xl: 0 20px 25px -5px rgb(0 0 0 / 0.1);
    --shadow-2xl: 0 25px 50px -12px rgb(0 0 0 / 0.25);
    --shadow-inner: inset 0 2px 4px 0 rgb(0 0 0 / 0.05);
    
    --radius-xs: 0.375rem;
    --radius-sm: 0.5rem;
    --radius-md: 0.75rem;
    --radius-lg: 1rem;
    --radius-xl: 1.5rem;
    --radius-2xl: 2rem;
    --radius-3xl: 2.5rem;
    --radius-full: 9999px;
}

body {
    background: var(--gradient-primary);
    min-height: 100vh;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
}

/* Premium Container */
.jobs-wrapper {
    background: rgba(255, 255, 255, 0.98);
    backdrop-filter: blur(10px);
    min-height: 100vh;
    border-radius: var(--radius-3xl) var(--radius-3xl) 0 0;
    margin-top: 20px;
    padding: 40px;
    box-shadow: 0 -20px 40px rgba(0, 0, 0, 0.1);
}

/* Premium Header */
.page-header {
    background: var(--gradient-primary);
    border-radius: var(--radius-2xl);
    padding: 40px;
    color: white;
    margin-bottom: 40px;
    position: relative;
    overflow: hidden;
    box-shadow: var(--shadow-2xl);
}

.page-header::before {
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

.page-header h1 {
    font-size: 2.5rem;
    font-weight: 800;
    margin: 0;
    letter-spacing: -0.5px;
    position: relative;
    z-index: 1;
}

.page-header p {
    opacity: 0.9;
    font-size: 1.1rem;
    margin: 10px 0 0 0;
    position: relative;
    z-index: 1;
}

/* Premium Button */
.btn-premium {
    background: rgba(255, 255, 255, 0.15);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.3);
    color: white;
    padding: 14px 32px;
    border-radius: var(--radius-full);
    font-weight: 600;
    font-size: 1rem;
    transition: all 0.3s;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 10px;
    cursor: pointer;
    box-shadow: var(--shadow-lg);
}

.btn-premium:hover {
    background: rgba(255, 255, 255, 0.25);
    border-color: rgba(255, 255, 255, 0.5);
    transform: translateY(-2px);
    box-shadow: var(--shadow-2xl);
}

/* Premium Stats Cards */
.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 20px;
    margin-bottom: 40px;
}

.stat-card {
    background: white;
    border-radius: var(--radius-xl);
    padding: 24px;
    box-shadow: var(--shadow-lg);
    transition: all 0.3s;
    cursor: pointer;
    border: 1px solid var(--gray-lighter);
    position: relative;
    overflow: hidden;
}

.stat-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: var(--gradient-primary);
    transform: scaleX(0);
    transition: transform 0.3s;
}

.stat-card:hover {
    transform: translateY(-4px);
    box-shadow: var(--shadow-2xl);
    border-color: var(--primary);
}

.stat-card:hover::before {
    transform: scaleX(1);
}

.stat-value {
    font-size: 2.5rem;
    font-weight: 800;
    line-height: 1;
    margin-bottom: 8px;
    background: var(--gradient-primary);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
    -webkit-text-fill-color: transparent;
}

.stat-label {
    color: var(--gray);
    font-size: 0.85rem;
    text-transform: uppercase;
    letter-spacing: 1px;
    font-weight: 600;
}

/* Premium Filter Tabs */
.filters {
    background: white;
    border-radius: var(--radius-xl);
    padding: 20px;
    margin-bottom: 30px;
    box-shadow: var(--shadow-lg);
    border: 1px solid var(--gray-lighter);
}

.filter-buttons {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.filter-btn {
    padding: 10px 24px;
    border-radius: var(--radius-full);
    font-weight: 600;
    font-size: 0.95rem;
    transition: all 0.3s;
    background: var(--light);
    color: var(--dark);
    border: 1px solid var(--gray-lighter);
    text-decoration: none;
    display: inline-block;
}

.filter-btn:hover {
    background: var(--gradient-primary);
    color: white;
    border-color: transparent;
    transform: translateY(-2px);
    box-shadow: var(--shadow-lg);
}

.filter-btn.active {
    background: var(--gradient-primary);
    color: white;
    border-color: transparent;
}

/* Premium Job Cards */
.job-card {
    background: white;
    border-radius: var(--radius-2xl);
    padding: 32px;
    margin-bottom: 24px;
    box-shadow: var(--shadow-lg);
    transition: all 0.3s;
    border: 1px solid var(--gray-lighter);
    position: relative;
    overflow: hidden;
}

.job-card::after {
    content: '';
    position: absolute;
    top: -50%;
    right: -50%;
    width: 200px;
    height: 200px;
    background: radial-gradient(circle, rgba(99, 102, 241, 0.05) 0%, transparent 70%);
    border-radius: 50%;
}

.job-card:hover {
    transform: translateY(-4px);
    box-shadow: var(--shadow-2xl);
    border-color: var(--primary);
}

.job-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 24px;
    position: relative;
    z-index: 1;
    flex-wrap: wrap;
    gap: 20px;
}

.job-title-section {
    flex: 1;
}

.job-title {
    font-size: 1.5rem;
    font-weight: 700;
    color: var(--dark);
    margin: 0 0 12px 0;
    line-height: 1.3;
}

.job-title a {
    color: var(--dark);
    text-decoration: none;
    transition: color 0.3s;
}

.job-title a:hover {
    color: var(--primary);
}

/* Premium Status Badges */
.status-badge {
    padding: 8px 20px;
    border-radius: var(--radius-full);
    font-size: 0.9rem;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    box-shadow: var(--shadow-sm);
}

.status-badge i {
    font-size: 0.8rem;
}

.status-open { 
    background: linear-gradient(135deg, rgba(16, 185, 129, 0.1), rgba(5, 150, 105, 0.1));
    color: var(--success);
    border: 1px solid rgba(16, 185, 129, 0.2);
}
.status-pending { 
    background: linear-gradient(135deg, rgba(245, 158, 11, 0.1), rgba(217, 119, 6, 0.1));
    color: var(--warning);
    border: 1px solid rgba(245, 158, 11, 0.2);
}
.status-assigned { 
    background: linear-gradient(135deg, rgba(59, 130, 246, 0.1), rgba(37, 99, 235, 0.1));
    color: var(--info);
    border: 1px solid rgba(59, 130, 246, 0.2);
}
.status-in_progress { 
    background: linear-gradient(135deg, rgba(99, 102, 241, 0.1), rgba(79, 70, 229, 0.1));
    color: var(--primary);
    border: 1px solid rgba(99, 102, 241, 0.2);
}
.status-completed { 
    background: linear-gradient(135deg, rgba(16, 185, 129, 0.1), rgba(5, 150, 105, 0.1));
    color: var(--success);
    border: 1px solid rgba(16, 185, 129, 0.2);
}
.status-cancelled { 
    background: linear-gradient(135deg, rgba(239, 68, 68, 0.1), rgba(220, 38, 38, 0.1));
    color: var(--danger);
    border: 1px solid rgba(239, 68, 68, 0.2);
}

/* Premium Meta Items */
.job-meta {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 20px;
}

.meta-item {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 6px 16px;
    background: var(--light);
    border-radius: var(--radius-full);
    color: var(--gray);
    font-size: 0.9rem;
    border: 1px solid var(--gray-lighter);
}

.meta-item i {
    color: var(--primary);
}

/* Premium Description */
.job-description {
    background: var(--light);
    border-radius: var(--radius-xl);
    padding: 24px;
    margin: 24px 0;
    line-height: 1.7;
    color: var(--dark);
    font-size: 0.95rem;
    border: 1px solid var(--gray-lighter);
    position: relative;
    z-index: 1;
}

/* Premium Applications Section */
.applications-section {
    margin-top: 24px;
    padding-top: 24px;
    border-top: 2px dashed var(--gray-lighter);
}

.applications-title {
    font-size: 1.1rem;
    font-weight: 700;
    margin-bottom: 20px;
    color: var(--dark);
    display: flex;
    align-items: center;
    gap: 10px;
}

.applications-title i {
    color: var(--primary);
}

.applications-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
    gap: 20px;
}

.application-card {
    background: white;
    border-radius: var(--radius-xl);
    padding: 20px;
    border: 1px solid var(--gray-lighter);
    transition: all 0.3s;
    box-shadow: var(--shadow-md);
}

.application-card:hover {
    transform: translateY(-4px);
    box-shadow: var(--shadow-xl);
    border-color: var(--primary);
}

.applicant-info {
    display: flex;
    align-items: center;
    gap: 15px;
    margin-bottom: 15px;
}

.applicant-avatar {
    width: 60px;
    height: 60px;
    border-radius: var(--radius-lg);
    object-fit: cover;
    border: 3px solid white;
    box-shadow: var(--shadow-lg);
    background: var(--primary);
}

.applicant-avatar[src*="ui-avatars.com"] {
    object-fit: contain;
}

.applicant-details {
    flex: 1;
}

.applicant-name {
    font-weight: 700;
    color: var(--dark);
    margin: 0 0 5px 0;
    font-size: 1rem;
}

.applicant-rating {
    color: var(--gray);
    font-size: 0.85rem;
    display: flex;
    align-items: center;
    gap: 5px;
}

.applicant-skills {
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
    margin-bottom: 15px;
}

.skill-tag {
    background: rgba(99, 102, 241, 0.1);
    color: var(--primary);
    padding: 4px 12px;
    border-radius: var(--radius-full);
    font-size: 0.75rem;
    font-weight: 600;
    border: 1px solid rgba(99, 102, 241, 0.2);
}

.application-meta {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 15px;
    font-size: 0.85rem;
    color: var(--gray);
}

.application-actions {
    display: flex;
    gap: 10px;
}

.btn-application {
    flex: 1;
    padding: 10px;
    border-radius: var(--radius-full);
    font-size: 0.85rem;
    font-weight: 600;
    border: none;
    cursor: pointer;
    transition: all 0.3s;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 5px;
}

.btn-accept {
    background: var(--gradient-success);
    color: white;
}

.btn-accept:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-lg);
}

.btn-reject {
    background: white;
    border: 1px solid var(--danger);
    color: var(--danger);
}

.btn-reject:hover {
    background: var(--danger);
    color: white;
}

/* Premium Assigned Handyman Section */
.assigned-handyman {
    background: linear-gradient(135deg, rgba(99, 102, 241, 0.05), rgba(139, 92, 246, 0.05));
    border-radius: var(--radius-xl);
    padding: 24px;
    margin: 24px 0;
    border: 1px solid rgba(99, 102, 241, 0.2);
    position: relative;
    z-index: 1;
}

.assigned-header {
    display: flex;
    align-items: center;
    gap: 20px;
    margin-bottom: 20px;
}

.assigned-avatar {
    width: 80px;
    height: 80px;
    border-radius: var(--radius-lg);
    object-fit: cover;
    border: 4px solid white;
    box-shadow: var(--shadow-xl);
    background: var(--primary);
}

.assigned-avatar[src*="ui-avatars.com"] {
    object-fit: contain;
}

.assigned-info {
    flex: 1;
}

.assigned-info h4 {
    font-size: 1.2rem;
    font-weight: 700;
    margin: 0 0 8px 0;
    color: var(--dark);
}

.assigned-info p {
    margin: 0;
    color: var(--gray);
    font-size: 0.95rem;
    display: flex;
    align-items: center;
    gap: 5px;
}

/* Premium Review Section */
.review-section {
    background: white;
    border-radius: var(--radius-xl);
    padding: 20px;
    margin-top: 20px;
    border: 1px solid var(--gray-lighter);
}

.review-header {
    display: flex;
    align-items: center;
    gap: 15px;
    margin-bottom: 15px;
}

.review-stars {
    color: #fbbf24;
    font-size: 1.2rem;
}

.review-stars i {
    margin-right: 2px;
}

.review-content {
    color: var(--dark);
    line-height: 1.7;
    font-size: 0.95rem;
}

.review-meta {
    margin-top: 15px;
    padding-top: 15px;
    border-top: 1px dashed var(--gray-lighter);
    font-size: 0.85rem;
    color: var(--gray);
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.btn-review {
    background: var(--gradient-primary);
    color: white;
    padding: 12px 24px;
    border-radius: var(--radius-full);
    font-weight: 600;
    font-size: 0.95rem;
    border: none;
    cursor: pointer;
    transition: all 0.3s;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    box-shadow: var(--shadow-md);
}

.btn-review:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-xl);
}

.btn-review i {
    font-size: 1rem;
}

/* Premium Rating Modal */
.rating-modal .modal-content {
    border-radius: var(--radius-2xl);
    border: none;
    box-shadow: var(--shadow-2xl);
    overflow: hidden;
}

.rating-modal .modal-header {
    background: var(--gradient-primary);
    color: white;
    padding: 24px 32px;
    border: none;
}

.rating-modal .modal-header .btn-close {
    filter: brightness(0) invert(1);
    opacity: 0.8;
}

.rating-modal .modal-header .btn-close:hover {
    opacity: 1;
}

.rating-modal .modal-body {
    padding: 32px;
}

.rating-modal .modal-footer {
    padding: 24px 32px;
    border-top: 1px solid var(--gray-lighter);
}

.rating-stars {
    display: flex;
    justify-content: center;
    gap: 15px;
    font-size: 2.5rem;
    color: #fbbf24;
    cursor: pointer;
    margin: 30px 0;
}

.rating-stars i {
    transition: all 0.3s;
}

.rating-stars i:hover {
    transform: scale(1.2);
}

/* Premium New Badge */
.new-badge {
    background: var(--gradient-danger);
    color: white;
    font-size: 0.7rem;
    padding: 4px 10px;
    border-radius: var(--radius-full);
    margin-left: 10px;
    animation: pulse 2s infinite;
    display: inline-block;
}

@keyframes pulse {
    0%, 100% { transform: scale(1); opacity: 1; }
    50% { transform: scale(1.05); opacity: 0.9; }
}

/* Premium Verified Badge */
.verified-badge {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    background: rgba(16, 185, 129, 0.1);
    color: var(--success);
    padding: 4px 12px;
    border-radius: var(--radius-full);
    font-size: 0.7rem;
    font-weight: 600;
    border: 1px solid rgba(16, 185, 129, 0.2);
}

/* Premium Footer */
.job-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 20px;
    margin-top: 24px;
    padding-top: 24px;
    border-top: 2px dashed var(--gray-lighter);
}

.stat-badge {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 8px 20px;
    background: var(--light);
    border-radius: var(--radius-full);
    font-size: 0.9rem;
    color: var(--dark);
    border: 1px solid var(--gray-lighter);
}

.stat-badge i {
    color: var(--primary);
}

.stat-badge.highlight {
    background: rgba(239, 68, 68, 0.1);
    color: var(--danger);
    border-color: rgba(239, 68, 68, 0.3);
}

/* Premium Action Buttons */
.job-actions {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
}

.btn-premium-sm {
    padding: 10px 24px;
    border-radius: var(--radius-full);
    font-weight: 600;
    font-size: 0.9rem;
    transition: all 0.3s;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    border: none;
    cursor: pointer;
}

.btn-primary-sm {
    background: var(--gradient-primary);
    color: white;
    box-shadow: var(--shadow-md);
}

.btn-primary-sm:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-xl);
}

.btn-outline-sm {
    background: white;
    border: 1px solid var(--primary);
    color: var(--primary);
}

.btn-outline-sm:hover {
    background: var(--gradient-primary);
    color: white;
    border-color: transparent;
    transform: translateY(-2px);
    box-shadow: var(--shadow-lg);
}

.btn-success-sm {
    background: var(--gradient-success);
    color: white;
}

.btn-success-sm:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-xl);
}

.btn-danger-sm {
    background: white;
    border: 1px solid var(--danger);
    color: var(--danger);
}

.btn-danger-sm:hover {
    background: var(--danger);
    color: white;
}

/* Premium Empty State */
.empty-state {
    text-align: center;
    padding: 80px 40px;
    background: white;
    border-radius: var(--radius-2xl);
    box-shadow: var(--shadow-xl);
    border: 1px solid var(--gray-lighter);
}

.empty-state i {
    font-size: 5rem;
    color: var(--gray-lighter);
    margin-bottom: 24px;
}

.empty-state h3 {
    font-weight: 700;
    color: var(--dark);
    margin-bottom: 12px;
    font-size: 1.8rem;
}

.empty-state p {
    color: var(--gray);
    margin-bottom: 32px;
    font-size: 1rem;
}

/* Premium Toast */
.toast-container {
    position: fixed;
    top: 20px;
    right: 20px;
    z-index: 9999;
    max-width: 350px;
}

.toast-notification {
    background: white;
    border-radius: var(--radius-lg);
    padding: 16px 20px;
    margin-bottom: 10px;
    box-shadow: var(--shadow-2xl);
    display: flex;
    align-items: center;
    gap: 15px;
    animation: slideInRight 0.3s ease;
    border-left: 4px solid;
    border: 1px solid var(--gray-lighter);
}

/* Premium Real-time Indicator */
.real-time-indicator {
    position: fixed;
    bottom: 20px;
    right: 20px;
    background: var(--gradient-success);
    color: white;
    padding: 14px 28px;
    border-radius: var(--radius-full);
    box-shadow: var(--shadow-2xl);
    display: none;
    align-items: center;
    gap: 12px;
    z-index: 9998;
    animation: slideInUp 0.3s ease;
    border: 1px solid rgba(255, 255, 255, 0.2);
    backdrop-filter: blur(10px);
}

/* Responsive Design */
@media (max-width: 768px) {
    .jobs-wrapper { padding: 20px; }
    .page-header { padding: 30px; }
    .page-header h1 { font-size: 2rem; }
    .stats-grid { grid-template-columns: repeat(2, 1fr); }
    .job-header { flex-direction: column; }
    .job-status { align-self: flex-start; }
    .assigned-header { flex-direction: column; text-align: center; }
    .applications-grid { grid-template-columns: 1fr; }
}

@media (max-width: 480px) {
    .stats-grid { grid-template-columns: 1fr; }
    .job-meta { flex-direction: column; }
    .meta-item { width: 100%; }
    .job-footer { flex-direction: column; }
    .job-stats { width: 100%; }
    .job-actions { width: 100%; }
    .btn-premium-sm { flex: 1; }
}
</style>

<!-- Toast Container -->
<div class="toast-container" id="toastContainer"></div>

<!-- Real-time indicator -->
<div class="real-time-indicator" id="realTimeIndicator">
    <i class="fas fa-sync-alt fa-spin"></i>
    <span>New applications available</span>
    <button class="btn btn-sm btn-light ms-3" onclick="location.reload()">Refresh</button>
</div>

<div class="jobs-wrapper">
    <!-- Premium Header -->
    <div class="page-header">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div>
                <h1>
                    <i class="fas fa-briefcase me-3"></i>
                    My Jobs
                </h1>
                <p>Manage and track all your posted jobs</p>
            </div>
            <div class="d-flex gap-3">
                <div class="notification-badge">
                    <a href="<?php echo url('notifications.php'); ?>" class="btn-premium">
                        <i class="fas fa-bell"></i>
                        <?php if ($counts['notifications'] > 0): ?>
                            <span class="badge bg-danger"><?php echo $counts['notifications']; ?></span>
                        <?php endif; ?>
                    </a>
                </div>
                <a href="<?php echo url('public/post-job.php'); ?>" class="btn-premium">
                    <i class="fas fa-plus-circle"></i> Post New Job
                </a>
            </div>
        </div>
    </div>

    <!-- Premium Statistics -->
    <div class="stats-grid" id="statsGrid">
        <div class="stat-card" onclick="window.location.href='?status=all'">
            <div class="stat-value" id="totalJobs"><?php echo $stats['total'] ?? 0; ?></div>
            <div class="stat-label">Total Jobs</div>
        </div>
        <div class="stat-card" onclick="window.location.href='?status=open'">
            <div class="stat-value" id="openJobs"><?php echo $stats['open'] ?? 0; ?></div>
            <div class="stat-label">Open</div>
        </div>
        <div class="stat-card" onclick="window.location.href='?status=pending'">
            <div class="stat-value" id="pendingJobs"><?php echo $stats['pending'] ?? 0; ?></div>
            <div class="stat-label">Pending</div>
        </div>
        <div class="stat-card" onclick="window.location.href='?status=in_progress'">
            <div class="stat-value" id="progressJobs"><?php echo $stats['in_progress'] ?? 0; ?></div>
            <div class="stat-label">In Progress</div>
        </div>
        <div class="stat-card" onclick="window.location.href='?status=completed'">
            <div class="stat-value" id="completedJobs"><?php echo $stats['completed'] ?? 0; ?></div>
            <div class="stat-label">Completed</div>
        </div>
    </div>

    <!-- Premium Filters -->
    <div class="filters">
        <div class="filter-buttons">
            <a href="?status=all" class="filter-btn <?php echo $status_filter === 'all' ? 'active' : ''; ?>">All Jobs</a>
            <a href="?status=open" class="filter-btn <?php echo $status_filter === 'open' ? 'active' : ''; ?>">Open</a>
            <a href="?status=pending" class="filter-btn <?php echo $status_filter === 'pending' ? 'active' : ''; ?>">Pending</a>
            <a href="?status=assigned" class="filter-btn <?php echo $status_filter === 'assigned' ? 'active' : ''; ?>">Assigned</a>
            <a href="?status=in_progress" class="filter-btn <?php echo $status_filter === 'in_progress' ? 'active' : ''; ?>">In Progress</a>
            <a href="?status=completed" class="filter-btn <?php echo $status_filter === 'completed' ? 'active' : ''; ?>">Completed</a>
            <a href="?status=cancelled" class="filter-btn <?php echo $status_filter === 'cancelled' ? 'active' : ''; ?>">Cancelled</a>
        </div>
    </div>

    <!-- Premium Jobs List -->
    <div id="jobsList">
        <?php if (empty($jobs)): ?>
            <div class="empty-state">
                <i class="fas fa-briefcase"></i>
                <h3>No jobs found</h3>
                <p>You haven't posted any jobs yet. Start by posting your first job!</p>
                <a href="<?php echo url('public/post-job.php'); ?>" class="btn-premium" style="background: var(--gradient-primary); color: white;">
                    <i class="fas fa-plus-circle"></i> Post a Job
                </a>
            </div>
        <?php else: ?>
            <?php foreach ($jobs as $job): ?>
                <div class="job-card" id="job-<?php echo $job['id']; ?>">
                    <!-- Job Header -->
                    <div class="job-header">
                        <div class="job-title-section">
                            <h3 class="job-title">
                                <a href="<?php echo url('dashboard/homeowner/job-details.php?id=' . $job['id']); ?>">
                                    <?php echo htmlspecialchars($job['title']); ?>
                                </a>
                                <?php if ($job['status'] === 'open' && $job['pending_applications'] > 0): ?>
                                    <span class="new-badge" data-tooltip="<?php echo $job['pending_applications']; ?> new application(s)">
                                        <?php echo $job['pending_applications']; ?> New
                                    </span>
                                <?php endif; ?>
                            </h3>
                            <div class="job-meta">
                                <span class="meta-item">
                                    <i class="fas fa-tag"></i>
                                    <?php echo ucfirst($job['category'] ?? 'General'); ?>
                                </span>
                                <span class="meta-item">
                                    <i class="fas fa-map-marker-alt"></i>
                                    <?php echo htmlspecialchars($job['location']); ?>
                                </span>
                                <span class="meta-item">
                                    <i class="fas fa-dollar-sign"></i>
                                    <?php 
                                    if ($job['budget_type'] === 'fixed' && $job['budget']) {
                                        echo '$' . number_format($job['budget'], 2) . ' (Fixed)';
                                    } elseif ($job['budget_type'] === 'hourly' && $job['budget']) {
                                        echo '$' . number_format($job['budget'], 2) . '/hr';
                                    } else {
                                        echo 'Negotiable';
                                    }
                                    ?>
                                </span>
                                <span class="meta-item">
                                    <i class="fas fa-calendar-alt"></i>
                                    Posted <?php echo getTimeAgo($job['created_at']); ?>
                                </span>
                            </div>
                        </div>
                        <span class="status-badge status-<?php echo $job['status']; ?>">
                            <i class="fas fa-circle"></i>
                            <?php echo ucfirst(str_replace('_', ' ', $job['status'])); ?>
                        </span>
                    </div>
                    
                    <!-- Job Description -->
                    <div class="job-description">
                        <?php echo nl2br(htmlspecialchars(substr($job['description'], 0, 300))); ?>
                        <?php if (strlen($job['description']) > 300): ?>
                            ... <a href="<?php echo url('dashboard/homeowner/job-details.php?id=' . $job['id']); ?>" style="color: var(--primary); font-weight: 600;">Read more</a>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Applications Section for Open Jobs -->
                    <?php if ($job['status'] === 'open' && !empty($job['applications'])): ?>
                        <div class="applications-section">
                            <h5 class="applications-title">
                                <i class="fas fa-users"></i>
                                Applications (<?php echo count($job['applications']); ?>)
                            </h5>
                            <div class="applications-grid">
                                <?php foreach ($job['applications'] as $application): ?>
                                    <div class="application-card" id="application-<?php echo $application['id']; ?>">
                                        <div class="applicant-info">
                                            <img src="<?php echo getJobAvatarUrl($application['avatar'] ?? null, $application['first_name'] ?? '', $application['last_name'] ?? '', 60); ?>" 
                                                 alt="Applicant" 
                                                 class="applicant-avatar">
                                            <div class="applicant-details">
                                                <h6 class="applicant-name">
                                                    <?php echo htmlspecialchars($application['first_name'] . ' ' . $application['last_name']); ?>
                                                    <?php if ($application['verification_status'] === 'verified'): ?>
                                                        <span class="verified-badge ms-2">
                                                            <i class="fas fa-check-circle"></i> Verified
                                                        </span>
                                                    <?php endif; ?>
                                                </h6>
                                                <div class="applicant-rating">
                                                    <i class="fas fa-star text-warning"></i>
                                                    <?php echo number_format($application['rating_avg'] ?? 0, 1); ?>
                                                    <span class="mx-2">•</span>
                                                    <i class="fas fa-briefcase"></i>
                                                    <?php echo $application['years_experience'] ?? 0; ?> yrs
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <?php if (!empty($application['skills'])): ?>
                                            <div class="applicant-skills">
                                                <?php 
                                                $skills = explode(', ', $application['skills']);
                                                foreach (array_slice($skills, 0, 3) as $skill): 
                                                ?>
                                                    <span class="skill-tag"><?php echo htmlspecialchars($skill); ?></span>
                                                <?php endforeach; ?>
                                                <?php if (count($skills) > 3): ?>
                                                    <span class="skill-tag">+<?php echo count($skills) - 3; ?></span>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <div class="application-meta">
                                            <span><i class="fas fa-clock"></i> <?php echo getTimeAgo($application['created_at']); ?></span>
                                            <span><i class="fas fa-dollar-sign"></i> $<?php echo number_format($application['proposed_rate'], 2); ?>/hr</span>
                                        </div>
                                        
                                        <?php if ($application['status'] === 'pending'): ?>
                                            <div class="application-actions">
                                                <button class="btn-application btn-accept" onclick="acceptApplication(<?php echo $application['id']; ?>)">
                                                    <i class="fas fa-check"></i> Accept
                                                </button>
                                                <button class="btn-application btn-reject" onclick="rejectApplication(<?php echo $application['id']; ?>)">
                                                    <i class="fas fa-times"></i> Reject
                                                </button>
                                            </div>
                                        <?php else: ?>
                                            <div class="application-status-badge <?php echo $application['status']; ?> text-center">
                                                <?php echo ucfirst($application['status']); ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Assigned Handyman Section -->
                    <?php if (in_array($job['status'], ['assigned', 'in_progress', 'completed']) && $job['handyman_user_id']): ?>
                        <div class="assigned-handyman">
                            <div class="assigned-header">
                                <img src="<?php echo getJobAvatarUrl($job['handyman_avatar'] ?? null, $job['handyman_first_name'] ?? '', $job['handyman_last_name'] ?? '', 80); ?>" 
                                     alt="Handyman" 
                                     class="assigned-avatar">
                                <div class="assigned-info">
                                    <h4>
                                        <?php echo htmlspecialchars($job['handyman_first_name'] . ' ' . $job['handyman_last_name']); ?>
                                        <?php if ($job['handyman_verification'] === 'verified'): ?>
                                            <span class="verified-badge ms-2">
                                                <i class="fas fa-check-circle"></i> Verified
                                            </span>
                                        <?php endif; ?>
                                    </h4>
                                    <p>
                                        <i class="fas fa-star text-warning"></i> 
                                        <?php echo number_format($job['handyman_rating'] ?? 0, 1); ?>
                                        <span class="mx-2">•</span>
                                        <i class="fas fa-briefcase"></i> 
                                        <?php echo $job['handyman_jobs'] ?? 0; ?> jobs completed
                                    </p>
                                </div>
                            </div>
                            
                            <?php if ($job['status'] === 'in_progress'): ?>
                                <div class="d-flex gap-3">
                                    <a href="<?php echo url('dashboard/homeowner/messages.php?handyman=' . $job['handyman_user_id']); ?>" 
                                       class="btn-premium-sm btn-primary-sm flex-fill">
                                        <i class="fas fa-comments"></i> Message
                                    </a>
                                    <button class="btn-premium-sm btn-success-sm flex-fill" onclick="markJobCompleted(<?php echo $job['id']; ?>)">
                                        <i class="fas fa-check-double"></i> Mark Completed
                                    </button>
                                </div>
                            <?php endif; ?>
                            
                            <!-- Review Section for Completed Jobs -->
                            <?php if ($job['status'] === 'completed'): ?>
                                <div class="review-section">
                                    <?php if (empty($job['my_review'])): ?>
                                        <h6 class="fw-bold mb-3">Leave a Review</h6>
                                        <button class="btn-review w-100" onclick="showReviewModal(<?php echo $job['id']; ?>, <?php echo $job['handyman_user_id']; ?>)">
                                            <i class="fas fa-star"></i> Rate & Review Handyman
                                        </button>
                                    <?php else: ?>
                                        <div class="review-header">
                                            <div class="review-stars">
                                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                                    <i class="<?php echo $i <= $job['my_review']['rating'] ? 'fas' : 'far'; ?> fa-star"></i>
                                                <?php endfor; ?>
                                            </div>
                                            <span class="badge bg-success">Review Submitted</span>
                                        </div>
                                        <div class="review-content">
                                            "<?php echo htmlspecialchars($job['my_review']['comment']); ?>"
                                        </div>
                                        <div class="review-meta">
                                            <span><i class="fas fa-clock"></i> <?php echo getTimeAgo($job['my_review']['created_at']); ?></span>
                                            <span><i class="fas fa-check-circle text-success"></i> Thank you for your review!</span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Job Footer -->
                    <div class="job-footer">
                        <div class="job-stats">
                            <span class="stat-badge" data-tooltip="Total views">
                                <i class="fas fa-eye"></i>
                                <span class="view-count"><?php echo $job['view_count'] ?? 0; ?></span>
                            </span>
                            <span class="stat-badge <?php echo $job['pending_applications'] > 0 ? 'highlight' : ''; ?>" 
                                  data-tooltip="Total applicants">
                                <i class="fas fa-users"></i>
                                <span id="applications-<?php echo $job['id']; ?>"><?php echo $job['application_count'] ?? 0; ?></span>
                                <?php if ($job['pending_applications'] > 0): ?>
                                    <span class="new-badge ms-1"><?php echo $job['pending_applications']; ?></span>
                                <?php endif; ?>
                            </span>
                        </div>
                        
                        <div class="job-actions">
                            <a href="<?php echo url('dashboard/homeowner/job-details.php?id=' . $job['id']); ?>" class="btn-premium-sm btn-outline-sm">
                                <i class="fas fa-eye"></i> Details
                            </a>
                            
                            <?php if ($job['status'] === 'open'): ?>
                                <a href="<?php echo url('dashboard/homeowner/edit-job.php?id=' . $job['id']); ?>" class="btn-premium-sm btn-outline-sm">
                                    <i class="fas fa-edit"></i> Edit
                                </a>
                                <button onclick="closeJob(<?php echo $job['id']; ?>)" class="btn-premium-sm btn-danger-sm">
                                    <i class="fas fa-times"></i> Close
                                </button>
                            <?php elseif (in_array($job['status'], ['assigned', 'in_progress'])): ?>
                                <a href="<?php echo url('dashboard/homeowner/messages.php?handyman=' . $job['handyman_user_id']); ?>" class="btn-premium-sm btn-primary-sm">
                                    <i class="fas fa-comments"></i> Messages
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<!-- Premium Review Modal -->
<div class="modal fade rating-modal" id="reviewModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-star me-2"></i>
                    Rate Your Experience
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="reviewForm">
                    <input type="hidden" name="action" value="submit_review">
                    <input type="hidden" name="job_id" id="review_job_id">
                    <input type="hidden" name="handyman_id" id="review_handyman_id">
                    
                    <div class="text-center mb-4">
                        <p class="mb-3 fw-bold" style="color: var(--dark);">How would you rate this handyman?</p>
                        <div class="rating-stars" id="ratingStars">
                            <i class="far fa-star" data-rating="1"></i>
                            <i class="far fa-star" data-rating="2"></i>
                            <i class="far fa-star" data-rating="3"></i>
                            <i class="far fa-star" data-rating="4"></i>
                            <i class="far fa-star" data-rating="5"></i>
                        </div>
                        <input type="hidden" name="rating" id="rating_value" value="0">
                        <div id="ratingError" class="text-danger small mt-2" style="display: none;">Please select a rating</div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label fw-bold">Your Review</label>
                        <textarea class="form-control" name="review" id="review_text" rows="4" 
                                  placeholder="Describe your experience with this handyman..."></textarea>
                        <div id="reviewError" class="text-danger small mt-2" style="display: none;">Please enter a review</div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" onclick="submitReview()">
                    <i class="fas fa-paper-plane me-2"></i>Submit Review
                </button>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
// Toast notification
function showToast(message, type = 'success') {
    const container = document.getElementById('toastContainer');
    const toast = document.createElement('div');
    toast.className = `toast-notification toast-${type}`;
    toast.innerHTML = `
        <div class="toast-icon">
            <i class="fas ${type === 'success' ? 'fa-check-circle' : 'fa-info-circle'}"></i>
        </div>
        <div class="toast-content">
            <div class="toast-title">${type === 'success' ? 'Success' : 'Info'}</div>
            <div class="toast-message">${message}</div>
        </div>
        <div class="toast-close" onclick="this.parentElement.remove()">
            <i class="fas fa-times"></i>
        </div>
    `;
    container.appendChild(toast);
    
    setTimeout(() => {
        toast.style.animation = 'slideOutRight 0.3s ease';
        setTimeout(() => toast.remove(), 300);
    }, 5000);
}

// Show real-time indicator
function showRealTimeIndicator() {
    const indicator = document.getElementById('realTimeIndicator');
    indicator.classList.add('show');
    setTimeout(() => indicator.classList.remove('show'), 5000);
}

// Update stats with animation
function updateStats(newStats) {
    const stats = ['total', 'open', 'pending', 'in_progress', 'completed'];
    
    stats.forEach(stat => {
        const element = document.getElementById(stat + 'Jobs');
        if (element && newStats[stat] !== undefined) {
            const oldValue = parseInt(element.textContent) || 0;
            const newValue = parseInt(newStats[stat]) || 0;
            
            if (newValue !== oldValue) {
                element.textContent = newValue;
                // Animate
                element.style.animation = 'pulse 0.5s';
                setTimeout(() => element.style.animation = '', 500);
            }
        }
    });
}

// Check for updates
let lastCheck = Date.now();

function checkForUpdates() {
    $.ajax({
        url: window.location.href + '?ajax=get_stats',
        method: 'GET',
        dataType: 'json',
        success: function(data) {
            if (data.success) {
                updateStats(data.stats);
                
                // Show indicator if there are new applications
                if (data.new_applications > 0) {
                    showRealTimeIndicator();
                }
                
                lastCheck = Date.now();
            }
        }
    });
}

// Accept application
function acceptApplication(applicationId) {
    if (!confirm('Accept this application? This will reject all other applications.')) return;
    
    const button = event.target.closest('button');
    const originalText = button.innerHTML;
    button.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Accepting...';
    button.disabled = true;
    
    $.ajax({
        url: window.location.href,
        method: 'POST',
        data: {
            action: 'accept_application',
            application_id: applicationId
        },
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        },
        dataType: 'json',
        success: function(response) {
            if (response.success) {
                showToast(response.message, 'success');
                setTimeout(() => location.reload(), 1500);
            } else {
                showToast(response.message, 'error');
                button.innerHTML = originalText;
                button.disabled = false;
            }
        },
        error: function() {
            showToast('Failed to accept application', 'error');
            button.innerHTML = originalText;
            button.disabled = false;
        }
    });
}

// Reject application
function rejectApplication(applicationId) {
    if (!confirm('Reject this application?')) return;
    
    const button = event.target.closest('button');
    const originalText = button.innerHTML;
    button.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Rejecting...';
    button.disabled = true;
    
    $.ajax({
        url: window.location.href,
        method: 'POST',
        data: {
            action: 'reject_application',
            application_id: applicationId
        },
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        },
        dataType: 'json',
        success: function(response) {
            if (response.success) {
                showToast(response.message, 'success');
                setTimeout(() => location.reload(), 1500);
            } else {
                showToast(response.message, 'error');
                button.innerHTML = originalText;
                button.disabled = false;
            }
        },
        error: function() {
            showToast('Failed to reject application', 'error');
            button.innerHTML = originalText;
            button.disabled = false;
        }
    });
}

// Mark job as completed
function markJobCompleted(jobId) {
    if (!confirm('Mark this job as completed?')) return;
    
    $.ajax({
        url: window.location.href,
        method: 'POST',
        data: {
            action: 'mark_completed',
            job_id: jobId
        },
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        },
        dataType: 'json',
        success: function(response) {
            if (response.success) {
                showToast(response.message, 'success');
                setTimeout(() => location.reload(), 1500);
            } else {
                showToast(response.message, 'error');
            }
        },
        error: function() {
            showToast('Failed to mark job as completed', 'error');
        }
    });
}

// Close job
function closeJob(jobId) {
    if (!confirm('Are you sure you want to close this job?')) return;
    
    $.ajax({
        url: '<?php echo url("ajax/close-job.php"); ?>',
        method: 'POST',
        data: { job_id: jobId },
        dataType: 'json',
        success: function(data) {
            if (data.success) {
                showToast('Job closed successfully', 'success');
                setTimeout(() => location.reload(), 1500);
            } else {
                showToast('Failed to close job', 'error');
            }
        }
    });
}

// Review functionality
let currentRating = 0;

function showReviewModal(jobId, handymanId) {
    document.getElementById('review_job_id').value = jobId;
    document.getElementById('review_handyman_id').value = handymanId;
    document.getElementById('rating_value').value = 0;
    document.getElementById('review_text').value = '';
    document.getElementById('ratingError').style.display = 'none';
    document.getElementById('reviewError').style.display = 'none';
    
    const stars = document.querySelectorAll('#ratingStars i');
    stars.forEach(star => {
        star.className = 'far fa-star';
    });
    
    currentRating = 0;
    
    new bootstrap.Modal(document.getElementById('reviewModal')).show();
}

// Star rating system
document.addEventListener('DOMContentLoaded', function() {
    const ratingStars = document.getElementById('ratingStars');
    if (ratingStars) {
        const stars = ratingStars.querySelectorAll('i');
        
        stars.forEach(star => {
            star.addEventListener('mouseover', function() {
                const rating = this.dataset.rating;
                highlightStars(rating);
            });
            
            star.addEventListener('mouseout', function() {
                highlightStars(currentRating);
            });
            
            star.addEventListener('click', function() {
                currentRating = this.dataset.rating;
                document.getElementById('rating_value').value = currentRating;
                highlightStars(currentRating);
                document.getElementById('ratingError').style.display = 'none';
            });
        });
        
        function highlightStars(rating) {
            stars.forEach((star, index) => {
                if (index < rating) {
                    star.className = 'fas fa-star';
                } else {
                    star.className = 'far fa-star';
                }
            });
        }
    }
});

function submitReview() {
    const rating = document.getElementById('rating_value').value;
    const review = document.getElementById('review_text').value.trim();
    let isValid = true;
    
    document.getElementById('ratingError').style.display = 'none';
    document.getElementById('reviewError').style.display = 'none';
    
    if (rating === '0') {
        document.getElementById('ratingError').style.display = 'block';
        isValid = false;
    }
    
    if (review === '') {
        document.getElementById('reviewError').style.display = 'block';
        isValid = false;
    }
    
    if (!isValid) return;
    
    const formData = new FormData(document.getElementById('reviewForm'));
    
    $.ajax({
        url: window.location.href,
        method: 'POST',
        data: formData,
        processData: false,
        contentType: false,
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        },
        dataType: 'json',
        success: function(response) {
            if (response.success) {
                bootstrap.Modal.getInstance(document.getElementById('reviewModal')).hide();
                showToast(response.message, 'success');
                setTimeout(() => location.reload(), 1500);
            } else {
                showToast(response.message, 'error');
            }
        },
        error: function() {
            showToast('Failed to submit review', 'error');
        }
    });
}

// Initialize
$(document).ready(function() {
    // Check for updates every 30 seconds
    setInterval(checkForUpdates, 30000);
    
    // Add hover effects
    $('.job-card').hover(
        function() { $(this).css('transform', 'translateY(-4px)'); },
        function() { $(this).css('transform', 'translateY(0)'); }
    );
});

// Refresh on tab visibility change
document.addEventListener('visibilitychange', function() {
    if (!document.hidden && Date.now() - lastCheck > 30000) {
        checkForUpdates();
    }
});
</script>

<?php
require_once __DIR__ . '/../../includes/components/footer.php';
ob_end_flush();
?>