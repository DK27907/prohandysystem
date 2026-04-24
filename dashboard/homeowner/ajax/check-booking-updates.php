<?php
// dashboard/homeowner/ajax/check-booking-updates.php
require_once __DIR__ . '/../../../includes/config/constants.php';
require_once __DIR__ . '/../../../includes/config/database.php';
require_once __DIR__ . '/../../../includes/config/session.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || !isHomeowner()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$user_id = $_SESSION['user_id'];
$last_update = $_GET['last_update'] ?? date('Y-m-d H:i:s', strtotime('-1 minute'));
$status_filter = $_GET['status'] ?? 'all';

try {
    global $pdo;
    
    // Build query to check for updates
    $sql = "
        SELECT COUNT(*) as update_count
        FROM bookings b
        LEFT JOIN payments p ON b.id = p.booking_id
        WHERE b.homeowner_id = ? 
        AND (b.updated_at > ? OR p.updated_at > ? OR b.created_at > ? OR p.created_at > ?)
    ";
    
    $params = [$user_id, $last_update, $last_update, $last_update, $last_update];
    
    if ($status_filter !== 'all') {
        $sql .= " AND b.status = ?";
        $params[] = $status_filter;
    }
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'updated' => ($result['update_count'] > 0),
        'count' => $result['update_count'],
        'timestamp' => date('Y-m-d H:i:s')
    ]);
    
} catch (Exception $e) {
    error_log("Error checking booking updates: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>