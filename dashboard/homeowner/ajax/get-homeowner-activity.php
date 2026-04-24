<?php
/**
 * AJAX endpoint to get homeowner recent activity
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
        (SELECT 
            'booking' as type, 
            b.created_at, 
            CONCAT('Booked ', u.first_name, ' ', u.last_name) as description,
            b.id as reference_id,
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
            f.handyman_id as reference_id,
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
            j.id as reference_id,
            j.status
         FROM jobs j 
         WHERE j.homeowner_id = ? 
         LIMIT 3)
        UNION
        (SELECT 
            'payment' as type, 
            p.created_at, 
            CONCAT('Payment of $', p.amount, ' for job completed') as description,
            p.id as reference_id,
            p.status
         FROM payments p 
         WHERE p.homeowner_id = ? 
         LIMIT 3)
        ORDER BY created_at DESC 
        LIMIT 8
    ");
    $stmt->execute([$user_id, $user_id, $user_id, $user_id]);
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
    error_log("AJAX homeowner activity error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error']);
}