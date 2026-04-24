<?php
/**
 * AJAX endpoint for checking handyman online status
 */

require_once __DIR__ . '/../../includes/config/constants.php';
require_once __DIR__ . '/../../includes/config/database.php';
require_once __DIR__ . '/../../includes/config/session.php';

requireLogin();

$handyman_id = $_GET['id'] ?? 0;

try {
    global $pdo;
    
    // Check if handyman has an active session in the last 5 minutes
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as active 
        FROM sessions 
        WHERE user_id = ? AND last_activity > DATE_SUB(NOW(), INTERVAL 5 MINUTE)
    ");
    $stmt->execute([$handyman_id]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'online' => $result['active'] > 0
    ]);
    
} catch (PDOException $e) {
    error_log("Error checking handyman status: " . $e->getMessage());
    echo json_encode(['success' => false, 'online' => false]);
}
?>