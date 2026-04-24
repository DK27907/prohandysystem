<?php
/**
 * AJAX endpoint to get homeowner stats in real-time
 */
session_start();
require_once __DIR__ . '/../includes/config/constants.php';
require_once __DIR__ . '/../includes/config/database.php';
require_once __DIR__ . '/../includes/config/session.php';
require_once __DIR__ . '/../includes/functions/profile_functions.php';
require_once __DIR__ . '/../includes/functions/homeowner_functions.php';

header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

if (!isHomeowner()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$user_id = $_SESSION['user_id'];
global $pdo;

try {
    // Get favorite handymen count
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM favorite_handymen WHERE homeowner_id = ?");
    $stmt->execute([$user_id]);
    $favorites_count = (int)$stmt->fetchColumn();

    // Get job stats
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_jobs,
            SUM(CASE WHEN status IN ('pending', 'open', 'assigned') THEN 1 ELSE 0 END) as active_jobs,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_jobs
        FROM jobs 
        WHERE homeowner_id = ?
    ");
    $stmt->execute([$user_id]);
    $job_stats = $stmt->fetch(PDO::FETCH_ASSOC);
    $active_jobs = (int)($job_stats['active_jobs'] ?? 0);
    $completed_jobs = (int)($job_stats['completed_jobs'] ?? 0);

    // Get total spent
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(amount), 0) as total 
        FROM payments 
        WHERE homeowner_id = ? AND status = 'completed'
    ");
    $stmt->execute([$user_id]);
    $total_spent = (float)$stmt->fetchColumn();

    // Get unread notifications count
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmt->execute([$user_id]);
    $unread_notifications = (int)$stmt->fetchColumn();

    // Get unread messages count
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM messages WHERE receiver_id = ? AND is_read = 0");
    $stmt->execute([$user_id]);
    $unread_messages = (int)$stmt->fetchColumn();

    echo json_encode([
        'success' => true,
        'favorites_count' => $favorites_count,
        'active_jobs' => $active_jobs,
        'completed_jobs' => $completed_jobs,
        'total_spent' => $total_spent,
        'unread_notifications' => $unread_notifications,
        'unread_messages' => $unread_messages
    ]);
    
} catch (PDOException $e) {
    error_log("AJAX homeowner stats error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error']);
}