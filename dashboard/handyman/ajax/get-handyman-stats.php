<?php
/**
 * AJAX endpoint to get handyman stats in real-time
 */
session_start();
require_once __DIR__ . '/../includes/config/constants.php';
require_once __DIR__ . '/../includes/config/database.php';
require_once __DIR__ . '/../includes/config/session.php';
require_once __DIR__ . '/../includes/functions/profile_functions.php';
require_once __DIR__ . '/../includes/functions/verification_functions.php';

header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

if (!isHandyman()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$user_id = $_SESSION['user_id'];
global $pdo;

try {
    // Get jobs stats
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_jobs,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_jobs,
            SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress_jobs,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_jobs
        FROM jobs 
        WHERE handyman_id = ?
    ");
    $stmt->execute([$user_id]);
    $jobs = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$jobs) {
        $jobs = ['total_jobs' => 0, 'pending_jobs' => 0, 'in_progress_jobs' => 0, 'completed_jobs' => 0];
    }

    // Get earnings
    $stmt = $pdo->prepare("
        SELECT 
            COALESCE(SUM(amount), 0) as total_earned,
            COALESCE(SUM(CASE WHEN MONTH(paid_at) = MONTH(CURDATE()) AND YEAR(paid_at) = YEAR(CURDATE()) THEN amount ELSE 0 END), 0) as monthly_earnings
        FROM payments 
        WHERE handyman_id = ? AND status = 'completed'
    ");
    $stmt->execute([$user_id]);
    $earnings = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$earnings) {
        $earnings = ['total_earned' => 0, 'monthly_earnings' => 0];
    }

    // Get upcoming jobs count
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as upcoming_count
        FROM jobs 
        WHERE handyman_id = ? 
            AND status IN ('pending', 'in_progress')
            AND scheduled_date >= CURDATE()
    ");
    $stmt->execute([$user_id]);
    $upcoming = $stmt->fetch(PDO::FETCH_ASSOC);
    $upcoming_count = $upcoming['upcoming_count'] ?? 0;

    // Get portfolio stats
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as total_images,
               COALESCE(SUM(view_count), 0) as total_views
        FROM handyman_portfolio 
        WHERE user_id = ? AND status = 'active'
    ");
    $stmt->execute([$user_id]);
    $portfolio = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$portfolio) {
        $portfolio = ['total_images' => 0, 'total_views' => 0];
    }

    // Get verification progress
    $verification = getVerificationProgress($user_id);
    
    $verified_count = 0;
    if (isset($verification['identity']['status']) && $verification['identity']['status'] === 'approved') $verified_count++;
    if (isset($verification['documents']['status']) && $verification['documents']['status'] === 'approved') $verified_count++;
    if (isset($verification['insurance']['status']) && $verification['insurance']['status'] === 'approved') $verified_count++;
    
    $verification_progress = round(($verified_count / 3) * 100);
    $is_fully_verified = ($verified_count === 3);

    // Get profile
    $profile = getHandymanProfile($user_id);
    $user = getUserProfile($user_id);

    // Check availability
    $stmt = $pdo->prepare("SELECT id FROM handyman_availability WHERE handyman_id = ? AND is_available = 1 LIMIT 1");
    $stmt->execute([$user_id]);
    $has_availability = $stmt->fetch() ? true : false;

    // Get skills count
    $stmt = $pdo->prepare("SELECT COUNT(*) as skills_count FROM handyman_skills WHERE handyman_id = ?");
    $stmt->execute([$user_id]);
    $skillsCount = $stmt->fetch(PDO::FETCH_ASSOC);
    $skills_count = $skillsCount['skills_count'] ?? 0;

    // Calculate profile completion
    $completed_count = 0;
    if (!empty($profile['business_name']) && !empty($user['phone'])) $completed_count++;
    if ($skills_count > 0) $completed_count++;
    if (($portfolio['total_images'] ?? 0) > 0) $completed_count++;
    if ($has_availability) $completed_count++;
    if ($is_fully_verified) $completed_count++;
    
    $completion_percent = round(($completed_count / 5) * 100);

    echo json_encode([
        'success' => true,
        'jobs' => $jobs,
        'earnings' => $earnings,
        'upcoming_count' => $upcoming_count,
        'portfolio' => $portfolio,
        'verification_progress' => $verification_progress,
        'is_fully_verified' => $is_fully_verified,
        'completion_percent' => $completion_percent
    ]);
    
} catch (PDOException $e) {
    error_log("AJAX stats error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}