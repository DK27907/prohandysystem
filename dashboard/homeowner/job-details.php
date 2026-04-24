<?php
/**
 * HOMEOWNER JOB DETAILS PAGE
 * View detailed job information with real-time updates
 */

// Start output buffering
ob_start();

// Define URL helper function
function url($path = '') {
    $base_url = '/handyman_platform';
    $path = ltrim($path, '/');
    return $base_url . '/' . $path;
}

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

// Define page title
define('PAGE_TITLE', 'Job Details');

// Required includes
require_once __DIR__ . '/../../includes/config/constants.php';
require_once __DIR__ . '/../../includes/config/database.php';
require_once __DIR__ . '/../../includes/config/session.php';
require_once __DIR__ . '/../../includes/functions/profile_functions.php';
require_once __DIR__ . '/../../includes/functions/notification_functions.php';
require_once __DIR__ . '/../../includes/functions/job_functions.php';
require_once __DIR__ . '/../../includes/functions/booking_functions.php';

// Require login and homeowner role
requireLogin();
if (!isHomeowner()) {
    header('Location: ' . url('index.php'));
    exit();
}

$user_id = $_SESSION['user_id'];
$job_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if (!$job_id) {
    header('Location: ' . url('dashboard/homeowner/jobs.php'));
    exit();
}

// Avatar helper function if not in profile_functions
if (!function_exists('getAvatarUrl')) {
    function getAvatarUrl($avatar, $firstName, $lastName, $size = 100) {
        if (!empty($avatar) && file_exists(__DIR__ . '/../../uploads/avatars/' . $avatar)) {
            return url('uploads/avatars/' . $avatar);
        }
        
        $name = urlencode($firstName . ' ' . $lastName);
        return "https://ui-avatars.com/api/?name={$name}&size={$size}&background=667eea&color=fff&bold=true";
    }
}

// Get job details
try {
    global $pdo;
    
    // Get job information
    $stmt = $pdo->prepare("
        SELECT 
            j.*,
            u.id as handyman_id,
            u.first_name as handyman_first_name,
            u.last_name as handyman_last_name,
            u.avatar as handyman_avatar,
            u.phone as handyman_phone,
            u.email as handyman_email,
            hp.business_name,
            hp.rating_avg,
            hp.verification_status,
            hp.jobs_completed,
            (SELECT COUNT(*) FROM handyman_reviews WHERE handyman_id = j.handyman_id) as total_reviews,
            (SELECT COUNT(*) FROM job_views WHERE job_id = j.id) as view_count
        FROM jobs j
        LEFT JOIN users u ON j.handyman_id = u.id
        LEFT JOIN handyman_profiles hp ON j.handyman_id = hp.user_id
        WHERE j.id = ? AND j.homeowner_id = ?
    ");
    $stmt->execute([$job_id, $user_id]);
    $job = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$job) {
        $_SESSION['error_message'] = 'Job not found or access denied';
        header('Location: ' . url('dashboard/homeowner/jobs.php'));
        exit();
    }
    
    // Get job skills
    $stmt = $pdo->prepare("
        SELECT s.* 
        FROM job_skills js
        JOIN skills s ON js.skill_id = s.id
        WHERE js.job_id = ?
    ");
    $stmt->execute([$job_id]);
    $skills = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get job applications
    $stmt = $pdo->prepare("
        SELECT 
            ja.*,
            u.id as handyman_id,
            u.first_name,
            u.last_name,
            u.avatar,
            u.email,
            u.phone,
            hp.hourly_rate,
            hp.rating_avg,
            hp.verification_status,
            hp.jobs_completed,
            hp.business_name
        FROM job_applications ja
        JOIN users u ON ja.handyman_id = u.id
        LEFT JOIN handyman_profiles hp ON ja.handyman_id = hp.user_id
        WHERE ja.job_id = ?
        ORDER BY 
            CASE 
                WHEN ja.status = 'pending' THEN 1
                WHEN ja.status = 'accepted' THEN 2
                ELSE 3
            END,
            ja.created_at DESC
    ");
    $stmt->execute([$job_id]);
    $applications = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get job photos
    $stmt = $pdo->prepare("
        SELECT * FROM job_photos
        WHERE job_id = ?
        ORDER BY created_at DESC
    ");
    $stmt->execute([$job_id]);
    $photos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get job timeline
    $stmt = $pdo->prepare("
        (SELECT 'created' as event_type, created_at as event_date, 
                'Job Posted' as title, 'You posted this job' as description,
                'fas fa-plus-circle' as icon, '#667eea' as color
         FROM jobs WHERE id = ?)
        UNION
        (SELECT 'application' as event_type, ja.created_at,
                'Application Received' as title,
                CONCAT(u.first_name, ' ', u.last_name, ' applied for this job') as description,
                'fas fa-user-plus' as icon, '#f59e0b' as color
         FROM job_applications ja
         JOIN users u ON ja.handyman_id = u.id
         WHERE ja.job_id = ?)
        UNION
        (SELECT 'application_accepted' as event_type, ja.updated_at,
                'Application Accepted' as title,
                CONCAT(u.first_name, ' ', u.last_name, '\'s application was accepted') as description,
                'fas fa-check-circle' as icon, '#10b981' as color
         FROM job_applications ja
         JOIN users u ON ja.handyman_id = u.id
         WHERE ja.job_id = ? AND ja.status = 'accepted')
        UNION
        (SELECT 'assigned' as event_type, j.updated_at,
                'Handyman Assigned' as title,
                CONCAT('Job assigned to ', u.first_name, ' ', u.last_name) as description,
                'fas fa-user-check' as icon, '#3b82f6' as color
         FROM jobs j
         JOIN users u ON j.handyman_id = u.id
         WHERE j.id = ? AND j.handyman_id IS NOT NULL)
        UNION
        (SELECT 'booking' as event_type, b.created_at,
                'Booking Created' as title,
                'A booking was created for this job' as description,
                'fas fa-calendar-check' as icon, '#8b5cf6' as color
         FROM bookings b
         WHERE b.job_id = ?)
        ORDER BY event_date DESC
    ");
    $stmt->execute([$job_id, $job_id, $job_id, $job_id, $job_id]);
    $timeline = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Increment view count
    try {
        $check_table = $pdo->query("SHOW TABLES LIKE 'job_views'");
        if ($check_table->rowCount() > 0) {
            $stmt = $pdo->prepare("INSERT INTO job_views (job_id, viewer_id, viewed_at) VALUES (?, ?, NOW())");
            $stmt->execute([$job_id, $user_id]);
        }
    } catch (PDOException $e) {
        // Table might not exist, ignore
        error_log("Job views table error: " . $e->getMessage());
    }
    
    // Get unread notifications count
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmt->execute([$user_id]);
    $unread_count = $stmt->fetchColumn();
    
} catch (PDOException $e) {
    error_log("Error loading job details: " . $e->getMessage());
    $_SESSION['error_message'] = 'Error loading job details';
    header('Location: ' . url('dashboard/homeowner/jobs.php'));
    exit();
}

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        switch ($_POST['action']) {
            case 'update_status':
                $new_status = $_POST['status'] ?? '';
                $valid_statuses = ['open', 'pending', 'in_progress', 'completed', 'cancelled'];
                
                if (in_array($new_status, $valid_statuses)) {
                    $stmt = $pdo->prepare("UPDATE jobs SET status = ?, updated_at = NOW() WHERE id = ? AND homeowner_id = ?");
                    $stmt->execute([$new_status, $job_id, $user_id]);
                    
                    // Create notification for handyman if assigned
                    if ($job['handyman_id']) {
                        $status_messages = [
                            'in_progress' => 'Your assigned job has started',
                            'completed' => 'Your job has been marked as completed',
                            'cancelled' => 'The job has been cancelled'
                        ];
                        
                        if (isset($status_messages[$new_status])) {
                            createNotification(
                                $job['handyman_id'],
                                'job_' . $new_status,
                                'Job Update',
                                $status_messages[$new_status],
                                'homeowner',
                                $user_id,
                                $job_id,
                                '/handyman_platform/dashboard/handyman/job-details.php?id=' . $job_id
                            );
                        }
                    }
                    
                    $_SESSION['success_message'] = 'Job status updated successfully';
                    header('Location: ' . url('dashboard/homeowner/job-details.php?id=' . $job_id));
                    exit();
                }
                break;
                
            case 'assign_handyman':
                $handyman_id = intval($_POST['handyman_id'] ?? 0);
                $application_id = intval($_POST['application_id'] ?? 0);
                
                if ($handyman_id && $application_id) {
                    // Use the assignJob function from job_functions.php
                    if (function_exists('assignJob')) {
                        $result = assignJob($job_id, $handyman_id, $application_id, $user_id);
                        
                        if ($result) {
                            // Create a booking using booking_functions.php
                            if (function_exists('createBooking')) {
                                $booking_data = [
                                    'handyman_id' => $handyman_id,
                                    'homeowner_id' => $user_id,
                                    'job_id' => $job_id,
                                    'description' => $job['description'],
                                    'scheduled_date' => date('Y-m-d', strtotime('+1 day')),
                                    'scheduled_time' => '09:00:00',
                                    'duration_hours' => 1,
                                    'proposed_rate' => $job['budget'] ?? 0,
                                    'location' => $job['location'],
                                    'notes' => 'Booking created from job assignment'
                                ];
                                
                                $booking_result = createBooking($booking_data);
                                
                                if ($booking_result['success']) {
                                    $_SESSION['success_message'] = 'Handyman assigned and booking created successfully!';
                                } else {
                                    $_SESSION['success_message'] = 'Handyman assigned successfully.';
                                }
                            } else {
                                $_SESSION['success_message'] = 'Handyman assigned successfully.';
                            }
                            
                            header('Location: ' . url('dashboard/homeowner/job-details.php?id=' . $job_id));
                            exit();
                        }
                    } else {
                        // Fallback if assignJob doesn't exist
                        $pdo->beginTransaction();
                        
                        // Update job
                        $stmt = $pdo->prepare("UPDATE jobs SET handyman_id = ?, status = 'assigned', updated_at = NOW() WHERE id = ? AND homeowner_id = ?");
                        $stmt->execute([$handyman_id, $job_id, $user_id]);
                        
                        // Update application
                        $stmt = $pdo->prepare("UPDATE job_applications SET status = 'accepted', updated_at = NOW() WHERE id = ? AND job_id = ?");
                        $stmt->execute([$application_id, $job_id]);
                        
                        // Reject others
                        $stmt = $pdo->prepare("UPDATE job_applications SET status = 'rejected', updated_at = NOW() WHERE job_id = ? AND id != ? AND status = 'pending'");
                        $stmt->execute([$job_id, $application_id]);
                        
                        $pdo->commit();
                        $_SESSION['success_message'] = 'Handyman assigned successfully!';
                        header('Location: ' . url('dashboard/homeowner/job-details.php?id=' . $job_id));
                        exit();
                    }
                }
                $_SESSION['error_message'] = 'Failed to assign handyman';
                break;
                
            case 'reject_application':
                $application_id = intval($_POST['application_id'] ?? 0);
                
                if ($application_id) {
                    $stmt = $pdo->prepare("
                        UPDATE job_applications 
                        SET status = 'rejected', updated_at = NOW() 
                        WHERE id = ? AND job_id = ?
                    ");
                    $stmt->execute([$application_id, $job_id]);
                    
                    // Get application details for notification
                    $stmt = $pdo->prepare("
                        SELECT ja.handyman_id, u.first_name, u.last_name
                        FROM job_applications ja
                        JOIN users u ON ja.handyman_id = u.id
                        WHERE ja.id = ?
                    ");
                    $stmt->execute([$application_id]);
                    $app = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($app && function_exists('createNotification')) {
                        createNotification(
                            $app['handyman_id'],
                            'application_rejected',
                            'Application Update',
                            "Your application for {$job['title']} was not selected",
                            'homeowner',
                            $user_id,
                            $job_id,
                            '/handyman_platform/dashboard/handyman/jobs.php'
                        );
                    }
                    
                    $_SESSION['success_message'] = 'Application rejected';
                    header('Location: ' . url('dashboard/homeowner/job-details.php?id=' . $job_id));
                    exit();
                }
                break;
        }
    } catch (Exception $e) {
        error_log("Error updating job: " . $e->getMessage());
        $_SESSION['error_message'] = 'Failed to update job: ' . $e->getMessage();
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}

// Include header
require_once __DIR__ . '/../../includes/components/header.php';
?>

<!-- Keep all your existing CSS styles exactly as they were -->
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
    --shadow-2xl: 0 25px 50px -12px rgba(0,0,0,0.25);
    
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

/* Header */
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

/* Status Badges */
.status-badge {
    display: inline-block;
    padding: 8px 20px;
    border-radius: var(--radius-full);
    font-weight: 600;
    font-size: 0.95rem;
}

.status-open { background: rgba(16,185,129,0.15); color: #0b8e5e; }
.status-pending { background: rgba(245,158,11,0.15); color: #b45309; }
.status-assigned { background: rgba(59,130,246,0.15); color: #1d4ed8; }
.status-in_progress { background: rgba(102,126,234,0.15); color: var(--primary); }
.status-completed { background: rgba(16,185,129,0.15); color: #0b8e5e; }
.status-cancelled { background: rgba(239,68,68,0.15); color: #b91c1c; }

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
    font-size: 1.3rem;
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

/* Info Grid */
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
    font-size: 1.2rem;
    font-weight: 700;
    color: var(--dark);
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
}

.skill-tag {
    padding: 8px 20px;
    background: linear-gradient(135deg, rgba(102,126,234,0.1) 0%, rgba(118,75,162,0.1) 100%);
    color: var(--primary);
    border-radius: var(--radius-full);
    font-weight: 600;
    font-size: 0.9rem;
    border: 1px solid rgba(102,126,234,0.2);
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

/* Handyman Card */
.handyman-card {
    background: linear-gradient(135deg, #667eea10 0%, #764ba210 100%);
    border-radius: var(--radius-xl);
    padding: 20px;
    display: flex;
    align-items: center;
    gap: 20px;
    margin-bottom: 20px;
}

.handyman-avatar {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    object-fit: cover;
    border: 4px solid white;
    box-shadow: var(--shadow-lg);
}

.handyman-info h3 {
    font-size: 1.2rem;
    font-weight: 700;
    margin-bottom: 5px;
    color: var(--dark);
}

.handyman-stats {
    display: flex;
    gap: 15px;
    margin-top: 10px;
}

.handyman-stat {
    display: flex;
    align-items: center;
    gap: 5px;
    font-size: 0.9rem;
}

.handyman-stat i {
    color: var(--warning);
}

/* Applications */
.application-item {
    background: var(--light);
    border-radius: var(--radius-lg);
    padding: 20px;
    margin-bottom: 15px;
    transition: all 0.3s;
    border-left: 4px solid transparent;
}

.application-item:hover {
    transform: translateX(5px);
    box-shadow: var(--shadow-lg);
    border-left-color: var(--primary);
}

.application-item.accepted {
    border-left-color: var(--success);
    background: linear-gradient(135deg, rgba(16,185,129,0.05) 0%, rgba(16,185,129,0.1) 100%);
}

.application-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 10px;
}

.application-handyman {
    display: flex;
    align-items: center;
    gap: 15px;
}

.application-avatar {
    width: 50px;
    height: 50px;
    border-radius: 50%;
    object-fit: cover;
}

.application-name {
    font-weight: 700;
    color: var(--dark);
}

.application-proposal {
    background: white;
    padding: 15px;
    border-radius: var(--radius-lg);
    margin: 15px 0;
    border-left: 3px solid var(--primary);
}

.application-actions {
    display: flex;
    gap: 10px;
}

/* Timeline */
.timeline {
    position: relative;
    padding-left: 30px;
}

.timeline::before {
    content: '';
    position: absolute;
    left: 0;
    top: 0;
    bottom: 0;
    width: 2px;
    background: var(--gradient);
}

.timeline-item {
    position: relative;
    padding-bottom: 25px;
}

.timeline-item::before {
    content: '';
    position: absolute;
    left: -34px;
    top: 0;
    width: 12px;
    height: 12px;
    border-radius: 50%;
    background: var(--primary);
    border: 2px solid white;
    box-shadow: 0 0 0 3px rgba(102,126,234,0.2);
}

.timeline-date {
    font-size: 0.85rem;
    color: var(--gray);
    margin-bottom: 5px;
}

.timeline-title {
    font-weight: 700;
    color: var(--dark);
    margin-bottom: 5px;
    display: flex;
    align-items: center;
    gap: 8px;
}

/* Buttons */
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
}

.btn-sm {
    padding: 8px 16px;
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

.btn-danger {
    background: var(--danger);
    color: white;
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

/* Toast */
.toast-notification {
    position: fixed;
    top: 20px;
    right: 20px;
    background: white;
    border-radius: 10px;
    padding: 15px 20px;
    box-shadow: var(--shadow-2xl);
    display: flex;
    align-items: center;
    gap: 15px;
    z-index: 10000;
    animation: slideInRight 0.3s ease;
    border-left: 4px solid;
}

.toast-success { border-left-color: var(--success); }
.toast-error { border-left-color: var(--danger); }
.toast-info { border-left-color: var(--info); }

@keyframes slideInRight {
    from { transform: translateX(100%); opacity: 0; }
    to { transform: translateX(0); opacity: 1; }
}

/* Responsive */
@media (max-width: 768px) {
    .details-wrapper { padding: 20px; }
    .content-grid { grid-template-columns: 1fr; }
    .page-header h1 { font-size: 1.8rem; }
    .handyman-card { flex-direction: column; text-align: center; }
}
</style>

<!-- Real-time update indicator -->
<div class="real-time-indicator" id="realTimeIndicator">
    <i class="fas fa-sync-alt fa-spin"></i>
    <span>New updates available</span>
    <button class="btn btn-sm btn-light ms-3" onclick="location.reload()">Refresh</button>
</div>

<!-- Toast container -->
<div id="toastContainer" style="position: fixed; top: 20px; right: 20px; z-index: 10000;"></div>

<div class="details-wrapper">
    <!-- Page Header -->
    <div class="page-header">
        <div class="row align-items-center">
            <div class="col-md-8">
                <h1>
                    <i class="fas fa-briefcase"></i>
                    <?php echo htmlspecialchars($job['title']); ?>
                </h1>
                <p>Posted <?php echo getTimeAgo($job['created_at']); ?> • <?php echo number_format($job['view_count'] ?? 0); ?> views</p>
            </div>
            <div class="col-md-4 text-md-end">
                <span class="status-badge status-<?php echo $job['status']; ?>">
                    <?php echo ucfirst(str_replace('_', ' ', $job['status'])); ?>
                </span>
            </div>
        </div>
    </div>

    <!-- Navigation -->
    <div class="nav-links">
        <a href="<?php echo url('dashboard/homeowner/jobs.php'); ?>" class="nav-link">
            <i class="fas fa-arrow-left"></i> Back to Jobs
        </a>
        <?php if ($job['status'] === 'open'): ?>
            <a href="<?php echo url('dashboard/homeowner/edit-job.php?id=' . $job_id); ?>" class="nav-link">
                <i class="fas fa-edit"></i> Edit Job
            </a>
        <?php endif; ?>
        <a href="<?php echo url('dashboard/homeowner/messages.php?job_id=' . $job_id); ?>" class="nav-link">
            <i class="fas fa-comments"></i> Messages
            <?php if ($unread_count > 0): ?>
                <span class="badge bg-danger"><?php echo $unread_count; ?></span>
            <?php endif; ?>
        </a>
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

    <div class="row">
        <!-- Left Column - Main Content -->
        <div class="col-lg-8">
            <!-- Basic Info Card -->
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title">
                        <i class="fas fa-info-circle"></i>
                        Job Information
                    </h5>
                    <?php if ($job['status'] === 'open'): ?>
                        <div class="dropdown">
                            <button class="btn btn-outline btn-sm" data-bs-toggle="dropdown">
                                Update Status <i class="fas fa-chevron-down ms-2"></i>
                            </button>
                            <ul class="dropdown-menu">
                                <li>
                                    <form method="POST">
                                        <input type="hidden" name="action" value="update_status">
                                        <input type="hidden" name="status" value="pending">
                                        <button type="submit" class="dropdown-item">Mark as Pending</button>
                                    </form>
                                </li>
                                <li>
                                    <form method="POST">
                                        <input type="hidden" name="action" value="update_status">
                                        <input type="hidden" name="status" value="cancelled">
                                        <button type="submit" class="dropdown-item text-danger">Cancel Job</button>
                                    </form>
                                </li>
                            </ul>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="info-grid">
                    <div class="info-item">
                        <div class="info-label">Category</div>
                        <div class="info-value"><?php echo ucfirst($job['category'] ?? 'General'); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Location</div>
                        <div class="info-value"><?php echo htmlspecialchars($job['location']); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Budget</div>
                        <div class="info-value">
                            <?php 
                            if ($job['budget_type'] === 'fixed' && $job['budget']) {
                                echo '$' . number_format($job['budget'], 2);
                                echo ' <small>(Fixed)</small>';
                            } elseif ($job['budget_type'] === 'hourly' && $job['budget']) {
                                echo '$' . number_format($job['budget'], 2) . '/hr';
                            } else {
                                echo 'Negotiable';
                            }
                            ?>
                        </div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Duration</div>
                        <div class="info-value"><?php echo $job['duration'] ?? 'Not specified'; ?></div>
                    </div>
                </div>

                <h6 class="fw-bold mb-3">Description</h6>
                <div class="job-description">
                    <?php echo nl2br(htmlspecialchars($job['description'])); ?>
                </div>
            </div>

            <!-- Skills Card -->
            <?php if (!empty($skills)): ?>
            <div class="card">
                <h5 class="card-title">
                    <i class="fas fa-tools"></i>
                    Required Skills
                </h5>
                <div class="skills-container">
                    <?php foreach ($skills as $skill): ?>
                        <span class="skill-tag">
                            <i class="fas fa-check-circle me-1"></i>
                            <?php echo htmlspecialchars($skill['name']); ?>
                        </span>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Photos Card -->
            <?php if (!empty($photos)): ?>
            <div class="card">
                <h5 class="card-title">
                    <i class="fas fa-images"></i>
                    Job Photos (<?php echo count($photos); ?>)
                </h5>
                <div class="photos-grid">
                    <?php foreach ($photos as $photo): ?>
                        <div class="photo-item" onclick="showPhoto('<?php echo url('uploads/jobs/' . $photo['photo_path']); ?>')">
                            <img src="<?php echo url('uploads/jobs/' . $photo['photo_path']); ?>" alt="Job photo">
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Right Column - Sidebar -->
        <div class="col-lg-4">
            <!-- Assigned Handyman Card -->
            <?php if ($job['handyman_id']): ?>
            <div class="card">
                <h5 class="card-title">
                    <i class="fas fa-user-tie"></i>
                    Assigned Handyman
                </h5>
                <div class="handyman-card">
                    <?php
                    $handyman_avatar_url = getAvatarUrl(
                        $job['handyman_avatar'] ?? null,
                        $job['handyman_first_name'] ?? '',
                        $job['handyman_last_name'] ?? '',
                        80
                    );
                    ?>
                    <img src="<?php echo $handyman_avatar_url; ?>" 
                         alt="Handyman" 
                         class="handyman-avatar">
                    <div class="handyman-info">
                        <h3><?php echo htmlspecialchars($job['handyman_first_name'] . ' ' . $job['handyman_last_name']); ?></h3>
                        <?php if (!empty($job['business_name'])): ?>
                            <p><i class="fas fa-store me-2"></i><?php echo htmlspecialchars($job['business_name']); ?></p>
                        <?php endif; ?>
                        <div class="handyman-stats">
                            <span class="handyman-stat">
                                <i class="fas fa-star text-warning"></i>
                                <?php echo number_format($job['rating_avg'] ?? 0, 1); ?> (<?php echo $job['total_reviews'] ?? 0; ?>)
                            </span>
                            <span class="handyman-stat">
                                <i class="fas fa-briefcase"></i>
                                <?php echo $job['jobs_completed'] ?? 0; ?> jobs
                            </span>
                        </div>
                        <div class="mt-3">
                            <a href="<?php echo url('dashboard/homeowner/messages.php?handyman=' . $job['handyman_id']); ?>" class="btn btn-primary btn-sm">
                                <i class="fas fa-comment"></i> Message
                            </a>
                            <a href="<?php echo url('public/handyman-profile.php?id=' . $job['handyman_id']); ?>" class="btn btn-outline btn-sm">
                                <i class="fas fa-user"></i> Profile
                            </a>
                        </div>
                    </div>
                </div>

                <?php if ($job['status'] === 'assigned'): ?>
                <form method="POST">
                    <input type="hidden" name="action" value="update_status">
                    <input type="hidden" name="status" value="in_progress">
                    <button type="submit" class="btn btn-success w-100">
                        <i class="fas fa-play me-2"></i> Start Job
                    </button>
                </form>
                <?php elseif ($job['status'] === 'in_progress'): ?>
                <form method="POST">
                    <input type="hidden" name="action" value="update_status">
                    <input type="hidden" name="status" value="completed">
                    <button type="submit" class="btn btn-success w-100">
                        <i class="fas fa-check-double me-2"></i> Mark Completed
                    </button>
                </form>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- Applications Card -->
            <?php if (!empty($applications)): ?>
            <div class="card" id="applications">
                <h5 class="card-title">
                    <i class="fas fa-users"></i>
                    Applications (<?php echo count($applications); ?>)
                </h5>
                
                <?php foreach ($applications as $app): ?>
                <div class="application-item <?php echo $app['status']; ?>" id="application-<?php echo $app['id']; ?>">
                    <div class="application-header">
                        <div class="application-handyman">
                            <?php
                            $app_avatar_url = getAvatarUrl(
                                $app['avatar'] ?? null,
                                $app['first_name'] ?? '',
                                $app['last_name'] ?? '',
                                50
                            );
                            ?>
                            <img src="<?php echo $app_avatar_url; ?>" 
                                 alt="Handyman" 
                                 class="application-avatar">
                            <div>
                                <div class="application-name">
                                    <?php echo htmlspecialchars($app['first_name'] . ' ' . $app['last_name']); ?>
                                    <?php if ($app['verification_status'] === 'verified'): ?>
                                        <span class="badge bg-success ms-2">Verified</span>
                                    <?php endif; ?>
                                </div>
                                <small class="text-muted">
                                    Proposed: $<?php echo number_format($app['proposed_rate'], 2); ?>/hr
                                </small>
                            </div>
                        </div>
                        <span class="badge bg-<?php 
                            echo $app['status'] === 'pending' ? 'warning' : 
                                ($app['status'] === 'accepted' ? 'success' : 'danger'); 
                        ?>">
                            <?php echo ucfirst($app['status']); ?>
                        </span>
                    </div>

                    <div class="application-proposal">
                        <i class="fas fa-quote-left me-2" style="color: var(--primary); opacity: 0.5;"></i>
                        <?php echo nl2br(htmlspecialchars($app['proposal'])); ?>
                        <i class="fas fa-quote-right ms-2" style="color: var(--primary); opacity: 0.5;"></i>
                    </div>

                    <?php if ($app['status'] === 'pending' && $job['status'] === 'open'): ?>
                    <div class="application-actions">
                        <form method="POST" class="d-inline">
                            <input type="hidden" name="action" value="assign_handyman">
                            <input type="hidden" name="handyman_id" value="<?php echo $app['handyman_id']; ?>">
                            <input type="hidden" name="application_id" value="<?php echo $app['id']; ?>">
                            <button type="submit" class="btn btn-success btn-sm" 
                                    onclick="return confirm('Assign this handyman to the job? This will create a booking.')">
                                <i class="fas fa-check"></i> Accept & Create Booking
                            </button>
                        </form>
                        <form method="POST" class="d-inline">
                            <input type="hidden" name="action" value="reject_application">
                            <input type="hidden" name="application_id" value="<?php echo $app['id']; ?>">
                            <button type="submit" class="btn btn-danger btn-sm" 
                                    onclick="return confirm('Reject this application?')">
                                <i class="fas fa-times"></i> Reject
                            </button>
                        </form>
                    </div>
                    <?php endif; ?>
                    
                    <small class="text-muted d-block mt-2">
                        <i class="far fa-clock me-1"></i>
                        Applied <?php echo getTimeAgo($app['created_at']); ?>
                    </small>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <!-- Timeline Card -->
            <?php if (!empty($timeline)): ?>
            <div class="card">
                <h5 class="card-title">
                    <i class="fas fa-history"></i>
                    Job Timeline
                </h5>
                <div class="timeline">
                    <?php foreach ($timeline as $event): ?>
                        <div class="timeline-item">
                            <div class="timeline-date">
                                <?php echo date('M d, Y h:i A', strtotime($event['event_date'])); ?>
                            </div>
                            <div class="timeline-title">
                                <i class="<?php echo $event['icon']; ?>" style="color: <?php echo $event['color']; ?>"></i>
                                <?php echo $event['title']; ?>
                            </div>
                            <div class="timeline-description">
                                <?php echo $event['description']; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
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

// Toast notification function
function showToast(title, message, type = 'info') {
    const container = document.getElementById('toastContainer');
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
    container.appendChild(toast);
    
    setTimeout(() => {
        toast.style.animation = 'slideOutRight 0.3s ease';
        setTimeout(() => toast.remove(), 300);
    }, 5000);
}

// Real-time updates
let lastUpdate = new Date().toISOString();
let updateCount = 0;

function showRealTimeIndicator() {
    const indicator = document.getElementById('realTimeIndicator');
    indicator.classList.add('show');
    setTimeout(() => indicator.classList.remove('show'), 5000);
}

async function checkForUpdates() {
    try {
        const response = await fetch('<?php echo url("ajax/get-job-updates.php"); ?>?last_update=' + encodeURIComponent(lastUpdate) + '&job_id=<?php echo $job_id; ?>');
        const data = await response.json();
        
        if (data.success && data.updated) {
            updateCount++;
            showRealTimeIndicator();
            
            // Update application status if changed
            if (data.applications) {
                data.applications.forEach(app => {
                    const appElement = document.getElementById(`application-${app.id}`);
                    if (appElement) {
                        const badge = appElement.querySelector('.badge');
                        if (badge) {
                            badge.className = `badge bg-${app.status === 'pending' ? 'warning' : app.status === 'accepted' ? 'success' : 'danger'}`;
                            badge.textContent = app.status.charAt(0).toUpperCase() + app.status.slice(1);
                        }
                        
                        // Update application item class
                        appElement.className = `application-item ${app.status}`;
                        
                        // Add pulse animation
                        appElement.classList.add('pulse');
                        setTimeout(() => appElement.classList.remove('pulse'), 1000);
                    }
                });
            }
            
            // Update job status if changed
            if (data.job_status) {
                const statusBadge = document.querySelector('.status-badge');
                if (statusBadge) {
                    statusBadge.className = `status-badge status-${data.job_status}`;
                    statusBadge.textContent = data.job_status.replace('_', ' ');
                    
                    // Reload page if job status changes to a critical state
                    if (['assigned', 'in_progress', 'completed', 'cancelled'].includes(data.job_status)) {
                        setTimeout(() => location.reload(), 2000);
                    }
                }
            }
            
            // Show toast for new applications
            if (data.new_applications) {
                data.new_applications.forEach(app => {
                    showToast('New Application', `${app.name} applied for this job`, 'info');
                });
            }
            
            lastUpdate = data.current_time;
        }
    } catch (error) {
        console.error('Error checking for updates:', error);
    }
}

// Check for updates every 10 seconds
setInterval(checkForUpdates, 10000);

// Check immediately on page load
setTimeout(checkForUpdates, 2000);

// Listen for visibility change
document.addEventListener('visibilitychange', function() {
    if (!document.hidden) {
        checkForUpdates();
    }
});

// Smooth scroll to applications
document.querySelectorAll('a[href="#applications"]').forEach(anchor => {
    anchor.addEventListener('click', function(e) {
        e.preventDefault();
        document.querySelector('#applications').scrollIntoView({
            behavior: 'smooth'
        });
    });
});
</script>

<?php
// Include footer
require_once __DIR__ . '/../../includes/components/footer.php';
ob_end_flush();
?>