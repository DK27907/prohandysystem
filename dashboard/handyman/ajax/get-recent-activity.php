<?php
/**
 * AJAX endpoint to get recent activity
 */
session_start();
require_once __DIR__ . '/../includes/config/constants.php';
require_once __DIR__ . '/../includes/config/database.php';
require_once __DIR__ . '/../includes/config/session.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$user_id = $_SESSION['user_id'];
global $pdo;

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

try {
    $stmt = $pdo->prepare("
        (SELECT 'booking' as type, created_at, 
                CONCAT('New booking from ', u.first_name, ' ', u.last_name) as description,
                b.id as reference_id
         FROM bookings b
         JOIN users u ON b.homeowner_id = u.id
         WHERE b.handyman_id = ?
         ORDER BY created_at DESC
         LIMIT 3)
        UNION
        (SELECT 'review' as type, r.created_at,
                CONCAT('New review from ', u.first_name, ' ', u.last_name) as description,
                r.id as reference_id
         FROM handyman_reviews r
         JOIN users u ON r.homeowner_id = u.id
         WHERE r.handyman_id = ?
         ORDER BY created_at DESC
         LIMIT 3)
        UNION
        (SELECT 'job' as type, j.updated_at,
                CONCAT('Job completed: ', j.title) as description,
                j.id as reference_id
         FROM jobs j
         WHERE j.handyman_id = ? AND j.status = 'completed'
         ORDER BY updated_at DESC
         LIMIT 3)
        ORDER BY created_at DESC
        LIMIT 5
    ");
    $stmt->execute([$user_id, $user_id, $user_id]);
    $activities = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Format timestamps
    foreach ($activities as &$activity) {
        $activity['time_ago'] = getTimeAgo($activity['created_at']);
    }
    
    echo json_encode([
        'success' => true,
        'activities' => $activities
    ]);
    
} catch (PDOException $e) {
    error_log("AJAX activity error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error']);
}