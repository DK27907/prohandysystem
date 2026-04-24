<?php
/**
 * AJAX endpoint for checking booking updates
 */

require_once __DIR__ . '/../../includes/config/constants.php';
require_once __DIR__ . '/../../includes/config/database.php';
require_once __DIR__ . '/../../includes/config/session.php';
require_once __DIR__ . '/../../includes/functions/notification_functions.php';

requireLogin();
if (!isHomeowner()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

$user_id = $_SESSION['user_id'];
$last_update = $_GET['last_update'] ?? date('Y-m-d H:i:s', strtotime('-1 minute'));
$status_filter = $_GET['status'] ?? 'all';

try {
    global $pdo;
    
    // Get updated bookings
    $sql = "
        SELECT 
            b.*,
            u.id as handyman_id,
            u.first_name as handyman_first_name,
            u.last_name as handyman_last_name,
            u.avatar as handyman_avatar,
            hp.business_name,
            j.title as job_title
        FROM bookings b
        JOIN users u ON b.handyman_id = u.id
        LEFT JOIN handyman_profiles hp ON b.handyman_id = hp.user_id
        LEFT JOIN jobs j ON b.job_id = j.id
        WHERE b.homeowner_id = ? AND b.updated_at > ?
    ";
    
    $params = [$user_id, $last_update];
    
    if ($status_filter !== 'all') {
        $sql .= " AND b.status = ?";
        $params[] = $status_filter;
    }
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $updated_bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get recent notifications
    $stmt = $pdo->prepare("
        SELECT * FROM notifications 
        WHERE user_id = ? AND created_at > ? 
        ORDER BY created_at DESC
        LIMIT 10
    ");
    $stmt->execute([$user_id, $last_update]);
    $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get updated statistics
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
            SUM(CASE WHEN status = 'accepted' THEN 1 ELSE 0 END) as accepted,
            SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
            SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
            SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected
        FROM bookings
        WHERE homeowner_id = ?
    ");
    $stmt->execute([$user_id]);
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Format notifications for display
    $formatted_notifications = [];
    foreach ($notifications as $notification) {
        $formatted_notifications[] = [
            'title' => $notification['title'],
            'message' => $notification['message'],
            'type' => $notification['type'] === 'booking_accepted' ? 'success' : 
                     ($notification['type'] === 'booking_rejected' ? 'error' : 'info')
        ];
    }
    
    echo json_encode([
        'success' => true,
        'updated' => !empty($updated_bookings) || !empty($notifications),
        'bookings' => $updated_bookings,
        'stats' => $stats,
        'notifications' => $formatted_notifications,
        'current_time' => date('Y-m-d H:i:s')
    ]);
    
} catch (PDOException $e) {
    error_log("Error checking updates: " . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'Database error']);
}
?>